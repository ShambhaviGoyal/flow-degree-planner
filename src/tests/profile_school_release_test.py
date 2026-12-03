"""Regression tests for the three-school profile delta and safe installer."""
import hashlib
import importlib.util
import json
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

ROOT=Path(__file__).resolve().parents[2]
spec=importlib.util.spec_from_file_location('profile_release', ROOT/'src/scripts/profile-release/package-school-profiles.py')
module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)

class SchoolProfileReleaseTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory();self.root=Path(self.temp.name)
        self.builds=self.root/'builds';self.live=self.root/'live';self.output=self.root/'release';self.target=self.root/'team'
        (self.target/'app').mkdir(parents=True);(self.target/'backend').mkdir()
        for school in module.SCHOOLS:
            app=self.builds/'schools'/school/'app';(app/'assets').mkdir(parents=True)
            (app/'index.html').write_text('<script src="./assets/profile.js"></script>'+school)
            (app/'assets/profile.js').write_text('/* '+school+' */')
            old=self.live/school;old.mkdir(parents=True);(old/'index.html').write_text('reviewed '+school)
            target=self.target/'schools'/school
            (target/'app').mkdir(parents=True);shutil.copyfile(old/'index.html',target/'app/index.html')
            for needed in ['config/school_runtime.php','features/school-runtime/bootstrap.php','features/student-profile/profile.php','features/student-profile/http.php','features/courses/course_catalog.php']:
                f=target/'backend'/needed;f.parent.mkdir(parents=True,exist_ok=True);f.write_text('<?php // existing teammate code')
        self.rows=module.package(self.output,self.builds,self.live,ROOT/'src/scripts/profile-release/deploy-school-profiles.php')
    def tearDown(self):self.temp.cleanup()
    def run_deploy(self,*args):
        return subprocess.run(['php',str(self.output/'deploy.php'),'--target='+str(self.target),*args],capture_output=True,text=True)
    def test_scope_and_secrets(self):
        paths=[r['path'] for r in self.rows]
        self.assertFalse(any(p.startswith(('app/','backend/')) for p in paths))
        self.assertFalse(any('config/' in p for p in paths))
        for school in module.SCHOOLS:
            for relative in module.PROFILE_FILES:
                f=self.output/'payload/schools'/school/'backend'/relative
                if not (ROOT/'src/backend'/relative).is_file():
                    self.assertFalse(f.exists());continue
                self.assertTrue(f.is_file())
                if relative.startswith('controllers/'):
                    self.assertIn("../../features/school-runtime/bootstrap.php",f.read_text())
                result=subprocess.run(['php','-l',str(f)],capture_output=True,text=True)
                self.assertEqual(result.returncode,0,result.stderr)
    def test_unknown_index_is_preserved(self):
        p=self.target/'schools/buffalo-state/app/index.html';p.write_text('teammate changed this')
        result=self.run_deploy();self.assertNotEqual(result.returncode,0)
        self.assertIn('Live changes preserved',result.stderr);self.assertEqual(p.read_text(),'teammate changed this')
    def test_stage_backups_and_repeat(self):
        self.assertEqual(self.run_deploy().returncode,0)
        backend=self.run_deploy('--backend','--apply','--backup-dir='+str(self.root/'backup-b'))
        self.assertEqual(backend.returncode,0,backend.stderr)
        for school in module.SCHOOLS:self.assertEqual((self.target/'schools'/school/'app/index.html').read_text(),'reviewed '+school)
        frontend=self.run_deploy('--frontend','--apply','--backup-dir='+str(self.root/'backup-f'))
        self.assertEqual(frontend.returncode,0,frontend.stderr)
        installed=[line for line in frontend.stdout.splitlines() if line.startswith('Installed ')]
        self.assertTrue(all(line.endswith('/app/index.html') for line in installed[-3:]))
        for row in self.rows:
            self.assertEqual(hashlib.sha256((self.target/row['path']).read_bytes()).hexdigest(),row['sha256'])
        for school in module.SCHOOLS:self.assertEqual((self.root/'backup-f/schools'/school/'app/index.html').read_text(),'reviewed '+school)
        result=self.run_deploy();self.assertEqual(result.returncode,0);self.assertIn('0 files ready',result.stdout)
    def test_unexpected_manifest_path_is_blocked(self):
        rows=json.loads((self.output/'manifest.json').read_text());rows[0]['path']='../outside.php'
        (self.output/'manifest.json').write_text(json.dumps(rows))
        self.assertNotEqual(self.run_deploy().returncode,0)
    def test_tampered_payload_is_blocked(self):
        f=self.output/'payload/schools/buffalo-state/backend/controllers/student-profile/experience.php';f.write_text('changed')
        self.assertNotEqual(self.run_deploy().returncode,0)

if __name__=='__main__':unittest.main()
