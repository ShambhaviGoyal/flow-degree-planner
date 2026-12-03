#!/usr/bin/env python3
"""Prepare current group features for one existing school. Never modify live files or SQL."""
import argparse
import hashlib
import json
from pathlib import Path
import re
from package import prepend_bootstrap

SOURCE = Path(__file__).resolve().parents[3]
SCHOOLS = ('buffalo-state', 'stony-brook', 'binghamton')

def prepare(output, baseline, school):
    if output.exists():
        raise ValueError('Choose a new output directory; existing files are preserved.')
    if school not in SCHOOLS or not (baseline/'config/school_runtime.php').is_file():
        raise ValueError('Choose a supported school and its downloaded backend folder.')
    files = {'features/courses/course_catalog.php', 'features/courses/student_catalog.php',
             'features/validation/policy.php', 'config/academic-calendar.json',
             'features/school-runtime/database.php'}
    for directory in ('controllers/interest-groups', 'features/interest-groups', 'features/notifications'):
        files.update(str(p.relative_to(SOURCE/'src/backend')) for p in (SOURCE/'src/backend'/directory).glob('*.php'))
    manifest = {'school': school, 'databaseChanges': False, 'files': {}}
    for relative in sorted(files):
        source = (SOURCE/'src/backend'/relative).read_text()
        if relative.startswith('controllers/'):
            source = source.replace('session_start();', 'if (session_status() !== PHP_SESSION_ACTIVE) session_start();')
            source = prepend_bootstrap(source, '../../features/school-runtime/bootstrap.php')
        if relative.endswith('.php') and relative != 'features/school-runtime/database.php':
            source = re.sub(r'\bnew\s+\\?PDO\s*\(', 'new SchoolScopedPDO(', source)
        old = baseline/relative
        if old.is_file() and old.read_text() == source:
            continue
        target = output/'backend'/relative
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(source)
        manifest['files']['backend/'+relative] = {
            'before': hashlib.sha256(old.read_bytes()).hexdigest() if old.is_file() else None,
            'after': hashlib.sha256(source.encode()).hexdigest(),
        }
    # database.php resolves this unchanged helper relative to its staged directory.
    # Record it too, so preflight protects it if live school definitions changed.
    relative = 'features/school-runtime/scope.php'
    source = (SOURCE/'src/backend'/relative).read_bytes()
    target = output/'backend'/relative
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_bytes(source)
    old = baseline/relative
    manifest['files']['backend/'+relative] = {
        'before': hashlib.sha256(old.read_bytes()).hexdigest() if old.is_file() else None,
        'after': hashlib.sha256(source).hexdigest(),
    }
    (output/'manifest.json').write_text(json.dumps(manifest, indent=2)+'\n')
    return manifest

if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--output', type=Path, required=True)
    p.add_argument('--baseline', type=Path, required=True)
    p.add_argument('--school', choices=SCHOOLS, required=True)
    args = p.parse_args()
    try:
        manifest = prepare(args.output.resolve(), args.baseline.resolve(), args.school)
    except ValueError as error:
        p.exit(1, str(error)+'\n')
    print(f"Prepared {len(manifest['files'])} changed files. No live files or database changed.")
