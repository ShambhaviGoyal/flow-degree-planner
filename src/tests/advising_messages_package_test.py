"""Verify backend-only release boundaries and preservation of existing server files."""
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest

ROOT=Path(__file__).resolve().parents[2]
spec=importlib.util.spec_from_file_location('messaging_package',ROOT/'src/scripts/package-advising-messages.py')
module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)

class MessagingPackageTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory();self.root=Path(self.temp.name);self.release=self.root/'release';self.target=self.root/'team';(self.target/'backend').mkdir(parents=True)
        self.rows=module.package(self.release)
    def tearDown(self):self.temp.cleanup()
    def run_install(self,*args):return subprocess.run(['php',str(self.release/'install.php'),'--target='+str(self.target),*args],capture_output=True,text=True)
    def test_only_messaging_backend_files(self):
        self.assertEqual(len(self.rows),20)
        self.assertFalse(any(any(value in r['path'] for value in ['app/','config/','tests/','seed/']) for r in self.rows))
        for row in self.rows:
            file=self.release/'payload'/row['path']
            self.assertEqual(hashlib.sha256(file.read_bytes()).hexdigest(),row['sha256'])
            if row['path'].endswith('.php'):
                result=subprocess.run(['php','-l',str(file)],capture_output=True,text=True);self.assertEqual(result.returncode,0,result.stderr)
    def test_school_controllers_bootstrap_before_http(self):
        for school in ('buffalo-state','stony-brook','binghamton'):
            code=(self.release/f'payload/schools/{school}/backend/controllers/advising-messages/messages.php').read_text()
            self.assertLess(code.index('declare(strict_types=1)'),code.index('school-runtime/bootstrap.php'))
            self.assertLess(code.index('school-runtime/bootstrap.php'),code.index('advising-messages/http.php'))
    def test_check_install_repeat_keep_unrelated_files(self):
        (self.target/'app').mkdir();(self.target/'app/index.html').write_text('teammate build')
        check=self.run_install();self.assertEqual(check.returncode,0,check.stderr)
        self.assertFalse((self.target/'backend/controllers/advising-messages/messages.php').exists())
        result=self.run_install('--apply');self.assertEqual(result.returncode,0,result.stderr)
        self.assertEqual((self.target/'app/index.html').read_text(),'teammate build')
        repeat=self.run_install('--apply');self.assertEqual(repeat.returncode,0);self.assertEqual(json.loads(repeat.stdout)['files'],[])
        self.assertFalse((self.target/'schools').exists())
    def test_unknown_existing_message_code_preserved(self):
        path=self.target/'backend/controllers/advising-messages/messages.php';path.parent.mkdir(parents=True);path.write_text('<?php // teammate work')
        result=self.run_install('--apply');self.assertNotEqual(result.returncode,0);self.assertEqual(path.read_text(),'<?php // teammate work')
        self.assertFalse((self.target/'backend/controllers/advising-messages/threads.php').exists())
    def test_tampered_payload_stops_before_writes(self):
        (self.release/'payload/backend/controllers/advising-messages/messages.php').write_text('tampered')
        result=self.run_install('--apply');self.assertNotEqual(result.returncode,0)
        self.assertFalse((self.target/'backend/controllers/advising-messages/threads.php').exists())

if __name__=='__main__':unittest.main()
