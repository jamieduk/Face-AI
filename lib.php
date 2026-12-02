<?php
declare(strict_types=1);

/**
 * Shared helpers for the PHP Face app.
 * Loads .env, exposes config lookups, voice resolution and small HTTP helpers.
 */

function face_load_env(): void
{
    static $loaded=false;
    if ($loaded) {
        return;
    }
    $loaded=true;

    $file='';
    foreach ([__DIR__ . '/env.php', __DIR__ . '/.env'] as $candidate) {
        if (is_file($candidate)) {
            $file=$candidate;
            break;
        }
    }
    if ($file === '') {
        return;
    }

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line=trim($line);
        if (str_starts_with($line, '<?php')) {
            continue;
        }
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value]=explode('=', $line, 2);
        $key=trim($key);
        $value=trim($value);
        if ($key === '') {
            continue;
        }
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value=substr($value, 1, -1);
        }
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key]=$value;
        }
    }
}

function cfg(string $key, string $default=''): string
{
    face_load_env();
    $value=getenv($key);
    if ($value === false || $value === '') {
        $value=$_ENV[$key] ?? null;
    }
    return ($value === null || $value === '') ? $default : (string) $value;
}

function face_json_out(mixed $data, int $status=200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function face_json_in(): array
{
    $raw=file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        return [];
    }
    $decoded=json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function face_default_voice(): string
{
    return cfg('PIPER_VOICE', '/home/jay/Documents/Apps/ai-voice-chat/voices/en_GB-alba-medium.onnx');
}

function face_voices_dir(): string
{
    $configured=cfg('PIPER_VOICES_DIR', '');
    if ($configured !== '' && is_dir($configured)) {
        return rtrim($configured, '/');
    }
    return dirname(face_default_voice());
}

/**
 * Resolve a requested voice filename to a real, safe path inside the voices dir.
 * Falls back to the configured default voice when the request is invalid.
 */
function face_resolve_voice(?string $requested): string
{
    $default=face_default_voice();
    if ($requested === null || trim($requested) === '') {
        return $default;
    }

    $name=basename(trim($requested));
    if ($name === '' || str_contains($name, '..')) {
        return $default;
    }

    $dir=face_voices_dir();
    $candidates=[$dir . '/' . $name];
    if (!str_ends_with(strtolower($name), '.onnx')) {
        $candidates[]=$dir . '/' . $name . '.onnx';
    }

    foreach ($candidates as $candidate) {
        $real=realpath($candidate);
        $realDir=realpath($dir);
        if ($real !== false && $realDir !== false && str_starts_with($real, $realDir . DIRECTORY_SEPARATOR) && is_file($real)) {
            return $real;
        }
    }

    return $default;
}

function face_list_voices(): array
{
    $dir=face_voices_dir();
    $default=basename(face_default_voice());
    $voices=[];

    foreach (glob($dir . '/*.onnx') ?: [] as $path) {
        $file=basename($path);
        $id=preg_replace('/\.onnx$/i', '', $file) ?? $file;
        $label=str_replace(['_', '-'], [' ', ' '], $id);
        $label=ucwords(trim($label));
        $voices[]=[
            'id' => $file,
            'label' => $label,
            'default' => $file === $default,
        ];
    }

    usort($voices, static fn(array $a, array $b): int => strcmp($a['label'], $b['label']));
    return $voices;
}

/**
 * Whisper server endpoint (default derived from the configured port).
 */
function face_whisper_endpoint(): string
{
    $configured=cfg('WHISPER_ENDPOINT', '');
    if ($configured !== '') {
        return $configured;
    }
    $host=cfg('WHISPER_HOST', '127.0.0.1');
    $port=cfg('WHISPER_SERVER_PORT', '8182');
    return "http://{$host}:{$port}/inference";
}

/**
 * Stable OpenCode session id so conversations keep continuity across requests.
 */
function face_opencode_session(): string
{
    $configured=cfg('OPENCODE_SESSION_ID', '0');
    if ($configured !== '' && $configured !== '0') {
        return $configured;
    }

    $file=__DIR__ . '/.face_opencode_session';
    if (is_file($file)) {
        $existing=trim((string) file_get_contents($file));
        if ($existing !== '') {
            return $existing;
        }
    }

    try {
        $id='face-' . bin2hex(random_bytes(12));
        file_put_contents($file, $id);
        return $id;
    } catch (Throwable) {
        return 'face-default-session';
    }
}

/**
 * Minimal HTTP POST helper that works without the curl extension.
 *
 * @param array<string,string> $headers
 * @return array{status:int, body:string}
 */
function face_http_post(string $url, string $body, array $headers=[], int $timeout=60): array
{
    $headerLines=[];
    foreach ($headers as $key => $value) {
        $headerLines[]=$key . ': ' . $value;
    }
    $headerLines[]='Content-Length: ' . strlen($body);

    $context=stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headerLines),
            'content' => $body,
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 0,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $response=@file_get_contents($url, false, $context);
    $status=0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status=(int) $m[1];
        }
    }

    return [
        'status' => $status,
        'body' => is_string($response) ? $response : '',
    ];
}

/**
 * Forward an uploaded audio file to whisper.cpp's /inference endpoint.
 *
 * @param array<string,string> $fields extra multipart fields
 * @return array{status:int, body:string}
 */
function face_post_multipart(string $url, string $field, string $filename, string $mime, string $data, array $fields=[], int $timeout=120): array
{
    $boundary='----FaceBoundary' . bin2hex(random_bytes(12));
    $body='';

    foreach ($fields as $name => $value) {
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Disposition: form-data; name=\"{$name}\"\r\n\r\n";
        $body .= $value . "\r\n";
    }

    $body .= "--{$boundary}\r\n";
    $body .= "Content-Disposition: form-data; name=\"{$field}\"; filename=\"{$filename}\"\r\n";
    $body .= "Content-Type: {$mime}\r\n\r\n";
    $body .= $data . "\r\n";
    $body .= "--{$boundary}--\r\n";

    return face_http_post(
        $url,
        $body,
        ['Content-Type' => 'multipart/form-data; boundary=' . $boundary],
        $timeout
    );
}

function face_clean_text(string $text, int $maxLength): string
{
    $text=str_replace("\u{00A0}", ' ', $text);
    $text=preg_replace('/\s+/u', ' ', $text) ?? $text;
    $text=trim($text);
    if (mb_strlen($text) > $maxLength) {
        $text=mb_substr($text, 0, $maxLength);
    }
    return $text;
}

/* -------------------------------------------------------------------------
 * Sessions, profiles and private per-user data (Agent Mode)
 * ---------------------------------------------------------------------- */

const FACE_DATA_PREFIX = "<?php exit; ?>\n";

function face_session_start(): void
{
    static $started=false;
    if ($started) {
        return;
    }
    $started=true;
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_name('FACESESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    @session_start();
}

function face_valid_username(string $username): bool
{
    return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,31}$/', $username);
}

function face_current_username(): string
{
    face_session_start();
    $username=(string) ($_SESSION['username'] ?? '');
    if (!face_valid_username($username)) {
        $username='guest-' . strtolower(bin2hex(random_bytes(4)));
        $_SESSION['username']=$username;
    }
    return $username;
}

function face_set_username(string $username): ?string
{
    $username=trim($username);
    if (!face_valid_username($username)) {
        return null;
    }
    face_session_start();
    $_SESSION['username']=$username;
    return $username;
}

function face_csrf_token(): string
{
    face_session_start();
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf']=bin2hex(random_bytes(24));
    }
    return (string) $_SESSION['csrf'];
}

function face_require_csrf(): void
{
    face_session_start();
    $token=(string) ($_SERVER['HTTP_X_FACE_CSRF'] ?? ($_POST['csrf'] ?? ''));
    $expected=(string) ($_SESSION['csrf'] ?? '');
    if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
        face_json_out(['error' => 'Invalid or missing security token. Refresh the page and try again.'], 403);
    }
}

function face_data_root(): string
{
    $root=__DIR__ . '/data';
    if (!is_dir($root)) {
        @mkdir($root, 0775, true);
        @chmod($root, 0775);
    }
    $guard=$root . '/index.php';
    if (!is_file($guard)) {
        @file_put_contents($guard, "<?php http_response_code(403); exit;\n");
    }
    return $root;
}

