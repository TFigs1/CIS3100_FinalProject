import unittest

from cloud_events import parse_finalize_event, claim_decision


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


if __name__ == '__main__':
    unittest.main()
