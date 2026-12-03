<?php
$root=realpath(getenv('FLOW_PARTNER_HTTP_ROOT')?:'');
if(!$root||!is_dir($root.'/schools'))throw new RuntimeException('Specify the disposable packaged test root.');
$c=require $root.'/backend/config/database_information.php';
if(!preg_match('/\Aflow_partner_validation(?:_[a-z0-9]+)?\z/D',$c['database']??''))throw new RuntimeException('Use a disposable test database.');
$p=new PDO("mysql:host={$c['host']};dbname={$c['database']};charset=utf8mb4",$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
foreach(glob($root.'/database/partner-parity/legacy-*.sql') as $file)$p->exec(file_get_contents($file));
$p->exec(file_get_contents($root.'/database/partner-parity/central-recovery.sql'));
foreach(['buffalo-state'=>'buffalostate.edu','stony-brook'=>'stonybrook.edu','binghamton'=>'binghamton.edu'] as $school=>$domain)foreach(['advisor','student'] as $role){
 $p->prepare('INSERT IGNORE INTO partner_accounts(registration_id,school_key,role,school_email,backup_email,password_hash,profile_json,code_expires_at,backup_verified_at,affiliation_approved_at) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([substr(hash('sha256',$school.$role),0,48),$school,$role,'release-'.$role.'@'.$domain,'fixture@example.com',password_hash('LocalTestOnly123!',PASSWORD_DEFAULT),'{"firstName":"Release","lastName":"Fixture"}',0,1,1]);
}
echo "Disposable central identities prepared\n";
