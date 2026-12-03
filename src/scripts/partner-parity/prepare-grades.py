#!/usr/bin/env python3
"""Prepare canonical UB grades files for existing school runtimes; no live writes or SQL."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import sys
from package import prepend_bootstrap

SOURCE = Path(__file__).resolve().parents[3]
SCHOOLS = ('buffalo-state', 'stony-brook', 'binghamton')
FILES = (
    'controllers/advisor-grades/grades.php',
    'features/advisor-grades/advisor_grades.php',
    'features/degree-plan/degree_plan.php',
    'features/courses/student_catalog.php',
    'features/courses/course_catalog.php',
    'features/validation/policy.php',
    'config/academic-calendar.json',
)

def prepare(output):
    if output.exists():
        raise ValueError('Choose a new output folder; existing files are preserved.')
    manifest = {'schools': {}, 'databaseChanges': False, 'ubChanges': False,
                'requiresExistingRuntime': ['config/school_runtime.php',
                    'config/database_information.php', 'features/school-runtime/bootstrap.php',
                    'features/school-runtime/database.php', 'features/school-runtime/scope.php',
                    'features/notifications/events.php', 'features/notifications/notifications.php']}
    for school in SCHOOLS:
        hashes = {}
        for relative in FILES:
            text = (SOURCE / 'src/backend' / relative).read_text()
            if relative.startswith('controllers/'):
                text = prepend_bootstrap(text, '../../features/school-runtime/bootstrap.php')
            if relative.endswith('.php'):
                text = re.sub(r'\bnew\s+\\?PDO\s*\(', 'new SchoolScopedPDO(', text)
            target = output / 'schools' / school / 'backend' / relative
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_text(text)
            hashes[relative] = hashlib.sha256(text.encode()).hexdigest()
        manifest['schools'][school] = hashes
    (output / 'manifest.json').write_text(json.dumps(manifest, indent=2) + '\n')
    return manifest

if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    try:
        prepare(args.output.resolve())
    except ValueError as error:
        sys.exit(str(error))
    print('Prepared 7 files per school. No database, UB, or live files changed.')