function face_user_dir(string $username): string
{
    if (!face_valid_username($username)) {
        $username='guest';
    }
    $usersRoot=face_data_root() . '/users';
    if (!is_dir($usersRoot)) {
        @mkdir($usersRoot, 0775, true);
        @chmod($usersRoot, 0775);
    }
    $usersGuard=$usersRoot . '/index.php';
    if (!is_file($usersGuard)) {
        @file_put_contents($usersGuard, "<?php http_response_code(403); exit;\n");
    }
    $dir=$usersRoot . '/' . $username;
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
        @chmod($dir, 0775);
    }
    $guard=$dir . '/index.php';
    if (!is_file($guard)) {
        @file_put_contents($guard, "<?php http_response_code(403); exit;\n");
    }
    return $dir;
}

function face_data_file(string $username, string $name): string
{
    $name=preg_replace('/[^a-z0-9_-]/i', '', $name) ?: 'data';
    return face_user_dir($username) . '/' . $name . '.php';
}

function face_data_read(string $username, string $name, array $default=[]): array
{
    $file=face_data_file($username, $name);
    if (!is_file($file)) {
        return $default;
    }
    $raw=@file_get_contents($file);
    if (!is_string($raw) || $raw === '') {
        return $default;
    }
    $payload=str_starts_with($raw, FACE_DATA_PREFIX) ? substr($raw, strlen(FACE_DATA_PREFIX)) : $raw;
    $decoded=base64_decode($payload, true);
    if ($decoded === false) {
        return $default;
    }
    $data=json_decode($decoded, true);
    return is_array($data) ? $data : $default;
}

function face_data_write(string $username, string $name, array $data): bool
{
    $file=face_data_file($username, $name);
    $json=json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($json)) {
        return false;
    }
    $payload=FACE_DATA_PREFIX . base64_encode($json);
    $tmp=$file . '.' . bin2hex(random_bytes(6)) . '.tmp.php';
    if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0660);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    @chmod($file, 0660);
    return true;
}

/**
 * Atomically mutate a JSON store. The callback receives the current array and
 * may return a replacement array. Returns the array that was saved.
 */
function face_data_update(string $username, string $name, callable $mutator, array $default=[]): array
{
    $lockPath=face_user_dir($username) . '/.lock';
    $lock=@fopen($lockPath, 'c');
    if (is_resource($lock)) {
        @flock($lock, LOCK_EX);
    }
    $data=face_data_read($username, $name, $default);
    $result=$mutator($data);
    if (is_array($result)) {
        $data=$result;
    }
    face_data_write($username, $name, $data);
    if (is_resource($lock)) {
        @flock($lock, LOCK_UN);
        @fclose($lock);
    }
    return $data;
}

function face_new_id(): string
{
    return bin2hex(random_bytes(8));
}

function face_now_iso(): string
{
    return gmdate('c');
}

function face_default_profile(string $username=''): array
{
    return [
        'username' => $username,
        'name' => '',
        'location' => '',
        'currency' => 'GBP',
        'ebaySite' => 'ebay.co.uk',
        'ebayExclusions' => '-broken -faulty',
        'timezone' => 'Europe/London',
    ];
}

function face_user_profile(string $username): array
{
    $saved=face_data_read($username, 'profile', []);
    return array_merge(face_default_profile($username), array_intersect_key($saved, face_default_profile($username)));
}

function face_ebay_sites(): array
{
    return [
        'ebay.co.uk' => 'eBay UK',
        'ebay.com' => 'eBay US',
        'ebay.de' => 'eBay Germany',
        'ebay.com.au' => 'eBay Australia',
        'ebay.ca' => 'eBay Canada',
        'ebay.ie' => 'eBay Ireland',
        'ebay.fr' => 'eBay France',
        'ebay.it' => 'eBay Italy',
        'ebay.es' => 'eBay Spain',
    ];
}

/**
 * Build an eBay search URL from a natural-language-ish query.
 * Supports "buy it now"/"bin", "cheapest", condition words and negative filters.
 */
function face_ebay_url(string $raw, array $options=[]): string
{
    $query=trim($raw);
    $bin=!empty($options['buyItNow']);
    $cheapest=!empty($options['cheapest']);
    $condition=mb_strtolower(trim((string) ($options['condition'] ?? '')));
    $site=trim((string) ($options['site'] ?? 'ebay.co.uk'));
    if (!array_key_exists($site, face_ebay_sites())) {
        $site='ebay.co.uk';
    }

    if (preg_match('/(?:^|\s)(?:buy\s*it\s*now|bin)(?=\s|$)/iu', $query)) {
        $bin=true;
        $query=(string) preg_replace('/(?:^|\s)(?:buy\s*it\s*now|bin)(?=\s|$)/iu', ' ', $query);
    }
    if (preg_match('/(?:^|\s)(?:cheapest|lowest\s+price|price\s+lowest)(?=\s|$)/iu', $query)) {
        $cheapest=true;
        $query=(string) preg_replace('/(?:^|\s)(?:cheapest|lowest\s+price|price\s+lowest)(?=\s|$)/iu', ' ', $query);
    }

    $query=(string) preg_replace('/\b(?:on\s+)?ebay\b/iu', ' ', $query);
    $query=(string) preg_replace('/\b(?:please|search|find|for\s+me|item|items)\b/iu', ' ', $query);
    $query=trim((string) preg_replace('/\s+/u', ' ', $query));

    $exclusions=trim((string) ($options['exclusions'] ?? ''));
    if ($exclusions !== '') {
        foreach (preg_split('/\s+/', $exclusions) ?: [] as $term) {
            $term=trim($term);
            if ($term === '') {
                continue;
            }
            if (!preg_match('/(?:^|\s)' . preg_quote($term, '/') . '(?=\s|$)/iu', $query)) {
                $query .= ' ' . $term;
            }
        }
        $query=trim((string) preg_replace('/\s+/u', ' ', $query));
    }

    $params=['_nkw' => $query, '_sacat' => '0'];
    if ($bin) {
        $params['LH_BIN']='1';
    }
    if ($cheapest) {
        $params['_sop']='15';
    }
    $conditions=[
        'new' => '1000',
        'open box' => '1500',
        'openbox' => '1500',
        'refurb' => '2500',
        'refurbished' => '2500',
        'used' => '3000',
    ];
    if ($condition !== '') {
        $params['LH_ItemCondition']=$conditions[$condition] ?? $condition;
    }
    if (!empty($options['ukOnly'])) {
        $params['LH_PrefLoc']='1';
    }

    return 'https://www.' . $site . '/sch/i.html?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function face_agent_context(string $username): string
{
    $profile=face_user_profile($username);
    $notes=face_data_read($username, 'notes', []);
    $tasks=face_data_read($username, 'tasks', []);
    $memory=face_data_read($username, 'memory', []);
    $wishlist=face_data_read($username, 'wishlist', []);

    $clean=static function (mixed $value): string {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    };
    $collect=static function (array $items, string $key, int $limit) use ($clean): array {
        $out=[];
        foreach (array_slice($items, -$limit) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $value=$clean($item[$key] ?? '');
            if ($value !== '') {
                $out[]=$value;
            }
        }
        return $out;
    };

    $lines=[];
    $lines[]='Saved profile: name=' . ($clean($profile['name']) ?: 'not set')
        . '; username=' . $clean($profile['username'])
        . '; location=' . ($clean($profile['location']) ?: 'not set')
        . '; currency=' . ($clean($profile['currency']) ?: 'GBP')
        . '; eBay site=' . ($clean($profile['ebaySite']) ?: 'ebay.co.uk')
        . '; default eBay exclusions=' . ($clean($profile['ebayExclusions']) ?: 'none') . '.';

    $noteLines=$collect($notes, 'text', 8);
    if ($noteLines !== []) {
        $lines[]='Recent notes: ' . implode(' | ', $noteLines);
    }
    $openTasks=array_values(array_filter($tasks, static fn($t): bool => is_array($t) && empty($t['done'])));
    $taskLines=$collect($openTasks, 'text', 8);
    if ($taskLines !== []) {
        $lines[]='Open tasks: ' . implode(' | ', $taskLines);
    }
    $memoryLines=$collect($memory, 'text', 10);
    if ($memoryLines !== []) {
        $lines[]='Remembered facts: ' . implode(' | ', $memoryLines);
    }
    $wishLines=$collect($wishlist, 'query', 8);
    if ($wishLines !== []) {
        $lines[]='Saved eBay searches: ' . implode(' | ', $wishLines);
    }

    $context=implode("\n", $lines);
    if (mb_strlen($context) > 5000) {
        $context=mb_substr($context, 0, 5000);
    }
    return $context;
}

/**
 * Trim text while preserving internal whitespace/newlines (code, chat, notes).
 */
function face_trim_text(string $text, int $max): string
{
    $text=str_replace("\u{00A0}", ' ', $text);
    $text=trim($text);
    if (mb_strlen($text) > $max) {
        $text=mb_substr($text, 0, $max);
    }
    return $text;
}

/* -------------------------------------------------------------------------
 * Secure generic stores, conversations, sharing, cache and tools
 * ---------------------------------------------------------------------- */

function face_secure_read_file(string $file, array $default=[]): array
{
    if (!is_file($file)) {
        return $default;
    }
    $raw=@file_get_contents($file);
    if (!is_string($raw) || $raw === '') {
        return $default;
    }
    $payload=str_starts_with($raw, FACE_DATA_PREFIX) ? substr($raw, strlen(FACE_DATA_PREFIX)) : $raw;
    $decoded=base64_decode($payload, true);
    if ($decoded === false) {
        return $default;
    }
    $data=json_decode($decoded, true);
    return is_array($data) ? $data : $default;
}

function face_secure_write_file(string $file, array $data): bool
{
    $dir=dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
        @chmod($dir, 0775);
    }
    $guard=$dir . '/index.php';
    if (!is_file($guard)) {
        @file_put_contents($guard, "<?php http_response_code(403); exit;\n");
    }
    $json=json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($json)) {
        return false;
    }
    $payload=FACE_DATA_PREFIX . base64_encode($json);
    $tmp=$file . '.' . bin2hex(random_bytes(6)) . '.tmp.php';
    if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0660);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    @chmod($file, 0660);
    return true;
}

