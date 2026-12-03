<?php
declare(strict_types=1);
/** Install a verified staged release without replacing unknown teammate changes. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Read only Vite entry references; preserve the original HTML bytes outside their values. */
function flowIndexEntries(string $html): array
{
    $result=[];
    preg_match_all('~<!--.*?-->|<script\b(?:"[^"]*"|\x27[^\x27]*\x27|[^\x27">])*?>.*?</script\s*>|<link\b(?:"[^"]*"|\x27[^\x27]*\x27|[^\x27">])*?>~is',$html,$tags,PREG_OFFSET_CAPTURE);
    foreach($tags[0] as [$tag,$offset]){
        if(str_starts_with($tag,'<!--'))continue;
        preg_match('~^<(script|link)\b~i',$tag,$kind);$kind=strtolower($kind[1]);
        preg_match('~^<(?:script|link)\b(?:"[^"]*"|\x27[^\x27]*\x27|[^\x27">])*?>~is',$tag,$open);$opening=$open[0];
        preg_match_all('~([^\s=<>`"\x27]+)(?:\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s"\x27=<>`]+)))?~',$opening,$attributes,PREG_SET_ORDER|PREG_OFFSET_CAPTURE|PREG_UNMATCHED_AS_NULL);
        $attrs=[];
        foreach($attributes as $a){
            $name=strtolower($a[1][0]);$value=null;
            foreach([2,3,4] as $i)if(isset($a[$i])&&$a[$i][1]>=0){$value=['value'=>html_entity_decode($a[$i][0],ENT_QUOTES|ENT_HTML5,'UTF-8'),'offset'=>$offset+$a[$i][1],'length'=>strlen($a[$i][0])];break;}
            if(isset($attrs[$name]))throw new RuntimeException('Duplicate HTML entry attribute; review index.html.');
            if($value!==null)$attrs[$name]=$value;
        }
        $type=$kind==='script'?'js':'css';$attribute=$kind==='script'?'src':'href';
        $isEntry=$kind==='script'?strtolower($attrs['type']['value']??'')==='module':in_array('stylesheet',preg_split('/\s+/',strtolower($attrs['rel']['value']??'')),true);
        $url=$attrs[$attribute]['value']??'';
        if(!$isEntry||!preg_match('~\A(?:\./)?assets/index-[A-Za-z0-9_-]+\.'.$type.'\z~D',$url))continue;
        if(isset($result[$type]))throw new RuntimeException('Multiple Vite '.$type.' entries; review index.html.');
        if(!empty($attrs['integrity']['value']))throw new RuntimeException('Entry integrity attributes require review before updating asset links.');
        $result[$type]=$attrs[$attribute];
    }
    if(!isset($result['js'],$result['css']))throw new RuntimeException('Expected one Vite module and one stylesheet in index.html.');
    return $result;
}
function flowPatchIndex(string $existing,string $built,array $allowedPairs,bool $knownHtml): string
{
    if(preg_match('~<base\b~i',preg_replace('~<!--.*?-->~s','',$existing)))throw new RuntimeException('An HTML base element requires review before changing asset links.');
    $old=flowIndexEntries($existing);$new=flowIndexEntries($built);
    $pair=['js'=>$old['js']['value'],'css'=>$old['css']['value']];
    $desired=['js'=>$new['js']['value'],'css'=>$new['css']['value']];
    if(!$knownHtml&&$pair!==$desired&&!in_array($pair,$allowedPairs,true))throw new RuntimeException('The current HTML uses an unrecognized build; its contents were preserved.');
    $replacements=[];foreach(['js','css'] as $kind)$replacements[]=[$old[$kind]['offset'],$old[$kind]['length'],$new[$kind]['value']];
    usort($replacements,fn($a,$b)=>$b[0]<=>$a[0]);
    foreach($replacements as [$offset,$length,$value])$existing=substr_replace($existing,$value,$offset,$length);
    return $existing;
}

