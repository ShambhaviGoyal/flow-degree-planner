<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['release:']);
try{
 $root=realpath($options['release']??'');
 if(!$root||str_starts_with($root,'/data/web/')||!is_dir($root.'/app')||!is_dir($root.'/backend'))throw new RuntimeException('Specify the extracted release in your home directory, not the live website.');
 $patch=json_decode(file_get_contents(__DIR__.'/update.json'),true,64,JSON_THROW_ON_ERROR);
 $manifestPath=$root.'/manifest.json';
 if(is_link($manifestPath))throw new RuntimeException('Linked manifest not supported.');
 $manifest=json_decode(file_get_contents($manifestPath),true,64,JSON_THROW_ON_ERROR);
 if(($manifest['sourceRevision']??'')!==$patch['baseRevision']||empty($manifest['deploymentReady']))throw new RuntimeException('This update requires the existing verified 883080c release.');
 foreach($patch['reviewedPrevious']??[] as $path=>$sha){
  if(!in_array($path,['backend/controllers/partner-auth/login.php','backend/features/partner-auth/http.php'],true)||!preg_match('/\A[a-f0-9]{64}\z/D',$sha))throw new RuntimeException('Invalid reviewed backend fingerprint.');
 }
 foreach($manifest['files'] as $path=>$sha){
  if(str_contains($path,'..')||str_starts_with($path,'/')||!is_file($root.'/'.$path)||hash_file('sha256',$root.'/'.$path)!==$sha)throw new RuntimeException('The staged release changed; preserved: '.$path);
 }
 foreach($patch['files'] as $path=>$sha){
  if(!preg_match('~\A(?:app/|schools/(?:buffalo-state|stony-brook|binghamton)/app/|scripts/partner-parity/deploy\.php\z)~',$path)||str_contains($path,'..'))throw new RuntimeException('Invalid update path.');
  if(!is_file(__DIR__.'/payload/'.$path)||hash_file('sha256',__DIR__.'/payload/'.$path)!==$sha)throw new RuntimeException('Update checksum failed: '.$path);
  $part=$root;foreach(explode('/',$path) as $component){$part.='/'.$component;if(is_link($part))throw new RuntimeException('Linked update path not supported: '.$path);}
  if(is_file($root.'/'.$path)&&!isset($manifest['files'][$path]))throw new RuntimeException('Unrecognized staged file preserved: '.$path);
 }
 if(!is_file($manifestPath.'.before-reviewed-build-update'))copy($manifestPath,$manifestPath.'.before-reviewed-build-update');
 foreach($patch['files'] as $path=>$sha){
  $destination=$root.'/'.$path;
  if(isset($manifest['files'][$path]))$manifest['expectedPrevious'][$path]=array_values(array_unique(array_merge($manifest['expectedPrevious'][$path]??[],[$manifest['files'][$path]])));
  if(!is_dir(dirname($destination))&&!mkdir(dirname($destination),0775,true))throw new RuntimeException('Cannot prepare staged directory.');
  $temp=tempnam(dirname($destination),'.reviewed-update-');
  if(!$temp||!copy(__DIR__.'/payload/'.$path,$temp)||!chmod($temp,0664)||!rename($temp,$destination))throw new RuntimeException('Cannot save staged update: '.$path);
  $manifest['files'][$path]=$sha;
  if(preg_match('~\Aschools/([^/]+)/(app/.*)~',$path,$parts))$manifest['schools'][$parts[1]][$parts[2]]=$sha;
 }
 $manifest['preservedEntryAssets']['app/index.html']=$patch['previousEntryAssets'];
 foreach($patch['reviewedPrevious'] as $path=>$sha)$manifest['expectedPrevious'][$path]=array_values(array_unique(array_merge($manifest['expectedPrevious'][$path]??[],[$sha])));
 $manifest['reviewedEntryBuildFiles']=$patch['reviewedEntryBuildFiles'];
 $manifest['releaseUpdate']=$patch['evidence'];
 $temp=tempnam($root,'.manifest-update-');
 if(!$temp||file_put_contents($temp,json_encode($manifest,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n")===false||!chmod($temp,0664)||!rename($temp,$manifestPath))throw new RuntimeException('Cannot save staged manifest.');
 echo "Release updated. All four app builds include the reviewed live Contact/About changes. No live website files were changed. Run the deployment check next.\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
