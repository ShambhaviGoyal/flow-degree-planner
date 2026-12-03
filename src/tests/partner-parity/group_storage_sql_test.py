"""Check the narrowly scoped Stony Brook storage addition."""
from pathlib import Path
import re
import unittest

class StonyBrookStorageTests(unittest.TestCase):
    def test_only_five_school_tables_and_no_row_mutations(self):
        root = Path(__file__).resolve().parents[3]
        sql = (root/'src/database/partner-parity/stony-brook-missing-group-storage.sql').read_text()
        tables = re.findall(r'CREATE TABLE IF NOT EXISTS (\w+)', sql)
        self.assertEqual(len(tables), 5)
        self.assertTrue(all(t.startswith('flow_sbu_') for t in tables))
        self.assertNotRegex(sql, r'(?im)^\s*(?:USE|DROP|DELETE|UPDATE|INSERT|CREATE DATABASE)\b')
        for reference in re.findall(r'REFERENCES\s+(\w+)', sql):
            self.assertTrue(reference.startswith('flow_sbu_'), reference)
        self.assertIn('information_schema.STATISTICS', sql)
        self.assertIn('event_title VARCHAR(150)', sql)
        self.assertIn('content MEDIUMBLOB', sql)

if __name__ == '__main__': unittest.main()
