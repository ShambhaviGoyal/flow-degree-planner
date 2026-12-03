import hashlib,json,os,subprocess,tempfile
from pathlib import Path
SOURCE=Path(__file__).resolve().parents[3]/'src/scripts/partner-parity/deploy.php'
PHP=os.environ.get('PHP_BINARY','php')
with tempfile.TemporaryDirectory(prefix='flow-index-deploy-') as tmp:
 root=Path(tmp);release=root/'release';target=root/'website';backup=root/'backup'
 (release/'scripts/partner-parity').mkdir(parents=True);(release/'scripts/partner-parity/deploy.php').write_bytes(SOURCE.read_bytes())
 (target/'backend/config').mkdir(parents=True);(target/'app').mkdir();(target/'scripts/partner-parity').mkdir(parents=True)
 (target/'scripts/partner-parity/install.php').write_text('<?php if(PHP_SAPI!=="cli")exit; echo "Test installer only\\n";')
 old='<!doctype html>\r\n<html><head><title>Keep teammate title</title><script src="custom.js"></script><script type="module" crossorigin src="./assets/index-old.js"></script><link rel="stylesheet" href="./assets/index-old.css"></head><body data-custom="preserve"><div id="root"></div></body></html>'
 built='<!doctype html><html><head><title>Generated title</title><script type="module" src="./assets/index-new.js"></script><link rel="stylesheet" href="./assets/index-new.css"></head><body><div id="root"></div></body></html>'
 (target/'app/index.html').write_bytes(old.encode())
 (release/'app/assets').mkdir(parents=True);(release/'app/index.html').write_text(built)
 (release/'app/assets/index-new.js').write_text('// disposable fixture');(release/'app/assets/index-new.css').write_text('/* fixture */')
 files={str(p.relative_to(release)):hashlib.sha256(p.read_bytes()).hexdigest() for p in release.rglob('*') if p.is_file()}
 manifest={'deploymentReady':True,'sourceRevision':'test-fixture','files':files,'centralChanges':{},'expectedPrevious':{},'preservedEntryAssets':{'app/index.html':[{'js':'./assets/index-old.js','css':'./assets/index-old.css'}]}}
 # A reviewed asset name alone must not allow a different bundle's contents.
 (target/'app/assets').mkdir()
 (target/'app/assets/index-old.js').write_text('// reviewed teammate bundle')
 reviewed=target/'app/assets/index-old.js'
 manifest['reviewedEntryBuildFiles']={'app/assets/index-old.js':hashlib.sha256(reviewed.read_bytes()).hexdigest()}
 (release/'manifest.json').write_text(json.dumps(manifest))
 cmd=[PHP,str(release/'scripts/partner-parity/deploy.php'),'--target='+str(target)]
 r=subprocess.run(cmd,capture_output=True,text=True);assert r.returncode==0,r.stderr
 assert (target/'app/index.html').read_bytes()==old.encode()
 reviewed.write_text('// unrecognized later teammate edit')
 r=subprocess.run(cmd,capture_output=True,text=True)
 assert r.returncode!=0 and 'reviewed live app asset changed' in r.stderr
 assert (target/'app/index.html').read_bytes()==old.encode()
 reviewed.write_text('// reviewed teammate bundle')
 r=subprocess.run(cmd+['--apply','--backup-dir='+str(backup)],capture_output=True,text=True);assert r.returncode==0,r.stderr
 expected=old.replace('index-old.js','index-new.js').replace('index-old.css','index-new.css').encode()
 assert (target/'app/index.html').read_bytes()==expected
 assert (backup/'files/app/index.html').read_bytes()==old.encode()
 r=subprocess.run(cmd+['--apply','--backup-dir='+str(root/'backup-2')],capture_output=True,text=True);assert r.returncode==0,r.stderr
 assert (target/'app/index.html').read_bytes()==expected
 print('8 HTML-only deployment, reviewed-asset and backup checks passed')
