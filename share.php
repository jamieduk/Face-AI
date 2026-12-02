<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$token=(string) ($_GET['t'] ?? '');
$snapshot=$token !== '' ? face_share_read($token) : null;

function share_escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function share_render(string $text): string
{
    $parts=preg_split('/(```[^\n]*\n[\s\S]*?```)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
    $html='';
    foreach ($parts as $part) {
        if ($part === '') {
            continue;
        }
        if (preg_match('/^```([^\n`]*)\n?([\s\S]*?)```$/', $part, $match)) {
            $lang=trim($match[1]);
            $html .= '<div class="code"><div class="code-head">' . share_escape($lang !== '' ? $lang : 'code') . '</div><pre><code>' . share_escape($match[2]) . '</code></pre></div>';
            continue;
        }
        $escaped=share_escape($part);
        $escaped=(string) preg_replace_callback('/\[\[ebay:\s*([^\]]+)\]\]/i', static function (array $m): string {
            $raw=html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $bits=array_map('trim', explode('|', $raw));
            $query=(string) array_shift($bits);
            $lower=array_map('strtolower', $bits);
            $url=face_ebay_url($query, [
                'buyItNow' => in_array('bin', $lower, true),
                'cheapest' => in_array('cheapest', $lower, true),
            ]);
            return '<a class="ebay" href="' . share_escape($url) . '" target="_blank" rel="noopener noreferrer">eBay: ' . share_escape($query) . '</a>';
        }, $escaped);
        $escaped=(string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $escaped);
        $escaped=(string) preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped);
        $escaped=(string) preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/', static function (array $m): string {
            return '<a href="' . share_escape($m[2]) . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>';
        }, $escaped);
        $html .= '<div class="text">' . nl2br($escaped) . '</div>';
    }
    return $html;
}

http_response_code($snapshot === null ? 404 : 200);
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $snapshot !== null ? share_escape((string) ($snapshot['title'] ?? 'Shared conversation')) : 'Share not found' ?> · Face AI</title>
    <link rel="icon" type="image/x-icon" href="/images/favicon.ico">
    <style>
        :root { color-scheme: dark; --bg:#080d17; --panel:#121b2d; --stroke:rgba(140,170,220,.18); --text:#eaf1ff; --muted:#97a9c7; --accent:#3ad6c0; }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; font-family:"Segoe UI",system-ui,-apple-system,sans-serif; color:var(--text); background:radial-gradient(1000px 700px at 50% -10%, #1a2a4a, transparent 60%), linear-gradient(160deg,#080d17,#0e1729); }
        .wrap { width:min(860px,94vw); margin:0 auto; padding:28px 0 60px; }
        .top { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:18px; }
        .brand { display:flex; align-items:center; gap:9px; font-weight:700; letter-spacing:.02em; color:#dce7fb; }
        .dot { width:10px; height:10px; border-radius:50%; background:var(--accent); box-shadow:0 0 18px rgba(58,214,192,.7); }
        h1 { margin:0 0 4px; font-size:22px; }
        .meta { color:var(--muted); font-size:12.5px; }
        .copy { border:1px solid var(--stroke); border-radius:10px; padding:9px 13px; font:inherit; font-size:12.5px; font-weight:650; color:#cfe0ff; background:rgba(255,255,255,.05); cursor:pointer; }
        .copy:hover { border-color:rgba(58,214,192,.45); color:#fff; }
        .messages { display:flex; flex-direction:column; gap:12px; margin-top:20px; }
        .msg { padding:14px 16px; border-radius:14px; border:1px solid var(--stroke); background:rgba(18,27,45,.82); }
        .msg.user { border-color:rgba(122,168,255,.28); background:rgba(122,168,255,.08); }
        .who { display:block; font-size:10.5px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:var(--muted); margin-bottom:7px; }
        .msg.user .who { color:#9db9ff; }
        .msg.face .who { color:var(--accent); }
        .text { line-height:1.6; font-size:14px; overflow-wrap:anywhere; }
        .text a { color:#7fe6d8; text-underline-offset:2px; }
        .text a.ebay { display:inline-block; margin:4px 0; padding:5px 9px; border-radius:8px; border:1px solid rgba(255,196,0,.3); background:rgba(255,196,0,.1); color:#ffe9a3; font-weight:700; text-decoration:none; }
        .code { margin:10px 0; border-radius:11px; border:1px solid var(--stroke); background:#070c15; overflow:hidden; }
        .code-head { padding:6px 10px; font-size:10px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#8fa2c4; background:rgba(122,168,255,.08); border-bottom:1px solid rgba(140,170,220,.14); }
        pre { margin:0; padding:12px; overflow-x:auto; }
        code { font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; font-size:12.5px; line-height:1.55; color:#d7e5ff; }
        .not-found { padding:34px 22px; text-align:center; border:1px solid var(--stroke); border-radius:18px; background:var(--panel); }
        .not-found p { color:var(--muted); }
        @media(max-width:560px){ .top{align-items:flex-start;flex-direction:column} }
    </style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <div class="brand"><span class="dot"></span> Face AI</div>
        <?php if ($snapshot !== null): ?>
            <button id="copyShare" class="copy" type="button">Copy share link</button>
        <?php endif; ?>
    </div>
    <?php if ($snapshot === null): ?>
        <div class="not-found">
            <h1>Share not found</h1>
            <p>This shared conversation does not exist or has been removed.</p>
        </div>
    <?php else: ?>
        <h1><?= share_escape((string) ($snapshot['title'] ?? 'Shared conversation')) ?></h1>
        <div class="meta">Shared <?= share_escape(gmdate('j F Y, H:i', (int) ($snapshot['created'] ?? time()))) ?> UTC · read-only</div>
        <div class="messages">
            <?php foreach (($snapshot['messages'] ?? []) as $message): ?>
                <?php if (!is_array($message)) continue; ?>
                <?php $role=($message['role'] ?? '') === 'user' ? 'user' : 'face'; ?>
                <div class="msg <?= share_escape($role) ?>">
                    <span class="who"><?= $role === 'user' ? 'You' : 'Face' ?></span>
                    <?= share_render((string) ($message['content'] ?? '')) ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php if ($snapshot !== null): ?>
<script>
    document.getElementById('copyShare').addEventListener('click', async (event) => {
        const button = event.currentTarget;
        try {
            await navigator.clipboard.writeText(window.location.href);
            button.textContent = 'Copied!';
        } catch {
            window.prompt('Copy this share link:', window.location.href);
        }
        window.setTimeout(() => { button.textContent = 'Copy share link'; }, 1400);
    });
</script>
<?php endif; ?>
</body>
</html>
