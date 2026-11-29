"""File verification and optional AI adapter, independent of the job database."""
import hashlib
import math
import os
import wave
from pathlib import Path


class FileVerificationError(ValueError):
    pass


def audio_duration(path, mime):
    """Read an optional duration locally; failure must not block asset processing."""
    if mime in ('audio/wav', 'audio/x-wav'):
        try:
            with wave.open(str(path), 'rb') as audio:
                length = audio.getnframes() / audio.getframerate()
            if math.isfinite(length) and 0 < length <= 31_536_000:
                return round(length, 3)
        except Exception:
            pass  # Try the general parser for non-PCM WAV variants.
    try:
        from mutagen import File
        audio = File(str(path))
        length = float(audio.info.length) if audio is not None else 0
        if math.isfinite(length) and 0 < length <= 31_536_000:
            return round(length, 3)
    except Exception:
        # Unsupported or damaged metadata: use the gallery's size fallback.
        pass
    return None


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
    if asset['mime_type'].startswith('audio/'):
        duration = audio_duration(path, asset['mime_type'])
        if duration is not None:
            result['duration_seconds'] = duration
    if processor:
        analysis, text_vector, multimodal_vector = processor.analyze(path.read_bytes(), asset['mime_type'])
        result.update(analysis)
        return result, text_vector, multimodal_vector
    return result, None, None
