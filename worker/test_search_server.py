import base64
import json
import unittest

from search_server import MAX_REFERENCE_BYTES, MAX_QUERY_BYTES, decode_reference_image


class ReferenceImageTests(unittest.TestCase):
    def test_six_megabyte_reference(self):
        # Model the user's ~6 MiB camera image without sending anything to Vertex.
        original = b'x' * (6 * 1024 * 1024)
        encoded = base64.b64encode(original).decode('ascii')
        envelope = json.dumps({'mode': 'image', 'text': '', 'image': encoded})
        self.assertLessEqual(len(envelope.encode()), MAX_QUERY_BYTES)
        self.assertEqual(decode_reference_image(encoded), original)

    def test_twenty_megabyte_boundary(self):
        original = b'x' * MAX_REFERENCE_BYTES
        encoded = base64.b64encode(original).decode('ascii')
        self.assertLessEqual(len(json.dumps({'mode': 'image', 'text': '', 'image': encoded})), MAX_QUERY_BYTES)
        self.assertEqual(len(decode_reference_image(encoded)), MAX_REFERENCE_BYTES)

    def test_reference_above_limit(self):
        encoded = base64.b64encode(b'x' * (MAX_REFERENCE_BYTES + 1)).decode('ascii')
        with self.assertRaises(ValueError):
            decode_reference_image(encoded)

    def test_empty_or_invalid_reference(self):
        for invalid in ('', 'invalid!'):
            with self.subTest(invalid=invalid):
                with self.assertRaises(ValueError):
                    decode_reference_image(invalid)


if __name__ == '__main__':
    unittest.main()
