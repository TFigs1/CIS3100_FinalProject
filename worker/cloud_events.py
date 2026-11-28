"""Validate the shape and identity of a Cloud Storage notification."""
import re

ASSET_KEY = re.compile(r'uploads/([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})\Z')
MAX_ATTEMPTS = 3


def parse_finalize_event(envelope, expected_bucket):
    if not isinstance(envelope, dict) or not isinstance(envelope.get('message'), dict):
        return None
    attrs = envelope['message'].get('attributes')
    if not isinstance(attrs, dict) or attrs.get('eventType') != 'OBJECT_FINALIZE' or attrs.get('bucketId') != expected_bucket:
        return None
    key, generation = attrs.get('objectId'), attrs.get('objectGeneration')
    match = ASSET_KEY.fullmatch(key) if isinstance(key, str) else None
    if not match or not isinstance(generation, str) or not re.fullmatch(r'[1-9]\d{0,19}', generation):
        return None
    return match.group(1), key, generation


def claim_decision(asset, generation):
    """Called with a row lock held. Terminal deliveries are safe to acknowledge."""
    if not asset or (asset.get('object_generation') not in (None, generation)):
        return 'ignore'
    status = asset['status']
    if status == 'ready':
        return 'ignore'
    if status == 'failed':
        # A network error could have happened after GCS accepted an upload.
        # The authentic finalize notification is proof that the object exists.
        uncertain_upload = asset.get('object_generation') is None and asset.get('error_message') == 'Cloud storage upload could not be confirmed'
        uncertain_retry = asset.get('object_generation') == generation and asset.get('error_message') == 'Retry notification could not be confirmed'
        uncertain = uncertain_upload or uncertain_retry
        if not uncertain:
            return 'ignore'
    if status == 'processing' and asset.get('leased'):
        return 'busy'
    if asset['attempts'] >= MAX_ATTEMPTS:
        return 'exhausted'
    return 'claim'