if(defined('FLOW_INDEX_PATCH_TEST'))return;
$options=getopt('',['target:','backup-dir:','apply']);
try{
    $release=realpath(__DIR__.'/../..');
    $manifest=json_decode(file_get_contents($release.'/manifest.json'),true,64,JSON_THROW_ON_ERROR);
    if(empty($manifest['deploymentReady']))throw new RuntimeException('This package has not passed release validation.');
    $target=realpath($options['target']??'');
    if(!$target||$target===$release||!is_dir($target.'/backend/config'))throw new RuntimeException('Specify the existing team website directory as --target.');
    $group=filegroup($target);
    if($group===false)throw new RuntimeException('Cannot identify the team directory group.');
    if(function_exists('posix_getgroups') && posix_geteuid()!==0 && !in_array($group,array_merge(posix_getgroups(),[posix_getegid()]),true))throw new RuntimeException('Your account must belong to the team directory group before deploying shared editable files.');
    $apply=array_key_exists('apply',$options);$changes=[];$missing=[];$conflicts=[];$before=[];$patchedHtml=[];
    foreach($manifest['files'] as $path=>$hash){
        if(str_starts_with($path,'scripts/partner-parity/')&&str_ends_with($path,'.py'))continue;
        if(!preg_match('~\A(?:backend/|schools/|app/|scripts/partner-parity/|scripts/approve-partner-account\.php|database/|school-schema\.sql|schools-registry\.sql)~',$path))continue;
        if(str_contains($path,'..')||str_starts_with($path,'/'))throw new RuntimeException('Unsafe package path.');
        $source=$release.'/'.$path;$destination=$target.'/'.$path;
        $component=$target;foreach(explode('/',$path) as $part){$component.='/'.$part;if(is_link($component))throw new RuntimeException('Linked deployment path: '.$path);}
        $before[$path]=is_file($destination)?hash_file('sha256',$destination):null;
        if(!is_file($source)||hash_file('sha256',$source)!==$hash)throw new RuntimeException('Package checksum failed: '.$path);
        // Unchanged UB source is included only as a missing dependency fallback.
        if(str_starts_with($path,'backend/')&&!isset($manifest['centralChanges'][$path])&&is_file($destination))continue;
        if(is_link($destination))throw new RuntimeException('Refusing a linked destination: '.$path);
        if(is_file($destination)){
            $current=hash_file('sha256',$destination);if($current===$hash)continue;
            if(str_ends_with($path,'/index.html')){
                $existing=file_get_contents($destination);
                $entries=flowIndexEntries($existing);
                foreach(['js','css'] as $kind){
                    $asset=dirname($path).'/'.preg_replace('~^\./~','',$entries[$kind]['value']);
                    $reviewed=$manifest['reviewedEntryBuildFiles'][$asset]??null;
                    if($reviewed!==null&&(!is_file($target.'/'.$asset)||hash_file('sha256',$target.'/'.$asset)!==$reviewed))throw new RuntimeException('The reviewed live app asset changed; preserved: '.$asset);
                }
                $patchedHtml[$path]=flowPatchIndex($existing,file_get_contents($source),$manifest['preservedEntryAssets'][$path]??[],in_array($current,$manifest['expectedPrevious'][$path]??[],true));
                if($patchedHtml[$path]===$existing)continue;
                if(!is_writable(dirname($destination)))throw new RuntimeException('The destination directory is not writable: '.$path);
                $changes[]=$path;continue;
            }
            $allowed=$manifest['expectedPrevious'][$path]??[];
            if(!in_array($current,$allowed,true)){$conflicts[]=$path;continue;}
            if(!is_writable(dirname($destination)))throw new RuntimeException('The destination directory is not writable: '.$path);
            $changes[]=$path;
        }else{$missing[]=$path;}
    }
    if($conflicts)throw new RuntimeException("Teammate or unrecognized server changes were preserved. Stop and rebuild/review these files:\n".implode("\n",$conflicts));
    if(!$apply){echo json_encode(['success'=>true,'mode'=>'check-only','changedFiles'=>$changes,'newFiles'=>count($missing),'next'=>'Run the same command with --apply and a private --backup-dir.'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;exit;}
    $backup=$options['backup-dir']??'';
    if(!is_string($backup)||!str_starts_with($backup,'/')||str_contains($backup,'..'))throw new RuntimeException('Supply an absolute private --backup-dir.');
    if(!is_dir($backup)&&!mkdir($backup,0700,true))throw new RuntimeException('Cannot create backup directory.');
    $backup=realpath($backup);
    if(!$backup||str_starts_with($backup,$target.'/')||$backup===$target||str_starts_with($backup,'/data/web/'))throw new RuntimeException('Backup directory must be outside the website.');
    chmod($backup,0700);$changed=[];
    $paths=array_merge($changes,$missing);
    // Save every replaced file before touching the website. New files never delete old assets.
    foreach($changes as $path){$to=$backup.'/files/'.$path;if(!is_dir(dirname($to)))mkdir(dirname($to),0700,true);if(!copy($target.'/'.$path,$to))throw new RuntimeException('Backup failed: '.$path);chmod($to,0600);}
    $write=function(string $path)use($release,$target,&$changed,$before,$group,$patchedHtml):void{
        $destination=$target.'/'.$path;$parent=dirname($destination);
        if(!is_dir($parent)){
            $current=$target;foreach(explode('/',dirname($path)) as $part){$current.='/'.$part;if(!is_dir($current)){if(!mkdir($current,02775))throw new RuntimeException('Cannot create '.$current);if(!chgrp($current,$group)||!chmod($current,02775))throw new RuntimeException('Cannot set shared team permissions: '.$current);}}
        }
        $actual=is_file($destination)?hash_file('sha256',$destination):null;
        if($actual!==($before[$path]??null))throw new RuntimeException('The server file changed during deployment; preserved: '.$path);
        // Check again immediately before replacement in case someone deployed after preflight.
        $temporary=tempnam($parent,'.flow-upload-');$staged=$temporary&&(isset($patchedHtml[$path])?file_put_contents($temporary,$patchedHtml[$path])!==false:copy($release.'/'.$path,$temporary));if(!$staged){if($temporary)unlink($temporary);throw new RuntimeException('Cannot stage '.$path);}
        if(!chgrp($temporary,$group)||!chmod($temporary,0664)){unlink($temporary);throw new RuntimeException('Cannot preserve shared team file permissions: '.$path);}
        if(!rename($temporary,$destination)){unlink($temporary);throw new RuntimeException('Cannot replace '.$path);}
        $changed[]=$path;
    };
    // PHP, matching assets and setup data first; frontend entry files are activated last.
    foreach($paths as $path)if(!str_ends_with($path,'/index.html'))$write($path);
    $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg($target.'/scripts/partner-parity/install.php').' --apply --backup-dir='.escapeshellarg($backup.'/data');
    passthru($command,$status);
    if($status!==0)throw new RuntimeException('School setup failed. Frontend entry files were not changed. Correct the reported issue and rerun.');
    foreach($paths as $path)if(str_ends_with($path,'/index.html'))$write($path);
    file_put_contents($backup.'/deployment.json',json_encode(['sourceRevision'=>$manifest['sourceRevision'],'files'=>$changed,'time'=>gmdate('c')],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));chmod($backup.'/deployment.json',0600);
    echo json_encode(['success'=>true,'installedFiles'=>count($changed),'backup'=>$backup,'login'=>'https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442d/app/#/login','permissions'=>'New files: 0664; new directories: 2775. Existing directories and private configuration were preserved.'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
