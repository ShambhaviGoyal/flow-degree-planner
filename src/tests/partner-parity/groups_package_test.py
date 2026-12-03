import importlib.util
from pathlib import Path
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT/'src/scripts/partner-parity'))
spec = importlib.util.spec_from_file_location('prepare_groups', ROOT/'src/scripts/partner-parity/prepare-groups.py')
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class GroupPackageTests(unittest.TestCase):
    def test_scoped_files_and_baseline_without_secrets_or_sql(self):
        with tempfile.TemporaryDirectory() as temporary:
            base = Path(temporary)/'baseline'
            (base/'config').mkdir(parents=True)
            (base/'config/school_runtime.php').write_text('<?php return [];')
            output = Path(temporary)/'output'
            manifest = module.prepare(output, base, 'stony-brook')
            self.assertFalse(manifest['databaseChanges'])
            self.assertEqual(manifest['school'], 'stony-brook')
            for relative, hashes in manifest['files'].items():
                self.assertIsNone(hashes['before'])
                self.assertNotIn('database_information.php', relative)
                self.assertFalse(relative.endswith('.sql'))
                self.assertEqual(module.hashlib.sha256((output/relative).read_bytes()).hexdigest(), hashes['after'])
            self.assertTrue((output/'backend/features/school-runtime/scope.php').is_file())
            controller = (output/'backend/controllers/interest-groups/attachments.php').read_text()
            self.assertIn('features/school-runtime/bootstrap.php', controller)
            connection = (output/'backend/features/courses/course_catalog.php').read_text()
            self.assertIn('new SchoolScopedPDO(', connection)
            self.assertNotIn('new PDO(', connection)
            with self.assertRaises(ValueError): module.prepare(output, base, 'stony-brook')
            with self.assertRaises(ValueError): module.prepare(Path(temporary)/'other', base, 'unknown')

if __name__ == '__main__': unittest.main()
