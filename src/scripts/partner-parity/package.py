#!/usr/bin/env python3
"""Package current canonical app/backend into school-scoped runtimes using the existing database.

Does not connect to a database, read private config, or write into the source tree.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
from schema import school_schema

SCHOOLS = ('buffalo-state', 'stony-brook', 'binghamton')
SOURCE = Path(__file__).resolve().parents[3]


def prepend_bootstrap(text, relative):
    if not text.startswith('<?php'):
        raise ValueError('Controller must start with PHP')
    declaration = re.match(r'<\?php(?:(?:\s+)|(?://[^\n]*(?:\n|$))|(?:\#[^\n]*(?:\n|$))|(?:/\*.*?\*/))*(?:declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;)?', text, re.S)
    pos = declaration.end()
    return text[:pos] + f"\nrequire_once __DIR__ . '/{relative}';\n" + text[pos:]


def source_fingerprint():
    digest=hashlib.sha256()
    roots=['src/backend','src/frontend','src/database','src/scripts','src/tests']
    files=[p for root in roots for p in (SOURCE/root).rglob('*') if p.is_file() and '__pycache__' not in p.parts and p.suffix!='.pyc']
    files += [SOURCE/name for name in ['package.json','package-lock.json','vite.config.js']]
    for file in sorted(files):
        digest.update(str(file.relative_to(SOURCE)).encode()+b'\0'+file.read_bytes()+b'\0')
    return digest.hexdigest()


def package(output, base_path, build=True, node='node', validation=None, live_index_hash=None, base_revision='origin/dev'):
    if output.exists():
        raise ValueError('Output directory already exists; choose a new directory')
    if not re.fullmatch(r'/(?:[A-Za-z0-9_-]+/)*', base_path):
        raise ValueError('Base path must be an absolute directory URL ending in /')
    output.mkdir(parents=True)
    baseline = subprocess.check_output(['git','rev-parse','--verify','--end-of-options',base_revision+'^{commit}'],cwd=SOURCE,text=True).strip()
    revision = subprocess.check_output(['git','rev-parse','HEAD'],cwd=SOURCE,text=True).strip()
    (output/'school-schema.sql').write_text(school_schema(SOURCE))
    dirty=bool(subprocess.check_output(['git','status','--porcelain'],cwd=SOURCE,text=True).strip())
    manifest = {'reviewOnly':dirty,'sourceRevision':revision,'baseRevision':baseline,'schools':{},'note':'Generated from canonical source. Database credentials are excluded.'}
    for key in SCHOOLS:
        root=output/'schools'/key
        backend=root/'backend'
        shutil.copytree(SOURCE/'src/backend',backend,ignore=shutil.ignore_patterns('database_information.php','school_databases.php','flow_ai_config.php','school_runtime.php','partner_schools.php','*.log'))
        # Partner registration remains at the central backend; no duplicate identity store.
        shutil.rmtree(backend/'controllers/partner-auth')
        shutil.rmtree(backend/'controllers/partner-curriculum')
        for file in (backend/'controllers').rglob('*.php'):
            if file.parts[-2:] == ('school-runtime','entry.php'):
                continue
            relative = '../' * (len(file.parent.relative_to(backend).parts)) + 'features/school-runtime/bootstrap.php'
            text=file.read_text().replace('session_start();', 'if (session_status() !== PHP_SESSION_ACTIVE) session_start();')
            file.write_text(prepend_bootstrap(text,relative))
        runtime = f'''<?php
return [
 'school'=>{php_string(key)},
 'cookie_path'=>{php_string(base_path+'schools/'+key+'/')},
 'app_path'=>{php_string(base_path+'schools/'+key+'/app/')},
 'central_backend'=>dirname(__DIR__,4).'/backend',
];
'''
        (backend/'config/school_runtime.php').write_text(runtime)
        (backend/'config/database_information.php').write_text("<?php\n$runtime=require __DIR__.'/school_runtime.php';\nreturn require $runtime['central_backend'].'/config/database_information.php';\n")
        # Scope canonical SQL within the existing database. The source UB files stay unchanged.
        for file in backend.rglob('*.php'):
            if file.relative_to(backend).as_posix()=='features/school-runtime/database.php':
                continue
            text=file.read_text()
            text=re.sub(r'\bnew\s+\\?PDO\s*\(', 'new SchoolScopedPDO(', text)
            file.write_text(text)
        # Same provider, but school-local courses/profile context. No credentials in output.
        (backend/'config/flow_ai_config.php').write_text("<?php\n$runtime=require __DIR__.'/school_runtime.php';\nreturn require $runtime['central_backend'].'/config/flow_ai_config.php';\n")
        # Configure the cookie helper for this school rather than canonical root '/'.
        cookie=backend/'features/auth/session_cookie.php'
        text=cookie.read_text().replace("'path' => '/',", "'path' => (require __DIR__.'/../../config/school_runtime.php')['cookie_path'],")
        cookie.write_text(text)
        if build:
            import os
            env=os.environ.copy();env.update(VITE_PARTNER_SCHOOLS='1',VITE_SCHOOL_KEY=key)
            subprocess.run([node,str(SOURCE/'node_modules/vite/bin/vite.js'),'build','--outDir',str(root/'app')],cwd=SOURCE,env=env,check=True)
        files={str(p.relative_to(root)):hashlib.sha256(p.read_bytes()).hexdigest() for p in root.rglob('*') if p.is_file()}
        manifest['schools'][key]=files
    # Central tools load canonical course/program helpers transitively. Include
    # their complete current source, while preserving every server-owned secret.
    shutil.copytree(SOURCE/'src/backend',output/'backend',ignore=shutil.ignore_patterns(
        'database_information.php','flow_ai_config.php','partner_schools.php',
        'school_runtime.php','school_databases.php','*.log'))
    shutil.copytree(SOURCE/'src/scripts/partner-parity',output/'scripts/partner-parity',ignore=shutil.ignore_patterns('__pycache__','*.pyc'))
    shutil.copytree(SOURCE/'src/database/partner-parity',output/'database/partner-parity')
    for name in ['036_create_partner_accounts.sql','037_create_partner_curriculum.sql','038_create_partner_curriculum_review.sql','039_create_partner_advising.sql','040_create_partner_audit_progress.sql','041_partner_course_planning.sql']:
        source=SOURCE/'src/database/migrations'/name
        if not source.is_file():
            source=next((SOURCE/'src/database/migrations').glob(name[:3]+'*.sql'))
        shutil.copy2(source,output/'database/partner-parity'/('legacy-'+name[:3]+'.sql'))
    migration = Path('database/migrations/050_advisor_final_grades.sql')
    (output/migration).parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(SOURCE/'src'/migration, output/migration)
    shutil.copy2(SOURCE/'src/scripts/approve-partner-account.php',output/'scripts/approve-partner-account.php')
    manifest['curriculumBundles']={}
    for key in SCHOOLS:
        source=SOURCE/'src/database/seed/partner-schools'/(key+'-2026.json')
        if not source.is_file():
            if build:raise ValueError('Missing production curriculum bundle for '+key)
            continue
        destination=output/'database/seed/partner-schools'/source.name
        destination.parent.mkdir(parents=True,exist_ok=True)
        shutil.copy2(source,destination)
        data=json.loads(source.read_text())
        manifest['curriculumBundles'][key]={'courses':len(data['courses']),'unresolved':len(data.get('unresolvedCourses',[]))}
    if build:
        import os
        env=os.environ.copy();env.update(VITE_PARTNER_SCHOOLS='1',VITE_SCHOOL_KEY='')
        subprocess.run([node,str(SOURCE/'node_modules/vite/bin/vite.js'),'build','--outDir',str(output/'app')],cwd=SOURCE,env=env,check=True)
    manifest['sourceFingerprint']=source_fingerprint()
    manifest['deploymentReady']=False
    manifest['outstanding']=['Release validation report required']
    manifest['centralChanges']={}
    manifest['expectedPrevious']={}
    # Known Git versions may be updated. Unknown live edits are never overwritten.
    for file in (output/'backend').rglob('*'):
        if not file.is_file():continue
        path=file.relative_to(output).as_posix();source='src/'+path
        base=subprocess.run(['git','show',baseline+':'+source],cwd=SOURCE,capture_output=True)
        if base.returncode or base.stdout!=file.read_bytes():manifest['centralChanges'][path]=True
        if base.returncode==0:manifest['expectedPrevious'][path]=[hashlib.sha256(base.stdout).hexdigest()]
    reviewed_path=SOURCE/'src/scripts/partner-parity/installer-patch.json'
    if reviewed_path.is_file():
        reviewed=json.loads(reviewed_path.read_text())
        manifest['preservedEntryAssets']={'app/index.html':reviewed.get('previousEntryAssets',[])}
        for path,sha in reviewed.get('reviewedPrevious',{}).items():
            if path not in ('backend/controllers/partner-auth/login.php','backend/features/partner-auth/http.php') or not re.fullmatch('[a-f0-9]{64}',sha):raise ValueError('Invalid reviewed server fingerprint')
            manifest['expectedPrevious'].setdefault(path,[]).append(sha)
    if live_index_hash:
        if not re.fullmatch('[a-f0-9]{64}',live_index_hash):raise ValueError('Supply a SHA256 live index fingerprint')
        manifest['expectedPrevious']['app/index.html']=[live_index_hash]
    if validation:
        report=json.loads(Path(validation).read_text())
        required=['unit','mysql','http','responsive','builds','installer','lint']
        if not build or dirty or report.get('sourceFingerprint')!=manifest['sourceFingerprint'] or not all(report.get('checks',{}).get(k) is True for k in required):
            raise ValueError('Release validation is missing, stale, failed, or source is dirty')
        if not live_index_hash:raise ValueError('A release requires the reviewed live index fingerprint')
        manifest['deploymentReady']=True
        manifest['outstanding']=[]
        manifest['validation']=report
    shutil.copy2(SOURCE/'src/database/partner-parity/schools.sql',output/'schools-registry.sql')
    shutil.copy2(SOURCE/'src/docs/partner-parity/deployment.md',output/'DEPLOYMENT.md')
    manifest['files']={str(p.relative_to(output)):hashlib.sha256(p.read_bytes()).hexdigest() for p in output.rglob('*') if p.is_file()}
    (output/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
    return manifest


def php_string(value):
    return "'"+value.replace('\\','\\\\').replace("'","\\'")+"'"


if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--output',type=Path,required=True)
    p.add_argument('--base-path',default='/CSE442/2026-Fall/cse-442d/')
    p.add_argument('--node',default='node')
    p.add_argument('--backend-only',action='store_true')
    p.add_argument('--validation',type=Path)
    p.add_argument('--live-index-sha256')
    p.add_argument('--base-revision',default='origin/dev')
    a=p.parse_args()
    try:
        package(a.output.resolve(),a.base_path,not a.backend_only,a.node,a.validation,a.live_index_sha256,a.base_revision)
    except (ValueError,subprocess.CalledProcessError) as e:
        p.exit(1,str(e)+'\n')
