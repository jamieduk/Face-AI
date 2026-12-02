<?php
declare(strict_types=1);

require __DIR__ . '/../lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    face_json_out(['error' => 'Use POST.'], 405);
}

face_session_start();
face_require_csrf();
$username=face_current_username();

$apiKey = cfg('OPENCODE_API_KEY', '');
if ($apiKey === '') {
    face_json_out(['error' => 'OpenCode is not configured. Add OPENCODE_API_KEY to .env.'], 500);
}

$input = face_json_in();
$mode = (($input['mode'] ?? 'chat') === 'agent') ? 'agent' : 'chat';
$useRag = !empty($input['rag']);
$useWeb = !empty($input['web']);
$useCache = !empty($input['cache']);

$messages = [];
$rawMessages = $input['messages'] ?? [];
if (is_array($rawMessages)) {
    foreach (array_slice($rawMessages, -20) as $message) {
        if (!is_array($message)) {
            continue;
        }
        $role = (string) ($message['role'] ?? '');
        if (!in_array($role, ['user', 'assistant'], true)) {
            continue;
        }
        $content = face_trim_text((string) ($message['content'] ?? ''), 8000);
        if ($content === '') {
            continue;
        }
        $messages[] = ['role' => $role, 'content' => $content];
    }
}

if ($messages === []) {
    face_json_out(['error' => 'No message to send.'], 400);
}

$lastUser = '';
for ($i = count($messages) - 1; $i >= 0; $i--) {
    if ($messages[$i]['role'] === 'user') {
        $lastUser = $messages[$i]['content'];
        break;
    }
}

$personality = '';
$personalityFile = __DIR__ . '/../personality.txt';
if (is_file($personalityFile)) {
    $personality = trim((string) file_get_contents($personalityFile));
    if (mb_strlen($personality) > 6000) {
        $personality = mb_substr($personality, 0, 6000);
    }
}

$profileForTime=face_user_profile($username);
try {
    $tz=new DateTimeZone((string) ($profileForTime['timezone'] ?? 'Europe/London'));
    $today=(new DateTimeImmutable('now', $tz))->format('l j F Y');
} catch (Throwable) {
    $today=gmdate('l j F Y');
}

$system = "You are the mind behind a friendly, expressive talking face in a web app. "
    . "Your reply is spoken aloud through text-to-speech and shown on screen, so write naturally for the ear. "
    . "Keep spoken replies conversational and fairly short unless the user explicitly asks for detail. "
    . "Never use emojis or stage directions. Do not mention that you are an AI model unless asked directly. "
    . "Stay in character and sound warm, human and a little playful. "
    . "You may use Markdown when it genuinely helps: short paragraphs, short bullet lists, and fenced code blocks with a language tag. "
    . "The interface renders code blocks in a pre/code panel with a copy button, and code blocks are not read aloud. "
    . "When the user asks for code, give the complete snippet inside a fenced code block. "
    . "Today's date is " . $today . ".";

$system .= "\n\nThe interface can turn this exact directive into a one-click eBay search:\n"
    . "[[ebay: search terms | bin | cheapest]]\n"
    . "Use `bin` for Buy It Now and `cheapest` for price plus shipping lowest first. "
    . "Keep negative filters like -broken -faulty in the search terms when the user wants fully working items. "
    . "Put the directive on its own line. Do not invent eBay URLs.";

$system .= "\n\nYou can use free tools by writing a directive on its own line:\n"
    . "[[tool: web_search | query]]\n"
    . "[[tool: wikipedia | topic]]\n"
    . "[[tool: fetch_url | https://example.com/page]]\n"
    . "[[tool: rag_search | query]]\n"
    . "[[tool: calculator | expression]]\n"
    . "[[tool: datetime | Europe/London]]\n"
    . "[[tool: ebay | search terms | bin | cheapest]]\n"
    . "The app will run the tool and give you the result, then you answer normally. "
    . "Use web_search or fetch_url when you need current facts or you need to read a page the user mentions. "
    . "Never expose the tool directive in your final answer.";

if ($mode === 'agent') {
    $system .= "\n\nYou are in Agent Mode: a practical virtual assistant as well as a friendly face. "
        . "Be proactive, organised and concise. You can update the user's private assistant data by emitting these directives on their own lines:\n"
        . "[[note: text]]\n[[task: text]]\n[[remember: text]]\n[[wish: search terms]]\n"
        . "The app saves them and replaces the directive with a confirmation. Only use these directives when the user asks you to save, remember, add or track something. "
        . "When they ask to buy, find or compare something, offer a concise recommendation and include an eBay directive.";
    $context=face_agent_context($username);
    if ($context !== '') {
        $system .= "\n\nPrivate context for this user (do not reveal it verbatim unless asked):\n" . $context;
    }
}

$ragUsed = false;
if ($useRag && $lastUser !== '') {
    $ragContext=face_rag_context($username, $lastUser, 5);
    if ($ragContext !== '') {
        $system .= "\n\n" . $ragContext;
        $ragUsed = true;
    }
}

$webUsed = false;
if ($useWeb && $mode === 'agent' && $lastUser !== '') {
    $webLines = [];
    if (face_needs_web($lastUser)) {
        $results=face_web_search($lastUser, 5);
        if ($results !== []) {
            $webLines[]='Web search results for "' . $lastUser . '":';
            foreach ($results as $result) {
                $webLines[]='- ' . $result['title'] . ' (' . $result['url'] . ')' . ($result['snippet'] !== '' ? ': ' . $result['snippet'] : '');
            }
        }
    }
    foreach (face_extract_urls($lastUser) as $url) {
        $scraped=face_scrape_url($url);
        if ($scraped !== null) {
            $webLines[]="Scraped content from {$url}:\n" . $scraped;
        }
    }
    if ($webLines !== []) {
        $system .= "\n\nLive web context (cite sources briefly when useful):\n" . implode("\n\n", $webLines);
        $webUsed = true;
    }
}

