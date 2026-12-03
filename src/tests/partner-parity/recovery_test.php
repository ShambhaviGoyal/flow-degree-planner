<?php
declare(strict_types=1);
require_once __DIR__.'/../../backend/features/partner-auth/recovery.php';
$p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$p->exec('CREATE TABLE partner_accounts(registration_id TEXT PRIMARY KEY,school_key TEXT,school_email TEXT,backup_email TEXT,password_hash TEXT,backup_verified_at INT,affiliation_approved_at INT);
 CREATE TABLE partner_password_recovery(recovery_id TEXT PRIMARY KEY,registration_id TEXT,code_hash TEXT,expires_at INT,attempts INT,used_at INT);');
$id=str_repeat('a',48);$p->prepare('INSERT INTO partner_accounts VALUES(?,?,?,?,?,?,?)')->execute([$id,'buffalo-state','s@buffalostate.edu','backup@example.com',password_hash('OldPassword123!',PASSWORD_DEFAULT),1,1]);
$n=0;function ok(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
$code='';$to='';$send=function($email,$value)use(&$code,&$to){$code=$value;$to=$email;return true;};
$r=startPartnerRecovery($p,'buffalo-state','s@buffalostate.edu',$send,1000);
ok($to==='backup@example.com','Code sent only to verified backup inbox');
ok($p->query('SELECT code_hash FROM partner_password_recovery')->fetchColumn()!==$code,'Code is hashed');
ok(!finishPartnerRecovery($p,$r,$code==='000000'?'111111':'000000','NewPassword123!',1001),'Wrong code rejected');
ok(finishPartnerRecovery($p,$r,$code,'NewPassword123!',1002),'Correct code resets password');
ok(!finishPartnerRecovery($p,$r,$code,'AnotherPassword123!',1003),'Code replay rejected');
ok(password_verify('NewPassword123!',$p->query('SELECT password_hash FROM partner_accounts')->fetchColumn()),'New password stored as verifiable hash');
$r=startPartnerRecovery($p,'buffalo-state','s@buffalostate.edu',$send,2000);
ok(!finishPartnerRecovery($p,$r,$code,'NewPassword123!',2601),'Expired code rejected');
$r=startPartnerRecovery($p,'buffalo-state','s@buffalostate.edu',$send,3000);
$wrong=$code==='000000'?'111111':'000000';for($i=0;$i<5;$i++)finishPartnerRecovery($p,$r,$wrong,'NewPassword123!',3001);
ok(!finishPartnerRecovery($p,$r,$code,'NewPassword123!',3002),'Attempt exhaustion rejected');
$sent=false;$unknown=startPartnerRecovery($p,'buffalo-state','nobody@buffalostate.edu',function()use(&$sent){$sent=true;return true;},4000);
ok(strlen($unknown)===48&&!$sent,'Unknown account returns same opaque ID without mail');
echo "$n recovery checks passed\n";
