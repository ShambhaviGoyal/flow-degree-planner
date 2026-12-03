"""Generate disposable UB/school backends for the actual HTTP integration suite.

Run advising_messages_mysql_test.php first on a NEW local database. Credentials come
only from explicit FLOW_MESSAGING_TEST_* test variables, never private app config.
"""
import argparse
import base64
import json
import os
from pathlib import Path
import re
import shutil
import sys

ROOT=Path(__file__).resolve().parents[3]
sys.path.insert(0,str(ROOT/'src/scripts/partner-parity'))
from package import prepend_bootstrap

def prepare(output):
    dsn=os.environ.get('FLOW_MESSAGING_TEST_DSN','')
    if not re.fullmatch(r'mysql:host=(?:127\.0\.0\.1|localhost);port=[0-9]+;dbname=flow_messaging_test_[a-f0-9]{8};charset=utf8mb4',dsn):
        raise ValueError('Provide an explicit local disposable FLOW_MESSAGING_TEST_DSN with host, port, dbname and charset.')
    if output.exists():raise ValueError('Choose a new output folder; existing files are preserved.')
    parts=dict(piece.split('=',1) for piece in dsn.removeprefix('mysql:').split(';'))
    config={'host':parts['host']+';port='+parts['port'],'database':parts['dbname'],'username':os.environ.get('FLOW_MESSAGING_TEST_USER','root'),'password':os.environ.get('FLOW_MESSAGING_TEST_PASSWORD','')}
    backend=output/'backend'
    shutil.copytree(ROOT/'src/backend',backend,ignore=shutil.ignore_patterns('database_information.php','school_runtime.php','school_databases.php','flow_ai_config.php','partner_schools.php','*.log'))
    private=backend/'config/database_information.php'
    encoded=base64.b64encode(json.dumps(config).encode()).decode()
    private.write_text("<?php return json_decode(base64_decode('"+encoded+"'),true,512,JSON_THROW_ON_ERROR);\n");private.chmod(0o600)
    for school in ('buffalo-state','stony-brook','binghamton'):
        dest=output/'schools'/school/'backend';shutil.copytree(backend,dest)
        for f in dest.rglob('*.php'):
            rel=f.relative_to(dest).as_posix();text=f.read_text()
            if rel.startswith('controllers/') and rel!='controllers/school-runtime/entry.php':
                text=text.replace('session_start();','if (session_status() !== PHP_SESSION_ACTIVE) session_start();')
                text=prepend_bootstrap(text,'../'*len(f.parent.relative_to(dest).parts)+'features/school-runtime/bootstrap.php')
            if rel!='features/school-runtime/database.php':text=re.sub(r'\bnew\s+\\?PDO\s*\(','new SchoolScopedPDO(',text)
            f.write_text(text)
        (dest/'config/school_runtime.php').write_text("<?php return ['school'=>'"+school+"','cookie_path'=>'/schools/"+school+"/','app_path'=>'/schools/"+school+"/app/'];")
    print('Disposable messaging fixture generated. Never upload it to a live site.')

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--output',type=Path,required=True);prepare(p.parse_args().output)
