import importlib.util
import tempfile
import unittest
import zipfile
from pathlib import Path

spec = importlib.util.spec_from_file_location('fresh', Path(__file__).resolve().parents[2] / 'bin/install-fresh.py')
fresh = importlib.util.module_from_spec(spec)
spec.loader.exec_module(fresh)

class ArchiveTests(unittest.TestCase):
    def check(self, extra=None, omit=None):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            archive = root / 'test.zip'
            with zipfile.ZipFile(archive,'w') as z:
                for name in sorted(fresh.REQUIRED - {omit}):
                    z.writestr(name, '0.1.0-alpha' if name == 'VERSION' else 'synthetic')
                if extra is not None:
                    z.writestr(extra, 'synthetic')
            dest = root / 'out'
            dest.mkdir()
            return fresh.unpack(archive, dest)
    def test_compiled(self):
        self.assertEqual(self.check(), '0.1.0-alpha')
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

if __name__ == '__main__':
    unittest.main()
