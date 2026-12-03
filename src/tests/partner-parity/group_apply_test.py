from pathlib import Path
import hashlib
import json
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[3]
SCRIPT = ROOT/'src/scripts/partner-parity/apply-group-update.php'

class SchoolApplyTests(unittest.TestCase):
    def test_dry_apply_repeat_and_concurrent_change_protection(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp); live = root/'live'; stage = root/'stage'
            rel = 'backend/features/advisor-grades/advisor_grades.php'
            for p in [live/rel, stage/rel]: p.parent.mkdir(parents=True, exist_ok=True)
            (live/rel).write_text('old code'); (stage/rel).write_text('new code')
            manifest = {'school':'stony-brook','files':{rel:{'before':hashlib.sha256(b'old code').hexdigest(),'after':hashlib.sha256(b'new code').hexdigest()}}}
            (stage/'manifest.json').write_text(json.dumps(manifest))
            (stage/'check-group-update.php').write_text('<?php echo "File baseline and school storage checks passed. No files or records changed.\\n";')
            args = ['php',str(SCRIPT),'--target='+str(live),'--files='+str(stage)]
            result = subprocess.check_output(args,text=True); self.assertIn('1 files ready',result)
            self.assertEqual((live/rel).read_text(),'old code')
            result = subprocess.check_output(args+['--apply'],text=True); self.assertIn('1 school backend files updated',result)
            backup = next(stage.glob('backup-*')); self.assertEqual((backup/rel).read_text(),'old code')
            self.assertEqual((live/rel).read_text(),'new code')
            self.assertIn('already up to date',subprocess.check_output(args+['--apply'],text=True))
            (live/rel).write_text('teammate code')
            self.assertIn('Live changes preserved',subprocess.check_output(args+['--apply'],text=True))
            self.assertEqual((live/rel).read_text(),'teammate code')

if __name__ == '__main__': unittest.main()
