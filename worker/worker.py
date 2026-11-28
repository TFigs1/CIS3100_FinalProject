"""Local asynchronous pipeline. Deliberately does not pretend to perform AI."""
import os
import time

import psycopg
from psycopg.rows import dict_row
from psycopg.types.json import Jsonb
from file_processing import FileVerificationError, process
from previews import PREVIEW_MIMES, generate_preview


def connect():
    return psycopg.connect(host=os.environ['DB_HOST'], dbname=os.environ['DB_NAME'],
                           user=os.environ['DB_USER'], password=os.environ['DB_PASSWORD'],
                           row_factory=dict_row)


def claim(conn):
    with conn.transaction():
        conn.execute("""UPDATE assets SET status='failed', error_message='Processing attempts exhausted',
                     updated_at=now() WHERE status='processing' AND lease_until < now() AND attempts >= 3""")
        return conn.execute("""WITH candidate AS (SELECT id FROM assets WHERE attempts < 3 AND
            (status='queued' OR (status='processing' AND lease_until < now()))
            ORDER BY created_at FOR UPDATE SKIP LOCKED LIMIT 1)
            UPDATE assets a SET status='processing', attempts=a.attempts+1,
            lease_until=now()+interval '10 minutes',updated_at=now()
            FROM candidate WHERE a.id=candidate.id RETURNING a.*""").fetchone()


def run():
    if os.environ.get('ENV_MODE') == 'gcp':
        # Cloud Run owns startup, HTTP routing and IAM; the worker receives push requests.
        port=os.environ.get('PORT','8080')
        os.execvp('gunicorn',['gunicorn','--bind',f'0.0.0.0:{port}','--workers','1','--threads','2','--timeout','600','cloud_service:app'])
    if os.environ.get('ENV_MODE') != 'local':
        raise RuntimeError('Unknown worker mode')
    processor = None
    if os.environ.get('AI_PROVIDER') == 'vertex':
        from vertex import VertexProcessor
        from search_server import start_search_server
        processor = VertexProcessor()
        start_search_server()
        print('Vertex AI processing enabled', flush=True)
    while True:
        try:
            with connect() as conn:
                asset = claim(conn)
                if asset:
                    try:
                        result, text_vector, multimodal_vector = process(asset, processor)
                        preview = generate_preview(asset)
                        if preview is not None:
                            result['preview'] = preview
                        conn.execute("""UPDATE assets SET status='ready',metadata=%s,lease_until=NULL,
                            text_embedding=%s::vector,multimodal_embedding=%s::vector,
                            error_message=NULL,updated_at=now() WHERE id=%s AND attempts=%s AND status='processing'""",
                                     (Jsonb(result), text_vector, multimodal_vector, asset['id'], asset['attempts']))
                    except FileVerificationError:
                        conn.execute("""UPDATE assets SET status='failed',lease_until=NULL,
                            error_message='File verification failed',updated_at=now() WHERE id=%s AND attempts=%s""",
                                     (asset['id'], asset['attempts']))
                    except Exception as exc:
                        # Avoid logging uploaded content, credentials or raw API responses.
                        print(f"Processing service error ({type(exc).__name__})", flush=True)
                        conn.execute("""UPDATE assets SET status=CASE WHEN attempts>=3 THEN 'failed' ELSE 'processing' END,
                            lease_until=CASE WHEN attempts>=3 THEN NULL ELSE now()+interval '1 minute' END,
                            error_message='AI processing unavailable; retry may be needed',updated_at=now()
                            WHERE id=%s AND attempts=%s AND status='processing'""", (asset['id'], asset['attempts']))
                    print(f"Processed asset {asset['id']}", flush=True)
                else:
                    # Backfill the previews of existing locally processed assets, without
                    # changing their status or making any Vertex AI requests.
                    candidate = conn.execute("""SELECT id,object_key,mime_type FROM assets
                        WHERE status='ready' AND mime_type=ANY(%s) AND NOT (metadata ? 'preview')
                        ORDER BY created_at FOR UPDATE SKIP LOCKED LIMIT 1""", (list(PREVIEW_MIMES),)).fetchone()
                    if candidate:
                        preview = generate_preview(candidate)
                        if preview is not None:
                            conn.execute('UPDATE assets SET metadata=metadata || %s::jsonb WHERE id=%s',
                                         (Jsonb({'preview': preview}), candidate['id']))
                            print(f"Preview backfill complete for {candidate['id']}", flush=True)
        except psycopg.Error as exc:
            print(f'Database unavailable ({type(exc).__name__}); retrying', flush=True)
            time.sleep(5)
        time.sleep(2)


if __name__ == '__main__':
    run()