function face_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function face_absolute_url(string $path): string
{
    $host=$_SERVER['HTTP_HOST'] ?? 'localhost';
    $script=str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $base=rtrim(dirname($script), '/');
    if (str_ends_with($base, '/api')) {
        $base=substr($base, 0, -4);
    }
    if ($base === '.' || $base === '/') {
        $base='';
    }
    return (face_is_https() ? 'https' : 'http') . '://' . $host . $base . '/' . ltrim($path, '/');
}

/* ---------------- conversations ---------------- */

function face_conversation_id_valid(string $id): bool
{
    return (bool) preg_match('/^[a-f0-9]{16,32}$/', $id);
}

function face_conversation_meta(array $conversation): array
{
    $messages=is_array($conversation['messages'] ?? null) ? $conversation['messages'] : [];
    $preview='';
    for ($i=count($messages) - 1; $i >= 0; $i--) {
        $text=trim((string) ($messages[$i]['content'] ?? ''));
        if ($text !== '') {
            $preview=mb_substr((string) preg_replace('/\s+/u', ' ', strip_tags($text)), 0, 100);
            break;
        }
    }
    return [
        'id' => (string) ($conversation['id'] ?? ''),
        'title' => (string) ($conversation['title'] ?? 'New conversation'),
        'created' => (int) ($conversation['created'] ?? time()),
        'updated' => (int) ($conversation['updated'] ?? time()),
        'messageCount' => count($messages),
        'preview' => $preview,
    ];
}

function face_conversation_list(string $username): array
{
    $index=face_data_read($username, 'conversations', []);
    $out=[];
    foreach ($index as $entry) {
        if (is_array($entry) && face_conversation_id_valid((string) ($entry['id'] ?? ''))) {
            $out[]=$entry;
        }
    }
    usort($out, static fn(array $a, array $b): int => ((int) ($b['updated'] ?? 0)) <=> ((int) ($a['updated'] ?? 0)));
    return $out;
}

function face_conversation_index_update(string $username, array $conversation): void
{
    $meta=face_conversation_meta($conversation);
    face_data_update($username, 'conversations', static function (array $index) use ($meta): array {
        $found=false;
        foreach ($index as &$entry) {
            if (is_array($entry) && (string) ($entry['id'] ?? '') === $meta['id']) {
                $entry=$meta;
                $found=true;
                break;
            }
        }
        unset($entry);
        if (!$found) {
            $index[]=$meta;
        }
        return array_values($index);
    }, []);
}

function face_active_conversation_id(): string
{
    face_session_start();
    $id=(string) ($_SESSION['conversation_id'] ?? '');
    return face_conversation_id_valid($id) ? $id : '';
}

function face_set_active_conversation(string $id): void
{
    face_session_start();
    if (face_conversation_id_valid($id)) {
        $_SESSION['conversation_id']=$id;
    }
}

function face_conversation_read(string $username, string $id): ?array
{
    if (!face_conversation_id_valid($id)) {
        return null;
    }
    $conversation=face_data_read($username, 'conversation_' . $id, []);
    if ($conversation === [] || (string) ($conversation['id'] ?? '') !== $id) {
        return null;
    }
    return $conversation;
}

function face_conversation_write(string $username, array $conversation): void
{
    $conversation['updated']=time();
    @set_time_limit(30);
    face_data_write($username, 'conversation_' . (string) $conversation['id'], $conversation);
    face_conversation_index_update($username, $conversation);
}

function face_conversation_create(string $username, string $title='New conversation'): array
{
    $now=time();
    $conversation=[
        'id' => bin2hex(random_bytes(8)),
        'title' => $title,
        'created' => $now,
        'updated' => $now,
        'messages' => [],
    ];
    face_conversation_write($username, $conversation);
    face_set_active_conversation((string) $conversation['id']);
    return $conversation;
}

function face_conversation_ensure_active(string $username): array
{
    $id=face_active_conversation_id();
    if ($id !== '') {
        $conversation=face_conversation_read($username, $id);
        if ($conversation !== null) {
            return $conversation;
        }
    }
    $list=face_conversation_list($username);
    if ($list !== []) {
        $id=(string) $list[0]['id'];
        $conversation=face_conversation_read($username, $id);
        if ($conversation !== null) {
            face_set_active_conversation($id);
            return $conversation;
        }
    }
    return face_conversation_create($username);
}

function face_conversation_append(string $username, string $id, string $role, string $content): array
{
    $conversation=face_conversation_read($username, $id);
    if ($conversation === null) {
        $conversation=face_conversation_create($username);
        $id=(string) $conversation['id'];
    }
    $conversation['messages'][] = ['role' => $role, 'content' => $content, 'ts' => time()];
    if (count($conversation['messages']) > 200) {
        $conversation['messages']=array_slice($conversation['messages'], -200);
    }
    if (($conversation['title'] ?? '') === 'New conversation' && $role === 'user') {
        $title=trim((string) preg_replace('/\s+/u', ' ', strip_tags($content)));
        if ($title !== '') {
            $conversation['title']=mb_substr($title, 0, 60);
        }
    }
    face_conversation_write($username, $conversation);
    return $conversation;
}

function face_conversation_delete(string $username, string $id): void
{
    if (!face_conversation_id_valid($id)) {
        return;
    }
    $file=face_data_file($username, 'conversation_' . $id);
    if (is_file($file)) {
        @unlink($file);
    }
    face_data_update($username, 'conversations', static function (array $index) use ($id): array {
        return array_values(array_filter($index, static fn($entry): bool => !is_array($entry) || (string) ($entry['id'] ?? '') !== $id));
    }, []);
    if (face_active_conversation_id() === $id) {
        face_session_start();
        unset($_SESSION['conversation_id']);
    }
}

function face_conversation_clear_all(string $username): void
{
    foreach (face_conversation_list($username) as $entry) {
        $file=face_data_file($username, 'conversation_' . (string) ($entry['id'] ?? ''));
        if (is_file($file)) {
            @unlink($file);
        }
    }
    face_data_write($username, 'conversations', []);
    face_session_start();
    unset($_SESSION['conversation_id']);
}

