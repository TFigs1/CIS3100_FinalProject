import os
import unittest
from unittest.mock import MagicMock, patch

from cloud_events import parse_finalize_event, claim_decision
from cloud_service import app, fail_asset
from file_processing import FileVerificationError
from google.api_core.exceptions import TooManyRequests


ASSET_ID = '12345678-1234-4234-8234-123456789abc'
BUCKET = 'studiovault-test'


def envelope(**overrides):
    attrs = {'eventType':'OBJECT_FINALIZE', 'bucketId':BUCKET,
             'objectId':'uploads/'+ASSET_ID, 'objectGeneration':'1001'}
    attrs.update(overrides)
    return {'message': {'attributes': attrs}}


class CloudEventTests(unittest.TestCase):
    def test_finalize_valid(self):
        self.assertEqual(parse_finalize_event(envelope(), BUCKET), (ASSET_ID,'uploads/'+ASSET_ID,'1001'))

    def test_other_events_and_preview_ignored(self):
        cases = [envelope(eventType='OBJECT_DELETE'), envelope(bucketId='different'),
                 envelope(objectId='previews/'+ASSET_ID+'.jpg'), envelope(objectGeneration='invalid'),
                 envelope(objectId='uploads/not-an-id'), {}, None]
        for data in cases:
            with self.subTest(data=data):
                self.assertIsNone(parse_finalize_event(data, BUCKET))

    def test_new_and_duplicate_delivery(self):
        row={'status':'queued','attempts':0,'object_generation':None}
        self.assertEqual(claim_decision(row,'1001'),'claim')
        self.assertEqual(claim_decision({**row,'status':'ready','object_generation':'1001'},'1001'),'ignore')
        self.assertEqual(claim_decision({**row,'object_generation':'1000'},'1001'),'ignore')
        self.assertEqual(claim_decision(None,'1001'),'ignore')

    def test_lease_and_retries(self):
        row={'status':'processing','attempts':1,'object_generation':'1001','leased':True}
        self.assertEqual(claim_decision(row,'1001'),'busy')
        self.assertEqual(claim_decision({**row,'leased':False},'1001'),'claim')
        self.assertEqual(claim_decision({**row,'leased':False,'attempts':3},'1001'),'exhausted')

    def test_failed_upload_race(self):
        row={'status':'failed','object_generation':None,'attempts':0,
             'error_message':'Cloud storage upload could not be confirmed'}
        self.assertEqual(claim_decision(row,'1001'),'claim')
        self.assertEqual(claim_decision({**row,'object_generation':'1001'},'1001'),'ignore')
        self.assertEqual(claim_decision({**row,'error_message':'Other failure'},'1001'),'ignore')
        retry={'status':'failed','object_generation':'1001','attempts':0,'error_message':'Retry notification could not be confirmed'}
        self.assertEqual(claim_decision(retry,'1001'),'claim')
        self.assertEqual(claim_decision(retry,'1002'),'ignore')
        self.assertEqual(claim_decision({**retry,'status':'ready'},'1001'),'ignore')


class CloudWorkerResponseTests(unittest.TestCase):
    """Exercise the HTTP handler with synthetic exceptions; no GCP or DB calls."""

    def setUp(self):
        self.asset = {'id': ASSET_ID, 'object_generation': '1001',
                      'processing_token': ASSET_ID, 'attempts': 1}
        env = patch.dict(os.environ, {'ENV_MODE': 'gcp', 'AI_PROVIDER': 'vertex',
                                     'GCS_BUCKET': BUCKET})
        env.start()
        self.addCleanup(env.stop)
        self.client = app.test_client()

    def test_duplicate_delivery_acknowledged_without_ai(self):
        with patch('cloud_service.claim_asset', return_value=('ignore', None)), \
             patch('cloud_service.process_cloud_asset') as process:
            self.assertEqual(self.client.post('/pubsub', json=envelope()).status_code, 204)
            process.assert_not_called()

    def test_rate_limited_processing_retries_then_acknowledges_terminal_failure(self):
        with patch('cloud_service.claim_asset', return_value=('claim', self.asset)), \
             patch('cloud_service.process_cloud_asset', side_effect=TooManyRequests('synthetic rate limit')), \
             patch('cloud_service.fail_asset', side_effect=[False, True]) as fail:
            self.assertEqual(self.client.post('/pubsub', json=envelope()).status_code, 503)
            self.assertEqual(self.client.post('/pubsub', json=envelope()).status_code, 204)
            self.assertEqual(fail.call_count, 2)

    def test_permanent_verification_failure_acknowledged(self):
        with patch('cloud_service.claim_asset', return_value=('claim', self.asset)), \
             patch('cloud_service.process_cloud_asset', side_effect=FileVerificationError('synthetic verification failure')), \
             patch('cloud_service.fail_asset', return_value=True) as fail:
            self.assertEqual(self.client.post('/pubsub', json=envelope()).status_code, 204)
            fail.assert_called_once_with(self.asset, True)

    def test_failure_state_and_attempt_cap(self):
        # Mock the database connection, not the function under test. Verify that
        # a transient failure remains retryable and attempt three is terminal.
        conn = MagicMock()
        context = MagicMock()
        context.__enter__.return_value = conn
        with patch('cloud_service.connect', return_value=context):
            self.assertFalse(fail_asset(self.asset))
            self.assertEqual(conn.execute.call_args.args[1][0], 'processing')
            self.assertTrue(fail_asset({**self.asset, 'attempts': 3}))
            self.assertEqual(conn.execute.call_args.args[1][0], 'failed')
            self.assertTrue(fail_asset(self.asset, permanent=True))
            self.assertEqual(conn.execute.call_args.args[1][0], 'failed')


if __name__ == '__main__':
    unittest.main()
