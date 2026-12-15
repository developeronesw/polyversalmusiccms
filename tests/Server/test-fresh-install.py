import importlib.util
import tempfile
import unittest
from unittest.mock import patch
from types import SimpleNamespace
import zipfile
from pathlib import Path

spec = importlib.util.spec_from_file_location('fresh', Path(__file__).resolve().parents[2] / 'bin/install-fresh.py')
fresh = importlib.util.module_from_spec(spec)
spec.loader.exec_module(fresh)

class ArchiveTests(unittest.TestCase):
    def check(self, extra=None, omit=None, extra_content='synthetic'):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            archive = root / 'test.zip'
            with zipfile.ZipFile(archive,'w') as z:
                for name in sorted(fresh.REQUIRED - {omit}):
                    z.writestr(name, '0.1.0-alpha' if name == 'VERSION' else 'synthetic')
                if extra is not None:
                    z.writestr(extra, extra_content)
            dest = root / 'out'
            dest.mkdir()
            return fresh.unpack(archive, dest)
    def test_compiled(self):
        self.assertEqual(self.check(), '0.1.0-alpha')
    def test_signed_build_marker(self):
        self.assertEqual(self.check(extra='BUILD_COMMIT', extra_content='a'*40+'\n'), '0.1.0-alpha')
        with self.assertRaises(ValueError):
            self.check(extra='BUILD_COMMIT', extra_content='invalid')
    def test_missing_required(self):
        with self.assertRaises(ValueError):
            self.check(omit='vendor/autoload.php')
    def test_unsafe(self):
        for name in ['../escape', '/etc/escape', 'public/../escape', 'data/.env',
                     'data/setup-key.txt', 'storage/logs/private.log', 'public/hot',
                     'vendor/.env', 'public\\escape']:
            with self.subTest(name=name), self.assertRaises(ValueError):
                self.check(extra=name)
    def test_symlink(self):
        info = zipfile.ZipInfo('public/link')
        info.create_system = 3
        info.external_attr = (0o120777 << 16)
        with self.assertRaises(ValueError):
            self.check(extra=info)

class LayoutTests(unittest.TestCase):
    def test_default_and_custom_accounts(self):
        fake=SimpleNamespace(pw_uid=1234,pw_gid=1234,pw_name='siteuser')
        def trusted(path):
            return SimpleNamespace(st_mode=0o40755,st_uid=0)
        with patch.object(Path,'resolve',lambda p:p), patch.object(Path,'stat',trusted), patch.object(fresh.pwd,'getpwnam',return_value=fake):
            for path in ['/var/www/polyversal','/srv/polyversal/music','/opt/hosting/label.example']:
                self.assertEqual(fresh.validate_layout(Path(path),'siteuser'),(Path(path),fake))
            for path in ['relative','/','/srv/unsafe path','/srv/../unsafe','/srv/site;bad']:
                with self.subTest(path=path), self.assertRaises(ValueError):
                    fresh.validate_layout(Path(path),'siteuser')
            with self.assertRaises(ValueError):
                fresh.validate_layout(Path('/srv/music'),'site user')
    def test_untrusted_ancestors(self):
        fake=SimpleNamespace(pw_uid=1234,pw_gid=1234)
        for uid,mode in [(1234,0o40755),(0,0o40777),(0,0o40700),(0,0o100755)]:
            def info(path):
                return SimpleNamespace(st_mode=mode,st_uid=uid) if path==Path('/srv/tenant') else SimpleNamespace(st_mode=0o40755,st_uid=0)
            with patch.object(Path,'resolve',lambda p:p), patch.object(Path,'stat',info), patch.object(fresh.pwd,'getpwnam',return_value=fake), self.assertRaises(PermissionError):
                fresh.validate_layout(Path('/srv/tenant/music'),'siteuser')
    def test_privileged_or_unknown_account(self):
        with patch.object(Path,'resolve',lambda p:p), patch.object(Path,'stat',lambda p:SimpleNamespace(st_mode=0o40755,st_uid=0)):
            for uid,gid in [(0,1234),(1234,0)]:
                with patch.object(fresh.pwd,'getpwnam',return_value=SimpleNamespace(pw_uid=uid,pw_gid=gid)), self.assertRaises(PermissionError):
                    fresh.validate_layout(Path('/srv/music'),'siteuser')
            with patch.object(fresh.pwd,'getpwnam',side_effect=KeyError), self.assertRaises(ValueError):
                fresh.validate_layout(Path('/srv/music'),'missing')
    def test_symlink_layout(self):
        with patch.object(Path,'resolve',return_value=Path('/elsewhere')), self.assertRaises(PermissionError):
            fresh.validate_layout(Path('/srv/music'),'siteuser')

if __name__ == '__main__':
    unittest.main()
