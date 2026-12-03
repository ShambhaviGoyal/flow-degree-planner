#!/usr/bin/env python3
"""Package card 288 backend files only; preserve live frontend and unrelated helpers."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import sys
import zipfile

ROOT=Path(__file__).resolve().parents[2]
sys.path.insert(0,str(ROOT/'src/scripts/partner-parity'))
from package import prepend_bootstrap

def package(output):
    if output.exists():raise ValueError('Choose a new output directory; existing releases are preserved.')
    output.mkdir(parents=True);manifest=[]
    def add(path,data):
        f=output/'payload'/path;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(data)
        manifest.append({'path':path,'sha256':hashlib.sha256(data).hexdigest()})
    names=['controllers/advising-messages/threads.php','controllers/advising-messages/messages.php','features/advising-messages/http.php','features/advising-messages/messages.php']
    for root in ['backend',*[f'schools/{s}/backend' for s in ('buffalo-state','stony-brook','binghamton')]]:
        for name in names:
            text=(ROOT/'src/backend'/name).read_text()
            if root!='backend' and name.startswith('controllers/'):
                text=prepend_bootstrap(text,'../../features/school-runtime/bootstrap.php')
            add(root+'/'+name,text.encode())
    for name in ['backend/features/advising-messages/schema.php','scripts/apply-advising-messages.php','scripts/apply-advising-message-scope.php','database/migrations/057_advising_messages.sql']:
        add(name,(ROOT/'src'/name).read_bytes())
    (output/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
    shutil.copyfile(ROOT/'src/scripts/install-advising-messages.php',output/'install.php')
    shutil.copyfile(ROOT/'src/docs/advising-messages-backend-288.md',output/'README.md')
    with zipfile.ZipFile(str(output)+'.zip','w',zipfile.ZIP_DEFLATED) as z:
        for f in sorted(output.rglob('*')):
            if f.is_file():z.write(f,Path(output.name)/f.relative_to(output))
    print(f'{len(manifest)} backend files packaged. No app/index.html, assets, secrets, users or test routers included.')
    return manifest

if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__);parser.add_argument('--output',type=Path,required=True);package(parser.parse_args().output)
