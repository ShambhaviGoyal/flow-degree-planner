"""Check targeted school grades packages reuse canonical source without secrets or SQL."""
import importlib.util
from pathlib import Path
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / 'src/scripts/partner-parity'))
spec = importlib.util.spec_from_file_location('prepare_grades', ROOT / 'src/scripts/partner-parity/prepare-grades.py')
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class GradesPackageTest(unittest.TestCase):
    def test_same_code_and_school_connection_only(self):
        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / 'files'
            manifest = module.prepare(output)
            self.assertFalse(manifest['databaseChanges'])
            for school in module.SCHOOLS:
                backend = output / 'schools' / school / 'backend'
                self.assertEqual(len(list(p for p in backend.rglob('*') if p.is_file())), 7)
                for relative in module.FILES:
                    source = (ROOT / 'src/backend' / relative).read_text()
                    actual = (backend / relative).read_text()
                    if relative.startswith('controllers/'):
                        source = module.prepend_bootstrap(source, '../../features/school-runtime/bootstrap.php')
                    source = module.re.sub(r'\bnew\s+\\?PDO\s*\(', 'new SchoolScopedPDO(', source)
                    self.assertEqual(actual, source)
                self.assertFalse((backend / 'config/database_information.php').exists())
                self.assertFalse(list(backend.rglob('*.sql')))
            with self.assertRaises(ValueError): module.prepare(output)

if __name__ == '__main__': unittest.main()
