<?php
declare(strict_types=1);
define('FLOW_INDEX_PATCH_TEST',true);
require __DIR__.'/../../scripts/partner-parity/deploy.php';
$n=0;function checkIndex($ok){global $n;if(!$ok)throw new RuntimeException('HTML preservation regression');$n++;}
$old="<!doctype html>\r\n<html><head><title>Teammate title</title><meta name='team' content='keep > exactly'>\r\n<!-- <script type=\"module\" src=\"./assets/index-fake.js\"></script> -->\n<script data-label=\"keep > this\" type='module' crossorigin src='./assets/index-old.js'></script>\n<link media='all' rel='stylesheet' href='./assets/index-old.css'><script src='custom.js'></script><link rel='stylesheet' href='custom.css'></head><body data-team='keep'><div id='root'></div></body></html>";
$new='<html><head><script type="module" crossorigin src="./assets/index-new.js"></script><link rel="stylesheet" href="./assets/index-new.css"></head><body><div id="root"></div></body></html>';
$pairs=[['js'=>'./assets/index-old.js','css'=>'./assets/index-old.css']];
$patched=flowPatchIndex($old,$new,$pairs,false);
checkIndex($patched===str_replace(['./assets/index-old.js','./assets/index-old.css'],['./assets/index-new.js','./assets/index-new.css'],$old));
checkIndex(flowPatchIndex($patched,$new,$pairs,false)===$patched);
checkIndex(str_contains($patched,'Teammate title')&&str_contains($patched,"content='keep > exactly'"));
checkIndex(str_contains($patched,'./assets/index-fake.js')&&str_contains($patched,"src='custom.js'"));
checkIndex(flowIndexEntries($patched)['js']['value']==='./assets/index-new.js');
foreach([
 fn()=>flowPatchIndex($old,$new,[],false),
 fn()=>flowPatchIndex(str_replace('crossorigin','integrity="oldhash"',$old),$new,$pairs,false),
 fn()=>flowPatchIndex(str_replace('<head>','<head><base href="/other/">',$old),$new,$pairs,false),
 fn()=>flowPatchIndex(str_replace('</head>','<script type="module" src="./assets/index-second.js"></script></head>',$old),$new,$pairs,false),
 fn()=>flowPatchIndex(str_replace("href='./assets/index-old.css'",'', $old),$new,$pairs,false),
] as $reject){try{$reject();throw new LogicException('Unsafe index was accepted');}catch(RuntimeException $e){$n++;}}
checkIndex(flowPatchIndex($old,$new,[],true)===$patched);
echo "$n index preservation checks passed\n";
