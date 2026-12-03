<?php
require_once __DIR__.'/../backend/features/interest-groups/interest_groups.php';
class AttachmentCommitLossPDO extends PDO {
    public bool $loseAcknowledgement = false;
    public array $attachmentReads = [];
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (str_contains($query, 'FROM interest_group_attachment_contents')) $this->attachmentReads[] = $query;
        return parent::prepare($query,$options);
    }
    public function commit(): bool {
        $ok = parent::commit();
        if ($this->loseAcknowledgement) throw new PDOException('Simulated lost commit acknowledgement');
        return $ok;
    }
}
$failures = 0;
function attachCheck(bool $ok, string $text): void { global $failures; echo ($ok ? '[PASS] ' : '[FAIL] ').$text.PHP_EOL; if (!$ok) $failures++; }
function attachReject(string $class, callable $run, string $text): void { try { $run(); attachCheck(false,$text); } catch (Throwable $e) { attachCheck($e instanceof $class,$text.' ('.get_class($e).')'); } }
function attachFiles(array $rows): array {
    $f=['name'=>[],'tmp_name'=>[],'error'=>[],'size'=>[],'type'=>[]];
    foreach ($rows as [$path,$name,$error]) { $f['name'][]=$name; $f['tmp_name'][]=$path; $f['error'][]=$error; $f['size'][]=1; $f['type'][]='text/plain'; }
    return ['attachments'=>$f];
}
$root=sys_get_temp_dir().'/flow262-'.bin2hex(random_bytes(8));mkdir($root,0700);mkdir($root.'/objects',0700);putenv('FLOW_GROUP_UPLOAD_DIR='.$root.'/objects');
try {
    $png=$root.'/test.png';file_put_contents($png,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6nWQAAAAASUVORK5CYII='));
    $pdf=$root.'/test.pdf';file_put_contents($pdf,"%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
    $valid=validateInterestGroupUploads(attachFiles([[$png,'../../robot.PNG',0],[$pdf,"design\".pdf",0]]),fn()=>true);
    attachCheck(count($valid)===2&&$valid[0]['mime_type']==='image/png'&&$valid[0]['width']===1&&$valid[0]['original_filename']==='robot.PNG','real image/PDF MIME, dimensions and safe names; browser MIME/size ignored');
    attachCheck($valid[1]['original_filename']==='design_.pdf','quotes sanitized');
    $longName=interestGroupAttachmentFilename(str_repeat('é',150).'.pdf');attachCheck(strlen($longName)<=180&&str_ends_with($longName,'.pdf')&&mb_check_encoding($longName,'UTF-8'),'long UTF-8 names retain safe download extension');
    foreach (['jpg'=>'image/jpeg','webp'=>'image/webp'] as $ext=>$mime) { $image=validateInterestGroupUploads(attachFiles([[__DIR__.'/fixtures/attachment-valid.'.$ext,'sample.'.$ext,0]]),fn()=>true); attachCheck($image[0]['mime_type']===$mime&&$image[0]['width']===2,'valid '.$ext.' upload recognized'); }
    attachReject(InvalidArgumentException::class,fn()=>validateInterestGroupUploads(attachFiles([[$png,'robot.pdf',0]]),fn()=>true),'extension/MIME mismatch denied');
    attachReject(InvalidArgumentException::class,fn()=>validateInterestGroupUploads(attachFiles([[$png,'robot.svg',0]]),fn()=>true),'disallowed extension denied');
    attachReject(InvalidArgumentException::class,fn()=>validateInterestGroupUploads(attachFiles([[$png,'robot.png',0]])),'non-HTTP temporary path denied');
    foreach ([UPLOAD_ERR_PARTIAL,UPLOAD_ERR_NO_TMP_DIR,UPLOAD_ERR_CANT_WRITE,UPLOAD_ERR_EXTENSION] as $err) attachReject(InvalidArgumentException::class,fn()=>validateInterestGroupUploads(attachFiles([[$png,'robot.png',$err]]),fn()=>true),'upload error '.$err.' denied');
    attachReject(InterestGroupUploadTooLargeException::class,fn()=>validateInterestGroupUploads(attachFiles([[$png,'robot.png',UPLOAD_ERR_INI_SIZE]]),fn()=>true),'PHP upload limit error classified');
    attachReject(InvalidArgumentException::class,fn()=>validateInterestGroupUploads(attachFiles(array_fill(0,4,[$png,'robot.png',0])),fn()=>true),'four attachments denied');
    $bad=$root.'/bad.png';file_put_contents($bad,'not an image');
    attachReject(InvalidArgumentException::class,fn()=>validateInterestGroupUploads(attachFiles([[$bad,'bad.png',0]]),fn()=>true),'forged image content denied');
    file_put_contents($bad,'');attachReject(InvalidArgumentException::class,fn()=>validateInterestGroupUploads(attachFiles([[$bad,'empty.png',0]]),fn()=>true),'empty upload denied');
    $wide=file_get_contents($png);$wide=substr_replace($wide,pack('N',4097),16,4);file_put_contents($bad,$wide);
    attachReject(InvalidArgumentException::class,fn()=>validateInterestGroupUploads(attachFiles([[$bad,'wide.png',0]]),fn()=>true),'dimension ceiling enforced');
    file_put_contents($bad,file_get_contents($png).str_repeat('x',GROUP_ATTACHMENT_IMAGE_BYTES));
    attachReject(InterestGroupUploadTooLargeException::class,fn()=>validateInterestGroupUploads(attachFiles([[$bad,'large.png',0]]),fn()=>true),'actual image size enforced');
    $large=$root.'/large.pdf';file_put_contents($large,"%PDF-1.4\n".str_repeat(' ',GROUP_ATTACHMENT_PDF_BYTES)."\n%%EOF\n");
    attachReject(InterestGroupUploadTooLargeException::class,fn()=>validateInterestGroupUploads(attachFiles([[$large,'large.pdf',0]]),fn()=>true),'actual PDF size enforced');
    $exactPdf="%PDF-1.4\n".str_repeat(' ',GROUP_ATTACHMENT_PDF_BYTES-16)."\n%%EOF\n";
    file_put_contents($large,$exactPdf);
    $boundary=validateInterestGroupUploads(attachFiles(array_fill(0,3,[$large,'boundary.pdf',0])),fn()=>true);
    attachCheck(count($boundary)===3&&array_sum(array_column($boundary,'size_bytes'))===6291456,'three exact 2 MiB files / 6 MiB combined accepted');
    $broken=$root.'/broken.pdf';file_put_contents($broken,"%PDF-1.4\nnot finished");
    attachReject(InvalidArgumentException::class,fn()=>validateInterestGroupUploads(attachFiles([[$broken,'broken.pdf',0]]),fn()=>true),'incomplete PDF rejected');
    attachCheck(interestGroupRequestTooLarge(['CONTENT_LENGTH'=>9000000],'8M'),'PHP pre-parse request limit detected');
    attachCheck(interestGroupRequestTooLarge(['CONTENT_LENGTH'=>GROUP_ATTACHMENT_REQUEST_BYTES+1],'0'),'application request ceiling enforced');
    attachCheck(!interestGroupRequestTooLarge(['CONTENT_LENGTH'=>1000],'12M'),'small request accepted');
    attachCheck(validateInterestGroupUploads([])===[],'text-only upload input preserved');
    if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) throw new RuntimeException('PDO SQLite required, not a passing skip');
    $pdo=new AttachmentCommitLossPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$pdo->exec('PRAGMA foreign_keys=ON');
    foreach (['interest_groups_sqlite.sql','interest_group_post_interactions_sqlite.sql'] as $f)$pdo->exec(file_get_contents(__DIR__.'/fixtures/'.$f));
    $public=createInterestGroup($pdo,101,'Robotics','Robotics','Public');$gid=$public['group_id'];
    $legacy=createInterestGroupPost($pdo,101,$gid,'Text-only legacy');attachCheck($legacy['attachments']===[],'text-only creation works before attachment migration');
    $pdo->exec(file_get_contents(__DIR__.'/fixtures/interest_group_attachments_sqlite.sql'));
    $legacyFilePost=createInterestGroupPost($pdo,101,$gid,'Preserved legacy PDF');
    $legacyBytes="%PDF-1.4\n".str_repeat(' ',GROUP_ATTACHMENT_LEGACY_PDF_BYTES-16)."\n%%EOF\n";
    $legacyKey=str_repeat('c',64).'.pdf';file_put_contents($root.'/objects/'.$legacyKey,$legacyBytes);
    $q=$pdo->prepare('INSERT INTO interest_group_post_attachments(post_id,storage_key,original_filename,mime_type,size_bytes,position) VALUES (?,?,?,?,?,0)');
    $q->execute([$legacyFilePost['post_id'],$legacyKey,'old-5MiB.pdf','application/pdf',strlen($legacyBytes)]);$legacyId=(int)$pdo->lastInsertId();
    $opened=openInterestGroupAttachment($pdo,101,$legacyId);attachCheck(hash('sha256',stream_get_contents($opened['handle']))===hash('sha256',$legacyBytes),'legacy 5 MiB PDF readable before content migration');fclose($opened['handle']);
    attachReject(InterestGroupUploadUnavailableException::class,fn()=>createInterestGroupPost($pdo,101,$gid,'Missing content migration',$valid),'new uploads fail closed before content migration');
    attachCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_attachments')->fetchColumn()===1,'missing content migration preserves old metadata only');
    $pdo->exec(file_get_contents(__DIR__.'/fixtures/interest_group_attachment_contents_sqlite.sql'));
    $opened=openInterestGroupAttachment($pdo,101,$legacyId);attachCheck(stream_get_contents($opened['handle'])===$legacyBytes,'migration preserves legacy ID/URL/data and larger read policy');fclose($opened['handle']);
    $q=$pdo->prepare('INSERT INTO interest_group_attachment_contents(attachment_id,content) VALUES(?,?)');$q->bindValue(1,$legacyId,PDO::PARAM_INT);$q->bindValue(2,$legacyBytes,PDO::PARAM_LOB);$q->execute();
    putenv('FLOW_GROUP_UPLOAD_DIR='.$root.'/missing');
    $opened=openInterestGroupAttachment($pdo,101,$legacyId);attachCheck(stream_get_contents($opened['handle'])===$legacyBytes,'larger legacy PDF backfill remains readable from database');fclose($opened['handle']);
    $pdo->exec('DELETE FROM interest_group_attachment_contents WHERE attachment_id='.$legacyId);
    $post=createInterestGroupPost($pdo,101,$gid,'Workshop files',$valid);$pid=$post['post_id'];
    attachCheck(count($post['attachments'])===2&&$post['attachments'][1]['kind']==='document','database creation returns unchanged metadata for image/PDF with no filesystem');
    attachCheck(!str_contains(json_encode($post),$root)&&!str_contains(json_encode($post),'storage_key')&&!str_contains(json_encode($post),'content')&&!str_contains(json_encode($post),'tmp_name'),'responses contain metadata only, no disk paths/keys/bytes');
    $keys=$pdo->query('SELECT storage_key FROM interest_group_post_attachments WHERE post_id='.$pid)->fetchAll(PDO::FETCH_COLUMN);
    attachCheck(count(array_unique($keys))===2&&interestGroupAttachmentKeyValid($keys[0])&&!is_file($root.'/objects/'.$keys[0]),'random metadata identifiers do not create retained files');
    attachCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_contents')->fetchColumn()===2,'one binary content row per attachment');
    $edited=mutateInterestGroupPost($pdo,101,$gid,$pid,'Updated text');attachCheck($edited['attachments']===$post['attachments'],'text edit preserves attachments');
    $pdo->attachmentReads=[];
    $listed=listInterestGroupPosts($pdo,$gid,103);$byId=array_column($listed,null,'post_id');
    attachCheck(isset($byId[$pid])&&count($byId[$pid]['attachments'])===2&&$byId[$pid]['attachments']===$post['attachments'],'Public nonmember reads metadata without content');
    attachCheck($pdo->attachmentReads===[],'post list queries do not fetch or inspect binary content');
    foreach ($post['attachments'] as $i=>$meta) {
        $opened=openInterestGroupAttachment($pdo,103,$meta['attachment_id']);attachCheck(stream_get_contents($opened['handle'])===file_get_contents($i===0?$png:$pdf),'database delivery matches exact bytes '.$meta['mime_type']);fclose($opened['handle']);
    }
    $full=createInterestGroupPost($pdo,101,$gid,'Full 6 MiB batch',$boundary);
    foreach($full['attachments'] as $meta){$opened=openInterestGroupAttachment($pdo,101,$meta['attachment_id']);attachCheck(hash('sha256',stream_get_contents($opened['handle']))===hash('sha256',$exactPdf),'exact 2 MiB binary stored/read unchanged');fclose($opened['handle']);}
    mutateInterestGroupPost($pdo,101,$gid,$full['post_id'],null);
    attachCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_contents')->fetchColumn()===2,'post deletion cascades content without filesystem or cleanup jobs');
    $meta=$post['attachments'][1];$meta['filename']="../../test\r\n\".pdf";$header=interestGroupAttachmentDisposition($meta);
    attachCheck(str_starts_with($header,'attachment;')&&!str_contains($header,"\r")&&!str_contains($header,"\n")&&str_contains($header,"filename*=UTF-8''"),'PDF download header prevents CRLF/path injection');
    attachCheck(str_starts_with(interestGroupAttachmentDisposition($post['attachments'][0]),'inline;'),'images inline');
    attachReject(InterestGroupMembershipRequiredException::class,fn()=>createInterestGroupPost($pdo,103,$gid,'Denied',$valid),'nonmember cannot upload even to Public');
    joinInterestGroup($pdo,102,$gid);
    attachReject(InterestGroupPostAuthorRequiredException::class,fn()=>mutateInterestGroupPost($pdo,102,$gid,$pid,'Stolen'),'another member cannot edit');
    attachReject(InterestGroupPostAuthorRequiredException::class,fn()=>mutateInterestGroupPost($pdo,102,$gid,$pid,null),'another member cannot delete');
    $private=createInterestGroup($pdo,101,'Private lab','Robotics','Private');$privateId=$private['group_id'];
    $secret=createInterestGroupPost($pdo,101,$privateId,'Secret',$valid);
    $pdo->attachmentReads=[];
    attachReject(InterestGroupMembershipRequiredException::class,fn()=>openInterestGroupAttachment($pdo,103,$secret['attachments'][0]['attachment_id']),'private nonmember direct file read denied');
    requestInterestGroupMembership($pdo,103,$privateId);
    attachReject(InterestGroupMembershipRequiredException::class,fn()=>openInterestGroupAttachment($pdo,103,$secret['attachments'][0]['attachment_id']),'pending direct file read denied');
    attachCheck($pdo->attachmentReads===[],'unauthorized requests do not query binary content');
    $pdo->loseAcknowledgement=true;
    attachReject(PDOException::class,fn()=>createInterestGroupPost($pdo,101,$gid,'Lost acknowledgement',$valid),'commit acknowledgement loss reported');
    $pdo->loseAcknowledgement=false;
    $ackPost=(int)$pdo->query("SELECT post_id FROM interest_group_posts WHERE body='Lost acknowledgement'")->fetchColumn();
    attachCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_contents c JOIN interest_group_post_attachments a ON a.attachment_id=c.attachment_id WHERE a.post_id='.$ackPost)->fetchColumn()===2,'ambiguous commit never deletes committed content');
    mutateInterestGroupPost($pdo,101,$gid,$ackPost,null);
    $counts=fn()=>array_map(fn($t)=>(int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn(),['interest_group_posts','interest_group_post_attachments','interest_group_attachment_contents']);
    $before=$counts();$files=glob($root.'/objects/*');
    foreach(["CREATE TRIGGER fail_attachment BEFORE INSERT ON interest_group_post_attachments WHEN NEW.position=1 BEGIN SELECT RAISE(ABORT,'metadata failure'); END", "CREATE TRIGGER fail_attachment BEFORE INSERT ON interest_group_attachment_contents WHEN (SELECT position FROM interest_group_post_attachments WHERE attachment_id=NEW.attachment_id)=1 BEGIN SELECT RAISE(ABORT,'content failure'); END"] as $trigger){
        $pdo->exec($trigger);
        attachReject(PDOException::class,fn()=>createInterestGroupPost($pdo,101,$gid,'Must roll back',$valid),'second metadata/content insert failure aborts post');
        attachCheck($counts()===$before&&glob($root.'/objects/*')===$files,'rollback leaves no partial post/metadata/content or file changes');$pdo->exec('DROP TRIGGER fail_attachment');
    }
    $unreadable=$valid;$unreadable[1]['tmp_name']=$root.'/gone.pdf';
    attachReject(InterestGroupUploadUnavailableException::class,fn()=>createInterestGroupPost($pdo,101,$gid,'Read failure',$unreadable),'unreadable second upload rolls back first content');
    attachCheck($counts()===$before,'failed source read leaves no partial rows');
    attachReject(InvalidArgumentException::class,fn()=>createInterestGroupPost($pdo,101,$gid,'',$valid),'attachment-only post denied');
    attachReject(InvalidArgumentException::class,fn()=>createInterestGroupPost($pdo,101,$gid,str_repeat('x',2001),$valid),'existing text limit retained');
    $id=$post['attachments'][0]['attachment_id'];$pdo->exec("UPDATE interest_group_attachment_contents SET content=x'01' WHERE attachment_id=".$id);
    attachReject(InterestGroupUploadUnavailableException::class,fn()=>openInterestGroupAttachment($pdo,101,$id),'corrupt database length rejected without filesystem fallback');
    mutateInterestGroupPost($pdo,101,$gid,$pid,null);
    manageInterestGroup($pdo,101,$privateId,$private['version'],null);
    attachCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_contents')->fetchColumn()===0,'group cascade removes all owned binary content');
    attachCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_cleanup')->fetchColumn()===0,'database content never enters filesystem cleanup queue');
    attachCheck(interestGroupRetryAttachmentCleanup($pdo,false,false)['pending']===0,'zero-work cleanup succeeds without any storage directory');
    attachReject(InterestGroupPostNotFoundException::class,fn()=>openInterestGroupAttachment($pdo,101,$id),'deleted attachment unavailable');
    // Legacy unlink failure is still queued/retryable; never use real retained data.
    putenv('FLOW_GROUP_UPLOAD_DIR='.$root.'/objects');unlink($root.'/objects/'.$legacyKey);mkdir($root.'/objects/'.$legacyKey);
    mutateInterestGroupPost($pdo,101,$gid,$legacyFilePost['post_id'],null);
    $job=$pdo->query('SELECT * FROM interest_group_attachment_cleanup')->fetch(PDO::FETCH_ASSOC);
    attachCheck($job['storage_key']===$legacyKey&&(int)$job['attempts']===1,'only legacy filesystem cleanup failure retained durably');
    rmdir($root.'/objects/'.$legacyKey);$retry=interestGroupRetryAttachmentCleanup($pdo);attachCheck($retry['removed']===1&&$retry['pending']===0,'legacy cleanup retry resolves missing file');
    $orphan=$root.'/objects/'.str_repeat('a',64).'.pdf';file_put_contents($orphan,'orphan');touch($orphan,time()-90000);
    $young=$root.'/objects/'.str_repeat('b',64).'.pdf';file_put_contents($young,'young');
    interestGroupRetryAttachmentCleanup($pdo,true,false);attachCheck(is_file($orphan),'legacy sweep dry-run preserves orphan');
    $sweep=interestGroupRetryAttachmentCleanup($pdo,true,true);attachCheck($sweep['orphans_removed']===1&&!file_exists($orphan)&&is_file($young),'legacy sweep removes only aged unreferenced keys');
    attachReject(InterestGroupUploadUnavailableException::class,function()use($root){putenv('FLOW_GROUP_UPLOAD_DIR='.$root.'/missing');interestGroupUploadRoot();},'explicit legacy storage access still fails closed');
} finally {
    foreach (glob($root.'/objects/*') ?: [] as $f) {if(is_file($f)||is_link($f))unlink($f);elseif(is_dir($f))rmdir($f);}
    if(is_file($root.'/objects/.lock'))unlink($root.'/objects/.lock');rmdir($root.'/objects');foreach(glob($root.'/*') as $f)unlink($f);rmdir($root);putenv('FLOW_GROUP_UPLOAD_DIR');
}
exit($failures?1:0);
