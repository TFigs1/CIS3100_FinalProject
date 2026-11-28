"""Low-resolution image and PDF previews; no AI or external service required."""
import os
import tempfile
from pathlib import Path
from uuid import UUID

from PIL import Image, ImageOps

PREVIEW_MIMES = ('image/jpeg', 'image/png', 'image/webp', 'application/pdf')
MAX_DIMENSION = 384
MAX_PIXELS = 50_000_000


def save_jpeg(image, destination):
    image.thumbnail((MAX_DIMENSION, MAX_DIMENSION), Image.Resampling.LANCZOS)
    # Preserve a legible white background for transparent artwork and PDF pages.
    rgba = image.convert('RGBA')
    background = Image.new('RGB', rgba.size, 'white')
    background.paste(rgba, mask=rgba.getchannel('A'))
    tmp = None
    try:
        with tempfile.NamedTemporaryFile(dir=destination.parent, suffix='.jpg', delete=False) as file:
            tmp = Path(file.name)
            background.save(file, format='JPEG', quality=75, optimize=True)
        os.replace(tmp, destination)
    finally:
        if tmp is not None:
            tmp.unlink(missing_ok=True)
        rgba.close()
        background.close()


def generate_preview(asset, upload_dir=None, preview_dir=None):
    mime = asset['mime_type']
    if mime not in PREVIEW_MIMES:
        return None
    result = {'kind': 'pdf' if mime == 'application/pdf' else 'image', 'available': False}
    try:
        asset_id = str(UUID(str(asset['id'])))
        uploads = Path(upload_dir or os.environ['UPLOAD_DIR']).resolve()
        source = (uploads / asset['object_key']).resolve()
        previews = Path(preview_dir or os.environ['PREVIEW_DIR']).resolve()
        if source.parent != uploads or not source.is_file():
            return result
        destination = previews / (asset_id + '.jpg')
        if mime == 'application/pdf':
            import pypdfium2 as pdfium
            document = pdfium.PdfDocument(source)
            try:
                result['page_count'] = len(document)
                if not len(document):
                    return result
                page = document[0]
                try:
                    width, height = page.get_size()
                    if width <= 0 or height <= 0:
                        return result
                    scale = min(1.5, MAX_DIMENSION / max(width, height))
                    bitmap = page.render(scale=scale, rotation=0, may_draw_forms=False)
                    try:
                        image = bitmap.to_pil()
                        try:
                            save_jpeg(image, destination)
                        finally:
                            image.close()
                    finally:
                        bitmap.close()
                finally:
                    page.close()
            finally:
                document.close()
        else:
            with Image.open(source) as image:
                if image.width * image.height > MAX_PIXELS:
                    return result
                oriented = ImageOps.exif_transpose(image)
                try:
                    save_jpeg(oriented, destination)
                finally:
                    if oriented is not image:
                        oriented.close()
        result['available'] = True
    except Exception as exc:
        # A failed preview must not prevent the original asset from becoming ready.
        # Avoid printing file names, source contents, or raw parser errors.
        print(f'Preview unavailable ({type(exc).__name__})', flush=True)
    return result
