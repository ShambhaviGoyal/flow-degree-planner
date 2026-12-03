<?php
// Explicitly opt into an EMPTY disposable flow262_test_* database; never shared credentials.
if (getenv('FLOW_TEST_ALLOW_DISPOSABLE') !== '1') { echo "SKIP: MySQL content test requires an empty disposable flow262_test_* database and explicit opt-in.\n"; exit(0); }
putenv('FLOW_TEST_SKIP_CONTENT_MIGRATION=1');
require __DIR__.'/fixtures/attachment_http_setup.php';
putenv('FLOW_TEST_SKIP_CONTENT_MIGRATION');
$failures=0;
function blobCheck(bool $ok,string $label):void {global $failures;echo ($ok?'[PASS] ':'[FAIL] ').$label.PHP_EOL;if(!$ok)$failures++;}
function blobReject(string $class,callable $run,string $label):void {try{$run();blobCheck(false,$label);}catch(Throwable $e){blobCheck($e instanceof $class,$label.' ('.get_class($e).')');}}
function blobFiles(array $rows):array {$f=['name'=>[],'tmp_name'=>[],'error'=>[],'size'=>[],'type'=>[]];foreach($rows as[$path,$name]){$f['name'][]=$name;$f['tmp_name'][]=$path;$f['error'][]=UPLOAD_ERR_OK;$f['size'][]=1;$f['type'][]='text/plain';}return ['attachments'=>$f];}
$dir=sys_get_temp_dir().'/flow-blob-mysql-'.bin2hex(random_bytes(8));mkdir($dir,0700);mkdir($dir.'/legacy',0700);
try {
    blobCheck($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'&&!$pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES),'real MySQL with native prepared statements');
    $oldPost=createInterestGroupPost($pdo,101,1,'Legacy attached fixture');$key=str_repeat('a',64).'.pdf';
    $oldBytes="%PDF-1.4\n".str_repeat(' ',3*1048576-16)."\n%%EOF\n";file_put_contents($dir.'/legacy/'.$key,$oldBytes);
    $q=$pdo->prepare('INSERT INTO interest_group_post_attachments(post_id,storage_key,original_filename,mime_type,size_bytes,position) VALUES(?,?,?,?,?,0)');$q->execute([$oldPost['post_id'],$key,'legacy.pdf','application/pdf',strlen($oldBytes)]);$oldId=(int)$pdo->lastInsertId();
    $before=$pdo->query('SELECT * FROM interest_group_post_attachments')->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec(file_get_contents(__DIR__.'/../database/migrations/054_interest_group_attachment_contents.sql'));
    blobCheck($pdo->query('SELECT * FROM interest_group_post_attachments')->fetchAll(PDO::FETCH_ASSOC)===$before&&file_get_contents($dir.'/legacy/'.$key)===$oldBytes,'actual additive migration preserves metadata, ID and original file');
    blobCheck($pdo->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='interest_group_attachment_contents' AND COLUMN_NAME='content'")->fetchColumn()==='mediumblob','actual MEDIUMBLOB schema');
    blobCheck($pdo->query("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='interest_group_attachment_contents'")->fetchColumn()==='CASCADE','actual MySQL content foreign key cascades');
    putenv('FLOW_GROUP_UPLOAD_DIR='.$dir.'/legacy');$opened=openInterestGroupAttachment($pdo,101,$oldId);blobCheck(stream_get_contents($opened['handle'])===$oldBytes,'legacy larger PDF remains readable after migration');fclose($opened['handle']);
    putenv('FLOW_GROUP_UPLOAD_DIR=/unavailable/persistent/storage');
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6nWQAAAAASUVORK5CYII=');
    $image=$png.str_repeat("\x00\xff",intdiv(GROUP_ATTACHMENT_IMAGE_BYTES-strlen($png),2));$image=str_pad($image,GROUP_ATTACHMENT_IMAGE_BYTES,"\0");
    $pdfA="%PDF-1.4\n".str_repeat('A',GROUP_ATTACHMENT_PDF_BYTES-16)."\n%%EOF\n";
    $pdfB="%PDF-1.4\n".str_repeat('B',GROUP_ATTACHMENT_PDF_BYTES-16)."\n%%EOF\n";
    $contents=[$image,$pdfA,$pdfB];$rows=[];
    foreach(['image.png','a.pdf','b.pdf']as$i=>$name){$file=$dir.'/'.$name;file_put_contents($file,$contents[$i]);$rows[]=[$file,$name];}
    $uploads=validateInterestGroupUploads(blobFiles($rows),fn()=>true);$post=createInterestGroupPost($pdo,101,1,'MySQL maximum batch',$uploads);$pid=$post['post_id'];
    blobCheck(count($post['attachments'])===3&&(int)$pdo->query('SELECT SUM(OCTET_LENGTH(content)) FROM interest_group_attachment_contents')->fetchColumn()===6291456,'real 6 MiB post/content transaction succeeds with missing filesystem');
    foreach($post['attachments']as$i=>$meta){$opened=openInterestGroupAttachment($pdo,103,$meta['attachment_id']);blobCheck(hash('sha256',stream_get_contents($opened['handle']))===hash('sha256',$contents[$i]),'byte-for-byte native BLOB delivery '.$meta['filename']);fclose($opened['handle']);}
    blobCheck(!str_contains(json_encode(listInterestGroupPosts($pdo,1,103)),'"content"')&&!str_contains(json_encode($post),'storage_key'),'list/create responses remain metadata only');
    $edited=mutateInterestGroupPost($pdo,101,1,$pid,'Edited MySQL text');blobCheck($edited['attachments']===$post['attachments'],'MySQL text edit preserves attachments');
    foreach($post['attachments']as$i=>$meta){$opened=openInterestGroupAttachment($pdo,101,$meta['attachment_id']);blobCheck(hash('sha256',stream_get_contents($opened['handle']))===hash('sha256',$contents[$i]),'edit preserves stored bytes '.$meta['filename']);fclose($opened['handle']);}
    $counts=fn()=>array_map(fn($t)=>(int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn(),['interest_group_posts','interest_group_post_attachments','interest_group_attachment_contents']);$snapshot=$counts();
    foreach(["CREATE TRIGGER flow_blob_fail BEFORE INSERT ON interest_group_post_attachments FOR EACH ROW BEGIN IF NEW.position=1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='isolated metadata failure'; END IF; END", "CREATE TRIGGER flow_blob_fail BEFORE INSERT ON interest_group_attachment_contents FOR EACH ROW BEGIN IF (SELECT position FROM interest_group_post_attachments WHERE attachment_id=NEW.attachment_id)=1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='isolated content failure'; END IF; END"]as$trigger){
        $pdo->exec($trigger);blobReject(PDOException::class,fn()=>createInterestGroupPost($pdo,101,1,'Must roll back',$uploads),'real MySQL second metadata/content insert failure');$pdo->exec('DROP TRIGGER flow_blob_fail');blobCheck($counts()===$snapshot,'real transaction leaves no partial post, metadata or bytes');
    }
    blobReject(InterestGroupMembershipRequiredException::class,fn()=>createInterestGroupPost($pdo,103,1,'Forbidden',$uploads),'nonmember creation rejected');
    blobReject(InterestGroupPostAuthorRequiredException::class,fn()=>mutateInterestGroupPost($pdo,102,1,$pid,null),'non-author deletion rejected');
    $small=validateInterestGroupUploads(blobFiles([[__DIR__.'/fixtures/attachment-valid.jpg','test.jpg'],[__DIR__.'/fixtures/attachment-valid.webp','test.webp']]),fn()=>true);
    $secret=createInterestGroupPost($pdo,101,2,'Private files',$small);
    blobReject(InterestGroupMembershipRequiredException::class,fn()=>openInterestGroupAttachment($pdo,102,$secret['attachments'][0]['attachment_id']),'MySQL private nonmember binary read rejected');
    blobReject(InterestGroupMembershipRequiredException::class,fn()=>openInterestGroupAttachment($pdo,103,$secret['attachments'][0]['attachment_id']),'MySQL pending applicant binary read rejected');
    mutateInterestGroupPost($pdo,101,1,$pid,null);blobCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_contents')->fetchColumn()===2,'MySQL post delete cascades its content only');
    $private=getInterestGroup($pdo,101,2);manageInterestGroup($pdo,101,2,$private['version'],null);
    blobCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_contents')->fetchColumn()===0,'MySQL group delete cascades binary rows');
    blobCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_attachments')->fetchColumn()===1&&file_get_contents($dir.'/legacy/'.$key)===$oldBytes,'database deletions preserve unrelated legacy metadata/file');
    blobCheck(interestGroupRetryAttachmentCleanup($pdo,false,false)['pending']===0,'no filesystem root needed for empty legacy cleanup');
    putenv('FLOW_GROUP_UPLOAD_DIR='.$dir.'/legacy');mutateInterestGroupPost($pdo,101,1,$oldPost['post_id'],null);blobCheck(!file_exists($dir.'/legacy/'.$key)&&(int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_cleanup')->fetchColumn()===0,'legacy file deletion still cleans bytes and queue');
    putenv('FLOW_GROUP_UPLOAD_DIR=/unavailable/persistent/storage');
    // Keep only disposable SQL bytes for the separate binary-safe dump/restore rehearsal.
    $backup=createInterestGroupPost($pdo,101,1,'Disposable binary backup fixture',$uploads);blobCheck(count($backup['attachments'])===3,'6 MiB backup fixture stored for restore verification');
} finally {
    foreach(glob($dir.'/legacy/*')?:[]as$f)unlink($f);if(is_file($dir.'/legacy/.lock'))unlink($dir.'/legacy/.lock');rmdir($dir.'/legacy');foreach(glob($dir.'/*')?:[]as$f)unlink($f);rmdir($dir);putenv('FLOW_GROUP_UPLOAD_DIR');
}
exit($failures?1:0);
