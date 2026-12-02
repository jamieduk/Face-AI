<?php
declare(strict_types=1);

require __DIR__ . '/../lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    face_json_out(['error' => 'Use POST.'], 405);
}

$upload = $_FILES['audio'] ?? $_FILES['file'] ?? null;
if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $code = is_array($upload) ? (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
    $message = match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Recording is too large. Increase upload_max_filesize.',
        UPLOAD_ERR_NO_FILE => 'No audio was uploaded.',
        default => 'Audio upload failed (code ' . $code . ').',
    };
    face_json_out(['error' => $message], 400);
}

$tmp = (string) $upload['tmp_name'];
if ($tmp === '' || !is_uploaded_file($tmp)) {
    face_json_out(['error' => 'Invalid upload.'], 400);
}

$size = (int) ($upload['size'] ?? 0);
if ($size <= 0 || $size > 40 * 1024 * 1024) {
    face_json_out(['error' => 'Recording is empty or too large.'], 400);
}

$audio = file_get_contents($tmp);
if (!is_string($audio) || $audio === '') {
    face_json_out(['error' => 'Could not read the uploaded audio.'], 400);
}

$name = (string) ($upload['name'] ?? 'audio.webm');
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
if (!in_array($ext, ['webm', 'wav', 'ogg', 'mp3', 'm4a', 'mp4', 'flac'], true)) {
    $ext = 'webm';
}
$mime = match ($ext) {
    'wav' => 'audio/wav',
    'ogg' => 'audio/ogg',
    'mp3' => 'audio/mpeg',
    'm4a', 'mp4' => 'audio/mp4',
    'flac' => 'audio/flac',
    default => 'audio/webm',
};

$endpoint = face_whisper_endpoint();
$override = trim((string) ($_POST['endpoint'] ?? ''));
if ($override !== '' && preg_match('#^https?://#i', $override)) {
    $endpoint = $override;
}

$response = face_post_multipart(
    $endpoint,
    'file',
    'recording.' . $ext,
    $mime,
    $audio,
    ['response_format' => 'json', 'language' => 'en'],
    120
);

if ($response['status'] === 200 && $response['body'] !== '') {
    $json = json_decode($response['body'], true);
    $text = '';
    if (is_array($json)) {
        $text = (string) ($json['text'] ?? '');
    }
    $text = face_clean_text($text, 4000);
    face_json_out(['text' => $text, 'engine' => 'whisper-server']);
}

// Whisper server not reachable: fall back to whisper-cli if a binary + model exist.
$text = face_whisper_cli($audio, $ext);
if ($text !== null) {
    face_json_out(['text' => face_clean_text($text, 4000), 'engine' => 'whisper-cli']);
}

face_json_out([
    'error' => 'Whisper is not reachable. Start whisper-server on ' . $endpoint . ' or check WHISPER_PATH/WHISPER_MODEL.',
    'status' => $response['status'],
], 502);

/**
 * Last-resort transcription through whisper-cli. Returns null on failure.
 */
function face_whisper_cli(string $audio, string $ext): ?string
{
    $bin = cfg('WHISPER_PATH', '');
    $model = cfg('WHISPER_MODEL', '');
    if ($bin === '' || !is_file($bin) || $model === '' || !is_file($model)) {
        return null;
    }

    $src = tempnam(sys_get_temp_dir(), 'face_stt_');
    if ($src === false) {
        return null;
    }
    $srcFile = $src . '.' . $ext;
    @unlink($src);
    file_put_contents($srcFile, $audio);

    $wavFile = $srcFile . '.wav';
    $ffmpegArgs = ['ffmpeg', '-y', '-i', $srcFile, '-ar', '16000', '-ac', '1', '-c:a', 'pcm_s16le', $wavFile];
    $ok = face_run_process($ffmpegArgs);
    if (!$ok || !is_file($wavFile)) {
        @unlink($srcFile);
        return null;
    }

    $result = face_run_process([$bin, '-m', $model, '-l', 'en', '-nt', $wavFile], true);
    @unlink($srcFile);
    @unlink($wavFile);
    if ($result === null) {
        return null;
    }

    $lines = array_filter(array_map('trim', explode("\n", $result)), static function (string $line): bool {
        return $line !== '' && !str_starts_with($line, '[') && !str_starts_with($line, 'whisper_') && !str_starts_with($line, 'main:');
    });
    return implode(' ', $lines);
}

/**
 * @param list<string> $command
 */
function face_run_process(array $command, bool $captureStdout = false): string|bool|null
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => $captureStdout ? ['pipe', 'w'] : ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = @proc_open($command, $descriptors, $pipes);
    if (!is_resource($process)) {
        return null;
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exit = proc_close($process);

    if ($captureStdout) {
        return $exit === 0 ? (string) $stdout : null;
    }
    return $exit === 0;
}