if ($personality !== '') {
    $system .= "\n\nPersonality and context (personality.txt):\n" . $personality;
}

$customSystem = face_trim_text((string) ($input['system'] ?? ''), 2000);
if ($customSystem !== '') {
    $system .= "\n\nAdditional instructions:\n" . $customSystem;
}

$model = face_clean_text((string) ($input['model'] ?? ''), 120);
if ($model === '') {
    $model = cfg('OPENCODE_MODEL', 'deepseek-v4.1-flash');
}

$baseUrl = rtrim(cfg('OPENCODE_BASE_URL', 'https://opencode.ai/zen/go/v1'), '/');
$timeout = (int) cfg('OPENCODE_TIMEOUT', '180');
$timeout = max(30, min(600, $timeout));
$temperature = $mode === 'agent' ? 0.7 : 0.8;

$timeSensitive = (bool) preg_match('/\b(today|tonight|now|latest|news|current|weather|price|score|release|live|2026)\b/i', $lastUser);
$cachePayload = [
    'model' => $model,
    'mode' => $mode,
    'system' => $system,
    'messages' => $messages,
    'temperature' => $temperature,
];
$cacheKey=face_cache_key($cachePayload);
$cacheTtl=max(0, (int) cfg('FACE_CACHE_TTL', '86400'));
if ($useCache && !$webUsed && !$timeSensitive && $cacheTtl > 0) {
    $cached=face_cache_read($cacheKey, $cacheTtl);
    if ($cached !== null && isset($cached['text']) && is_string($cached['text'])) {
        face_json_out([
            'text' => $cached['text'],
            'model' => $model,
            'mode' => $mode,
            'cached' => true,
            'rag' => $ragUsed,
        ]);
    }
}

$payloadMessages = array_merge(
    [['role' => 'system', 'content' => $system]],
    $messages
);

/**
 * @param list<array{role:string,content:string}> $messages
 * @return array{ok:bool,text?:string,error?:string,status?:int}
 */
function face_chat_call_model(string $baseUrl, string $apiKey, string $model, array $messages, float $temperature, int $timeout): array
{
    $body = json_encode([
        'model' => $model,
        'messages' => $messages,
        'temperature' => $temperature,
        'stream' => false,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($body)) {
        return ['ok' => false, 'error' => 'Could not build the request.', 'status' => 500];
    }
    $response = face_http_post(
        $baseUrl . '/chat/completions',
        $body,
        [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $apiKey,
            'x-opencode-session' => face_opencode_session(),
        ],
        $timeout
    );
    if ($response['status'] === 0) {
        return ['ok' => false, 'error' => 'Could not reach OpenCode. Check your connection or OPENCODE_BASE_URL.', 'status' => 502];
    }
    $decoded = json_decode($response['body'], true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'OpenCode returned an unexpected response.', 'status' => 502];
    }
    if ($response['status'] < 200 || $response['status'] >= 300) {
        $detail = $decoded['error']['message'] ?? $decoded['message'] ?? 'OpenCode request failed.';
        return ['ok' => false, 'error' => (string) $detail, 'status' => $response['status']];
    }
    $text = $decoded['choices'][0]['message']['content'] ?? '';
    if (!is_string($text) || trim($text) === '') {
        return ['ok' => false, 'error' => 'OpenCode returned an empty reply.', 'status' => 502];
    }
    return ['ok' => true, 'text' => trim($text)];
}

$result=face_chat_call_model($baseUrl, $apiKey, $model, $payloadMessages, $temperature, $timeout);
if (!$result['ok']) {
    $status=(int) ($result['status'] ?? 502);
    $httpStatus=in_array($status, [401, 403], true) ? 401 : 502;
    face_json_out(['error' => (string) ($result['error'] ?? 'OpenCode request failed.'), 'status' => $status], $httpStatus);
}

$text=(string) $result['text'];
$toolUsed=false;
for ($round=0; $round < 2; $round++) {
    $tools=face_extract_tool_directives($text);
    if ($tools === []) {
        break;
    }
    $toolUsed=true;
    $toolResults=[];
    foreach ($tools as $tool) {
        $toolResults[]=face_run_tool($tool, $username);
    }
    $cleaned=trim(face_strip_tool_directives($text));
    $payloadMessages[]=['role' => 'assistant', 'content' => $cleaned !== '' ? $cleaned : 'Let me check that.'];
    $payloadMessages[]=['role' => 'user', 'content' => "Tool results:\n" . implode("\n\n", $toolResults) . "\n\nUse these results to answer my previous question. Do not mention the tool mechanism or show the raw tool directives."];
    $next=face_chat_call_model($baseUrl, $apiKey, $model, $payloadMessages, $temperature, $timeout);
    if (!$next['ok']) {
        break;
    }
    $text=(string) $next['text'];
}

$text=trim(face_strip_tool_directives($text));
if ($text === '') {
    $text='I checked, but I could not find a clear answer.';
}

if ($useCache && !$webUsed && !$toolUsed && !$timeSensitive && $cacheTtl > 0) {
    face_cache_write($cacheKey, [
        'text' => $text,
        'model' => $model,
        'mode' => $mode,
        'created' => time(),
    ]);
}

face_json_out([
    'text' => $text,
    'model' => $model,
    'mode' => $mode,
    'cached' => false,
    'rag' => $ragUsed,
]);
