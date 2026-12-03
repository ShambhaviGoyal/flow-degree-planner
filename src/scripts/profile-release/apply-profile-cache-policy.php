<?php
declare(strict_types=1);
// CLI-only deployment adjustment. Existing builds, application code and DBs stay untouched.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
const PROFILE_CACHE_BEGIN='# BEGIN FLOW PROFILE ENTRY CACHE';
const PROFILE_CACHE_END='# END FLOW PROFILE ENTRY CACHE';
function profileCacheBlock(): string {
 return PROFILE_CACHE_BEGIN."\n<IfModule mod_headers.c>\n  <FilesMatch \"^index\\.html$\">\n    Header onsuccess unset Cache-Control\n    Header always set Cache-Control \"no-cache, max-age=0, must-revalidate\"\n  </FilesMatch>\n</IfModule>\n".PROFILE_CACHE_END."\n";
}
function profileCacheContents(string $existing): string {
 $begins=substr_count($existing,PROFILE_CACHE_BEGIN);$ends=substr_count($existing,PROFILE_CACHE_END);
 if($begins===0&&$ends===0)return $existing.($existing!==''&&!str_ends_with($existing,"\n")?"\n":"").profileCacheBlock();
 if($begins!==1||$ends!==1)throw new RuntimeException('Ambiguous existing Flow cache block; preserved for review.');
 $start=strpos($existing,PROFILE_CACHE_BEGIN);$finish=strpos($existing,PROFILE_CACHE_END);
 if($finish<$start)throw new RuntimeException('Invalid existing Flow cache block; preserved for review.');
 $finish+=strlen(PROFILE_CACHE_END);if(substr($existing,$finish,2)==="\r\n")$finish+=2;elseif(substr($existing,$finish,1)==="\n")$finish++;
 return substr($existing,0,$start).profileCacheBlock().substr($existing,$finish);
}
function profileCacheWrite(string $path,string $bytes,int $mode): void {
 $temp=tempnam(dirname($path),'.flow-entry-cache-');
 if($temp===false)throw new RuntimeException('Cannot stage '.basename($path));
 try{if(file_put_contents($temp,$bytes)!==strlen($bytes)||!chmod($temp,$mode)||!rename($temp,$path))throw new RuntimeException('Cannot safely replace '.$path);}
 finally{if(is_file($temp))unlink($temp);}
}
function profileCacheVerify(string $base,array $apps): array {
 $url=parse_url($base);$local=in_array($url['host']??'', ['127.0.0.1','localhost'],true);
 if((($url['scheme']??'')!=='https'&&!$local)||isset($url['query'])||isset($url['fragment'])||isset($url['user'])||isset($url['pass']))throw new RuntimeException('Use the public HTTPS team URL without a query, fragment or credentials.');
 $result=[];
 foreach($apps as $app){
  $headers=[];$context=stream_context_create(['http'=>['timeout'=>10,'follow_location'=>0,'ignore_errors'=>true,'header'=>"Cache-Control: no-cache\r\n"]]);
  $bytes=@file_get_contents(rtrim($base,'/').'/'.$app.'/',false,$context);$headers=$http_response_header??[];
  $ok=$bytes!==false&&preg_match('#HTTP/\S+ 200\b#',$headers[0]??'');$cache='';
  foreach($headers as $line)if(stripos($line,'Cache-Control:')===0)$cache.=' '.substr($line,14);
  if(!$ok||!str_contains(strtolower($cache),'no-cache')||!str_contains(strtolower($cache),'must-revalidate'))throw new RuntimeException('Normal URL did not return the required HTML cache policy: '.$app.' (check Apache mod_headers and AllowOverride FileInfo).');
  $result[]=$app;
 }
 return $result;
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
$options=getopt('',['target:','backup-dir:','base-url:','apply']);$changes=[];$written=[];
try{
 $target=realpath($options['target']??'');if(!$target)throw new RuntimeException('Provide --target with the existing team folder.');
 $apps=['app','schools/buffalo-state/app','schools/stony-brook/app','schools/binghamton/app'];
 foreach($apps as $app){
  $folder=$target.'/'.$app;$real=realpath($folder);
  if(!$real||!str_starts_with($real.'/', $target.'/')||!is_file($folder.'/index.html'))throw new RuntimeException('Existing app missing or outside target: '.$app);
  $path=$folder.'/.htaccess';if(is_link($path)||(!is_file($path)&&file_exists($path)))throw new RuntimeException('Unsafe configuration path: '.$app);
  $old=is_file($path)?file_get_contents($path):null;if($old===false)throw new RuntimeException('Cannot read existing rules: '.$app);
  $new=profileCacheContents($old??'');if($new===($old??''))continue;
  if(!is_writable($folder))throw new RuntimeException('Directory is not writable: '.$app);
  $changes[]=['path'=>$path,'relative'=>$app.'/.htaccess','old'=>$old,'new'=>$new,'mode'=>is_file($path)?(fileperms($path)&0777):0664];
 }
 if(!isset($options['apply'])){echo json_encode(['success'=>true,'checkOnly'=>true,'changes'=>array_column($changes,'relative'),'note'=>'Only a managed index.html cache block will be added. Existing rules and all app files are preserved.'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;exit;}
 $base=$options['base-url']??'';if($base==='')throw new RuntimeException('Provide --base-url so normal URLs are verified before completion.');
 $backup=$options['backup-dir']??'';if($backup==='')throw new RuntimeException('Provide a new --backup-dir outside the website.');
 if(!is_dir($backup)&&!mkdir($backup,0770,true))throw new RuntimeException('Cannot create backup folder.');
 $backup=realpath($backup);if(!$backup||str_starts_with($backup.'/', $target.'/'))throw new RuntimeException('Backup must be outside the website.');
 foreach($changes as $change){
  $path=$change['path'];$now=is_file($path)?file_get_contents($path):null;if($now!==$change['old'])throw new RuntimeException('Rules changed during deployment; stopped: '.$change['relative']);
  $save=$backup.'/'.$change['relative'];if(file_exists($save)||file_exists($save.'.absent'))throw new RuntimeException('Backup already exists; use a new backup directory.');
  if(!is_dir(dirname($save))&&!mkdir(dirname($save),0770,true))throw new RuntimeException('Cannot create backup directory.');
  if(file_put_contents($change['old']===null?$save.'.absent':$save,$change['old']??'No previous file')===false)throw new RuntimeException('Cannot back up rules.');
  profileCacheWrite($path,$change['new'],$change['mode']);$written[]=$change;
 }
 $verified=profileCacheVerify($base,$apps);
 echo json_encode(['success'=>true,'changed'=>array_column($changes,'relative'),'verifiedNormalUrls'=>$verified,'note'=>'Builds, databases, routes, and all rules outside the managed block were preserved. Reload the normal page once using the browser reload button.'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $error){
 $rollback=[];
 foreach(array_reverse($written) as $change){
  try{
   if(file_get_contents($change['path'])!==$change['new']){$rollback[]='Newer edits preserved: '.$change['relative'];continue;}
   if($change['old']===null){if(!unlink($change['path']))throw new RuntimeException('Cannot remove newly added policy');}
   else profileCacheWrite($change['path'],$change['old'],$change['mode']);
  }catch(Throwable $restore){$rollback[]=$restore->getMessage();}
 }
 fwrite(STDERR,'Cache policy was not completed: '.$error->getMessage().PHP_EOL);
 if($written)fwrite(STDERR,'Attempted restoration of this run’s changes. Backups retained.'.PHP_EOL);
 foreach($rollback as $message)fwrite(STDERR,$message.PHP_EOL);exit(1);
}
