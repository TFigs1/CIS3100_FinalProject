import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
from uuid import uuid4

from PIL import Image
from previews import MAX_DIMENSION, generate_preview


class PreviewTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        root = Path(self.tmp.name)
        self.uploads = root / 'uploads'
        self.previews = root / 'previews'
        self.uploads.mkdir()
        self.previews.mkdir()
        self.env = patch.dict(os.environ, {'UPLOAD_DIR': str(self.uploads), 'PREVIEW_DIR': str(self.previews)})
        self.env.start()

    def tearDown(self):
        self.env.stop()
        self.tmp.cleanup()

    def asset(self, mime):
        asset_id = str(uuid4())
        return {'id': asset_id, 'object_key': asset_id, 'mime_type': mime}

    def test_image_thumbnail(self):
        asset = self.asset('image/png')
        with Image.new('RGBA', (1000, 600), (28, 90, 42, 140)) as image:
            image.save(self.uploads / asset['object_key'], format='PNG')
        result = generate_preview(asset)
        self.assertEqual(result, {'kind': 'image', 'available': True})
        with Image.open(self.previews / (asset['id'] + '.jpg')) as preview:
            self.assertEqual(preview.format, 'JPEG')
            self.assertLessEqual(max(preview.size), MAX_DIMENSION)

    def test_pdf_first_page_and_page_count(self):
        asset = self.asset('application/pdf')
        with Image.new('RGB', (500, 700), 'white') as page_one, Image.new('RGB', (500, 700), 'green') as page_two:
            page_one.save(self.uploads / asset['object_key'], format='PDF', save_all=True, append_images=[page_two])
        result = generate_preview(asset)
        self.assertEqual(result, {'kind': 'pdf', 'available': True, 'page_count': 2})
        with Image.open(self.previews / (asset['id'] + '.jpg')) as preview:
            self.assertLessEqual(max(preview.size), MAX_DIMENSION)

    def test_invalid_file_fails_gracefully(self):
        asset = self.asset('image/jpeg')
        (self.uploads / asset['object_key']).write_bytes(b'not an image')
        self.assertEqual(generate_preview(asset), {'kind':'image','available':False})
        self.assertFalse((self.previews / (asset['id'] + '.jpg')).exists())

    def test_audio_does_not_generate_preview(self):
        self.assertIsNone(generate_preview(self.asset('audio/wav')))


if __name__ == '__main__':
    unittest.main()
