<?php
// Refresh the deployable API copy after changing the canonical controller/features.
$root=dirname(__DIR__).'/backend';
$target=$root.'/controllers/degree-program-editor';
if (!is_dir($target)) mkdir($target,0755,true);
$controller=file_get_contents($root.'/controllers/degree-programs/programs.php');
file_put_contents($target.'/programs.php',str_replace("__DIR__.'/../../features/degree-programs/degree_programs.php'","__DIR__.'/degree_programs.php'",$controller));
foreach (['degree_programs.php','program_builder.php','program_requisites.php'] as $file) {
    $source=file_get_contents($root.'/features/degree-programs/'.$file);
    if ($file==='degree_programs.php') $source=str_replace("__DIR__.'/../courses/course_catalog.php'","__DIR__.'/../../features/courses/course_catalog.php'",$source);
    file_put_contents($target.'/'.$file,$source);
}
echo "Packaged degree-program API in $target\n";
