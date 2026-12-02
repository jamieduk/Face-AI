<?php
declare(strict_types=1);

require __DIR__ . '/../lib.php';

face_session_start();
$username=face_current_username();
$action=(string) ($_GET['action'] ?? 'info');

if ($action === 'file') {
    face_sandbox_file(
        $username,
        (string) ($_GET['run'] ?? ''),
        (string) ($_GET['name'] ?? '')
    );
}

if ($action === 'info') {
    $info=face_sandbox_python_info();
    face_json_out([
        'ok' => true,
        'sandboxed' => (bool) $info['sandboxed'],
        'python' => basename((string) $info['python']),
        'timeout' => face_sandbox_cfg_int('SANDBOX_TIMEOUT', 20, 5, 60),
    ]);
}

if ($action !== 'run') {
    face_json_out(['error' => 'Unknown sandbox action.'], 400);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    face_json_out(['error' => 'Use POST.'], 405);
}
face_require_csrf();

$input=face_json_in();
if ($input === [] && $_POST !== []) {
    $input=$_POST;
}
$code=(string) ($input['code'] ?? '');
$result=face_sandbox_run($username, $code);
if (isset($result['error'])) {
    face_json_out($result, 400);
}
face_json_out($result);