function face_conversation_search(string $username, string $query, int $limit=20): array
{
    $query=trim($query);
    if ($query === '') {
        return [];
    }
    $needle=mb_strtolower($query);
    $results=[];
    foreach (array_slice(face_conversation_list($username), 0, 100) as $entry) {
        $conversation=face_conversation_read($username, (string) ($entry['id'] ?? ''));
        if ($conversation === null) {
            continue;
        }
        $title=(string) ($conversation['title'] ?? 'New conversation');
        $snippet='';
        $role='';
        foreach ($conversation['messages'] as $message) {
            if (!is_array($message)) {
                continue;
            }
            $text=(string) ($message['content'] ?? '');
            $pos=mb_stripos($text, $needle);
            if ($pos !== false) {
                $start=max(0, $pos - 70);
                $snippet=mb_substr($text, $start, 200);
                $role=(string) ($message['role'] ?? '');
                break;
            }
        }
        if ($snippet === '' && mb_stripos($title, $needle) === false) {
            continue;
        }
        $results[]=[
            'id' => (string) $conversation['id'],
            'title' => $title,
            'updated' => (int) ($conversation['updated'] ?? 0),
            'messageCount' => count($conversation['messages']),
            'snippet' => $snippet,
            'role' => $role,
        ];
        if (count($results) >= $limit) {
            break;
        }
    }
    return $results;
}

/* ---------------- sharing ---------------- */

function face_share_create(string $username, array $conversation): string
{
    $token=bin2hex(random_bytes(12));
    $snapshot=[
        'title' => (string) ($conversation['title'] ?? 'Shared conversation'),
        'created' => time(),
        'messages' => array_slice(is_array($conversation['messages'] ?? null) ? $conversation['messages'] : [], -200),
    ];
    face_secure_write_file(face_data_root() . '/shares/' . $token . '.php', $snapshot);
    return $token;
}

function face_share_read(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{16,64}$/', $token)) {
        return null;
    }
    $file=face_data_root() . '/shares/' . $token . '.php';
    if (!is_file($file)) {
        return null;
    }
    $data=face_secure_read_file($file, []);
    return $data === [] ? null : $data;
}

function face_share_url(string $token): string
{
    return face_absolute_url('share.php?t=' . rawurlencode($token));
}

/* ---------------- answer cache ---------------- */

function face_cache_dir(): string
{
    $dir=face_data_root() . '/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
        @chmod($dir, 0775);
    }
    $guard=$dir . '/index.php';
    if (!is_file($guard)) {
        @file_put_contents($guard, "<?php http_response_code(403); exit;\n");
    }
    return $dir;
}

function face_cache_read(string $key, int $ttl): ?array
{
    $file=face_cache_dir() . '/' . $key . '.php';
    if (!is_file($file)) {
        return null;
    }
    if ($ttl > 0 && (time() - (int) filemtime($file)) > $ttl) {
        @unlink($file);
        return null;
    }
    $data=face_secure_read_file($file, []);
    return $data === [] ? null : $data;
}

function face_cache_write(string $key, array $data): void
{
    face_secure_write_file(face_cache_dir() . '/' . $key . '.php', $data);
    if (random_int(1, 60) === 1) {
        $files=glob(face_cache_dir() . '/*.php') ?: [];
        $now=time();
        foreach ($files as $file) {
            if (basename($file) === 'index.php') {
                continue;
            }
            if ($now - (int) filemtime($file) > 7 * 86400) {
                @unlink($file);
            }
        }
    }
}

function face_cache_key(array $payload): string
{
    return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

/* ---------------- free web tools ---------------- */

function face_url_host_allowed(string $url): bool
{
    $parts=parse_url($url);
    if (!is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
        return false;
    }
    $host=strtolower((string) ($parts['host'] ?? ''));
    if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
        return false;
    }
    $ips=gethostbynamel($host) ?: [];
    $aaaa=@dns_get_record($host, DNS_AAAA);
    if (is_array($aaaa)) {
        foreach ($aaaa as $record) {
            if (!empty($record['ipv6'])) {
                $ips[]=$record['ipv6'];
            }
        }
    }
    if ($ips === []) {
        $ip=gethostbyname($host);
        if ($ip !== $host) {
            $ips[]=$ip;
        }
    }
    foreach ($ips as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
    }
    return $ips !== [];
}

function face_http_get(string $url, int $timeout=12, int $maxBytes=2000000): array
{
    if (!face_url_host_allowed($url)) {
        return ['status' => 0, 'body' => '', 'error' => 'URL blocked.'];
    }
    $context=stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 1,
            'max_redirects' => 3,
            'header' => "User-Agent: FaceAI/1.0 (+https://jnetai.com)\r\nAccept: text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $body=@file_get_contents($url, false, $context, 0, $maxBytes);
    $status=0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status=(int) $m[1];
        }
    }
    return [
        'status' => $status,
        'body' => is_string($body) ? $body : '',
        'error' => is_string($body) ? '' : 'Request failed.',
    ];
}

function face_html_to_text(string $html): string
{
    $html=(string) preg_replace('#<(script|style|noscript)[^>]*>.*?</\1>#is', ' ', $html);
    $html=(string) preg_replace('#<br\s*/?>#i', "\n", $html);
    $html=(string) preg_replace('#</(p|div|li|h[1-6]|tr)>#i', "\n", $html);
    $text=strip_tags($html);
    $text=html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text=(string) preg_replace('/[ \t]+/u', ' ', $text);
    $text=(string) preg_replace('/\n{2,}/u', "\n\n", $text);
    return trim($text);
}

function face_web_search(string $query, int $limit=5): array
{
    $query=trim($query);
    if ($query === '') {
        return [];
    }
    $results=[];
    $url='https://lite.duckduckgo.com/lite/?q=' . rawurlencode($query);
    $response=face_http_get($url, 12, 1200000);
    if ($response['status'] >= 200 && $response['status'] < 400 && $response['body'] !== '') {
        $html=$response['body'];
        if (preg_match_all('#<a[^>]+class="result-link"[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $link=html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $title=trim(face_html_to_text($match[2]));
                if ($link === '' || $title === '') {
                    continue;
                }
                $results[]=['title' => $title, 'url' => $link, 'snippet' => ''];
                if (count($results) >= $limit) {
                    break;
                }
            }
        }
        if ($results !== [] && preg_match_all('#<td[^>]+class="result-snippet"[^>]*>(.*?)</td>#is', $html, $snippets)) {
            foreach ($results as $i => &$result) {
                if (isset($snippets[1][$i])) {
                    $result['snippet']=trim(face_html_to_text($snippets[1][$i]));
                }
            }
            unset($result);
        }
    }
    if ($results === []) {
        $results=face_wikipedia_search($query, $limit);
    }
    return $results;
}

