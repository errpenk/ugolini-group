"""Check that failed Tawk cutovers cannot advance the last successful snapshot."""
import importlib.util
import json
import tempfile
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location('sync', Path(__file__).with_name('sync.py'))
sync = importlib.util.module_from_spec(spec)
spec.loader.exec_module(sync)


class CutoverTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.old_state = sync.STATE
        sync.STATE = Path(self.tmp.name)
        self.addCleanup(setattr, sync, 'STATE', self.old_state)
        self.upload = sync.STATE / 'ugolini-sync-new-catalogue.txt'
        self.upload.write_text('Verified current catalogue')
        self.pending = dict(batch='new', fingerprint='new-fingerprint', pages=[{'url': 'https://ugolinigroup.com/'}],
                            catalogue=[{'name': 'A'}], files=[dict(name=self.upload.name, path=str(self.upload),
                            sha256=sync.hashlib.sha256(self.upload.read_bytes()).hexdigest())])
        sync.save(sync.STATE / 'pending.json', self.pending)
        sync.save(sync.STATE / 'applied.json', {'batch': 'previous'})
        self.receipt = dict(batch='new', tests_passed=True, rules_use_latest_batch=True,
                            documents=[dict(name=self.upload.name, status='UPLOADED', enabled=True)])
        self.path = sync.STATE / 'receipt.json'

    def submit(self):
        sync.save(self.path, self.receipt)
        return sync.commit(str(self.path))

    def test_pending_upload_keeps_old_baseline(self):
        self.receipt['documents'][0]['status'] = 'PENDING'
        with self.assertRaises(ValueError):
            self.submit()
        self.assertEqual(json.loads((sync.STATE / 'applied.json').read_text())['batch'], 'previous')

    def test_stale_price_source_blocks_cutover(self):
        self.receipt['documents'].append(dict(name='ugolini-current-2026-12-08-catalogue-index.txt', enabled=True))
        with self.assertRaises(ValueError):
            self.submit()

    def test_changed_file_blocks_cutover(self):
        self.upload.write_text('Changed after upload preparation')
        with self.assertRaises(ValueError):
            self.submit()

    def test_verified_cutover_advances_baseline(self):
        self.assertEqual(self.submit()['status'], 'SYNCED')
        self.assertEqual(json.loads((sync.STATE / 'applied.json').read_text())['batch'], 'new')


if __name__ == '__main__':
    unittest.main()
