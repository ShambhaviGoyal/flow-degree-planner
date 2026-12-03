<?php
// CLI only. Validate every destination before writing; never delete assets.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$o=getopt('',['target:','backup-dir:','apply','backend','frontend']);
$target=realpath($o['target']??'');
if(!$target||!is_dir($target.'/backend')||!is_dir($target.'/app')){fwrite(STDERR,"Use --target with the existing team directory.\n");exit(1);}
foreach(['buffalo-state','stony-brook','binghamton'] as $school){
 foreach(['config/school_runtime.php','features/school-runtime/bootstrap.php','features/student-profile/profile.php','features/student-profile/http.php','features/courses/course_catalog.php'] as $needed){
  if(!is_file($target.'/schools/'.$school.'/backend/'.$needed)){fwrite(STDERR,"Existing school runtime is missing: $school/$needed\n");exit(1);}
 }
}
$apply=isset($o['apply']);$stage=isset($o['backend'])?'backend':(isset($o['frontend'])?'frontend':'all');
if($apply&&$stage==='all'){fwrite(STDERR,"Apply --backend first, run the migrations, then apply --frontend.\n");exit(1);}
$rows=json_decode(file_get_contents(__DIR__.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);$pending=[];
foreach($rows as $r){
 $p=$r['path'];
 $allowed='#\A(?:schools/(?:buffalo-state|stony-brook|binghamton)/(?:app/(?:index\.html|assets/[A-Za-z0-9_-][A-Za-z0-9_.-]*)|backend/(?:controllers/(?:student-profile/(?:experience|resume)|advisor-profile/profile)|features/(?:student-profile/experience|advisor-profile/profile))\.php)|scripts/(?:apply-(?:student-profile-experience|advisor-profile-extensions)\.php|profile-release/verify-school-profile-storage\.php))\z#D';
 if(!is_string($p)||!preg_match($allowed,$p)){fwrite(STDERR,"Unexpected release path.\n");exit(1);}
 $frontend=(bool)preg_match('#^(?:schools/(?:buffalo-state|stony-brook|binghamton)/)?app/#',$p);if(($stage==='backend'&&$frontend)||($stage==='frontend'&&!$frontend))continue;
 $source=__DIR__.'/payload/'.$p;$dest=$target.'/'.$p;
 if(is_link($dest)||!is_file($source)||hash_file('sha256',$source)!==$r['sha256']){fwrite(STDERR,"Unsafe or corrupted file: $p\n");exit(1);}
 if(is_file($dest)){$hash=hash_file('sha256',$dest);if($hash===$r['sha256'])continue;if($r['before']===null||$hash!==$r['before']){fwrite(STDERR,"Live changes preserved; review before deployment: $p\n");exit(1);}}
 $parent=dirname($dest);while(!is_dir($parent))$parent=dirname($parent);
 if(!str_starts_with(realpath($parent).'/', $target.'/')){fwrite(STDERR,"Destination escapes the team directory: $p\n");exit(1);}
 if(!is_writable($parent)){fwrite(STDERR,"Directory is not writable: $p\n");exit(1);}
 $pending[]=$r;
}
if(!$apply){echo count($pending)." files ready. No files changed.\n";exit;}
$backup=$o['backup-dir']??'';
if($backup===''||(!is_dir($backup)&&!mkdir($backup,0770,true))){fwrite(STDERR,"Provide a writable --backup-dir outside the web directory.\n");exit(1);}
$backup=realpath($backup);if(str_starts_with($backup.'/', $target.'/')){fwrite(STDERR,"Backup must be outside the web directory.\n");exit(1);}
usort($pending,fn($a,$b)=>(int)str_ends_with($a['path'],'/app/index.html')<=>(int)str_ends_with($b['path'],'/app/index.html'));
foreach($pending as $r){$p=$r['path'];$dest=$target.'/'.$p;$source=__DIR__.'/payload/'.$p;
 // Recheck immediately before each write in case another upload happened.
 if(is_file($dest)&&hash_file('sha256',$dest)!==$r['before']){fwrite(STDERR,"File changed during deployment; preserved: $p\n");exit(1);}
 if(is_file($dest)){$b=$backup.'/'.$p;if(!is_dir(dirname($b)))mkdir(dirname($b),0770,true);if(file_exists($b)||!copy($dest,$b)){fwrite(STDERR,"Cannot safely back up: $p (use a new backup directory)\n");exit(1);}}
 if(!is_dir(dirname($dest))&&!mkdir(dirname($dest),02775,true)){fwrite(STDERR,"Cannot create directory: $p\n");exit(1);}
 $temp=tempnam(dirname($dest),'.flow-profile-');$mode=is_file($dest)?(fileperms($dest)&0777):0664;
 if(!$temp||!copy($source,$temp)||!chmod($temp,$mode)||!rename($temp,$dest)){if($temp&&is_file($temp))unlink($temp);fwrite(STDERR,"Cannot install: $p; backups preserved.\n");exit(1);}
 echo "Installed $p\n";
}
echo "Stage complete. Existing unrelated files and assets preserved.\n";
