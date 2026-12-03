#!/usr/bin/env python3
"""Package only the partner profile update; keep school configs and UB app untouched."""
import argparse
import hashlib
import importlib.util
import json
from pathlib import Path
import shutil
import zipfile

SOURCE = Path(__file__).resolve().parents[3]
SCHOOLS = ('buffalo-state', 'stony-brook', 'binghamton')
PROFILE_FILES = (
    'controllers/student-profile/experience.php',
    'controllers/student-profile/resume.php',
    'features/student-profile/experience.php',
    'controllers/advisor-profile/profile.php',
    'features/advisor-profile/profile.php',
)

def school_php(relative, text):
    spec = importlib.util.spec_from_file_location('school_packaging', SOURCE / 'src/scripts/partner-parity/package.py')
    # Existing packaging uses its sibling schema module.
    import sys
    sys.path.insert(0, str(SOURCE / 'src/scripts/partner-parity'))
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    if relative.startswith('controllers/'):
        levels = len(Path(relative).parent.parts)
        text = text.replace('session_start();', 'if (session_status() !== PHP_SESSION_ACTIVE) session_start();')
        text = module.prepend_bootstrap(text, '../' * levels + 'features/school-runtime/bootstrap.php')
    return text

def package(output, builds, live, installer):
    if output.exists():
        raise ValueError('Choose a new output folder; do not replace an earlier release.')
    output.mkdir(parents=True)
    manifest = []
    def add(relative, data, before=None):
        target = output / 'payload' / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(data)
        manifest.append({'path': relative, 'sha256': hashlib.sha256(data).hexdigest(), 'before': before})
    for school in SCHOOLS:
        for relative in PROFILE_FILES:
            source = SOURCE / 'src/backend' / relative
            if source.is_file():
                add(f'schools/{school}/backend/{relative}', school_php(relative, source.read_text()).encode())
        index = live / school / 'index.html'
        if not index.is_file():
            raise ValueError('Missing reviewed live index for ' + school)
        app = builds / 'schools' / school / 'app'
        if not (app / 'index.html').is_file():
            raise ValueError('Missing production build for ' + school)
        for file in sorted(app.rglob('*')):
            if not file.is_file():
                continue
            relative = file.relative_to(app)
            previous = index if str(relative) == 'index.html' else live / school / relative.name
            before = hashlib.sha256(previous.read_bytes()).hexdigest() if previous.is_file() else None
            add(f'schools/{school}/app/{relative}', file.read_bytes(), before)
    for name in ('apply-student-profile-experience.php', 'apply-advisor-profile-extensions.php'):
        source = SOURCE / 'src/scripts' / name
        if source.is_file():
            # These scripts were in the earlier UB release; identical live copies are skipped.
            add('scripts/' + name, source.read_bytes())
    verify = SOURCE / 'src/scripts/profile-release/verify-school-profile-storage.php'
    if verify.is_file():
        add('scripts/profile-release/verify-school-profile-storage.php', verify.read_bytes())
    shutil.copyfile(installer, output / 'deploy.php')
    (output / 'manifest.json').write_text(json.dumps(manifest, indent=2) + '\n')
    return manifest

if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    for name in ('output', 'builds', 'live', 'installer'):
        p.add_argument('--' + name, required=True, type=Path)
    a = p.parse_args()
    rows = package(a.output, a.builds, a.live, a.installer)
    print(f'Packaged {len(rows)} files without changing UB, existing school helpers, credentials, or runtime settings.')
