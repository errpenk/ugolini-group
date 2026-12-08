"""Exercise clean installation and recovery without a real login or launchd changes."""
import importlib.util
import json
import subprocess
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('installer', Path(__file__).with_name('install_background.py'))
installer = importlib.util.module_from_spec(spec)
spec.loader.exec_module(installer)


class InstallTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.dest = Path(self.tmp.name) / 'Application Support/Ugolini Tawk Sync'
        self.addCleanup(patch.stopall)
        patch.object(installer, 'DEST', self.dest).start()
        patch.object(installer, 'prerequisites', return_value=('/usr/local/bin/node', '/usr/local/bin/npm')).start()
        self.run = patch.object(installer.subprocess, 'run').start()

    def test_clean_install_needs_no_previous_snapshot(self):
        installer.install_files()
        self.assertTrue((self.dest / 'outputs/tawk-auto-sync/state').is_dir())
        self.assertFalse((self.dest / 'outputs/tawk-auto-sync/state/applied.json').exists())
        self.assertFalse((self.dest / 'chrome-profile').exists())
        self.assertEqual(json.loads((self.dest / 'config.json').read_text())['node'], '/usr/local/bin/node')
        self.assertIn('--ignore-scripts', self.run.call_args.args[0])
        self.assertEqual(self.run.call_args.kwargs['cwd'], self.dest)
        self.assertEqual(self.dest.stat().st_mode & 0o777, 0o700)

    def test_reinstall_preserves_login_and_applied_state(self):
        installer.install_files()
        profile = self.dest / 'chrome-profile/Default'
        profile.mkdir(parents=True)
        login = profile / 'test-session-placeholder'
        login.write_text('local-only')
        state = self.dest / 'outputs/tawk-auto-sync/state/applied.json'
        state.write_text('{"batch":"last-success"}')
        installer.install_files()
        self.assertEqual(login.read_text(), 'local-only')
        self.assertEqual(json.loads(state.read_text())['batch'], 'last-success')

    def test_failed_first_sync_does_not_enable_job(self):
        self.run.side_effect = [None, None, subprocess.CalledProcessError(1, ['node', '--run'])]
        with patch.object(installer, 'enable') as enable:
            with self.assertRaises(subprocess.CalledProcessError):
                installer.setup()
            enable.assert_not_called()

    def test_first_verified_sync_enables_after_login_and_upload(self):
        def finish(command, **kwargs):
            if command[-1] == '--run':
                (self.dest / 'verification.json').write_text('{"batch":"fresh"}')
                (self.dest / 'upload-verified.json').write_text('{"batch":"fresh"}')
        self.run.side_effect = finish
        with patch.object(installer, 'enable') as enable:
            installer.setup()
            enable.assert_called_once()
        runtime = [call.args[0][-1] for call in self.run.call_args_list if call.args[0][0].endswith('/node')]
        self.assertEqual(runtime, ['--login', '--run'])

    def test_unverified_batch_cannot_enable_launchd(self):
        installer.install_files()
        (self.dest / 'verification.json').write_text('{"batch":"old"}')
        (self.dest / 'outputs/tawk-auto-sync/state/applied.json').write_text('{"batch":"fresh"}')
        with self.assertRaises(RuntimeError):
            installer.enable()


if __name__ == '__main__':
    unittest.main()
