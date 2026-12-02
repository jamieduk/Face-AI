<?php
declare(strict_types=1);

require __DIR__ . '/../lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    face_json_out(['error' => 'Use POST.'], 405);
}

$input = face_json_in();
$text = face_clean_text((string) ($input['text'] ?? ''), 4000);
if ($text === '') {
    face_json_out(['error' => 'Nothing to say.'], 400);
}

$piper = cfg('PIPER_PATH', '/home/jay/Documents/Apps/ai-voice-chat/piper-venv/bin/piper');
if (!is_file($piper) || !is_executable($piper)) {
    face_json_out(['error' => 'Piper executable not found at ' . $piper], 500);
}

$voice = face_resolve_voice(isset($input['voice']) ? (string) $input['voice'] : null);
if (!is_file($voice)) {
    face_json_out(['error' => 'Voice model not found.'], 500);
}

$speed = (float) ($input['speed'] ?? 1.0);
$speed = max(0.5, min(2.5, $speed));

$volume = (float) ($input['volume'] ?? 1.0);
$volume = max(0.0, min(3.0, $volume));

$sentenceSilence = (float) ($input['sentence_silence'] ?? 0.15);
$sentenceSilence = max(0.0, min(2.0, $sentenceSilence));

$outFile = tempnam(sys_get_temp_dir(), 'face_tts_');
if ($outFile === false) {
    face_json_out(['error' => 'Could not create a temp file.'], 500);
}
@unlink($outFile);
$wavFile = $outFile . '.wav';

$command = [
    $piper,
    '--model', $voice,
    '--output_file', $wavFile,
    '--length_scale', number_format($speed, 3, '.', ''),
    '--volume', number_format($volume, 3, '.', ''),
    '--sentence_silence', number_format($sentenceSilence, 3, '.', ''),
];

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

$process = @proc_open($command, $descriptors, $pipes);
if (!is_resource($process)) {
    face_json_out(['error' => 'Could not start Piper.'], 500);
}

fwrite($pipes[0], $text);
fclose($pipes[0]);
stream_get_contents($pipes[1]);
fclose($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[2]);
$exit = proc_close($process);

if ($exit !== 0 || !is_file($wavFile) || filesize($wavFile) < 44) {
    @unlink($wavFile);
    face_json_out(['error' => 'Piper failed to synthesise speech.', 'detail' => trim((string) $stderr)], 500);
}

$audio = file_get_contents($wavFile);
@unlink($wavFile);
if (!is_string($audio) || $audio === '') {
    face_json_out(['error' => 'Piper produced no audio.'], 500);
}

http_response_code(200);
header('Content-Type: audio/wav');
header('Content-Length: ' . strlen($audio));
header('Cache-Control: no-store');
header('X-Voice: ' . basename($voice));
echo $audio;
