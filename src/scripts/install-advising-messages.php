<?php
declare(strict_types=1);
// Release-local CLI installer. Unknown existing implementations are never overwritten.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['target:','apply']);
try{
 $target=realpath($options['target']??'');
 if(!$target||!is_dir($target.'/backend'))throw new RuntimeException('Provide --target with the existing team website folder.');
 $rows=json_decode(file_get_contents(__DIR__.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);$plans=[];
 foreach($rows as $row){
  $path=$row['path']??'';
  $allowed='#\A(?:(?:schools/(?:buffalo-state|stony-brook|binghamton)/)?backend/(?:controllers/advising-messages/(?:threads|messages)|features/advising-messages/(?:http|messages|schema))\.php|scripts/apply-advising-(?:messages|message-scope)\.php|database/migrations/057_advising_messages\.sql)\z#D';
  if(!is_string($path)||!preg_match($allowed,$path))throw new RuntimeException('Unexpected package path.');
  $source=__DIR__.'/payload/'.$path;$dest=$target.'/'.$path;
  if(!is_file($source)||hash_file('sha256',$source)!==($row['sha256']??''))throw new RuntimeException('Package contents do not match manifest: '.$path);
  if(is_link($dest)||(file_exists($dest)&&!is_file($dest)))throw new RuntimeException('Unsafe existing path: '.$path);
  if(is_file($dest)){
   if(hash_file('sha256',$dest)===$row['sha256'])continue;
   throw new RuntimeException('Existing implementation preserved; review before replacing: '.$path);
  }
  if(str_starts_with($path,'schools/')){
   $parts=explode('/',$path);$backend=$target.'/schools/'.$parts[1].'/backend';
   if(!is_dir($backend))continue; // Do not initialize a school as a side effect.
   foreach(['config/school_runtime.php','features/school-runtime/bootstrap.php','features/school-runtime/database.php'] as $required)if(!is_file($backend.'/'.$required))throw new RuntimeException('Existing school runtime incomplete: '.$parts[1]);
  }
  $parent=dirname($dest);while(!is_dir($parent))$parent=dirname($parent);
  if(!str_starts_with(realpath($parent).'/', $target.'/'))throw new RuntimeException('Destination outside website: '.$path);
  if(!is_writable($parent))throw new RuntimeException('Directory is not writable: '.$path);
  $plans[]=$row;
 }
 if(isset($options['apply']))foreach($plans as $row){
  $path=$row['path'];$dest=$target.'/'.$path;
  if(file_exists($dest))throw new RuntimeException('Newer server file preserved: '.$path);
  if(!is_dir(dirname($dest))&&!mkdir(dirname($dest),02775,true))throw new RuntimeException('Cannot create folder: '.$path);
  $temp=tempnam(dirname($dest),'.flow-msg-');
  try{
   if(!$temp||!copy(__DIR__.'/payload/'.$path,$temp)||!chmod($temp,0664))throw new RuntimeException('Cannot stage: '.$path);
   // Atomic no-clobber link, unlike rename, cannot replace a teammate's simultaneous upload.
   if(!link($temp,$dest))throw new RuntimeException('Cannot install without overwriting: '.$path);
  }finally{if($temp&&is_file($temp))unlink($temp);}
 }
 echo json_encode(['success'=>true,'applied'=>isset($options['apply']),'files'=>array_column($plans,'path'),'note'=>'No existing file was replaced. Next run the scope check and database migration from the team folder.'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'Messaging installation stopped: '.$e->getMessage().PHP_EOL);exit(1);}
