"""Preserve teammate server rules while managing only index.html cache headers."""
import json
from pathlib import Path
import subprocess
import tempfile
import threading
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

SCRIPT=Path(__file__).resolve().parents[1]/'scripts/profile-release/apply-profile-cache-policy.php'
APPS=('app','schools/buffalo-state/app','schools/stony-brook/app','schools/binghamton/app')

class ProfileEntryCacheTests(unittest.TestCase):
    def policy(self,existing):
        code='require $argv[1];echo json_encode(profileCacheContents($argv[2]),JSON_THROW_ON_ERROR);'
        p=subprocess.run(['php','-r',code,str(SCRIPT),existing],capture_output=True,text=True)
        if p.returncode:raise ValueError(p.stderr)
        return json.loads(p.stdout)
    def test_only_entry_html_is_targeted(self):
        policy=self.policy('')
        self.assertIn('<FilesMatch "^index\\.html$">',policy)
        self.assertIn('no-cache, max-age=0, must-revalidate',policy)
        self.assertNotIn('DirectoryIndex',policy)
        self.assertNotIn('Require ',policy)
    def test_existing_rules_preserved(self):
        existing='# Teammate rules\n<Files "private.txt">\n Require all denied\n</Files>\n'
        self.assertTrue(self.policy(existing).startswith(existing))
    def test_repeat_is_idempotent(self):
        one=self.policy('# Existing\n');self.assertEqual(self.policy(one),one)
    def test_rules_after_managed_block_preserved(self):
        one=self.policy('# Before\n')+'# After\n';self.assertEqual(self.policy(one),one)
    def test_ambiguous_block_rejected(self):
        with self.assertRaises(ValueError):self.policy('# BEGIN FLOW PROFILE ENTRY CACHE\n')
    def fixture(self,root):
        target=Path(root)/'site';target.mkdir()
        for app in APPS:
            p=target/app;p.mkdir(parents=True);(p/'index.html').write_text('unchanged app');(p/'.htaccess').write_text('# Teammate rules\n')
        return target
    def test_check_does_not_write(self):
        with tempfile.TemporaryDirectory() as root:
            target=self.fixture(root)
            p=subprocess.run(['php',str(SCRIPT),'--target='+str(target)],capture_output=True,text=True)
            self.assertEqual(p.returncode,0,p.stderr);self.assertTrue(json.loads(p.stdout)['checkOnly'])
            for app in APPS:self.assertEqual((target/app/'.htaccess').read_text(),'# Teammate rules\n')
    def test_failed_header_verification_restores_all_rules(self):
        class Handler(BaseHTTPRequestHandler):
            def do_GET(self):self.send_response(200);self.end_headers();self.wfile.write(b'no cache header')
            def log_message(self,*args):pass
        server=ThreadingHTTPServer(('127.0.0.1',0),Handler);thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start()
        try:
            with tempfile.TemporaryDirectory() as root:
                target=self.fixture(root)
                p=subprocess.run(['php',str(SCRIPT),'--target='+str(target),'--backup-dir='+str(Path(root)/'backup'),'--base-url=http://127.0.0.1:'+str(server.server_port)+'/', '--apply'],capture_output=True,text=True)
                self.assertNotEqual(p.returncode,0);self.assertIn('required HTML cache policy',p.stderr)
                for app in APPS:
                    self.assertEqual((target/app/'.htaccess').read_text(),'# Teammate rules\n')
                    self.assertEqual((target/app/'index.html').read_text(),'unchanged app')
        finally:server.shutdown();server.server_close()

if __name__=='__main__':unittest.main()
