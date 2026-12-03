<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['release:']);
try{
    $root=realpath($options['release']??'');
    if(!$root||str_starts_with($root,'/data/web/')||!is_dir($root.'/app')||!is_dir($root.'/backend'))throw new RuntimeException('Specify the extracted release in your home directory, not the live website.');
    $patch=json_decode(file_get_contents(__DIR__.'/installer-patch.json'),true,32,JSON_THROW_ON_ERROR);
    $manifestPath=$root.'/manifest.json';$scriptPath=$root.'/scripts/partner-parity/deploy.php';
    if(is_link($manifestPath)||is_link($scriptPath))throw new RuntimeException('Linked package files are not supported.');
    $manifest=json_decode(file_get_contents($manifestPath),true,64,JSON_THROW_ON_ERROR);
    if(($manifest['sourceRevision']??'')!==$patch['baseRevision']||empty($manifest['deploymentReady']))throw new RuntimeException('This update is for release 883080c only.');
    $new=file_get_contents(__DIR__.'/deploy.php');
    if(hash('sha256',$new)!==$patch['newSha256'])throw new RuntimeException('The update checksum did not match.');
    $current=hash_file('sha256',$scriptPath);
    if(!in_array($current,[$patch['oldSha256'],$patch['newSha256']],true)||($manifest['files']['scripts/partner-parity/deploy.php']??'')!==$current)throw new RuntimeException('The staged installer was modified; its contents were preserved.');
    if($current===$patch['oldSha256']){
        if(!is_file($scriptPath.'.before-html-preservation'))copy($scriptPath,$scriptPath.'.before-html-preservation');
        if(!is_file($manifestPath.'.before-html-preservation'))copy($manifestPath,$manifestPath.'.before-html-preservation');
    }
    $manifest['files']['scripts/partner-parity/deploy.php']=$patch['newSha256'];
    $manifest['preservedEntryAssets']['app/index.html']=$patch['previousEntryAssets'];
    foreach($patch['reviewedPrevious']??[] as $path=>$sha){
        if(!in_array($path,['backend/controllers/partner-auth/login.php','backend/features/partner-auth/http.php'],true)||!preg_match('/\A[a-f0-9]{64}\z/D',$sha))throw new RuntimeException('Invalid reviewed backend fingerprint.');
        $manifest['expectedPrevious'][$path]=array_values(array_unique(array_merge($manifest['expectedPrevious'][$path]??[],[$sha])));
    }
    $manifest['installerPatch']=['name'=>'preserve-existing-index','sha256'=>$patch['newSha256'],'unitChecks'=>11,'deploymentChecks'=>6,'behavior'=>'Only the Vite module src and stylesheet href change in existing HTML.'];
    foreach([$scriptPath=>$new,$manifestPath=>json_encode($manifest,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n"] as $path=>$bytes){
        $temporary=tempnam(dirname($path),'.installer-update-');
        if(!$temporary||file_put_contents($temporary,$bytes)===false)throw new RuntimeException('Unable to stage the installer update.');
        chmod($temporary,0664);if(!rename($temporary,$path))throw new RuntimeException('Unable to save the installer update.');
    }
    echo "Staged installer updated. No live website files were changed. Rerun the deployment check before --apply.\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
