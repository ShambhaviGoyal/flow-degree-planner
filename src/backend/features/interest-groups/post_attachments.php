<?php
/** Database content with legacy private-file compatibility. Loaded by interest_groups.php. */
const GROUP_ATTACHMENT_IMAGE_BYTES = 2097152;
const GROUP_ATTACHMENT_PDF_BYTES = 2097152;
// Read compatibility for files created under the original policy.
const GROUP_ATTACHMENT_LEGACY_PDF_BYTES = 5242880;
const GROUP_ATTACHMENT_TOTAL_BYTES = 6291456;
const GROUP_ATTACHMENT_REQUEST_BYTES = 8388608;
const GROUP_ATTACHMENT_COUNT = 3;
const GROUP_ATTACHMENT_DIMENSION = 4096;
class InterestGroupUploadTooLargeException extends InvalidArgumentException {}
class InterestGroupUploadUnavailableException extends RuntimeException {}

function interestGroupIniBytes(string $value): int
{
    $value = trim($value);
    if (!preg_match('/^(\d+)\s*([KMG]?)$/i', $value, $m)) return 0;
    return (int)((float)$m[1] * (1024 ** ([''=>0,'K'=>1,'M'=>2,'G'=>3][strtoupper($m[2])])));
}
function interestGroupRequestTooLarge(array $server, ?string $postMax = null): bool
{
    $length = (float)($server['CONTENT_LENGTH'] ?? 0);
    $phpMax = interestGroupIniBytes($postMax ?? (string)ini_get('post_max_size'));
    return $length > GROUP_ATTACHMENT_REQUEST_BYTES || ($phpMax > 0 && $length > $phpMax);
}
function interestGroupAttachmentFilename(string $name): string
{
    $name = basename(str_replace('\\', '/', $name));
    if (!mb_check_encoding($name, 'UTF-8')) throw new InvalidArgumentException('Use a valid UTF-8 attachment filename.');
    $name = preg_replace('/[\x00-\x1f\x7f<>:"|?*]/u', '_', $name);
    $name = trim($name, " .\t\r\n");
    if (strlen($name) > 180) {
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $suffix = $extension !== '' && strlen($extension) < 16 ? '.'.$extension : '';
        $stem = $suffix !== '' ? substr($name, 0, -strlen($suffix)) : $name;
        $name = mb_strcut($stem, 0, 180 - strlen($suffix), 'UTF-8').$suffix;
    }
    return $name === '' ? 'attachment' : $name;
}
/** Tests may supply an upload-origin predicate; HTTP callers always use PHP's check. */
function validateInterestGroupUploads(array $files, ?callable $isUploaded = null): array
{
    if (!$files) return [];
    if (array_keys($files) !== ['attachments']) throw new InvalidArgumentException('Use only the attachments[] file field.');
    $batch = $files['attachments'];
    if (!is_array($batch) || !isset($batch['error']) || !is_array($batch['error'])) throw new InvalidArgumentException('Use attachments[] for uploaded files.');
    $count = count($batch['error']);
    if ($count > GROUP_ATTACHMENT_COUNT) throw new InvalidArgumentException('A post can have at most 3 attachments.');
    foreach (['name','tmp_name','size','error'] as $field) {
        if (!isset($batch[$field]) || !is_array($batch[$field]) || array_keys($batch[$field]) !== range(0, $count - 1)) throw new InvalidArgumentException('Invalid attachment upload fields.');
    }
    $isUploaded ??= 'is_uploaded_file';
    $total = 0; $result = [];
    foreach ($batch['error'] as $i => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new InterestGroupUploadTooLargeException('An attachment exceeds the upload size limit.');
        if ($error !== UPLOAD_ERR_OK) throw new InvalidArgumentException('An attachment did not finish uploading. Please select it again.');
        $path = $batch['tmp_name'][$i]; $name = $batch['name'][$i];
        if (!is_string($path) || !is_string($name) || !$isUploaded($path) || !is_file($path) || is_link($path)) throw new InvalidArgumentException('Invalid attachment upload.');
        $size = filesize($path);
        if ($size === false || $size < 1) throw new InvalidArgumentException('Attachments must not be empty.');
        $total += $size;
        if ($total > GROUP_ATTACHMENT_TOTAL_BYTES) throw new InterestGroupUploadTooLargeException('Attachments must total 6 MiB or fewer.');
        $extension = strtolower(pathinfo(str_replace('\\', '/', $name), PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $allowed = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'];
        if (!isset($allowed[$extension]) || $allowed[$extension] !== $mime) throw new InvalidArgumentException('Choose JPEG, PNG, WebP or PDF files whose content matches their extension.');
        $width = null; $height = null;
        if ($mime === 'application/pdf') {
            if ($size > GROUP_ATTACHMENT_PDF_BYTES) throw new InterestGroupUploadTooLargeException('PDF attachments must be 2 MiB or fewer.');
            $handle = fopen($path, 'rb');
            if (!$handle) throw new InterestGroupUploadUnavailableException('Unable to read the uploaded file.');
            try {
                $head = fread($handle, 16); fseek($handle, max(0, $size - 1024)); $tail = stream_get_contents($handle);
            } finally { fclose($handle); }
            if (!preg_match('/^%PDF-(?:1\.[0-7]|2\.0)/', $head) || !preg_match('/%%EOF\s*$/', $tail)) throw new InvalidArgumentException('Choose a complete PDF document.');
        } else {
            if ($size > GROUP_ATTACHMENT_IMAGE_BYTES) throw new InterestGroupUploadTooLargeException('Image attachments must be 2 MiB or fewer.');
            $info = @getimagesize($path);
            if (!$info || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > GROUP_ATTACHMENT_DIMENSION || $info[1] > GROUP_ATTACHMENT_DIMENSION) throw new InvalidArgumentException('Choose a valid image no larger than 4096 × 4096 pixels.');
            [$width, $height] = $info;
        }
        $result[] = ['tmp_name'=>$path, 'original_filename'=>interestGroupAttachmentFilename($name), 'mime_type'=>$mime, 'size_bytes'=>$size, 'width'=>$width, 'height'=>$height];
    }
    return $result;
}
function interestGroupAttachmentSchemaAvailable(PDO $pdo): bool
{
    try { $pdo->query('SELECT attachment_id FROM interest_group_post_attachments LIMIT 0'); return true; }
    catch (PDOException $e) {
        if ($e->getCode() === '42S02' || str_contains($e->getMessage(), 'no such table: interest_group_post_attachments')) return false;
        throw $e;
    }
}
function interestGroupAttachmentContentSchemaAvailable(PDO $pdo): bool
{
    try { $pdo->query('SELECT attachment_id, content FROM interest_group_attachment_contents LIMIT 0'); return true; }
    catch (PDOException $e) {
        if ($e->getCode() === '42S02' || str_contains($e->getMessage(), 'no such table: interest_group_attachment_contents')) return false;
        throw $e;
    }
}
/** Legacy filesystem reads/cleanup only. New uploads do not call this helper. */
function interestGroupUploadRoot(): string
{
    $root = getenv('FLOW_GROUP_UPLOAD_DIR');
    if (!$root) {
        $path = __DIR__.'/../../config/interest_group_uploads.php';
        $config = is_file($path) ? require $path : [];
        $root = is_array($config) ? ($config['directory'] ?? null) : null;
    }
    $real = is_string($root) && str_starts_with($root, '/') ? realpath($root) : false;
    if (!$real || !is_dir($real) || !is_writable($real)) throw new InterestGroupUploadUnavailableException('Attachment storage is unavailable. Contact the team.');
    foreach ([realpath(__DIR__.'/../../../app'), realpath(__DIR__.'/../../../assets'), !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false] as $public) {
        if ($public && ($real === $public || str_starts_with($real, rtrim($public, '/').'/'))) throw new InterestGroupUploadUnavailableException('Attachment storage must be outside public application directories.');
    }
    return $real;
}
/** Global private-storage lock coordinates publishing, cleanup and orphan sweeping. */
function interestGroupStorageLock(string $root)
{
    if (is_link($root.'/.lock')) throw new InterestGroupUploadUnavailableException('Attachment storage lock is unavailable.');
    $old = umask(0077);
    try { $lock = fopen($root.'/.lock', 'c'); } finally { umask($old); }
    if (!$lock || !flock($lock, LOCK_EX)) { if ($lock) fclose($lock); throw new InterestGroupUploadUnavailableException('Attachment storage is busy. Try again.'); }
    return $lock;
}
function interestGroupStorageUnlock($lock): void
{
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
function interestGroupAttachmentKeyValid(string $key): bool
{
    return (bool)preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|pdf)$/D', $key);
}
function interestGroupAttachmentMetadata(array $row): array
{
    $id = (int)$row['attachment_id'];
    return ['attachment_id'=>$id, 'filename'=>$row['original_filename'], 'mime_type'=>$row['mime_type'], 'size_bytes'=>(int)$row['size_bytes'],
        'kind'=>$row['mime_type'] === 'application/pdf' ? 'document' : 'image',
        'width'=>$row['width'] === null ? null : (int)$row['width'], 'height'=>$row['height'] === null ? null : (int)$row['height'],
        'url'=>'../backend/controllers/interest-groups/attachments.php?attachment_id='.$id];
}
function interestGroupAttachMetadata(PDO $pdo, array $posts): array
{
    if (!$posts || !interestGroupAttachmentSchemaAvailable($pdo)) return $posts;
    $q = $pdo->prepare('SELECT attachment_id, post_id, original_filename, mime_type, size_bytes, width, height, position, created_at FROM interest_group_post_attachments WHERE post_id IN ('.implode(',', array_fill(0, count($posts), '?')).') ORDER BY post_id, position, attachment_id');
    $q->execute(array_column($posts, 'post_id')); $byPost = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $byPost[(int)$row['post_id']][] = interestGroupAttachmentMetadata($row);
    return array_map(fn($p) => [...$p, 'attachments'=>$byPost[$p['post_id']] ?? []], $posts);
}
/** Called only with validated descriptors, while the post transaction is open. */
function interestGroupPersistAttachments(PDO $pdo, int $postId, array $uploads): void
{
    if (!$pdo->inTransaction()) throw new LogicException('Save attachment content inside the post transaction.');
    if (!interestGroupAttachmentContentSchemaAvailable($pdo)) throw new InterestGroupUploadUnavailableException('Apply the attachment content migration before uploading files.');
    $types = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
    $total = 0;
    if (count($uploads) > GROUP_ATTACHMENT_COUNT) throw new InvalidArgumentException('A post can have at most 3 attachments.');
    foreach ($uploads as $i => $file) {
        // Bound each read/parameter independently; PDO MySQL can buffer LOB parameters.
        $bytes = @file_get_contents($file['tmp_name'], false, null, 0, GROUP_ATTACHMENT_IMAGE_BYTES + 1);
        if ($bytes === false || strlen($bytes) !== $file['size_bytes'] || strlen($bytes) < 1) throw new InterestGroupUploadUnavailableException('The uploaded attachment changed or could not be read. Select it again.');
        $total += strlen($bytes);
        if (strlen($bytes) > GROUP_ATTACHMENT_IMAGE_BYTES || $total > GROUP_ATTACHMENT_TOTAL_BYTES) throw new InterestGroupUploadTooLargeException('Use at most 2 MiB per file and 6 MiB total.');
        // Preserve the original metadata contract; this key does not name a new disk file.
        $key = bin2hex(random_bytes(32)).'.'.$types[$file['mime_type']];
        $q = $pdo->prepare('INSERT INTO interest_group_post_attachments (post_id, storage_key, original_filename, mime_type, size_bytes, width, height, position) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $q->execute([$postId, $key, $file['original_filename'], $file['mime_type'], $file['size_bytes'], $file['width'], $file['height'], $i]);
        $attachmentId = (int)$pdo->lastInsertId();
        $q = $pdo->prepare('INSERT INTO interest_group_attachment_contents (attachment_id, content) VALUES (?, ?)');
        $q->bindValue(1, $attachmentId, PDO::PARAM_INT);
        $q->bindValue(2, $bytes, PDO::PARAM_LOB);
        $q->execute();
        unset($bytes, $q);
    }
}
/** Queue legacy files before DELETE; database content cascades with its metadata. */
function interestGroupQueueAttachmentCleanup(PDO $pdo, string $column, int $id): void
{
    if (!interestGroupAttachmentSchemaAvailable($pdo)) return;
    if (!in_array($column, ['p.post_id','p.group_id'], true)) throw new LogicException('Invalid cleanup selector.');
    $legacy = interestGroupAttachmentContentSchemaAvailable($pdo)
        ? ' AND NOT EXISTS (SELECT 1 FROM interest_group_attachment_contents c WHERE c.attachment_id=a.attachment_id)' : '';
    $q = $pdo->prepare('SELECT a.storage_key FROM interest_group_post_attachments a JOIN interest_group_posts p ON p.post_id=a.post_id WHERE '.$column.'=?'.$legacy);
    $q->execute([$id]);
    $insert = $pdo->prepare(($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE').' INTO interest_group_attachment_cleanup (storage_key) VALUES (?)');
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $key) $insert->execute([$key]);
}
function interestGroupRetryAttachmentCleanup(PDO $pdo, bool $sweepOrphans = false, bool $apply = true): array
{
    if ($pdo->inTransaction()) throw new LogicException('Run attachment cleanup after the owning transaction commits.');
    if (!interestGroupAttachmentSchemaAvailable($pdo)) throw new InterestGroupUploadUnavailableException('Apply the attachment migration before cleanup.');
    $result = ['removed'=>0, 'failed'=>0, 'orphans_removed'=>0, 'pending'=>0, 'orphan_candidates'=>0];
    // Database-only installations need no filesystem just to report zero work.
    if (!$sweepOrphans && !(int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_cleanup')->fetchColumn()) return $result;
    $root = interestGroupUploadRoot(); $lock = interestGroupStorageLock($root);
    try {
        $jobs = $pdo->query('SELECT storage_key FROM interest_group_attachment_cleanup ORDER BY created_at, storage_key')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($jobs as $key) {
            $q = $pdo->prepare('SELECT 1 FROM interest_group_post_attachments WHERE storage_key=?'); $q->execute([$key]);
            $path = $root.'/'.$key;
            $safe = interestGroupAttachmentKeyValid($key) && !$q->fetchColumn() && !is_link($path);
            if (!$apply) continue;
            if ($safe && (!file_exists($path) || (is_file($path) && @unlink($path)))) {
                $q = $pdo->prepare('DELETE FROM interest_group_attachment_cleanup WHERE storage_key=?'); $q->execute([$key]); $result['removed']++;
            } else {
                $q = $pdo->prepare("UPDATE interest_group_attachment_cleanup SET attempts=attempts+1, last_attempt_at=CURRENT_TIMESTAMP, last_error='File cleanup failed; check private storage' WHERE storage_key=?"); $q->execute([$key]); $result['failed']++;
            }
        }
        if ($sweepOrphans) {
            foreach (new DirectoryIterator($root) as $file) {
                $name = $file->getFilename(); $key = str_ends_with($name, '.stage') ? substr($name, 0, -6) : $name;
                if (!interestGroupAttachmentKeyValid($key) || $file->isLink() || !$file->isFile() || $file->getMTime() > time() - 86400) continue;
                $q = $pdo->prepare('SELECT 1 FROM interest_group_post_attachments WHERE storage_key=?'); $q->execute([$key]);
                if (!$q->fetchColumn()) { $result['orphan_candidates']++; if ($apply && @unlink($file->getPathname())) $result['orphans_removed']++; }
            }
        }
        $result['pending'] = (int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_cleanup')->fetchColumn();
        return $result;
    } finally { interestGroupStorageUnlock($lock); }
}
function interestGroupTryAttachmentCleanup(PDO $pdo): void
{
    try {
        if (!interestGroupAttachmentSchemaAvailable($pdo) || !(int)$pdo->query('SELECT COUNT(*) FROM interest_group_attachment_cleanup')->fetchColumn()) return;
        interestGroupRetryAttachmentCleanup($pdo);
    } catch (Throwable $e) { error_log('Attachment cleanup deferred; run the private cleanup command.'); }
}
/** Authorize and open under the same group lock as post deletion/visibility writes. */
function openInterestGroupAttachment(PDO $pdo, int $studentId, int $attachmentId): array
{
    try {
        // Resolve the parent before starting a MySQL snapshot; lock before policy reads.
        $q = $pdo->prepare('SELECT p.group_id FROM interest_group_post_attachments a JOIN interest_group_posts p ON p.post_id=a.post_id WHERE a.attachment_id=?');
        $q->execute([$attachmentId]); $group = $q->fetchColumn();
        if ($group === false) throw new InterestGroupPostNotFoundException();
        $pdo->beginTransaction();
        lockInterestGroupForRoleChange($pdo, (int)$group);
        requireInterestGroupContentAccess($pdo, $studentId, (int)$group);
        $q = $pdo->prepare('SELECT a.* FROM interest_group_post_attachments a JOIN interest_group_posts p ON p.post_id=a.post_id WHERE a.attachment_id=? AND p.group_id=?');
        $q->execute([$attachmentId, (int)$group]); $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row || !interestGroupAttachmentKeyValid($row['storage_key'])) throw new InterestGroupPostNotFoundException();
        $stored = false;
        if (interestGroupAttachmentContentSchemaAvailable($pdo)) {
            // Inspect the length only after authorization, before fetching bounded bytes.
            $length = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'length(content)' : 'OCTET_LENGTH(content)';
            $q = $pdo->prepare('SELECT '.$length.' FROM interest_group_attachment_contents WHERE attachment_id=?');
            $q->execute([$attachmentId]); $size = $q->fetchColumn();
            if ($size !== false) {
                $stored = true;
                $readLimit = $row['mime_type'] === 'application/pdf' ? GROUP_ATTACHMENT_LEGACY_PDF_BYTES : GROUP_ATTACHMENT_IMAGE_BYTES;
                if ((int)$size !== (int)$row['size_bytes'] || (int)$size < 1 || (int)$size > $readLimit) throw new InterestGroupUploadUnavailableException('Attachment content is unavailable. Contact the team.');
                $q = $pdo->prepare('SELECT content FROM interest_group_attachment_contents WHERE attachment_id=?');
                $q->execute([$attachmentId]); $bytes = $q->fetchColumn();
                if (is_resource($bytes)) $bytes = stream_get_contents($bytes, $readLimit + 1);
                if (!is_string($bytes) || strlen($bytes) !== (int)$size) throw new InterestGroupUploadUnavailableException('Attachment content is unavailable. Contact the team.');
                // Keep the controller's metadata/handle API without retaining bytes on disk.
                $handle = fopen('php://memory', 'w+b');
                if (!$handle || fwrite($handle, $bytes) !== (int)$size || !rewind($handle)) throw new InterestGroupUploadUnavailableException('Unable to read attachment content.');
                unset($bytes);
            }
        }
        if (!$stored) {
            // Records from migration 051 remain readable without copying/deleting their files.
            $path = interestGroupUploadRoot().'/'.$row['storage_key'];
            if (is_link($path) || !is_file($path) || filesize($path) !== (int)$row['size_bytes']) throw new InterestGroupUploadUnavailableException('Attachment file is unavailable. Contact the team.');
            $handle = fopen($path, 'rb');
            if (!$handle) throw new InterestGroupUploadUnavailableException('Unable to read the attachment file.');
        }
        $pdo->commit();
        return ['metadata'=>interestGroupAttachmentMetadata($row), 'handle'=>$handle];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); if (isset($handle) && is_resource($handle)) fclose($handle); throw $e; }
}
function interestGroupAttachmentDisposition(array $metadata): string
{
    $name = interestGroupAttachmentFilename($metadata['filename']);
    $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
    return ($metadata['kind'] === 'image' ? 'inline' : 'attachment').'; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($name);
}
