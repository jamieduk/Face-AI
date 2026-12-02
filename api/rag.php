<?php
declare(strict_types=1);

require __DIR__ . '/../lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    face_json_out(['error' => 'Use POST.'], 405);
}

face_session_start();
face_require_csrf();
$username=face_current_username();
$input=face_json_in();
$action=(string) ($input['action'] ?? 'list');

if ($action === 'list') {
    face_json_out([
        'ok' => true,
        'docs' => face_rag_public_index($username),
        'provider' => cfg('EMBED_PROVIDER', 'auto'),
        'maxFileMb' => max(1, (int) cfg('RAG_MAX_FILE_MB', '4')),
    ]);
}

if ($action === 'upload') {
    $name=trim((string) ($input['name'] ?? 'document.txt'));
    $name=basename($name);
    if ($name === '') {
        $name='document.txt';
    }
    $encoded=(string) ($input['data'] ?? '');
    if ($encoded === '') {
        face_json_out(['error' => 'No file data received.'], 400);
    }
    if (str_contains($encoded, ',')) {
        $encoded=substr($encoded, strpos($encoded, ',') + 1);
    }
    $encoded=(string) preg_replace('/\s+/', '', $encoded);
    $data=base64_decode($encoded, true);
    if ($data === false) {
        face_json_out(['error' => 'Could not decode the upload.'], 400);
    }
    $maxMb=max(1, (int) cfg('RAG_MAX_FILE_MB', '4'));
    if (strlen($data) > $maxMb * 1024 * 1024) {
        face_json_out(['error' => 'File is too large. Limit is ' . $maxMb . ' MB.'], 400);
    }
    $ext=strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $tmpBase=tempnam(sys_get_temp_dir(), 'face_rag_');
    if ($tmpBase === false) {
        face_json_out(['error' => 'Could not create a temporary file.'], 500);
    }
    $tmp=$tmpBase . ($ext !== '' ? '.' . $ext : '');
    @unlink($tmpBase);
    if (@file_put_contents($tmp, $data) === false) {
        face_json_out(['error' => 'Could not write the upload.'], 500);
    }
    [$text, $error]=face_rag_extract_text($tmp, $name);
    @unlink($tmp);
    if ($error !== '') {
        face_json_out(['error' => $error], 400);
    }
    $result=face_rag_add($username, $name, $text);
    if (isset($result['error'])) {
        face_json_out(['error' => (string) $result['error']], 500);
    }
    face_json_out([
        'ok' => true,
        'docs' => face_rag_public_index($username),
        'document' => $result['document'] ?? null,
    ]);
}

if ($action === 'delete') {
    $id=(string) ($input['id'] ?? '');
    face_rag_delete($username, $id);
    face_json_out(['ok' => true, 'docs' => face_rag_public_index($username)]);
}

if ($action === 'search') {
    $query=trim((string) ($input['query'] ?? ''));
    if ($query === '') {
        face_json_out(['error' => 'Give me something to search for.'], 400);
    }
    face_json_out([
        'ok' => true,
        'hits' => face_rag_search($username, $query, 8),
    ]);
}

if ($action === 'info') {
    face_json_out([
        'ok' => true,
        'docs' => face_rag_public_index($username),
        'provider' => cfg('EMBED_PROVIDER', 'auto'),
        'ollamaModel' => cfg('OLLAMA_EMBED_MODEL', 'nomic-embed-text:latest'),
        'maxFileMb' => max(1, (int) cfg('RAG_MAX_FILE_MB', '4')),
    ]);
}

face_json_out(['error' => 'Unknown RAG action.'], 400);
