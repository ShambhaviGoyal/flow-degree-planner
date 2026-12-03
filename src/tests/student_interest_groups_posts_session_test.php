<?php
$postsController = realpath(__DIR__ . '/../backend/controllers/interest-groups/posts.php');
$groupsController = realpath(__DIR__ . '/../backend/controllers/interest-groups/groups.php');
$membersController = realpath(__DIR__ . '/../backend/controllers/interest-groups/members.php');
$rolesController = realpath(__DIR__ . '/../backend/controllers/interest-groups/member-roles.php');
$student = ['user_id' => 7, 'role' => 'student', 'interest_groups_csrf' => 'test-token'];
$cases = [
    [$postsController, 'GET', [], [], '', 401],
    [$postsController, 'POST', [], [], '', 401],
    [$postsController, 'GET', ['user_id' => 7, 'role' => 'advisor'], [], '', 403],
    [$postsController, 'POST', ['user_id' => 7, 'role' => 'advisor'], [], '', 403],
    [$postsController, 'PUT', $student, [], '', 405],
    [$postsController, 'POST', $student, [], '', 403],
    [$postsController, 'POST', $student, [], 'wrong', 403],
    [$postsController, 'GET', $student, [], '', 400],
    [$postsController, 'GET', $student, ['group_id' => '0'], '', 400],
    [$groupsController, 'GET', $student, ['group_id' => 'abc'], '', 400],
    [$membersController, 'GET', [], ['group_id' => '1'], '', 401],
    [$membersController, 'GET', ['user_id' => 7, 'role' => 'advisor'], ['group_id' => '1'], '', 403],
    [$membersController, 'POST', $student, ['group_id' => '1'], '', 405],
    [$membersController, 'GET', $student, [], '', 400],
    [$membersController, 'GET', $student, ['group_id' => '0'], '', 400],
    [$membersController, 'GET', $student, ['group_id' => 'abc'], '', 400],
    [$membersController, 'GET', $student, ['group_id' => ['1']], '', 400],
    [$rolesController, 'GET', $student, [], '', 405],
    [$rolesController, 'POST', [], [], '', 401],
    [$rolesController, 'POST', ['user_id' => 7, 'role' => 'advisor'], [], '', 403],
    [$rolesController, 'POST', $student, [], '', 403],
    [$rolesController, 'POST', $student, [], 'wrong', 403],
    [$rolesController, 'POST', $student, [], 'test-token', 400],
];
foreach (['PATCH', 'DELETE'] as $method) {
    $cases[] = [$postsController, $method, [], [], '', 401];
    $cases[] = [$postsController, $method, ['user_id' => 7, 'role' => 'advisor'], [], '', 403];
    $cases[] = [$postsController, $method, $student, [], '', 403];
    $cases[] = [$postsController, $method, $student, [], 'wrong', 403];
    $cases[] = [$postsController, $method, $student, [], 'test-token', 422];
    foreach ([null, 0, -1, [], 'abc'] as $id) {
        $cases[] = [$postsController, $method, $student, [], 'test-token', 400,
            ['group_id' => $id, 'post_id' => 1, 'body' => 'valid']];
        $cases[] = [$postsController, $method, $student, [], 'test-token', 400,
            ['group_id' => 1, 'post_id' => $id, 'body' => 'valid']];
    }
    if ($method === 'PATCH') foreach (['', " \n\t", str_repeat('x', 2001)] as $body) {
        $cases[] = [$postsController, $method, $student, [], 'test-token', 422,
            ['group_id' => 1, 'post_id' => 1, 'body' => $body]];
    }
}
foreach (['PATCH', 'DELETE'] as $method) {
    $cases[] = [$groupsController, $method, [], [], '', 401];
    $cases[] = [$groupsController, $method, ['user_id'=>7,'role'=>'advisor'], [], '', 403];
    $cases[] = [$groupsController, $method, $student, [], '', 403];
    $cases[] = [$groupsController, $method, $student, [], 'wrong', 403];
    $cases[] = [$groupsController, $method, $student, [], 'test-token', 422];
    foreach ([null, 0, -1, [], true, 'abc', 2147483648] as $id) {
        $cases[] = [$groupsController, $method, $student, [], 'test-token', 400, ['group_id'=>$id,'version'=>1]];
        $cases[] = [$groupsController, $method, $student, [], 'test-token', 400, ['group_id'=>1,'version'=>$id]];
    }
}
// New endpoints retain the same session/role/CSRF/input guard contract.
foreach (['post-comments.php' => ['GET', 'POST'], 'post-likes.php' => ['GET', 'PUT', 'DELETE']] as $file => $methods) {
    $controller = realpath(__DIR__ . '/../backend/controllers/interest-groups/' . $file);
    $cases[] = [$controller, 'PATCH', $student, [], '', 405];
    foreach ($methods as $method) {
        $cases[] = [$controller, $method, [], [], '', 401];
        $cases[] = [$controller, $method, ['user_id' => 7, 'role' => 'advisor'], [], '', 403];
        if ($method === 'GET') {
            foreach ([[], ['group_id' => 42], ['group_id' => 42, 'post_id' => 0], ['group_id' => [], 'post_id' => 7]] as $query) {
                $cases[] = [$controller, $method, $student, $query, '', 400];
            }
        } else {
            $cases[] = [$controller, $method, $student, [], '', 403];
            $cases[] = [$controller, $method, $student, [], 'wrong', 403];
            $cases[] = [$controller, $method, $student, [], 'test-token', 422];
            foreach ([null, 0, -1, [], true, 'abc'] as $id) {
                $cases[] = [$controller, $method, $student, [], 'test-token', 400,
                    ['group_id' => $id, 'post_id' => 7, 'body' => 'valid', 'request_key' => 'key']];
                $cases[] = [$controller, $method, $student, [], 'test-token', 400,
                    ['group_id' => 42, 'post_id' => $id, 'body' => 'valid', 'request_key' => 'key']];
            }
            if ($file === 'post-comments.php') {
                foreach ([null, [], '', " \n\t", 123, str_repeat('é', 2001)] as $body) {
                    $cases[] = [$controller, $method, $student, [], 'test-token', 422,
                        ['group_id' => 42, 'post_id' => 7, 'body' => $body, 'request_key' => 'key']];
                }
                foreach ([null, '', [], 'bad space', str_repeat('a', 65)] as $key) {
                    $cases[] = [$controller, $method, $student, [], 'test-token', 422,
                        ['group_id' => 42, 'post_id' => 7, 'body' => 'valid', 'request_key' => $key]];
                }
            }
        }
    }
}
// Visibility creation input must fail before database access; CSRF still precedes it.
foreach ([null, '', 'public', [], true] as $visibility) {
    $payload = ['group_name' => 'Visibility fixture', 'interest_name' => 'Testing', 'visibility' => $visibility];
    $cases[] = [$groupsController, 'POST', $student, [], 'test-token', 422, $payload];
    $cases[] = [$groupsController, 'POST', $student, [], '', 403, $payload];
}
$membershipController = realpath(__DIR__.'/../backend/controllers/interest-groups/memberships.php');
foreach ([['user_id'=>7,'role'=>'advisor'], []] as $identity) $cases[]=[$membershipController,'POST',$identity,[],'test-token',isset($identity['user_id'])?403:401,['action'=>'request','group_id'=>1]];
$cases[]=[$membershipController,'POST',$student,[],'',403,['action'=>'request','group_id'=>1]];
foreach ([['action'=>'approve','group_id'=>1],['action'=>'request','group_id'=>0],['action'=>'request','group_id'=>[]]] as $payload) $cases[]=[$membershipController,'POST',$student,[],'test-token',400,$payload];
$approvalController=realpath(__DIR__.'/../backend/controllers/interest-groups/membership-requests.php');
foreach (['GET','POST'] as $method) {
 $cases[]=[$approvalController,$method,[],[],'',401];
 $cases[]=[$approvalController,$method,['user_id'=>7,'role'=>'advisor'],[],'',403];
}
$cases[]=[$approvalController,'POST',$student,[],'',403];
$cases[]=[$approvalController,'GET',$student,['group_id'=>'bad'],'',400];
$cases[]=[$approvalController,'POST',$student,[],'test-token',400,['group_id'=>1,'student_id'=>0]];
$commentActions=realpath(__DIR__.'/../backend/controllers/interest-groups/comment-actions.php');
$cases[]=[$commentActions,'POST',[],[],'',401];
$cases[]=[$commentActions,'POST',['user_id'=>7,'role'=>'advisor'],[],'',403];
$cases[]=[$commentActions,'POST',$student,[],'',403];
$cases[]=[$commentActions,'POST',$student,[],'test-token',400,['group_id'=>1,'post_id'=>1,'comment_id'=>0,'action'=>'like']];
$cases[]=[$commentActions,'POST',$student,[],'test-token',422,['group_id'=>1,'post_id'=>1,'comment_id'=>1,'action'=>'edit','body'=>' ']];
$failures = 0;
foreach ($cases as $case) {
    [$controller, $method, $session, $query, $token, $expected] = $case;
    $input = isset($case[6]) ? json_encode($case[6]) : '';
    // Supply php://input to controller subprocesses without a server or shared database.
    $inputCode = '$GLOBALS["testInput"]=' . var_export($input, true) . ';'
        . 'class PostInputStream { public $context; private $offset=0;'
        . 'function stream_open($p,$m,$o,&$opened){return true;}'
        . 'function stream_read($count){$s=substr($GLOBALS["testInput"],$this->offset,$count);$this->offset+=strlen($s);return $s;}'
        . 'function stream_eof(){return $this->offset>=strlen($GLOBALS["testInput"]);}'
        . 'function stream_stat(){return [];}}'
        . 'stream_wrapper_unregister("php");stream_wrapper_register("php","PostInputStream");';
    $code = 'session_start(); $_SESSION=' . var_export($session, true)
        . '; $_SERVER["REQUEST_METHOD"]=' . var_export($method, true)
        . '; $_SERVER["HTTP_X_CSRF_TOKEN"]=' . var_export($token, true)
        . '; $_GET=' . var_export($query, true) . ';'
        . $inputCode
        . 'register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();}); require '
        . var_export($controller, true) . ';';
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' -d '
        . escapeshellarg('session.save_path=' . sys_get_temp_dir()) . ' -r '
        . escapeshellarg($code), $lines, $exit);
    $parts = explode("\nSTATUS:", implode("\n", $lines));
    $body = json_decode($parts[0], true);
    $ok = $exit === 0 && (int)($parts[1] ?? 0) === $expected
        && ($body['success'] ?? null) === false && is_string($body['message'] ?? null);
    echo ($ok ? '[PASS] ' : '[FAIL] ') . basename($controller) . " $method guard returns $expected\n";
    $failures += !$ok;
}
exit($failures ? 1 : 0);
