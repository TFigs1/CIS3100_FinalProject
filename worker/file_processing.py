"""File verification and optional AI adapter, independent of the job database."""
import hashlib
import os
from pathlib import Path


class FileVerificationError(ValueError):
    pass


def process(asset, processor=None, upload_dir=None):
    root = Path(upload_dir or os.environ['UPLOAD_DIR']).resolve()
    path = (root / asset['object_key']).resolve()
    if path.parent != root or not path.is_file():
        raise FileVerificationError('Asset file unavailable')
    digest = hashlib.sha256()
    size = 0
    try:
        with path.open('rb') as stream:
            for chunk in iter(lambda: stream.read(65536), b''):
                size += len(chunk)
                digest.update(chunk)
    except OSError as exc:
        raise FileVerificationError('Asset file unavailable') from exc
    if size != asset['size_bytes']:
        raise FileVerificationError('Asset size mismatch')
    result = {'processing_mode': 'local_metadata_only', 'size_bytes': size,
              'mime_type': asset['mime_type'], 'sha256': digest.hexdigest(),
              'summary': 'Local file verification complete. Vertex AI is not connected.'}
    if processor:
        analysis, text_vector, multimodal_vector = processor.analyze(path.read_bytes(), asset['mime_type'])
        result.update(analysis)
        return result, text_vector, multimodal_vector
    return result, None, None
