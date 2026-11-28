"""Private Cloud Run HTTP service. Cloud Run IAM authenticates invocations.

Pub/Sub pushes finalize notifications here; application requests use /embed.
No polling loop or shared filesystem is needed in GCP mode.
"""
import os
import tempfile
from pathlib import Path
from uuid import uuid4

from flask import Flask, jsonify, request
from google.cloud import storage
from google.api_core.exceptions import NotFound, PreconditionFailed
from psycopg.types.json import Jsonb

from cloud_events import claim_decision, parse_finalize_event, MAX_ATTEMPTS
from file_processing import FileVerificationError, process
from previews import generate_preview
from search_server import MAX_QUERY_BYTES, embed_query
from vertex import VertexProcessor
from worker import connect

app = Flask(__name__)
app.config['MAX_CONTENT_LENGTH'] = MAX_QUERY_BYTES


def claim_asset(asset_id, generation):
    with connect() as conn:
        asset = conn.execute("""SELECT *, COALESCE(lease_until>now(),false) AS leased
            FROM assets WHERE id=%s AND object_key=%s FOR UPDATE""", (asset_id, asset_id)).fetchone()
        decision = claim_decision(asset, generation)
        if decision == 'exhausted':
            conn.execute("""UPDATE assets SET status='failed',lease_until=NULL,processing_token=NULL,
                error_message='Processing attempts exhausted',updated_at=now() WHERE id=%s""", (asset_id,))
        if decision != 'claim':
            return decision, None
        asset = conn.execute("""UPDATE assets SET status='processing', attempts=attempts+1,
            object_generation=%s,processing_token=%s,lease_until=now()+interval '10 minutes',updated_at=now()
            WHERE id=%s RETURNING *""", (generation, uuid4(), asset_id)).fetchone()
        return 'claim', asset


def finish_asset(asset, result, text_vector, multimodal_vector):
    with connect() as conn:
        conn.execute("""UPDATE assets SET status='ready',metadata=%s,lease_until=NULL,processing_token=NULL,
            text_embedding=%s::vector,multimodal_embedding=%s::vector,error_message=NULL,updated_at=now()
            WHERE id=%s AND object_generation=%s AND processing_token=%s AND status='processing'""",
            (Jsonb(result), text_vector, multimodal_vector, asset['id'], asset['object_generation'], asset['processing_token']))


def fail_asset(asset, permanent=False):
    terminal = permanent or asset['attempts'] >= MAX_ATTEMPTS
    with connect() as conn:
        conn.execute("""UPDATE assets SET status=%s,lease_until=CASE WHEN %s THEN NULL ELSE now()+interval '30 seconds' END,
            processing_token=NULL,error_message=%s,updated_at=now() WHERE id=%s AND object_generation=%s AND processing_token=%s AND status='processing'""",
            ('failed' if terminal else 'processing', terminal,
             'File verification failed' if permanent else 'Processing service unavailable; retries are bounded',
             asset['id'], asset['object_generation'], asset['processing_token']))
    return terminal


def process_cloud_asset(asset, key, bucket_name):
    bucket = storage.Client().bucket(bucket_name)
    with tempfile.TemporaryDirectory(prefix='studio-asset-') as tmp:
        root = Path(tmp)
        uploads, previews = root/'uploads', root/'previews'
        uploads.mkdir(); previews.mkdir()
        source = uploads / str(asset['id'])
        generation = int(asset['object_generation'])
        blob = bucket.blob(key, generation=generation)
        blob.reload(timeout=30)
        if blob.size != asset['size_bytes'] or not 0 < blob.size <= 20 * 1024 * 1024:
            raise FileVerificationError('Object size mismatch')
        blob.download_to_filename(str(source), if_generation_match=generation, timeout=60)
        result, text_vector, multimodal_vector = process(asset, VertexProcessor(), upload_dir=uploads)
        preview = generate_preview(asset, upload_dir=uploads, preview_dir=previews)
        if preview is not None:
            if preview['available']:
                destination = bucket.blob(f"previews/{asset['id']}.jpg")
                try:
                    destination.upload_from_filename(str(previews / f"{asset['id']}.jpg"),
                        content_type='image/jpeg', if_generation_match=0, timeout=30)
                except PreconditionFailed:
                    # An earlier attempt generated the same thumbnail for this immutable object.
                    pass
                except Exception as exc:
                    print(f'Cloud preview storage unavailable ({type(exc).__name__})', flush=True)
                    preview['available'] = False
            result['preview'] = preview
        finish_asset(asset, result, text_vector, multimodal_vector)


@app.get('/healthz')
def health():
    return 'ok', 200


@app.post('/pubsub')
def pubsub():
    bucket = os.environ.get('GCS_BUCKET', '')
    if not bucket or os.environ.get('ENV_MODE') != 'gcp' or os.environ.get('AI_PROVIDER') != 'vertex':
        return '', 503
    event = parse_finalize_event(request.get_json(silent=True), bucket)
    if not event:
        # Wrong bucket/type/key is not a retryable job (includes generated previews).
        return '', 204
    asset_id, key, generation = event
    try:
        decision, asset = claim_asset(asset_id, generation)
    except Exception as exc:
        print(f'Claim unavailable ({type(exc).__name__})', flush=True)
        return '', 503
    if decision == 'busy':
        return '', 503
    if decision != 'claim':
        return '', 204
    try:
        process_cloud_asset(asset, key, bucket)
        print(f'Cloud asset ready: {asset_id}', flush=True)
        return '', 204
    except Exception as exc:
        print(f'Cloud processing error ({type(exc).__name__}) for {asset_id}', flush=True)
        try:
            terminal = fail_asset(asset, isinstance(exc, (FileVerificationError, NotFound, PreconditionFailed)))
        except Exception:
            return '', 503
        return '', 204 if terminal else 503


@app.post('/embed')
def embed():
    if os.environ.get('ENV_MODE') != 'gcp' or os.environ.get('AI_PROVIDER') != 'vertex':
        return jsonify(error='Embedding service unavailable'), 503
    try:
        code, result = embed_query(request.get_json(silent=True), VertexProcessor)
        return jsonify(result), code
    except Exception as exc:
        print(f'Cloud query embedding failed ({type(exc).__name__})', flush=True)
        return jsonify(error='Embedding service unavailable'), 503
