"""Check the home-directory updater with generated, disposable package fixtures."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[3]
PHP = os.environ.get('PHP_BINARY', 'php')
BASE = '883080cbb19baae4562da82606be7e0df279a097'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


with tempfile.TemporaryDirectory(prefix='flow-reviewed-update-test-') as temporary:
    root = Path(temporary)
    update = root / 'update'
    release = root / 'release'
    (release / 'backend').mkdir(parents=True)
    (release / 'app').mkdir()
    (release / 'scripts/partner-parity').mkdir(parents=True)
    update.mkdir()
    script = ROOT / 'src/scripts/partner-parity/update-reviewed-release.php'
    shutil.copy2(script, update / script.name)
    (release / 'app/index.html').write_text('original fixture HTML')
    manifest = {'sourceRevision': BASE, 'deploymentReady': True,
                'files': {'app/index.html': sha(release / 'app/index.html')},
                'schools': {}, 'expectedPrevious': {}}
    (release / 'manifest.json').write_text(json.dumps(manifest))
    payload = update / 'payload/app/index.html'
    payload.parent.mkdir(parents=True)
    payload.write_text('reviewed fixture HTML')
    patch = {'baseRevision': BASE, 'files': {'app/index.html': sha(payload)},
             'previousEntryAssets': [], 'reviewedPrevious': {},
             'reviewedEntryBuildFiles': {}, 'evidence': {'fixture': True}}
    (update / 'update.json').write_text(json.dumps(patch))
    command = [PHP, str(update / script.name), '--release=' + str(release)]
    first = subprocess.run(command, capture_output=True, text=True)
    assert first.returncode == 0, first.stderr
    saved = json.loads((release / 'manifest.json').read_text())
    assert saved['files']['app/index.html'] == sha(payload)
    assert saved['expectedPrevious']['app/index.html'] == [
        manifest['files']['app/index.html']]
    assert (release / 'manifest.json.before-reviewed-build-update').is_file()
    second = subprocess.run(command, capture_output=True, text=True)
    assert second.returncode == 0, second.stderr
    assert len(json.loads((release / 'manifest.json').read_text())[
        'expectedPrevious']['app/index.html']) == 2
    # Subsequent unknown edits must block rather than being accepted by a retry.
    (release / 'app/index.html').write_text('unreviewed change')
    failed = subprocess.run(command, capture_output=True, text=True)
    assert failed.returncode != 0 and 'staged release changed' in failed.stderr
    assert (release / 'app/index.html').read_text() == 'unreviewed change'
    (release / 'app/index.html').write_bytes(payload.read_bytes())
    # An unsafe reviewed-path entry cannot widen the deployment allowlist.
    patch['reviewedPrevious'] = {'backend/config/private.php': 'a' * 64}
    (update / 'update.json').write_text(json.dumps(patch))
    failed = subprocess.run(command, capture_output=True, text=True)
    assert failed.returncode != 0 and 'Invalid reviewed backend' in failed.stderr
    # A corrupt payload cannot silently enter the release manifest.
    patch['reviewedPrevious'] = {}
    (update / 'update.json').write_text(json.dumps(patch))
    payload.write_text('corrupt fixture')
    failed = subprocess.run(command, capture_output=True, text=True)
    assert failed.returncode != 0 and 'Update checksum failed' in failed.stderr
    assert (release / 'app/index.html').read_text() == 'reviewed fixture HTML'
    # The live website is never an accepted target of this staging-only tool.
    failed = subprocess.run([PHP, str(update / script.name),
                             '--release=/data/web/CSE442/2026-Fall/cse-442d'],
                            capture_output=True, text=True)
    assert failed.returncode != 0 and 'home directory' in failed.stderr
print('8 reviewed-release staging, repeat, checksum and refusal checks passed')