function face_wikipedia_search(string $query, int $limit=3): array
{
    $api='https://en.wikipedia.org/w/api.php?action=query&list=search&format=json&srlimit=' . max(1, min(5, $limit))
        . '&srsearch=' . rawurlencode($query);
    $response=face_http_get($api, 10, 800000);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        return [];
    }
    $decoded=json_decode($response['body'], true);
    if (!is_array($decoded)) {
        return [];
    }
    $results=[];
    foreach (($decoded['query']['search'] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $title=(string) ($item['title'] ?? '');
        if ($title === '') {
            continue;
        }
        $summary='';
        $summaryResponse=face_http_get('https://en.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode(str_replace(' ', '_', $title)), 8, 400000);
        if ($summaryResponse['status'] >= 200 && $summaryResponse['status'] < 300) {
            $summaryJson=json_decode($summaryResponse['body'], true);
            if (is_array($summaryJson)) {
                $summary=(string) ($summaryJson['extract'] ?? '');
            }
        }
        if ($summary === '') {
            $summary=trim(face_html_to_text((string) ($item['snippet'] ?? '')));
        }
        $results[]=[
            'title' => $title,
            'url' => 'https://en.wikipedia.org/wiki/' . rawurlencode(str_replace(' ', '_', $title)),
            'snippet' => $summary,
        ];
    }
    return $results;
}

function face_scrape_url(string $url): ?string
{
    $response=face_http_get($url, 15, 2500000);
    if ($response['status'] < 200 || $response['status'] >= 400 || $response['body'] === '') {
        return null;
    }
    $text=face_html_to_text($response['body']);
    if ($text === '') {
        $text=trim($response['body']);
    }
    if (mb_strlen($text) > 12000) {
        $text=mb_substr($text, 0, 12000) . '…';
    }
    return $text;
}

function face_extract_urls(string $text): array
{
    if (!preg_match_all('#https?://[^\s<>"\']+#i', $text, $matches)) {
        return [];
    }
    return array_slice(array_values(array_unique($matches[0])), 0, 3);
}

class FaceCalculator
{
    /** @var list<array{0:string,1:float|string}> */
    private array $tokens=[];
    private int $index=0;

    public function __construct(private string $expression)
    {
    }

    public function evaluate(): ?string
    {
        if ($this->expression === '' || mb_strlen($this->expression) > 120) {
            return null;
        }
        if (!preg_match('#^[0-9+\-*/(). %^]+$#', $this->expression)) {
            return null;
        }
        if (!$this->tokenize()) {
            return null;
        }
        try {
            $value=$this->parseExpression();
            if (isset($this->tokens[$this->index])) {
                return null;
            }
            return rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
        } catch (Throwable) {
            return null;
        }
    }

    private function tokenize(): bool
    {
        $this->tokens=[];
        $offset=0;
        $length=strlen($this->expression);
        while ($offset < $length) {
            $char=$this->expression[$offset];
            if ($char === ' ' || $char === "\t" || $char === "\n" || $char === "\r") {
                $offset++;
                continue;
            }
            if (($char >= '0' && $char <= '9') || $char === '.') {
                if (preg_match('/\G(?:\d+(?:\.\d*)?|\.\d+)/', $this->expression, $match, 0, $offset)) {
                    $this->tokens[]=['num', (float) $match[0]];
                    $offset+=strlen($match[0]);
                    continue;
                }
                return false;
            }
            if (str_contains('+-*/()%^', $char)) {
                $this->tokens[]=['op', $char];
                $offset++;
                continue;
            }
            return false;
        }
        return true;
    }

    private function parseExpression(): float
    {
        $value=$this->parseTerm();
        while (isset($this->tokens[$this->index]) && $this->tokens[$this->index][0] === 'op' && in_array($this->tokens[$this->index][1], ['+', '-'], true)) {
            $op=$this->tokens[$this->index++][1];
            $right=$this->parseTerm();
            $value=$op === '+' ? $value + $right : $value - $right;
        }
        return $value;
    }

    private function parseTerm(): float
    {
        $value=$this->parsePower();
        while (isset($this->tokens[$this->index]) && $this->tokens[$this->index][0] === 'op' && in_array($this->tokens[$this->index][1], ['*', '/', '%'], true)) {
            $op=$this->tokens[$this->index++][1];
            $right=$this->parsePower();
            if (($op === '/' || $op === '%') && $right == 0.0) {
                throw new RuntimeException('Division by zero.');
            }
            $value=$op === '*' ? $value * $right : ($op === '/' ? $value / $right : fmod($value, $right));
        }
        return $value;
    }

    private function parsePower(): float
    {
        $value=$this->parseFactor();
        if (isset($this->tokens[$this->index]) && $this->tokens[$this->index][0] === 'op' && $this->tokens[$this->index][1] === '^') {
            $this->index++;
            return $value ** $this->parsePower();
        }
        return $value;
    }

    private function parseFactor(): float
    {
        $token=$this->tokens[$this->index] ?? null;
        if ($token === null) {
            throw new RuntimeException('Missing value.');
        }
        if ($token[0] === 'num') {
            $this->index++;
            return (float) $token[1];
        }
        if ($token[0] === 'op' && $token[1] === '+') {
            $this->index++;
            return $this->parseFactor();
        }
        if ($token[0] === 'op' && $token[1] === '-') {
            $this->index++;
            return -$this->parseFactor();
        }
        if ($token[0] === 'op' && $token[1] === '(') {
            $this->index++;
            $value=$this->parseExpression();
            if (($this->tokens[$this->index][1] ?? '') !== ')') {
                throw new RuntimeException('Missing bracket.');
            }
            $this->index++;
            return $value;
        }
        throw new RuntimeException('Invalid expression.');
    }
}

function face_safe_calc(string $expression): ?string
{
    return (new FaceCalculator(trim($expression)))->evaluate();
}

function face_current_datetime(string $timezone='Europe/London'): string
{
    try {
        $date=new DateTimeImmutable('now', new DateTimeZone($timezone));
        return $date->format('l j F Y, H:i T');
    } catch (Throwable) {
        return gmdate('l j F Y, H:i') . ' UTC';
    }
}

/* ---------------- RAG knowledge base ---------------- */

function face_rag_index(string $username): array
{
    $index=face_data_read($username, 'rag_docs', []);
    return array_values(array_filter($index, static fn($entry): bool => is_array($entry) && !empty($entry['id'])));
}

function face_rag_public_index(string $username): array
{
    return array_map(static fn(array $entry): array => [
        'id' => (string) ($entry['id'] ?? ''),
        'name' => (string) ($entry['name'] ?? 'Document'),
        'created' => (int) ($entry['created'] ?? 0),
        'chunkCount' => (int) ($entry['chunkCount'] ?? 0),
        'provider' => (string) ($entry['provider'] ?? ''),
        'dim' => (int) ($entry['dim'] ?? 0),
    ], face_rag_index($username));
}

function face_local_embed(string $text, int $dim=256): array
{
    $vector=array_fill(0, $dim, 0.0);
    $text=mb_strtolower(trim($text));
    $words=preg_split('/[^a-z0-9\']+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $tokens=$words;
    for ($i=0; $i + 1 < count($words); $i++) {
        $tokens[]=$words[$i] . '_' . $words[$i + 1];
    }
    foreach ($tokens as $token) {
        if (mb_strlen($token) < 2) {
            continue;
        }
        $hash=(int) hexdec(substr(hash('crc32b', $token), 0, 8));
        $vector[$hash % $dim] += 1.0;
    }
    $norm=0.0;
    foreach ($vector as $value) {
        $norm += $value * $value;
    }
    $norm=sqrt($norm);
    if ($norm > 0) {
        foreach ($vector as &$value) {
            $value /= $norm;
        }
        unset($value);
    }
    return $vector;
}

function face_embed_text(string $text): array
{
    $provider=strtolower(cfg('EMBED_PROVIDER', 'auto'));
    if ($provider === 'auto' || $provider === 'ollama') {
        $url=rtrim(cfg('OLLAMA_URL', 'http://127.0.0.1:11434'), '/') . '/api/embeddings';
        $body=json_encode([
            'model' => cfg('OLLAMA_EMBED_MODEL', 'nomic-embed-text:latest'),
            'prompt' => $text,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($body)) {
            $response=face_http_post($url, $body, ['Content-Type' => 'application/json'], 45);
            if ($response['status'] >= 200 && $response['status'] < 300) {
                $decoded=json_decode($response['body'], true);
                if (is_array($decoded) && is_array($decoded['embedding'] ?? null) && $decoded['embedding'] !== []) {
                    return ['vector' => array_map('floatval', $decoded['embedding']), 'provider' => 'ollama'];
                }
            }
        }
        if ($provider === 'ollama') {
            return ['vector' => [], 'provider' => 'ollama'];
        }
    }
    return ['vector' => face_local_embed($text), 'provider' => 'local'];
}

function face_cosine(array $a, array $b): float
{
    $count=min(count($a), count($b));
    if ($count === 0) {
        return 0.0;
    }
    $dot=0.0;
    $na=0.0;
    $nb=0.0;
    for ($i=0; $i < $count; $i++) {
        $av=(float) $a[$i];
        $bv=(float) $b[$i];
        $dot += $av * $bv;
        $na += $av * $av;
        $nb += $bv * $bv;
    }
    if ($na <= 0 || $nb <= 0) {
        return 0.0;
    }
    return $dot / (sqrt($na) * sqrt($nb));
}

function face_rag_chunks(string $text, int $size=1000, int $overlap=150): array
{
    $text=trim((string) preg_replace('/[ \t]+/u', ' ', $text));
    if ($text === '') {
        return [];
    }
    $chunks=[];
    $length=mb_strlen($text);
    $step=max(100, $size - $overlap);
    for ($start=0; $start < $length; $start += $step) {
        $chunk=mb_substr($text, $start, $size);
        $chunk=trim($chunk);
        if ($chunk !== '') {
            $chunks[]=$chunk;
        }
        if ($start + $size >= $length) {
            break;
        }
    }
    return $chunks;
}

function face_rag_extract_text(string $path, string $originalName): array
{
    $ext=strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $maxBytes=10 * 1024 * 1024;
    if (!is_file($path) || filesize($path) === 0 || filesize($path) > $maxBytes) {
        return ['', 'File is empty or too large (max 10 MB).'];
    }
    if (in_array($ext, ['txt', 'md', 'markdown', 'csv', 'tsv', 'json', 'log', 'xml', 'html', 'htm'], true)) {
        $raw=@file_get_contents($path);
        if (!is_string($raw)) {
            return ['', 'Could not read the file.'];
        }
        $text=in_array($ext, ['html', 'htm', 'xml'], true) ? face_html_to_text($raw) : $raw;
        return [trim($text), ''];
    }
    if ($ext === 'pdf') {
        $command=['pdftotext', '-layout', '-enc', 'UTF-8', $path, '-'];
        $descriptors=[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process=@proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            return ['', 'PDF extraction is not available (pdftotext missing).'];
        }
        fclose($pipes[0]);
        $stdout=stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit=proc_close($process);
        if ($exit !== 0 || !is_string($stdout) || trim($stdout) === '') {
            return ['', 'Could not extract text from that PDF. ' . trim((string) $stderr)];
        }
        if (mb_strlen($stdout) > 20 * 1024 * 1024) {
            $stdout=mb_substr($stdout, 0, 20 * 1024 * 1024);
        }
        return [trim($stdout), ''];
    }
    if ($ext === 'docx') {
        $command=['unzip', '-p', $path, 'word/document.xml'];
        $descriptors=[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process=@proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            return ['', 'DOCX extraction is not available (unzip missing).'];
        }
        fclose($pipes[0]);
        $stdout=stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit=proc_close($process);
        if ($exit !== 0 || !is_string($stdout) || trim($stdout) === '') {
            return ['', 'Could not extract text from that DOCX.'];
        }
        $stdout=(string) preg_replace('#</w:p>#i', "\n", $stdout);
        return [face_html_to_text($stdout), ''];
    }
    return ['', 'Unsupported file type. Use txt, md, csv, json, html, pdf or docx.'];
}

function face_rag_add(string $username, string $name, string $text): array
{
    $chunks=face_rag_chunks($text, max(300, (int) cfg('RAG_CHUNK_SIZE', '1000')), 150);
    if ($chunks === []) {
        return ['error' => 'No readable text found in that document.'];
    }
    $maxChunks=max(10, (int) cfg('RAG_MAX_CHUNKS', '120'));
    if (count($chunks) > $maxChunks) {
        $chunks=array_slice($chunks, 0, $maxChunks);
    }
    @set_time_limit(300);
    $stored=[];
    $provider='local';
    $dim=0;
    foreach ($chunks as $chunk) {
        $embedding=face_embed_text($chunk);
        $vector=$embedding['vector'];
        if ($vector === []) {
            return ['error' => 'Embedding provider is unavailable. Set EMBED_PROVIDER=local or start Ollama.'];
        }
        $provider=$embedding['provider'];
        $dim=count($vector);
        $stored[]=['text' => $chunk, 'vec' => $vector];
    }
    $id=face_new_id();
    $doc=[
        'id' => $id,
        'name' => $name,
        'created' => time(),
        'provider' => $provider,
        'dim' => $dim,
        'chunkCount' => count($stored),
        'chunks' => $stored,
    ];
    face_data_write($username, 'rag_doc_' . $id, $doc);
    face_data_update($username, 'rag_docs', static function (array $index) use ($doc): array {
        $index[]=[
            'id' => $doc['id'],
            'name' => $doc['name'],
            'created' => $doc['created'],
            'provider' => $doc['provider'],
            'dim' => $doc['dim'],
            'chunkCount' => $doc['chunkCount'],
        ];
        return array_values($index);
    }, []);
    return ['ok' => true, 'document' => face_rag_public_index($username)];
}

function face_rag_delete(string $username, string $id): void
{
    if (!preg_match('/^[a-f0-9]{8,64}$/', $id)) {
        return;
    }
    $file=face_data_file($username, 'rag_doc_' . $id);
    if (is_file($file)) {
        @unlink($file);
    }
    face_data_update($username, 'rag_docs', static function (array $index) use ($id): array {
        return array_values(array_filter($index, static fn($entry): bool => !is_array($entry) || (string) ($entry['id'] ?? '') !== $id));
    }, []);
}

function face_rag_search(string $username, string $query, int $limit=5): array
{
    $query=trim($query);
    if ($query === '') {
        return [];
    }
    $index=face_rag_index($username);
    if ($index === []) {
        return [];
    }
    $queryEmbedding=face_embed_text($query);
    $queryVector=$queryEmbedding['vector'];
    if ($queryVector === []) {
        return [];
    }
    $scores=[];
    foreach (array_slice($index, 0, 25) as $entry) {
        $id=(string) ($entry['id'] ?? '');
        $doc=face_data_read($username, 'rag_doc_' . $id, []);
        if ($doc === [] || !is_array($doc['chunks'] ?? null)) {
            continue;
        }
        foreach ($doc['chunks'] as $chunk) {
            if (!is_array($chunk) || !is_array($chunk['vec'] ?? null)) {
                continue;
            }
            if (count($queryVector) !== count($chunk['vec'])) {
                continue;
            }
            $score=face_cosine($queryVector, $chunk['vec']);
            if ($score <= 0) {
                continue;
            }
            $scores[]=[
                'docId' => $id,
                'docName' => (string) ($doc['name'] ?? $entry['name'] ?? 'Document'),
                'text' => (string) ($chunk['text'] ?? ''),
                'score' => $score,
            ];
        }
    }
    usort($scores, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
    return array_slice($scores, 0, max(1, min(12, $limit)));
}

function face_rag_context(string $username, string $query, int $limit=5): string
{
    $hits=face_rag_search($username, $query, $limit);
    if ($hits === []) {
        return '';
    }
    $lines=['Relevant excerpts from the user\'s uploaded knowledge base (cite the document name when useful):'];
    foreach ($hits as $hit) {
        $lines[]='[' . $hit['docName'] . "]\n" . $hit['text'];
    }
    $context=implode("\n\n", $lines);
    if (mb_strlen($context) > 9000) {
        $context=mb_substr($context, 0, 9000);
    }
    return $context;
}

/* ---------------- prompt-based tool use ---------------- */

function face_extract_tool_directives(string $text): array
{
    if (!preg_match_all('/\[\[tool:\s*([a-z_]+)\s*\|([^\]]+)\]\]/i', $text, $matches, PREG_SET_ORDER)) {
        return [];
    }
    $tools=[];
    foreach ($matches as $match) {
        $name=strtolower(trim($match[1]));
        $args=array_map('trim', explode('|', $match[2]));
        $tools[]=['name' => $name, 'args' => $args];
    }
    return $tools;
}

function face_strip_tool_directives(string $text): string
{
    return (string) preg_replace('/\[\[tool:\s*[a-z_]+\s*\|[^\]]+\]\]/i', '', $text);
}

function face_run_tool(array $tool, string $username): string
{
    $name=(string) ($tool['name'] ?? '');
    $args=is_array($tool['args'] ?? null) ? $tool['args'] : [];
    $first=trim((string) ($args[0] ?? ''));
    switch ($name) {
        case 'web_search':
            $results=face_web_search($first, 5);
            if ($results === []) {
                return 'Web search found no results for: ' . $first;
            }
            $lines=['Web search results for: ' . $first];
            foreach ($results as $result) {
                $lines[]='- ' . $result['title'] . ' (' . $result['url'] . ')' . ($result['snippet'] !== '' ? ': ' . $result['snippet'] : '');
            }
            return implode("\n", $lines);
        case 'wikipedia':
            $results=face_wikipedia_search($first, 3);
            if ($results === []) {
                return 'Wikipedia found no results for: ' . $first;
            }
            $lines=['Wikipedia results for: ' . $first];
            foreach ($results as $result) {
                $lines[]='- ' . $result['title'] . ': ' . $result['snippet'];
            }
            return implode("\n", $lines);
        case 'fetch_url':
            $text=face_scrape_url($first);
            return $text === null ? 'Could not read: ' . $first : "Scraped content from {$first}:\n" . $text;
        case 'rag_search':
            $hits=face_rag_search($username, $first, 5);
            if ($hits === []) {
                return 'No matching uploaded document excerpts.';
            }
            $lines=['Uploaded document excerpts for: ' . $first];
            foreach ($hits as $hit) {
                $lines[]='[' . $hit['docName'] . "]\n" . $hit['text'];
            }
            return implode("\n\n", $lines);
        case 'calculator':
            $value=face_safe_calc($first);
            return $value === null ? 'Calculator could not parse that expression.' : 'Calculator result: ' . $value;
        case 'datetime':
            return 'Current date and time: ' . face_current_datetime((string) ($args[0] ?? 'Europe/London'));
        case 'ebay':
            $url=face_ebay_url($first,[
                'buyItNow' => in_array('bin', array_map('strtolower', $args), true),
                'cheapest' => in_array('cheapest', array_map('strtolower', $args), true),
            ]);
            return 'eBay search link: ' . $url;
        default:
            return 'Unknown tool: ' . $name;
    }
}

function face_needs_web(string $text): bool
{
    return (bool) preg_match('/\b(search|look\s+up|google|find\s+online|latest|news|today|current|price\s+of|weather|score|release\s+date|who\s+is|what\s+is)\b/i', $text);
}

/* ---------------- Python sandbox ---------------- */

function face_sandbox_cfg_int(string $key, int $default, int $min, int $max): int
{
    $value=(int) cfg($key, (string) $default);
    return max($min, min($max, $value));
}

function face_sandbox_root(): string
{
    $root=face_data_root() . '/sandbox';
    if (!is_dir($root)) {
        @mkdir($root, 0775, true);
        @chmod($root, 0775);
    }
    $guard=$root . '/index.php';
    if (!is_file($guard)) {
        @file_put_contents($guard, "<?php http_response_code(403); exit;\n");
    }
    return $root;
}

function face_sandbox_user_dir(string $username): string
{
    if (!face_valid_username($username)) {
        $username='guest';
    }
    $root=face_sandbox_root();
    $dir=$root . '/' . $username;
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
        @chmod($dir, 0775);
    }
    $guard=$dir . '/index.php';
    if (!is_file($guard)) {
        @file_put_contents($guard, "<?php http_response_code(403); exit;\n");
    }
    return $dir;
}

function face_sandbox_remove_dir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items=@scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path=$dir . '/' . $item;
        if (is_dir($path) && !is_link($path)) {
            face_sandbox_remove_dir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function face_sandbox_cleanup(string $userDir, string $keepRun=''): void
{
    $items=@scandir($userDir);
    if (!is_array($items)) {
        return;
    }
    $runs=[];
    foreach ($items as $item) {
        if (!preg_match('/^[a-f0-9]{16}$/', $item)) {
            continue;
        }
        $path=$userDir . '/' . $item;
        if (!is_dir($path)) {
            continue;
        }
        if ($item === $keepRun) {
            continue;
        }
        $runs[]=['id' => $item, 'mtime' => (int) @filemtime($path)];
    }
    usort($runs, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime']);
    $keep=face_sandbox_cfg_int('SANDBOX_KEEP_RUNS', 25, 2, 200);
    foreach (array_slice($runs, $keep) as $run) {
        face_sandbox_remove_dir($userDir . '/' . $run['id']);
    }
}

/**
 * @return array{python:string,venv:?string,jail:string,sandboxed:bool}
 */
function face_sandbox_python_info(): array
{
    $candidates=[];
    $configured=trim(cfg('SANDBOX_PYTHON', ''));
    if ($configured !== '') {
        $candidates[]=$configured;
    }
    $candidates[]=__DIR__ . '/.sandbox-venv/bin/python';
    $candidates[]='/usr/bin/python3';
    $candidates[]='/usr/local/bin/python3';

    $python='';
    foreach ($candidates as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) {
            $python=$candidate;
            break;
        }
    }
    if ($python === '') {
        $python='python3';
    }

    $real=realpath($python);
    if (!is_string($real)) {
        $real=$python;
    }
    $venv=null;
    $binDir=dirname($real);
    $possibleVenv=dirname($binDir);
    if (is_file($possibleVenv . '/pyvenv.cfg')) {
        $venv=$possibleVenv;
    }

    $bwrap=null;
    foreach (['/usr/bin/bwrap', '/bin/bwrap', '/usr/local/bin/bwrap'] as $candidate) {
        if (is_executable($candidate)) {
            $bwrap=$candidate;
            break;
        }
    }

    return [
        'python' => $real,
        'venv' => $venv,
        'jail' => $venv !== null ? '/sandbox-venv/bin/python' : $real,
        'sandboxed' => $bwrap !== null,
        'bwrap' => $bwrap,
    ];
}

function face_sandbox_run(string $username, string $code): array
{
    $code=trim($code);
    if ($code === '') {
        return ['error' => 'Write some Python code first.'];
    }
    if (strlen($code) > 65536) {
        return ['error' => 'Code is too long (max 64 KB).'];
    }

    $info=face_sandbox_python_info();
    if (!$info['sandboxed']) {
        return ['error' => 'The Python sandbox is unavailable because bubblewrap (bwrap) is not installed.'];
    }

    $userDir=face_sandbox_user_dir($username);
    $runId=bin2hex(random_bytes(8));
    $runDir=$userDir . '/' . $runId;
    if (!@mkdir($runDir, 0775, true)) {
        return ['error' => 'Could not create a sandbox workspace.'];
    }

    $helper=__DIR__ . '/sandbox/face_sandbox.py';
    if (is_file($helper)) {
        @copy($helper, $runDir . '/face_sandbox.py');
    }
    if (@file_put_contents($runDir . '/main.py', $code) === false) {
        face_sandbox_remove_dir($runDir);
        return ['error' => 'Could not write the code to the sandbox.'];
    }

    $wall=face_sandbox_cfg_int('SANDBOX_TIMEOUT', 20, 5, 60);
    $cpu=max(3, $wall - 2);
    $memory=face_sandbox_cfg_int('SANDBOX_MEMORY_MB', 1024, 256, 4096) * 1024 * 1024;
    $fileSize=face_sandbox_cfg_int('SANDBOX_MAX_FILE_MB', 20, 1, 100) * 1024 * 1024;

    $command=[];
    $prlimit=null;
    foreach (['/usr/bin/prlimit', '/bin/prlimit'] as $candidate) {
        if (is_executable($candidate)) {
            $prlimit=$candidate;
            break;
        }
    }
    if ($prlimit !== null) {
        $command[]=$prlimit;
        $command[]='--cpu=' . $cpu;
        $command[]='--as=' . $memory;
        $command[]='--fsize=' . $fileSize;
        $command[]='--';
    }
    $timeoutBin='/usr/bin/timeout';
    if (!is_executable($timeoutBin)) {
        $timeoutBin='/bin/timeout';
    }
    $command[]=$timeoutBin;
    $command[]='--signal=KILL';
    $command[]=(string) $wall;
    $command[]=$info['bwrap'];
    $command[]='--die-with-parent';
    $command[]='--new-session';
    $command[]='--unshare-all';
    $command[]='--cap-drop';
    $command[]='ALL';
    $command[]='--clearenv';
    $command[]='--hostname';
    $command[]='face-sandbox';

    foreach (['/usr', '/lib', '/lib64', '/bin', '/sbin', '/etc'] as $systemPath) {
        if (file_exists($systemPath)) {
            $command[]='--ro-bind';
            $command[]=$systemPath;
            $command[]=$systemPath;
        }
    }
    if ($info['venv'] !== null) {
        $command[]='--ro-bind';
        $command[]=$info['venv'];
        $command[]='/sandbox-venv';
    }

    $command[]='--proc';
    $command[]='/proc';
    $command[]='--dev';
    $command[]='/dev';
    $command[]='--tmpfs';
    $command[]='/tmp';
    $command[]='--bind';
    $command[]=$runDir;
    $command[]='/app';
    $command[]='--chdir';
    $command[]='/app';

    $env=[
        'PATH' => '/usr/local/bin:/usr/bin:/bin',
        'HOME' => '/app',
        'TMPDIR' => '/tmp',
        'MPLBACKEND' => 'Agg',
        'MPLCONFIGDIR' => '/tmp/mpl',
        'PYTHONDONTWRITEBYTECODE' => '1',
        'PYTHONUNBUFFERED' => '1',
        'PYTHONPATH' => '/app',
        'LANG' => 'C.UTF-8',
        'SANDBOX' => '1',
    ];
    foreach ($env as $key => $value) {
        $command[]='--setenv';
        $command[]=$key;
        $command[]=$value;
    }
    $command[]=$info['jail'];
    $command[]='/app/main.py';

    $descriptors=[
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process=@proc_open($command, $descriptors, $pipes, $runDir, [
        'PATH' => '/usr/local/bin:/usr/bin:/bin',
        'LANG' => 'C.UTF-8',
    ]);
    if (!is_resource($process)) {
        face_sandbox_remove_dir($runDir);
        return ['error' => 'Could not start the Python sandbox process.'];
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout='';
    $stderr='';
    $maxOutput=80000;
    $truncated=false;
    $started=microtime(true);
    $deadline=$started + $wall + 8;
    $exitCode=-1;
    $timedOut=false;

    while (true) {
        $read=[$pipes[1], $pipes[2]];
        $write=null;
        $except=null;
        $selected=@stream_select($read, $write, $except, 0, 200000);
        if ($selected > 0) {
            foreach ($read as $stream) {
                $chunk=fread($stream, 8192);
                if (!is_string($chunk) || $chunk === '') {
                    continue;
                }
                if ($stream === $pipes[1]) {
                    $room=$maxOutput - strlen($stdout);
                    if ($room > 0) {
                        $stdout .= substr($chunk, 0, $room);
                    }
                    if (strlen($chunk) > $room) {
                        $truncated=true;
                    }
                } else {
                    $room=$maxOutput - strlen($stderr);
                    if ($room > 0) {
                        $stderr .= substr($chunk, 0, $room);
                    }
                    if (strlen($chunk) > $room) {
                        $truncated=true;
                    }
                }
            }
        }

        $status=proc_get_status($process);
        if (!$status['running']) {
            $exitCode=(int) ($status['exitcode'] ?? -1);
            break;
        }
        if (microtime(true) > $deadline) {
            $timedOut=true;
            @proc_terminate($process, 9);
            break;
        }
    }

    $rest=stream_get_contents($pipes[1]);
    if (is_string($rest) && $rest !== '') {
        $room=$maxOutput - strlen($stdout);
        if ($room > 0) {
            $stdout .= substr($rest, 0, $room);
        }
        if (strlen($rest) > $room) {
            $truncated=true;
        }
    }
    $rest=stream_get_contents($pipes[2]);
    if (is_string($rest) && $rest !== '') {
        $room=$maxOutput - strlen($stderr);
        if ($room > 0) {
            $stderr .= substr($rest, 0, $room);
        }
        if (strlen($rest) > $room) {
            $truncated=true;
        }
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    $closeCode=@proc_close($process);
    if ($exitCode < 0 && $closeCode >= 0) {
        $exitCode=$closeCode;
    }
    if (in_array($exitCode, [124, 137], true)) {
        $timedOut=true;
    }
    $duration=(int) round((microtime(true) - $started) * 1000);

    $files=[];
    $mimeMap=[
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'html' => 'text/html; charset=utf-8',
        'htm' => 'text/html; charset=utf-8',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'txt' => 'text/plain; charset=utf-8',
        'csv' => 'text/csv; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'md' => 'text/markdown; charset=utf-8',
    ];
    $maxFiles=face_sandbox_cfg_int('SANDBOX_MAX_FILES', 40, 1, 100);
    $maxTotal=face_sandbox_cfg_int('SANDBOX_MAX_OUTPUT_MB', 12, 1, 100) * 1024 * 1024;
    $total=0;
    $iterator=@new RecursiveIteratorIterator(new RecursiveDirectoryIterator($runDir, FilesystemIterator::SKIP_DOTS));
    if ($iterator instanceof RecursiveIteratorIterator) {
        foreach ($iterator as $file) {
            if (count($files) >= $maxFiles || $total >= $maxTotal) {
                break;
            }
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $path=$file->getPathname();
            $relative=substr($path, strlen($runDir) + 1);
            $relative=str_replace('\\', '/', $relative);
            if ($relative === 'main.py' || $relative === 'face_sandbox.py' || str_contains($relative, '__pycache__') || str_starts_with($relative, '.')) {
                continue;
            }
            $ext=strtolower(pathinfo($relative, PATHINFO_EXTENSION));
            if (!isset($mimeMap[$ext])) {
                continue;
            }
            $size=(int) $file->getSize();
            if ($size <= 0 || $size > $fileSize) {
                continue;
            }
            $total += $size;
            $files[]=[
                'name' => $relative,
                'url' => 'api/sandbox.php?action=file&run=' . $runId . '&name=' . rawurlencode($relative),
                'type' => $mimeMap[$ext],
                'size' => $size,
            ];
        }
    }
    usort($files, static function (array $a, array $b): int {
        $priority=['html' => 0, 'htm' => 0, 'svg' => 1, 'png' => 2, 'jpg' => 2, 'jpeg' => 2, 'gif' => 2, 'webp' => 2, 'mp4' => 3, 'webm' => 3];
        $aExt=strtolower(pathinfo($a['name'], PATHINFO_EXTENSION));
        $bExt=strtolower(pathinfo($b['name'], PATHINFO_EXTENSION));
        return ($priority[$aExt] ?? 9) <=> ($priority[$bExt] ?? 9) ?: strcmp($a['name'], $b['name']);
    });

    @file_put_contents($runDir . '/.sandbox.json', json_encode([
        'runId' => $runId,
        'created' => time(),
        'exitCode' => $exitCode,
        'timedOut' => $timedOut,
        'files' => $files,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    face_sandbox_cleanup($userDir, $runId);

    return [
        'ok' => true,
        'runId' => $runId,
        'stdout' => $stdout,
        'stderr' => $stderr,
        'exitCode' => $exitCode,
        'timedOut' => $timedOut,
        'truncated' => $truncated,
        'durationMs' => $duration,
        'files' => $files,
        'sandboxed' => true,
    ];
}

function face_sandbox_file(string $username, string $runId, string $name): void
{
    if (!preg_match('/^[a-f0-9]{16}$/', $runId)) {
        face_json_out(['error' => 'Invalid sandbox run.'], 400);
    }
    $name=str_replace('\\', '/', $name);
    $name=ltrim($name, '/');
    $parts=explode('/', $name);
    foreach ($parts as $part) {
        if ($part === '' || $part === '.' || $part === '..' || str_starts_with($part, '.')) {
            face_json_out(['error' => 'Invalid sandbox file.'], 400);
        }
    }
    $base=face_sandbox_user_dir($username) . '/' . $runId;
    $real=realpath($base . '/' . $name);
    $baseReal=realpath($base);
    if ($real === false || $baseReal === false || !str_starts_with($real, $baseReal . DIRECTORY_SEPARATOR) || !is_file($real)) {
        face_json_out(['error' => 'Sandbox file not found.'], 404);
    }

    $ext=strtolower(pathinfo($real, PATHINFO_EXTENSION));
    $mimeMap=[
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'html' => 'text/html; charset=utf-8',
        'htm' => 'text/html; charset=utf-8',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'txt' => 'text/plain; charset=utf-8',
        'csv' => 'text/csv; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'md' => 'text/markdown; charset=utf-8',
    ];
    $mime=$mimeMap[$ext] ?? 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($real));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    if (in_array($ext, ['html', 'htm', 'svg'], true)) {
        header('Content-Security-Policy: sandbox allow-scripts allow-forms allow-modals allow-pointer-lock allow-popups');
    }
    @readfile($real);
    exit;
}
