import hashlib
import os
import tempfile
import unittest
import wave
from types import SimpleNamespace
from pathlib import Path
from unittest.mock import patch

from file_processing import process


class FakeProcessor:
    def analyze(self, data, mime):
        return {'processing_mode':'mock_ai','summary':'Mock result','tags':['sample'],'transcript':''}, '[1]', '[2]'


class WorkerTest(unittest.TestCase):
    def test_metadata_and_mocked_ai(self):
        with tempfile.TemporaryDirectory() as tmp, patch.dict(os.environ, {'UPLOAD_DIR':tmp}):
            data=b'sample content'
            Path(tmp,'asset-id').write_bytes(data)
            asset={'object_key':'asset-id','size_bytes':len(data),'mime_type':'application/pdf'}
            meta, text, mm=process(asset)
            self.assertEqual(meta['sha256'], hashlib.sha256(data).hexdigest())
            self.assertEqual(meta['processing_mode'],'local_metadata_only')
            self.assertIsNone(text)
            self.assertIsNone(mm)
            meta,text,mm=process(asset,FakeProcessor())
            self.assertEqual(meta['processing_mode'],'mock_ai')
            self.assertEqual(meta['summary'],'Mock result')
            self.assertEqual((text,mm),('[1]','[2]'))

    def test_missing_and_wrong_size(self):
        with tempfile.TemporaryDirectory() as tmp, patch.dict(os.environ, {'UPLOAD_DIR':tmp}):
            with self.assertRaises(ValueError):
                process({'object_key':'missing','size_bytes':1,'mime_type':'application/pdf'})
            Path(tmp,'asset-id').write_bytes(b'123')
            with self.assertRaises(ValueError):
                process({'object_key':'asset-id','size_bytes':1,'mime_type':'application/pdf'})

    def test_audio_duration_without_ai(self):
        with tempfile.TemporaryDirectory() as tmp, patch.dict(os.environ, {'UPLOAD_DIR':tmp}):
            path = Path(tmp,'audio-id')
            with wave.open(str(path),'wb') as audio:
                audio.setnchannels(1); audio.setsampwidth(2); audio.setframerate(8000)
                audio.writeframes(b'\x00\x00' * 16000)
            result, text, mm = process({'object_key':'audio-id','size_bytes':path.stat().st_size,'mime_type':'audio/wav'})
            self.assertAlmostEqual(result['duration_seconds'], 2.0)
            self.assertIsNone(text); self.assertIsNone(mm)

    def test_unreadable_audio_duration_is_optional(self):
        with tempfile.TemporaryDirectory() as tmp, patch.dict(os.environ, {'UPLOAD_DIR':tmp}):
            path = Path(tmp,'audio-id');path.write_bytes(b'unknown audio metadata')
            result, _, _ = process({'object_key':'audio-id','size_bytes':path.stat().st_size,'mime_type':'audio/mpeg'})
            self.assertNotIn('duration_seconds', result)

    def test_general_audio_parser_duration(self):
        with tempfile.TemporaryDirectory() as tmp, patch.dict(os.environ, {'UPLOAD_DIR':tmp}):
            path = Path(tmp,'audio-id');path.write_bytes(b'synthetic audio fixture')
            parser = SimpleNamespace(File=lambda _: SimpleNamespace(info=SimpleNamespace(length=12.345)))
            with patch.dict('sys.modules', {'mutagen':parser}):
                result, _, _ = process({'object_key':'audio-id','size_bytes':path.stat().st_size,'mime_type':'audio/mpeg'})
            self.assertEqual(result['duration_seconds'], 12.345)


if __name__=='__main__':
    unittest.main()
