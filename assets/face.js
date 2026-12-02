(() => {
    'use strict';

    const boot = window.FACE_BOOT || {};
    const STORAGE_KEY = 'php-face-settings-v1';

    const DEFAULTS = {
        voice: boot.defaultVoice || '',
        speed: 1.0,
        volume: 1.0,
        sentencePause: 280,
        responseDelay: 350,
        mouthSensitivity: 1.0,
        mouthSmoothing: 0.55,
        blinkRate: 10,
        idleMotion: 1.0,
        useWhisper: false,
        whisperEndpoint: boot.whisperEndpoint || 'http://127.0.0.1:8182/inference',
        useOpencode: false,
        autoSendStt: false,
        mode: 'chat',
        ebaySite: boot.ebaySite || 'ebay.co.uk',
        ebayExclusions: boot.ebayExclusions || '-broken -faulty',
        useWebTools: true,
        useRag: false,
        useCache: true,
    };

    const PY_EXAMPLES = {
        greeting: `print("Hello from the Python sandbox!")
print("Charts, animations and games all run locally without a Node server.")`,

        chart: `from face_sandbox import bar_chart

sales = [12, 19, 7, 24, 15, 9]
bar_chart(
    sales,
    labels=["Mon", "Tue", "Wed", "Thu", "Fri", "Sat"],
    title="Sales this week",
    filename="chart.svg",
)
print("Saved chart.svg")`,

        line: `import math
from face_sandbox import line_chart

x = [i / 10 for i in range(0, 63)]
wave = [math.sin(v) for v in x]
trend = [v * 0.35 for v in x]
line_chart([wave, trend], title="Sine wave", filename="line.svg")
print("Saved line.svg")`,

        animation: `from face_sandbox import write_html

page = """<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
  html, body { margin: 0; height: 100%; background: #0b1220; overflow: hidden; }
  canvas { display: block; width: 100vw; height: 100vh; }
</style>
</head>
<body>
<canvas id="c"></canvas>
<script>
const c = document.getElementById('c');
const ctx = c.getContext('2d');
const balls = [];
function resize() { c.width = innerWidth; c.height = innerHeight; }
addEventListener('resize', resize); resize();
for (let i = 0; i < 26; i++) {
  balls.push({
    x: Math.random() * c.width, y: Math.random() * c.height,
    vx: (Math.random() - .5) * 4, vy: (Math.random() - .5) * 4,
    r: 6 + Math.random() * 18, hue: Math.random() * 360
  });
}
function frame() {
  ctx.fillStyle = 'rgba(11,18,32,.22)';
  ctx.fillRect(0, 0, c.width, c.height);
  for (const b of balls) {
    b.x += b.vx; b.y += b.vy;
    if (b.x < b.r || b.x > c.width - b.r) b.vx *= -1;
    if (b.y < b.r || b.y > c.height - b.r) b.vy *= -1;
    ctx.beginPath(); ctx.arc(b.x, b.y, b.r, 0, Math.PI * 2);
    ctx.fillStyle = 'hsl(' + b.hue + ',85%,60%)'; ctx.fill();
  }
  requestAnimationFrame(frame);
}
frame();
</script>
</body>
</html>"""

write_html("animation.html", page)
print("Saved animation.html")`,

        game: `from face_sandbox import write_html

page = """<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
  html, body { margin: 0; height: 100%; background: #08101d; color: #eaf1ff; font-family: system-ui; overflow: hidden; }
  canvas { display: block; }
  .hud { position: fixed; top: 14px; left: 18px; font-size: 18px; font-weight: 700; }
  .hint { position: fixed; bottom: 14px; left: 18px; color: #8fa2c4; font-size: 13px; }
</style>
</head>
<body>
<div class="hud">Score: <span id="s">0</span> · Time: <span id="t">20</span></div>
<div class="hint">Click the glowing target. Get as many as you can in 20 seconds.</div>
<canvas id="c"></canvas>
<script>
const c = document.getElementById('c');
const ctx = c.getContext('2d');
const s = document.getElementById('s');
const t = document.getElementById('t');
let score = 0, left = 20, started = performance.now();
const target = { x: 100, y: 100, r: 34 };
function size() { c.width = innerWidth; c.height = innerHeight; }
addEventListener('resize', size); size();
function place() {
  target.r = 26 + Math.random() * 22;
  target.x = target.r + Math.random() * (c.width - 2 * target.r);
  target.y = target.r + 40 + Math.random() * (c.height - 2 * target.r - 40);
}
place();
c.addEventListener('pointerdown', (e) => {
  const dx = e.clientX - target.x, dy = e.clientY - target.y;
  if (dx * dx + dy * dy <= target.r * target.r) {
    score++; s.textContent = score; place();
  }
});
function loop() {
  const now = performance.now();
  left = Math.max(0, 20 - (now - started) / 1000);
  t.textContent = left.toFixed(1);
  ctx.clearRect(0, 0, c.width, c.height);
  ctx.beginPath(); ctx.arc(target.x, target.y, target.r + 10, 0, Math.PI * 2);
  ctx.fillStyle = 'rgba(46,195,173,.18)'; ctx.fill();
  ctx.beginPath(); ctx.arc(target.x, target.y, target.r, 0, Math.PI * 2);
  ctx.fillStyle = '#2ec3ad'; ctx.fill();
  if (left <= 0) {
    ctx.fillStyle = 'rgba(4,8,14,.72)'; ctx.fillRect(0, 0, c.width, c.height);
    ctx.fillStyle = '#eaf1ff'; ctx.textAlign = 'center';
    ctx.font = '700 40px system-ui';
    ctx.fillText('Score: ' + score, c.width / 2, c.height / 2);
    return;
  }
  requestAnimationFrame(loop);
}
loop();
</script>
</body>
</html>"""

write_html("game.html", page)
print("Saved game.html")`,
    };

    let bootCsrf = boot.csrf || '';
    let currentUsername = boot.username || '';
    let history = [];
    let lastAssistantText = '';
    let lastUserText = '';
    let chatLoaded = false;
    let agentData = { notes: [], tasks: [], wishlist: [], memory: [], profile: {} };
    let currentConversationId = boot.activeConversationId || '';
    let ragDocs = [];
    let pendingLeaveAction = null;
    let allowUnload = false;
    let pyRunning = false;
    let pyLastRun = null;

    const $ = (id) => document.getElementById(id);

    const els = {
        faceSvg: $('faceSvg'),
        faceWrap: $('faceWrap'),
        headGroup: $('headGroup'),
        eyeBallL: $('eyeBallL'),
        eyeBallR: $('eyeBallR'),
        gazeL: $('gazeL'),
        gazeR: $('gazeR'),
        closedLidL: $('closedLidL'),
        closedLidR: $('closedLidR'),
        browL: $('browL'),
        browR: $('browR'),
        mouthInner: $('mouthInner'),
        mouthClipShape: $('mouthClipShape'),
        lowerLip: $('lowerLip'),
        tongue: $('tongue'),
        teeth: $('teeth'),
        blushL: $('blushL'),
        blushR: $('blushR'),
        aura: $('aura'),
        caption: $('caption'),
        statusPill: $('statusPill'),
        chatLog: $('chatLog'),
        composer: $('composer'),
        textInput: $('textInput'),
        micBtn: $('micBtn'),
        sendBtn: $('sendBtn'),
        engineHint: $('engineHint'),
        micHint: $('micHint'),
        startOverlay: $('startOverlay'),
        startBtn: $('startBtn'),
        settings: $('settings'),
        settingsBackdrop: $('settingsBackdrop'),
        settingsBtn: $('settingsBtn'),
        closeSettings: $('closeSettings'),
        voiceSelect: $('voiceSelect'),
        whisperEndpoint: $('whisperEndpoint'),
        useWhisper: $('useWhisper'),
        useOpencode: $('useOpencode'),
        autoSendStt: $('autoSendStt'),
        opencodeNote: $('opencodeNote'),
        testVoice: $('testVoice'),
        resetSettings: $('resetSettings'),
        modeChat: $('modeChat'),
        modeAgent: $('modeAgent'),
        modeTest: $('modeTest'),
        newConvoBtn: $('newConvoBtn'),
        pythonBtn: $('pythonBtn'),
        pythonPanel: $('pythonPanel'),
        pythonBackdrop: $('pythonBackdrop'),
        closePython: $('closePython'),
        pyPrompt: $('pyPrompt'),
        pyGenerate: $('pyGenerate'),
        pyCode: $('pyCode'),
        pyRun: $('pyRun'),
        pyClear: $('pyClear'),
        pyStatus: $('pyStatus'),
        pyOutput: $('pyOutput'),
        pyFiles: $('pyFiles'),
        pyPreview: $('pyPreview'),
        toolsBtn: $('toolsBtn'),
        replayBtn: $('replayBtn'),
        quickBar: $('quickBar'),
        agentPanel: $('agentPanel'),
        agentBackdrop: $('agentBackdrop'),
        closeAgent: $('closeAgent'),
        agentUsername: $('agentUsername'),
        switchUser: $('switchUser'),
        agentUserHint: $('agentUserHint'),
        agentName: $('agentName'),
        agentLocation: $('agentLocation'),
        agentCurrency: $('agentCurrency'),
        agentEbaySite: $('agentEbaySite'),
        agentEbayExclusions: $('agentEbayExclusions'),
        saveProfile: $('saveProfile'),
        exportData: $('exportData'),
        quickEbay: $('quickEbay'),
        quickNote: $('quickNote'),
        quickTask: $('quickTask'),
        quickMemory: $('quickMemory'),
        clearChat: $('clearChat'),
        refreshAgent: $('refreshAgent'),
        noteInput: $('noteInput'),
        addNote: $('addNote'),
        notesList: $('notesList'),
        taskInput: $('taskInput'),
        addTask: $('addTask'),
        tasksList: $('tasksList'),
        wishInput: $('wishInput'),
        addWish: $('addWish'),
        wishlistList: $('wishlistList'),
        memoryInput: $('memoryInput'),
        addMemory: $('addMemory'),
        memoryList: $('memoryList'),
        useWebTools: $('useWebTools'),
        useRag: $('useRag'),
        ragToggle: $('ragToggle'),
        useCache: $('useCache'),
        newConversation: $('newConversation'),
        refreshHistory: $('refreshHistory'),
        clearHistory: $('clearHistory'),
        historySearch: $('historySearch'),
        searchHistory: $('searchHistory'),
        historySearchResults: $('historySearchResults'),
        historyList: $('historyList'),
        ragFile: $('ragFile'),
        ragUpload: $('ragUpload'),
        ragStatus: $('ragStatus'),
        ragDocs: $('ragDocs'),
        leaveModal: $('leaveModal'),
        leaveStay: $('leaveStay'),
        leaveRefresh: $('leaveRefresh'),
        leaveConfirm: $('leaveConfirm'),
    };

    const clamp = (n, min, max) => Math.min(max, Math.max(min, n));

    const RANGE_CONFIG = [
        { id: 'speed', key: 'speed', out: 'speedOut', fmt: (v) => v.toFixed(2) + '\u00d7' },
        { id: 'volume', key: 'volume', out: 'volumeOut', fmt: (v) => Math.round(v * 100) + '%' },
        { id: 'sentencePause', key: 'sentencePause', out: 'sentencePauseOut', fmt: (v) => Math.round(v) + ' ms' },
        { id: 'responseDelay', key: 'responseDelay', out: 'responseDelayOut', fmt: (v) => Math.round(v) + ' ms' },
        { id: 'mouthSensitivity', key: 'mouthSensitivity', out: 'mouthSensitivityOut', fmt: (v) => v.toFixed(2) },
        { id: 'mouthSmoothing', key: 'mouthSmoothing', out: 'mouthSmoothingOut', fmt: (v) => v.toFixed(2) },
        { id: 'blinkRate', key: 'blinkRate', out: 'blinkRateOut', fmt: (v) => Math.round(v) + ' /min' },
        { id: 'idleMotion', key: 'idleMotion', out: 'idleMotionOut', fmt: (v) => v.toFixed(2) },
    ];

    const TOGGLE_CONFIG = [
        { id: 'useWhisper', key: 'useWhisper' },
        { id: 'useOpencode', key: 'useOpencode' },
        { id: 'autoSendStt', key: 'autoSendStt' },
        { id: 'useWebTools', key: 'useWebTools' },
        { id: 'useRag', key: 'useRag' },
        { id: 'ragToggle', key: 'useRag' },
        { id: 'useCache', key: 'useCache' },
    ];

    /* ---------------- settings persistence ---------------- */

    function sanitizeSettings(raw) {
        const out = { ...DEFAULTS };
        if (!raw || typeof raw !== 'object') return out;
        for (const key of Object.keys(DEFAULTS)) {
            if (!(key in raw)) continue;
            const value = raw[key];
            if (typeof DEFAULTS[key] === 'boolean') {
                out[key] = Boolean(value);
            } else if (typeof DEFAULTS[key] === 'number') {
                const num = Number(value);
                if (Number.isFinite(num)) out[key] = num;
            } else {
                out[key] = String(value);
            }
        }
        return out;
    }

    function loadSettings() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            if (raw) return sanitizeSettings(JSON.parse(raw));
        } catch { /* ignore */ }
        return { ...DEFAULTS };
    }

    let settings = loadSettings();

    function saveSettings() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(settings));
        } catch { /* ignore */ }
    }

    /* ---------------- status / caption / log ---------------- */

    const STATUS_LABELS = {
        idle: 'Idle',
        listening: 'Listening',
        thinking: 'Thinking',
        speaking: 'Speaking',
    };

    let statusName = 'idle';

    function setStatus(name) {
        statusName = name;
        els.statusPill.textContent = STATUS_LABELS[name] || name;
        els.statusPill.className = 'status ' + name;
    }

    let captionTimer = 0;

    function setCaption(text, autoClear = true) {
        clearTimeout(captionTimer);
        els.caption.textContent = text || '';
        els.caption.classList.toggle('show', Boolean(text));
        if (text && autoClear) {
            captionTimer = window.setTimeout(() => {
                if (statusName === 'idle') els.caption.classList.remove('show');
            }, 6500);
        }
    }

    function escapeForRegExp(value) {
        return String(value).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function safeUrl(value) {
        try {
            const url = new URL(String(value), window.location.href);
            return ['http:', 'https:', 'mailto:'].includes(url.protocol) ? url.href : '';
        } catch {
            return '';
        }
    }

    function buildEbayUrl(rawQuery, options = {}) {
        const site = options.site || settings.ebaySite || 'ebay.co.uk';
        let query = String(rawQuery || '').trim();
        let bin = Boolean(options.bin || options.buyItNow);
        let cheapest = Boolean(options.cheapest);
        let condition = String(options.condition || '').toLowerCase();
        const lower = query.toLowerCase();
        if (/\b(buy\s*it\s*now|bin)\b/.test(lower)) {
            bin = true;
            query = query.replace(/\b(buy\s*it\s*now|bin)\b/gi, ' ');
        }
        if (/\b(cheapest|lowest\s+price|price\s+lowest)\b/.test(lower)) {
            cheapest = true;
            query = query.replace(/\b(cheapest|lowest\s+price|price\s+lowest)\b/gi, ' ');
        }
        query = query.replace(/\b(?:on\s+)?ebay\b/gi, ' ');
        query = query.replace(/\b(?:please|search|find|for\s+me|item|items)\b/gi, ' ');
        query = query.replace(/\s+/g, ' ').trim();
        const exclusions = String(options.exclusions !== undefined ? options.exclusions : (settings.ebayExclusions || '')).trim();
        if (exclusions) {
            for (const term of exclusions.split(/\s+/)) {
                if (!term) continue;
                const re = new RegExp('(^|\\s)' + escapeForRegExp(term) + '(?=\\s|$)', 'i');
                if (!re.test(query)) query += ' ' + term;
            }
            query = query.replace(/\s+/g, ' ').trim();
        }
        const params = new URLSearchParams();
        params.set('_nkw', query);
        params.set('_sacat', '0');
        if (bin) params.set('LH_BIN', '1');
        if (cheapest) params.set('_sop', '15');
        const conditions = { new: '1000', 'open box': '1500', openbox: '1500', refurb: '2500', refurbished: '2500', used: '3000' };
        if (condition && conditions[condition]) params.set('LH_ItemCondition', conditions[condition]);
        if (options.ukOnly !== false) params.set('LH_PrefLoc', '1');
        return { query, url: 'https://www.' + site + '/sch/i.html?' + params.toString(), bin, cheapest, condition };
    }

    function parseEbayDirective(inner) {
        const parts = String(inner).split('|').map((part) => part.trim()).filter(Boolean);
        const query = parts.shift() || '';
        const options = {};
        for (const part of parts) {
            const lower = part.toLowerCase();
            if (lower === 'bin' || lower === 'buyitnow' || lower === 'buy it now') options.bin = true;
            else if (lower === 'cheapest' || lower === 'lowest') options.cheapest = true;
            else if (['new', 'used', 'refurb', 'refurbished', 'open box'].includes(lower)) options.condition = lower;
            else if (lower.startsWith('exclusions=')) options.exclusions = part.slice('exclusions='.length).trim();
            else if (lower.startsWith('site=')) options.site = part.slice('site='.length).trim();
            else if (part.startsWith('-')) options.exclusions = (options.exclusions ? options.exclusions + ' ' : '') + part;
        }
        return { query, options };
    }

    function directiveQuery(value) {
        return String(value).replace(/[\[\]|]/g, ' ').replace(/\s+/g, ' ').trim();
    }

    function makeEbayCard(query, options = {}, compact = false) {
        const built = buildEbayUrl(query, options);
        const card = document.createElement('div');
        card.className = 'ebay-card' + (compact ? ' compact' : '');
        const head = document.createElement('div');
        head.className = 'ebay-head';
        const logo = document.createElement('span');
        logo.className = 'ebay-logo';
        logo.textContent = 'eBay';
        const label = document.createElement('span');
        label.className = 'ebay-query';
        label.textContent = built.query || 'search';
        head.append(logo, label);
        const actions = document.createElement('div');
        actions.className = 'ebay-actions';
        const open = document.createElement('a');
        open.className = 'ebay-open';
        open.href = built.url;
        open.target = '_blank';
        open.rel = 'noopener noreferrer';
        open.textContent = 'Open eBay search';
        const save = document.createElement('button');
        save.type = 'button';
        save.className = 'ebay-save';
        save.textContent = 'Save search';
        save.addEventListener('click', async () => {
            try {
                await addAgentItem('wishlist', built.query, { url: built.url });
                flashButton(save, 'Saved');
            } catch {
                flashButton(save, 'Failed');
            }
        });
        actions.append(open, save);
        card.append(head, actions);
        return card;
    }

    function makeCodeBlock(code, lang) {
        const wrap = document.createElement('div');
        wrap.className = 'code-block';
        const head = document.createElement('div');
        head.className = 'code-head';
        const label = document.createElement('span');
        label.className = 'code-lang';
        label.textContent = lang || 'code';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'code-copy';
        button.setAttribute('aria-label', 'Copy code');
        button.innerHTML = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M9 3h9a2 2 0 0 1 2 2v11h-2V5H9V3Zm-4 4h9a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Zm0 2v10h9V9H5Z"/></svg><span class="btn-label">Copy</span>';
        button.addEventListener('click', () => copyToClipboard(code, button));
        const pre = document.createElement('pre');
        const codeEl = document.createElement('code');
        codeEl.textContent = code;
        pre.appendChild(codeEl);
        head.append(label, button);
        wrap.append(head, pre);
        return wrap;
    }

    function renderInline(text) {
        const frag = document.createDocumentFragment();
        const re = /\[\[ebay:\s*([^\]]+)\]\]|`([^`]+)`|\*\*([^*]+)\*\*|\*([^*\n]+)\*|\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)|(https?:\/\/[^\s<]+)/gi;
        let last = 0;
        let match;
        while ((match = re.exec(text)) !== null) {
            if (match.index > last) frag.appendChild(document.createTextNode(text.slice(last, match.index)));
            if (match[1]) {
                const parsed = parseEbayDirective(match[1]);
                frag.appendChild(makeEbayCard(parsed.query, parsed.options, true));
            } else if (match[2]) {
                const code = document.createElement('code');
                code.className = 'inline-code';
                code.textContent = match[2];
                frag.appendChild(code);
            } else if (match[3]) {
                const strong = document.createElement('strong');
                strong.textContent = match[3];
                frag.appendChild(strong);
            } else if (match[4]) {
                const em = document.createElement('em');
                em.textContent = match[4];
                frag.appendChild(em);
            } else if (match[5] && match[6]) {
                const url = safeUrl(match[6]);
                if (url) {
                    const a = document.createElement('a');
                    a.href = url;
                    a.target = '_blank';
                    a.rel = 'noopener noreferrer';
                    a.textContent = match[5];
                    frag.appendChild(a);
                } else {
                    frag.appendChild(document.createTextNode(match[0]));
                }
            } else if (match[7]) {
                let urlText = match[7];
                let trailing = '';
                const trimmed = urlText.replace(/[.,;:!?]+$/, '');
                if (trimmed !== urlText) {
                    trailing = urlText.slice(trimmed.length);
                    urlText = trimmed;
                }
                const url = safeUrl(urlText);
                if (url) {
                    const a = document.createElement('a');
                    a.href = url;
                    a.target = '_blank';
                    a.rel = 'noopener noreferrer';
                    a.textContent = urlText;
                    frag.appendChild(a);
                } else {
                    frag.appendChild(document.createTextNode(urlText));
                }
                if (trailing) frag.appendChild(document.createTextNode(trailing));
            }
            last = re.lastIndex;
        }
        if (last < text.length) frag.appendChild(document.createTextNode(text.slice(last)));
        return frag;
    }

    function renderTextBlocks(text) {
        const frag = document.createDocumentFragment();
        const lines = String(text).replace(/\r\n/g, '\n').split('\n');
        let paragraph = [];
        let list = null;
        const flushParagraph = () => {
            if (!paragraph.length) return;
            const p = document.createElement('p');
            p.appendChild(renderInline(paragraph.join(' ')));
            frag.appendChild(p);
            paragraph = [];
        };
        const flushList = () => {
            if (!list) return;
            frag.appendChild(list.el);
            list = null;
        };
        for (const rawLine of lines) {
            const line = rawLine.trim();
            if (!line) {
                flushParagraph();
                flushList();
                continue;
            }
            const heading = line.match(/^(#{1,6})\s+(.*)$/);
            if (heading) {
                flushParagraph();
                flushList();
                const h = document.createElement('div');
                h.className = 'md-h md-h' + Math.min(6, heading[1].length);
                h.appendChild(renderInline(heading[2]));
                frag.appendChild(h);
                continue;
            }
            const unordered = line.match(/^[-*]\s+(.*)$/);
            const ordered = line.match(/^\d+\.\s+(.*)$/);
            if (unordered || ordered) {
                flushParagraph();
                const type = unordered ? 'ul' : 'ol';
                if (!list || list.type !== type) {
                    flushList();
                    const el = document.createElement(type);
                    el.className = 'md-list';
                    list = { el, type };
                }
                const li = document.createElement('li');
                li.appendChild(renderInline((unordered || ordered)[1]));
                list.el.appendChild(li);
                continue;
            }
            if (/^>\s?/.test(line)) {
                flushParagraph();
                flushList();
                const quote = document.createElement('blockquote');
                quote.appendChild(renderInline(line.replace(/^>\s?/, '')));
                frag.appendChild(quote);
                continue;
            }
            if (/^---+$/.test(line)) {
                flushParagraph();
                flushList();
                frag.appendChild(document.createElement('hr'));
                continue;
            }
            if (list) flushList();
            paragraph.push(line);
        }
        flushParagraph();
        flushList();
        return frag;
    }

    function renderMarkdown(text) {
        const frag = document.createDocumentFragment();
        const parts = String(text).replace(/\r\n/g, '\n').split(/(```[^\n]*\n[\s\S]*?```)/g);
        for (const part of parts) {
            if (!part) continue;
            if (part.startsWith('```')) {
                const match = part.match(/^```([^\n`]*)\n?([\s\S]*?)```$/);
                frag.appendChild(makeCodeBlock((match?.[2] || '').replace(/\n$/, ''), (match?.[1] || '').trim()));
            } else {
                frag.appendChild(renderTextBlocks(part));
            }
        }
        return frag;
    }

    function makeActionButton(label, title, iconSvg, onClick) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'action-btn';
        button.title = title;
        button.setAttribute('aria-label', title);
        button.innerHTML = iconSvg + '<span class="btn-label">' + label + '</span>';
        button.addEventListener('click', onClick);
        return button;
    }

    const ICONS = {
        replay: '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M12 5V2L7 6l5 4V7a5 5 0 1 1-5 5H5a7 7 0 1 0 7-7Z"/></svg>',
        copy: '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M9 3h9a2 2 0 0 1 2 2v11h-2V5H9V3Zm-4 4h9a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Zm0 2v10h9V9H5Z"/></svg>',
        note: '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M5 3h14a2 2 0 0 1 2 2v10l-6 6H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm8 16 4-4h-4v4ZM7 7v2h10V7H7Zm0 4v2h7v-2H7Z"/></svg>',
        task: '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2Z"/></svg>',
        ebay: '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M21.5 11.4c-.2-1.6-1.6-2.6-3.6-2.6-2.2 0-3.7 1.2-4 3.1h1.8c.2-.8.9-1.3 2-1.3 1 0 1.6.4 1.6 1v.3l-2.5.3c-1.8.2-3 1.1-3 2.7 0 1.5 1.1 2.5 2.9 2.5 1.5 0 2.5-.6 3.1-1.7l.2 1.5h1.7c-.1-.5-.2-1.2-.2-2v-3.8Zm-1.8 2.4c0 1.1-.8 1.8-2 1.8-.8 0-1.3-.3-1.3-.9 0-.5.4-.8 1.4-1l1.9-.2v.3Z"/><path fill="currentColor" d="M8.2 8.8c-2.4 0-4.1 1.6-4.1 4.1v4.7h1.8v-1.1c.6.8 1.5 1.2 2.7 1.2 2 0 3.5-1.3 3.5-3.2V8.8H8.2Zm1.9 4.5c0 1.3-.8 2.1-2 2.1-1.1 0-1.9-.8-1.9-2.1 0-1.2.8-2 1.9-2 1.2 0 2 .8 2 2Z"/></svg>',
    };

    function buildMessageActions(role, text) {
        const actions = document.createElement('div');
        actions.className = 'msg-actions';
        if (role === 'assistant') {
            actions.append(makeActionButton('Replay', 'Replay this reply aloud', ICONS.replay, () => speak(text)));
            actions.append(makeActionButton('Copy', 'Copy this reply', ICONS.copy, (event) => copyToClipboard(text, event.currentTarget)));
            actions.append(makeActionButton('Note', 'Save this reply as a note', ICONS.note, async (event) => {
                try { await addAgentItem('notes', text); flashButton(event.currentTarget, 'Saved'); }
                catch { flashButton(event.currentTarget, 'Failed'); }
            }));
            actions.append(makeActionButton('Task', 'Add this reply as a task', ICONS.task, async (event) => {
                try { await addAgentItem('tasks', text); flashButton(event.currentTarget, 'Added'); }
                catch { flashButton(event.currentTarget, 'Failed'); }
            }));
            actions.append(makeActionButton('eBay', 'Build an eBay search from the last request', ICONS.ebay, () => {
                const seed = lastUserText || text;
                const query = window.prompt('eBay search terms', seed);
                if (query && query.trim()) runEbaySearch(query.trim(), { save: false });
            }));
        }
        return actions;
    }

    async function copyToClipboard(text, button) {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
            } else {
                const area = document.createElement('textarea');
                area.value = text;
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.appendChild(area);
                area.select();
                document.execCommand('copy');
                area.remove();
            }
            if (button) flashButton(button, 'Copied');
        } catch {
            if (button) flashButton(button, 'Failed');
        }
    }

    function flashButton(button, label) {
        if (!button) return;
        const target = button.querySelector('.btn-label') || button;
        const previous = target.textContent;
        target.textContent = label;
        button.classList.add('flash');
        window.setTimeout(() => {
            target.textContent = previous;
            button.classList.remove('flash');
        }, 1200);
    }

    function addMessage(role, text, options = {}) {
        if (!text) return null;
        const isError = Boolean(options.isError);
        const row = document.createElement('div');
        row.className = 'msg ' + (role === 'user' ? 'user' : 'face') + (isError ? ' error' : '');
        const who = document.createElement('span');
        who.className = 'who';
        who.textContent = role === 'user' ? 'You' : 'Face';
        const body = document.createElement('div');
        body.className = 'body';
        if (isError) {
            body.textContent = text;
        } else {
            body.appendChild(renderMarkdown(text));
        }
        row.append(who, body);
        if (!isError && options.actions !== false) {
            const actions = buildMessageActions(role, text);
            if (actions.childNodes.length) row.appendChild(actions);
        }
        els.chatLog.appendChild(row);
        while (els.chatLog.children.length > 80) els.chatLog.firstChild.remove();
        els.chatLog.classList.add('has-items');
        els.chatLog.scrollTop = els.chatLog.scrollHeight;

        if (!isError && (role === 'user' || role === 'assistant')) {
            if (role === 'user') lastUserText = text;
            else lastAssistantText = text;
            if (els.replayBtn) els.replayBtn.disabled = !lastAssistantText;
            if (options.storeHistory !== false) {
                history.push({ role, content: text });
                if (history.length > 20) history.splice(0, history.length - 20);
            }
            if (options.persist !== false) persistMessage(role, text);
        }
        return row;
    }

    function addLog(role, text, isError = false) {
        return addMessage(role, text, { isError, persist: false, storeHistory: false });
    }

    function addMessageBadge(row, label) {
        if (!row) return;
        const body = row.querySelector('.body');
        if (!body) return;
        const badge = document.createElement('span');
        badge.className = 'msg-badge';
        badge.textContent = label;
        body.appendChild(badge);
    }

    async function persistMessage(role, content) {
        try {
            const data = await agentRequest('chat.append', {
                role,
                content,
                conversationId: currentConversationId || undefined,
            });
            if (data.conversationId) currentConversationId = data.conversationId;
            if (els.settings && els.settings.classList.contains('open')) refreshHistory();
        } catch { /* keep the UI working even if persistence fails */ }
    }


    /* ---------------- audio + lip sync ---------------- */

    let audioCtx = null;
    let analyser = null;
    let timeData = null;
    let currentPlayback = null;
    let fakeSpeech = false;

    function getAudioCtx() {
        if (!audioCtx) {
            const Ctor = window.AudioContext || window.webkitAudioContext;
            audioCtx = new Ctor();
        }
        return audioCtx;
    }

    async function resumeAudio() {
        const ctx = getAudioCtx();
        if (ctx.state === 'suspended') {
            try { await ctx.resume(); } catch { /* ignore */ }
        }
        return ctx;
    }

    function stopPlayback() {
        if (!currentPlayback) return;
        const playback = currentPlayback;
        currentPlayback = null;
        analyser = null;
        try { playback.audio.pause(); } catch { /* ignore */ }
        try { playback.audio.removeAttribute('src'); } catch { /* ignore */ }
        for (const node of playback.nodes) {
            try { node.disconnect(); } catch { /* ignore */ }
        }
        if (playback.url) URL.revokeObjectURL(playback.url);
        if (playback.resolve) playback.resolve();
    }

    function playBlob(blob) {
        return new Promise((resolve, reject) => {
            const ctx = getAudioCtx();
            const url = URL.createObjectURL(blob);
            const audio = new Audio();
            audio.src = url;
            audio.preload = 'auto';

            const source = ctx.createMediaElementSource(audio);
            const node = ctx.createAnalyser();
            node.fftSize = 1024;
            node.smoothingTimeConstant = 0.45;
            const gain = ctx.createGain();
            gain.gain.value = clamp(settings.volume, 0, 1.6);

            source.connect(node);
            node.connect(gain);
            gain.connect(ctx.destination);

            analyser = node;
            timeData = new Uint8Array(node.fftSize);

            let done = false;
            const finish = (error) => {
                if (done) return;
                done = true;
                if (currentPlayback && currentPlayback.audio === audio) {
                    currentPlayback = null;
                }
                analyser = null;
                try { source.disconnect(); } catch { /* ignore */ }
                try { node.disconnect(); } catch { /* ignore */ }
                try { gain.disconnect(); } catch { /* ignore */ }
                URL.revokeObjectURL(url);
                if (error) reject(error);
                else resolve();
            };

            currentPlayback = {
                audio,
                url,
                nodes: [source, node, gain],
                resolve: () => finish(null),
            };

            audio.onended = () => finish(null);
            audio.onerror = () => finish(new Error('Audio playback failed.'));

            ctx.resume().catch(() => {});
            audio.play().catch((err) => finish(err));
        });
    }

    function stopSpeech() {
        speechToken += 1;
        stopPlayback();
        fakeSpeech = false;
        if ('speechSynthesis' in window) {
            try { window.speechSynthesis.cancel(); } catch { /* ignore */ }
        }
        els.faceWrap.classList.remove('speaking');
        setStatus('idle');
    }

    function browserSpeak(text, token) {
        return new Promise((resolve) => {
            if (!('speechSynthesis' in window)) {
                resolve();
                return;
            }
            try { window.speechSynthesis.cancel(); } catch { /* ignore */ }

            const utterance = new SpeechSynthesisUtterance(text);
            utterance.rate = clamp(1 / Math.max(0.4, settings.speed), 0.5, 2);
            utterance.pitch = 1;
            utterance.volume = clamp(settings.volume, 0, 1);

            fakeSpeech = true;
            const end = () => {
                fakeSpeech = false;
                resolve();
            };
            utterance.onend = end;
            utterance.onerror = end;
            if (speechToken !== token) {
                fakeSpeech = false;
                resolve();
                return;
            }
            window.speechSynthesis.speak(utterance);
        });
    }

    /* ---------------- TTS ---------------- */

    async function fetchTts(text) {
        const res = await fetch('api/tts.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                text,
                voice: settings.voice,
                speed: settings.speed,
                volume: 1,
                sentence_silence: 0.12,
            }),
        });

        if (!res.ok) {
            let message = 'Text-to-speech failed.';
            try {
                const data = await res.json();
                if (data && data.error) message = data.error;
            } catch { /* ignore */ }
            throw new Error(message);
        }

        const blob = await res.blob();
        if (!blob.size) throw new Error('Text-to-speech returned empty audio.');
        return blob;
    }

    function plainText(text) {
        let value = String(text);
        value = value.replace(/```[\s\S]*?```/g, ' I have put the code on the screen. ');
        value = value.replace(/\[\[ebay:[^\]]+\]\]/gi, ' I have added an eBay link on the screen. ');
        value = value.replace(/\[\[(?:note|task|remember|wish):[^\]]+\]\]/gi, ' Done. ');
        value = value.replace(/\[([^\]]+)\]\([^)]*\)/g, '$1');
        value = value.replace(/`([^`]*)`/g, '$1');
        value = value.replace(/[#>*_~]/g, ' ');
        value = value.replace(/\s+/g, ' ').trim();
        return value;
    }

    function splitSentences(text) {
        const clean = String(text).replace(/\s+/g, ' ').trim();
        if (!clean) return [];
        const rough = clean.match(/[^.!?\u2026]+[.!?\u2026]+["')\]]?|\S[^.!?\u2026]*$/g) || [clean];
        const out = [];
        for (const part of rough) {
            const trimmed = part.trim();
            if (!trimmed) continue;
            if (trimmed.length <= 280) {
                out.push(trimmed);
                continue;
            }
            let buffer = '';
            for (const segment of trimmed.split(/(?<=[,;:])\s+/)) {
                if (buffer && (buffer + ' ' + segment).length > 280) {
                    out.push(buffer.trim());
                    buffer = segment;
                } else {
                    buffer = buffer ? buffer + ' ' + segment : segment;
                }
            }
            if (buffer.trim()) out.push(buffer.trim());
        }
        return out.length ? out : [clean];
    }

    const delay = (ms) => new Promise((resolve) => window.setTimeout(resolve, Math.max(0, ms)));

    let speechToken = 0;

    async function speak(text, options = {}) {
        const clean = plainText(text);
        if (!clean) return;

        stopSpeech();
        const token = speechToken;

        setCaption(clean);
        setStatus('thinking');

        const startDelay = options.delay !== undefined ? options.delay : settings.responseDelay;
        if (startDelay > 0) await delay(startDelay);
        if (token !== speechToken) return;

        const sentences = splitSentences(clean);
        setStatus('speaking');
        els.faceWrap.classList.add('speaking');

        try {
            await resumeAudio();

            let next = fetchTts(sentences[0]);
            for (let i = 0; i < sentences.length; i += 1) {
                const blob = await next;
                if (token !== speechToken) return;

                if (i + 1 < sentences.length) {
                    next = fetchTts(sentences[i + 1]);
                    next.catch(() => {});
                }

                await playBlob(blob);
                if (token !== speechToken) return;

                if (i + 1 < sentences.length && settings.sentencePause > 0) {
                    await delay(settings.sentencePause);
                    if (token !== speechToken) return;
                }
            }
        } catch (err) {
            if (token !== speechToken) return;
            addLog('face', 'Voice: ' + err.message, true);
            setStatus('speaking');
            await browserSpeak(clean, token);
        } finally {
            if (token === speechToken) {
                setStatus('idle');
                els.faceWrap.classList.remove('speaking');
            }
        }
    }

    /* ---------------- OpenCode chat ---------------- */

    async function fetchChat() {
        const messages = history.slice(-20);
        const res = await fetch('api/chat.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Face-CSRF': bootCsrf },
            body: JSON.stringify({
                messages,
                mode: settings.mode,
                web: settings.useWebTools,
                rag: settings.useRag,
                cache: settings.useCache,
            }),
        });

        let data = {};
        try { data = await res.json(); } catch { /* ignore */ }
        if (!res.ok) throw new Error(data.error || 'OpenCode is unavailable.');
        return data;
    }

    /* ---------------- send / transcription ---------------- */

    async function handleSend() {
        const text = els.textInput.value.trim();
        els.textInput.value = '';
        autoGrow();

        if (!text) {
            await speak(boot.welcome || 'Welcome.');
            return;
        }

        if (settings.mode === 'test') {
            addMessage('user', text, { persist: false, storeHistory: false });
            await speak(text);
            return;
        }

        if (await handleLocalCommand(text)) return;

        if (/^ebay\s+/i.test(text)) {
            addMessage('user', text);
            await runEbaySearch(text.replace(/^ebay\s+/i, ''), { save: false });
            return;
        }

        addMessage('user', text);

        if (settings.useOpencode && boot.opencodeAvailable) {
            setStatus('thinking');
            try {
                const reply = await fetchChat();
                const prepared = await prepareAssistantReply(reply.text || '');
                const row = addMessage('assistant', prepared);
                if (row && reply.cached) addMessageBadge(row, 'cache');
                if (row && reply.rag) addMessageBadge(row, 'RAG');
                await speak(prepared);
            } catch (err) {
                addLog('face', 'OpenCode: ' + err.message, true);
                await speak("Sorry, I couldn't reach my brain just now.");
            }
        } else {
            if (settings.mode === 'agent' && !boot.opencodeAvailable) {
                addLog('face', 'Agent Mode needs OpenCode replies. Add OPENCODE_API_KEY to .env, or type /help for local commands.', true);
            }
            await speak(text);
        }
    }

    let mediaRecorder = null;
    let recording = false;
    let recordStream = null;

    async function transcribe(blob) {
        const form = new FormData();
        form.append('audio', blob, 'recording.webm');
        if (settings.whisperEndpoint) form.append('endpoint', settings.whisperEndpoint);

        const res = await fetch('api/stt.php', { method: 'POST', body: form });
        let data = {};
        try { data = await res.json(); } catch { /* ignore */ }
        if (!res.ok) throw new Error(data.error || 'Transcription failed.');
        return (data.text || '').trim();
    }

    async function toggleRecord() {
        if (recording) {
            try { mediaRecorder.stop(); } catch { /* ignore */ }
            return;
        }

        if (!settings.useWhisper) {
            openSettings();
            setStatus('idle');
            addLog('face', 'Enable "Use local Whisper" in settings to record.', true);
            return;
        }

        if (!navigator.mediaDevices || !window.MediaRecorder) {
            addLog('face', 'This browser cannot record audio.', true);
            return;
        }

        try {
            recordStream = await navigator.mediaDevices.getUserMedia({
                audio: { echoCancellation: true, noiseSuppression: true },
            });

            const options = {};
            const preferred = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus'];
            for (const mime of preferred) {
                if (MediaRecorder.isTypeSupported(mime)) { options.mimeType = mime; break; }
            }

            mediaRecorder = new MediaRecorder(recordStream, options);
            const chunks = [];
            mediaRecorder.ondataavailable = (event) => {
                if (event.data && event.data.size) chunks.push(event.data);
            };

            mediaRecorder.onstop = async () => {
                recording = false;
                els.micBtn.classList.remove('recording');
                if (recordStream) {
                    recordStream.getTracks().forEach((track) => track.stop());
                    recordStream = null;
                }

                setStatus('thinking');
                const blob = new Blob(chunks, { type: mediaRecorder.mimeType || 'audio/webm' });
                try {
                    const text = await transcribe(blob);
                    if (text) {
                        els.textInput.value = text;
                        autoGrow();
                        if (settings.autoSendStt) {
                            await handleSend();
                        } else {
                            setStatus('idle');
                            els.textInput.focus();
                        }
                    } else {
                        setStatus('idle');
                        addLog('face', 'I could not hear anything clearly. Try again.', true);
                    }
                } catch (err) {
                    setStatus('idle');
                    addLog('face', 'Whisper: ' + err.message, true);
                }
            };

            recording = true;
            els.micBtn.classList.add('recording');
            setStatus('listening');
            mediaRecorder.start();
        } catch (err) {
            setStatus('idle');
            addLog('face', 'Microphone: ' + err.message, true);
        }
    }

    /* ---------------- assistant commands / eBay ---------------- */

    function helpText() {
        return [
            '**Commands**',
            '- `/ebay <terms>` — build a one-click eBay search',
            '- `/wish <terms>` — save an eBay search to your wishlist',
            '- `/note <text>` — save a note',
            '- `/task <text>` — add a task',
            '- `/remember <text>` — save a memory',
            '- `/agent` — switch to Agent mode',
            '- `/chat` — switch to Chat mode',
            '- `/test` — switch to Test mode (the face says exactly what you type)',
            '- `/say <text>` — make the face say the text once',
            '- `/clear` — clear the conversation',
            '- `/help` — show this list',
            '',
            'You can also type `ebay ps5 console -broken -faulty` directly.',
        ].join('\n');
    }

    async function handleLocalCommand(text) {
        const match = text.trim().match(/^\/([a-z]+)\b\s*([\s\S]*)$/i);
        if (!match) return false;
        const command = match[1].toLowerCase();
        const rest = match[2].trim();
        if (!['help', 'ebay', 'wish', 'note', 'task', 'remember', 'agent', 'chat', 'test', 'say', 'clear'].includes(command)) {
            return false;
        }
        if (command === 'clear') {
            await clearChat();
            return true;
        }
        if (command === 'say') {
            if (!rest) {
                addMessage('assistant', 'Give me the text to say.');
                await speak('Give me the text to say.');
                return true;
            }
            addMessage('user', rest, { persist: false, storeHistory: false });
            await speak(rest);
            return true;
        }
        addMessage('user', text);
        if (command === 'help') {
            addMessage('assistant', helpText());
            await speak("I've listed the commands on screen.");
            return true;
        }
        if (command === 'ebay') {
            await runEbaySearch(rest, { save: false });
            return true;
        }
        if (command === 'wish') {
            await runEbaySearch(rest, { save: true });
            return true;
        }
        if (command === 'note' || command === 'task' || command === 'remember') {
            const store = command === 'remember' ? 'memory' : (command === 'note' ? 'notes' : 'tasks');
            if (!rest) {
                addMessage('assistant', 'Give me the text to save.');
                await speak('Give me the text to save.');
                return true;
            }
            await addAgentItem(store, rest);
            const labels = { notes: 'Noted.', tasks: 'Task added.', memory: "I'll remember that." };
            addMessage('assistant', labels[store] || 'Saved.');
            await speak(labels[store] || 'Saved.');
            return true;
        }
        if (command === 'agent' || command === 'chat' || command === 'test') {
            setMode(command);
            const labels = { agent: 'Agent mode is on.', chat: 'Chat mode is on.', test: 'Test mode is on. I will say exactly what you type.' };
            addMessage('assistant', labels[command]);
            await speak(labels[command]);
            return true;
        }
        return false;
    }

    async function runEbaySearch(query, options = {}) {
        const clean = String(query || '').trim();
        if (!clean) {
            addMessage('assistant', 'Give me something to search for on eBay, for example `ps5 console -broken -faulty`.');
            await speak('Give me something to search for on eBay.');
            return;
        }
        const built = buildEbayUrl(clean);
        const q = directiveQuery(built.query) || directiveQuery(clean);
        if (options.save) {
            try {
                await addAgentItem('wishlist', q, { url: built.url });
                addMessage('assistant', 'Saved to your eBay wishlist:\n\n[[ebay: ' + q + ']]');
                await speak('Saved to your eBay wishlist.');
                return;
            } catch (err) {
                addLog('face', 'Wishlist: ' + err.message, true);
            }
        }
        addMessage('assistant', 'Here is your eBay search:\n\n[[ebay: ' + q + ']]');
        await speak('Here is your eBay search.');
    }

    async function prepareAssistantReply(text) {
        let output = String(text);
        const confirmations = [];
        const directiveRe = /\[\[(note|task|remember|wish):\s*([^\]]+)\]\]/gi;
        const matches = [...output.matchAll(directiveRe)];
        for (const match of matches) {
            const kind = match[1].toLowerCase();
            const value = match[2].trim();
            output = output.replace(match[0], ' ');
            if (settings.mode !== 'agent') continue;
            try {
                if (kind === 'note') { await addAgentItem('notes', value); confirmations.push('Saved to notes.'); }
                else if (kind === 'task') { await addAgentItem('tasks', value); confirmations.push('Added to tasks.'); }
                else if (kind === 'remember') { await addAgentItem('memory', value); confirmations.push('Saved to memory.'); }
                else if (kind === 'wish') {
                    const built = buildEbayUrl(value);
                    await addAgentItem('wishlist', directiveQuery(built.query), { url: built.url });
                    output += '\n\n[[ebay: ' + directiveQuery(built.query) + ']]';
                    confirmations.push('Saved to your eBay wishlist.');
                }
            } catch (err) {
                confirmations.push('Could not save: ' + err.message);
            }
        }
        output = output.replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
        if (confirmations.length) {
            const notes = confirmations.map((line) => '_' + line + '_').join('\n');
            output = output ? output + '\n\n' + notes : notes;
        }
        return output || 'Done.';
    }

    /* ---------------- settings UI ---------------- */

    function syncConnectionUi() {
        els.useWhisper.checked = settings.useWhisper;
        els.useOpencode.checked = settings.useOpencode && boot.opencodeAvailable;
        els.autoSendStt.checked = settings.autoSendStt;
        els.whisperEndpoint.value = settings.whisperEndpoint;
        if (els.useWebTools) els.useWebTools.checked = settings.useWebTools;
        if (els.useRag) els.useRag.checked = settings.useRag;
        if (els.ragToggle) els.ragToggle.checked = settings.useRag;
        if (els.useCache) els.useCache.checked = settings.useCache;

        els.micBtn.disabled = !settings.useWhisper;
        els.micBtn.title = settings.useWhisper ? 'Record with Whisper' : 'Enable Whisper in settings to record';

        if (!boot.opencodeAvailable) {
            els.useOpencode.disabled = true;
            els.opencodeNote.textContent = 'Add OPENCODE_API_KEY to .env to enable replies.';
        } else if (settings.useOpencode) {
            els.opencodeNote.textContent = 'Answers come from ' + (boot.opencodeModel || 'the model') + '.';
        } else {
            els.opencodeNote.textContent = 'Let the model answer, then the face speaks it.';
        }

        const modeLabel = settings.mode === 'agent' ? 'Agent' : (settings.mode === 'test' ? 'Test' : 'Chat');
        const directVoice = settings.mode === 'test';
        els.engineHint.textContent = (!directVoice && settings.useOpencode && boot.opencodeAvailable
            ? 'OpenCode \u2192 Piper'
            : 'Piper \u00b7 local voice') + ' \u00b7 ' + modeLabel;
        els.micHint.textContent = settings.useWhisper ? 'Whisper on' : 'Whisper off';

        if (recording && !settings.useWhisper) {
            try { mediaRecorder.stop(); } catch { /* ignore */ }
        }
    }

    function syncRangeUi() {
        for (const config of RANGE_CONFIG) {
            const input = $(config.id);
            const output = $(config.out);
            const value = Number(settings[config.key]);
            if (input) input.value = String(value);
            if (output) output.textContent = config.fmt(value);
        }
    }

    function applySettingsToUi() {
        syncRangeUi();
        syncModeUi();
        syncConnectionUi();
        if (els.voiceSelect && settings.voice) {
            els.voiceSelect.value = settings.voice;
        }
    }

    function bindRange(config) {
        const input = $(config.id);
        const output = $(config.out);
        if (!input) return;
        input.addEventListener('input', () => {
            const value = Number(input.value);
            settings[config.key] = value;
            if (output) output.textContent = config.fmt(value);
            saveSettings();
        });
    }

    function bindToggles() {
        for (const config of TOGGLE_CONFIG) {
            const input = $(config.id);
            if (!input) continue;
            input.addEventListener('change', () => {
                settings[config.key] = input.checked;
                saveSettings();
                syncConnectionUi();
            });
        }

        els.whisperEndpoint.addEventListener('input', () => {
            settings.whisperEndpoint = els.whisperEndpoint.value.trim();
            saveSettings();
        });
    }

    function openSettings() {
        closeAgent();
        closePython();
        refreshHistory();
        els.settings.classList.add('open');
        els.settings.setAttribute('aria-hidden', 'false');
        els.settingsBackdrop.hidden = false;
        requestAnimationFrame(() => els.settingsBackdrop.classList.add('show'));
    }

    function closeSettings() {
        els.settings.classList.remove('open');
        els.settings.setAttribute('aria-hidden', 'true');
        els.settingsBackdrop.classList.remove('show');
        window.setTimeout(() => { if (!els.settings.classList.contains('open')) els.settingsBackdrop.hidden = true; }, 320);
    }

    async function loadVoices() {
        const select = els.voiceSelect;
        if (!select) return;

        // Show something immediately while the real list loads.
        select.innerHTML = '';
        const seed = document.createElement('option');
        seed.value = settings.voice;
        seed.textContent = settings.voice.replace(/\.onnx$/i, '').replace(/[-_]/g, ' ');
        select.appendChild(seed);

        try {
            const res = await fetch('api/voices.php');
            const data = await res.json();
            const voices = Array.isArray(data.voices) ? data.voices : [];
            select.innerHTML = '';
            for (const voice of voices) {
                const option = document.createElement('option');
                option.value = voice.id;
                option.textContent = voice.label + (voice.default ? ' (default)' : '');
                select.appendChild(option);
            }
            if (voices.length) {
                if (!voices.some((voice) => voice.id === settings.voice)) {
                    settings.voice = data.default || voices[0].id;
                }
                select.value = settings.voice;
            }
        } catch {
            select.innerHTML = '';
            const option = document.createElement('option');
            option.value = settings.voice;
            option.textContent = settings.voice;
            select.appendChild(option);
        }
    }

    /* ---------------- face animation ---------------- */

    let mouth = 0;
    let targetMouth = 0;
    let blink = 0;
    let blinkActive = false;
    let blinkStart = 0;
    let nextBlinkAt = 0;

    let gazeX = 0;
    let gazeY = 0;
    let gazeTargetX = 0;
    let gazeTargetY = 0;
    let lastPointerAt = 0;

    let lastFrame = performance.now();
    let startTime = performance.now();

    function scheduleNextBlink(now) {
        const perMinute = clamp(Number(settings.blinkRate) || 10, 1, 40);
        const base = 60000 / perMinute;
        const jitter = 0.55 + Math.random() * 1.1;
        nextBlinkAt = now + base * jitter;
    }

    function computeTarget(now) {
        if (typeof window.FACE_FORCE_MOUTH === 'number') {
            return clamp(window.FACE_FORCE_MOUTH, 0, 1);
        }
        if (analyser && timeData) {
            analyser.getByteTimeDomainData(timeData);
            let sum = 0;
            for (let i = 0; i < timeData.length; i += 1) {
                const v = (timeData[i] - 128) / 128;
                sum += v * v;
            }
            const rms = Math.sqrt(sum / timeData.length);
            return clamp((rms - 0.006) * 5.2 * settings.mouthSensitivity, 0, 1);
        }
        if (fakeSpeech) {
            const t = now / 1000;
            const n = Math.abs(Math.sin(t * 11.3) + 0.6 * Math.sin(t * 6.9) + 0.35 * Math.sin(t * 17.7));
            return clamp(0.1 + n * 0.42 * settings.mouthSensitivity, 0, 1);
        }
        return 0;
    }

    function tick(now) {
        const dt = Math.min(0.06, (now - lastFrame) / 1000);
        lastFrame = now;
        const t = (now - startTime) / 1000;
        const motion = settings.idleMotion;

        targetMouth = computeTarget(now);
        const smooth = clamp(settings.mouthSmoothing, 0, 0.9);
        const rate = 1 - Math.pow(smooth, Math.max(0.001, dt * 60));
        mouth += (targetMouth - mouth) * clamp(rate, 0, 1);
        if (mouth < 0.002) mouth = 0;

        if (!blinkActive && now >= nextBlinkAt) {
            blinkActive = true;
            blinkStart = now;
        }
        if (blinkActive) {
            const p = (now - blinkStart) / 190;
            if (p >= 1) {
                blinkActive = false;
                blink = 0;
                scheduleNextBlink(now);
            } else {
                blink = Math.sin(p * Math.PI);
            }
        }

        if (now - lastPointerAt > 4200) {
            gazeTargetX = Math.sin(t * 0.42) * 0.35 + Math.sin(t * 1.1) * 0.1;
            gazeTargetY = Math.sin(t * 0.63 + 1) * 0.22;
        }
        const gazeLerp = clamp(dt * 9, 0, 1);
        gazeX += (gazeTargetX * 8.5 - gazeX) * gazeLerp;
        gazeY += (gazeTargetY * 4.2 - gazeY) * gazeLerp;

        const energy = mouth;
        const speaking = statusName === 'speaking';

        let ox = (Math.sin(t * 0.55) * 5 + Math.sin(t * 0.21 + 1) * 3) * motion;
        let oy = Math.sin(t * 0.83 + 0.6) * 3 * motion + Math.sin(t * 1.6) * 1.2 * motion;
        let rot = Math.sin(t * 0.4) * 1.1 * motion;

        if (speaking || energy > 0) {
            ox += Math.sin(t * 7.3) * energy * 2.2;
            oy += Math.cos(t * 9.1) * energy * 1.6 + energy * 1.2;
            rot += Math.sin(t * 5.7) * energy * 0.9;
        }

        const cx = 210;
        const cy = 250;
        els.headGroup.setAttribute(
            'transform',
            `translate(${(cx + ox).toFixed(2)} ${(cy + oy).toFixed(2)}) rotate(${rot.toFixed(2)}) translate(${-cx} ${-cy})`
        );

        const eyeScale = (1 - 0.94 * blink).toFixed(3);
        els.eyeBallL.setAttribute('transform', `translate(170 212) scale(1 ${eyeScale}) translate(-170 -212)`);
        els.eyeBallR.setAttribute('transform', `translate(250 212) scale(1 ${eyeScale}) translate(-250 -212)`);
        const lidOpacity = blink > 0.55 ? clamp((blink - 0.55) / 0.3, 0, 1).toFixed(2) : '0';
        els.closedLidL.setAttribute('opacity', lidOpacity);
        els.closedLidR.setAttribute('opacity', lidOpacity);

        const gazeTransform = `translate(${gazeX.toFixed(2)} ${gazeY.toFixed(2)})`;
        els.gazeL.setAttribute('transform', gazeTransform);
        els.gazeR.setAttribute('transform', gazeTransform);

        const browRaise = energy * 3.4 + (speaking ? 0.9 : 0);
        els.browL.setAttribute('transform', `translate(0 ${(-browRaise).toFixed(2)})`);
        els.browR.setAttribute('transform', `translate(0 ${(-browRaise).toFixed(2)})`);

        const open = mouth;
        const innerRy = 2 + open * 25;
        els.mouthInner.setAttribute('ry', innerRy.toFixed(2));
        els.mouthClipShape.setAttribute('ry', innerRy.toFixed(2));
        els.lowerLip.setAttribute('transform', `translate(0 ${(open * 28).toFixed(2)})`);
        els.tongue.setAttribute('transform', `translate(0 ${(open * 12).toFixed(2)})`);
        const teethOpacity = open > 0.16 ? clamp((open - 0.16) * 4, 0, 0.92) : 0;
        els.teeth.setAttribute('opacity', teethOpacity.toFixed(2));
        els.teeth.setAttribute('height', (6 + open * 6).toFixed(1));

        const blush = 0.5 + energy * 0.45;
        els.blushL.setAttribute('opacity', blush.toFixed(2));
        els.blushR.setAttribute('opacity', blush.toFixed(2));

        const auraOpacity = clamp(energy * 0.95 + (speaking ? 0.08 : 0), 0, 1);
        els.aura.setAttribute('opacity', auraOpacity.toFixed(3));
        els.aura.setAttribute('r', (190 + energy * 22).toFixed(1));

        requestAnimationFrame(tick);
    }

    /* ---------------- Agent Mode / private data ---------------- */

    async function agentRequest(action, payload = {}) {
        const res = await fetch('api/agent.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Face-CSRF': bootCsrf },
            body: JSON.stringify({ action, ...payload }),
        });
        let data = {};
        try { data = await res.json(); } catch { /* ignore */ }
        if (!res.ok) throw new Error(data.error || 'Assistant request failed.');
        return data;
    }

    async function addAgentItem(store, text, extra = {}) {
        const actionMap = { notes: 'notes.add', tasks: 'tasks.add', memory: 'memory.add', wishlist: 'wishlist.add' };
        const action = actionMap[store];
        if (!action) throw new Error('Unknown list.');
        const payload = store === 'wishlist' ? { query: text, ...extra } : { text, ...extra };
        const data = await agentRequest(action, payload);
        agentData[store] = data.items || agentData[store];
        renderAgentLists();
        return data;
    }

    async function deleteAgentItem(store, id) {
        const data = await agentRequest(store + '.delete', { id });
        agentData[store] = data.items || [];
        renderAgentLists();
    }

    async function toggleAgentTask(id) {
        const data = await agentRequest('tasks.toggle', { id });
        agentData.tasks = data.items || [];
        renderAgentLists();
    }

    function listItem(text, actions = []) {
        const row = document.createElement('div');
        row.className = 'list-item';
        const span = document.createElement('span');
        span.className = 'list-text';
        span.textContent = text;
        row.appendChild(span);
        if (actions.length) {
            const wrap = document.createElement('div');
            wrap.className = 'list-actions';
            for (const action of actions) wrap.appendChild(action);
            row.appendChild(wrap);
        }
        return row;
    }

    function miniButton(label, title, onClick, className = '') {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'mini-btn ' + className;
        button.textContent = label;
        button.title = title;
        button.addEventListener('click', onClick);
        return button;
    }

    function emptyRow(message) {
        const row = document.createElement('div');
        row.className = 'list-empty';
        row.textContent = message;
        return row;
    }

    function renderAgentLists() {
        if (els.notesList) {
            els.notesList.textContent = '';
            if (!agentData.notes.length) els.notesList.appendChild(emptyRow('No notes yet.'));
            for (const note of agentData.notes) {
                els.notesList.appendChild(listItem(note.text, [
                    miniButton('Delete', 'Delete note', () => deleteAgentItem('notes', note.id), 'danger'),
                ]));
            }
        }
        if (els.tasksList) {
            els.tasksList.textContent = '';
            if (!agentData.tasks.length) els.tasksList.appendChild(emptyRow('No tasks yet.'));
            for (const task of agentData.tasks) {
                const row = document.createElement('div');
                row.className = 'list-item' + (task.done ? ' done' : '');
                const label = document.createElement('label');
                label.className = 'task-check';
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.checked = Boolean(task.done);
                checkbox.addEventListener('change', () => toggleAgentTask(task.id));
                const span = document.createElement('span');
                span.textContent = task.text;
                label.append(checkbox, span);
                row.appendChild(label);
                row.appendChild(miniButton('Delete', 'Delete task', () => deleteAgentItem('tasks', task.id), 'danger'));
                els.tasksList.appendChild(row);
            }
        }
        if (els.wishlistList) {
            els.wishlistList.textContent = '';
            if (!agentData.wishlist.length) els.wishlistList.appendChild(emptyRow('No saved searches yet.'));
            for (const wish of agentData.wishlist) {
                const row = document.createElement('div');
                row.className = 'list-item';
                const a = document.createElement('a');
                a.href = wish.url;
                a.target = '_blank';
                a.rel = 'noopener noreferrer';
                a.className = 'list-text';
                a.textContent = wish.query;
                row.appendChild(a);
                row.appendChild(miniButton('Delete', 'Delete saved search', () => deleteAgentItem('wishlist', wish.id), 'danger'));
                els.wishlistList.appendChild(row);
            }
        }
        if (els.memoryList) {
            els.memoryList.textContent = '';
            if (!agentData.memory.length) els.memoryList.appendChild(emptyRow('Nothing remembered yet.'));
            for (const memory of agentData.memory) {
                els.memoryList.appendChild(listItem(memory.text, [
                    miniButton('Delete', 'Forget this', () => deleteAgentItem('memory', memory.id), 'danger'),
                ]));
            }
        }
    }

    function fillAgentInputs() {
        const profile = agentData.profile || {};
        if (els.agentUsername) els.agentUsername.value = currentUsername;
        if (els.agentName) els.agentName.value = profile.name || '';
        if (els.agentLocation) els.agentLocation.value = profile.location || '';
        if (els.agentCurrency) els.agentCurrency.value = profile.currency || 'GBP';
        if (els.agentEbayExclusions) els.agentEbayExclusions.value = profile.ebayExclusions || '';
        if (els.agentEbaySite) {
            els.agentEbaySite.textContent = '';
            const fallback = {
                'ebay.co.uk': 'eBay UK', 'ebay.com': 'eBay US', 'ebay.de': 'eBay Germany',
                'ebay.com.au': 'eBay Australia', 'ebay.ca': 'eBay Canada', 'ebay.ie': 'eBay Ireland',
                'ebay.fr': 'eBay France', 'ebay.it': 'eBay Italy', 'ebay.es': 'eBay Spain',
            };
            const sites = boot.ebaySites || fallback;
            for (const [value, label] of Object.entries(sites)) {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = label;
                els.agentEbaySite.appendChild(option);
            }
            els.agentEbaySite.value = profile.ebaySite || settings.ebaySite || 'ebay.co.uk';
        }
    }

    function restoreChat(entries) {
        for (const entry of entries.slice(-60)) {
            if (!entry || (entry.role !== 'user' && entry.role !== 'assistant') || !entry.content) continue;
            addMessage(entry.role, entry.content, { persist: false });
        }
        if (els.replayBtn) els.replayBtn.disabled = !lastAssistantText;
    }

    async function loadAgentData(options = {}) {
        try {
            const data = await agentRequest('bootstrap');
            bootCsrf = data.csrf || bootCsrf;
            currentUsername = data.username || currentUsername;
            if (data.activeConversationId) currentConversationId = data.activeConversationId;
            agentData = {
                profile: data.profile || {},
                notes: Array.isArray(data.notes) ? data.notes : [],
                tasks: Array.isArray(data.tasks) ? data.tasks : [],
                wishlist: Array.isArray(data.wishlist) ? data.wishlist : [],
                memory: Array.isArray(data.memory) ? data.memory : [],
            };
            renderHistoryList(Array.isArray(data.conversations) ? data.conversations : []);
            if (data.profile) {
                settings.ebaySite = data.profile.ebaySite || settings.ebaySite;
                settings.ebayExclusions = data.profile.ebayExclusions || settings.ebayExclusions;
                saveSettings();
            }
            renderAgentLists();
            fillAgentInputs();
            if (options.resetChat) {
                chatLoaded = false;
                els.chatLog.textContent = '';
                els.chatLog.classList.remove('has-items');
                history.length = 0;
                lastAssistantText = '';
                lastUserText = '';
                if (els.replayBtn) els.replayBtn.disabled = true;
            }
            if (!chatLoaded) {
                chatLoaded = true;
                if (!els.chatLog.children.length && Array.isArray(data.chat) && data.chat.length) restoreChat(data.chat);
            }
            loadRagDocs();
            return data;
        } catch (err) {
            console.warn('Assistant data:', err);
            return null;
        }
    }

    async function clearChat() {
        history.length = 0;
        els.chatLog.textContent = '';
        els.chatLog.classList.remove('has-items');
        lastAssistantText = '';
        lastUserText = '';
        if (els.replayBtn) els.replayBtn.disabled = true;
        try {
            const data = await agentRequest('chat.clear');
            if (data.activeConversationId) currentConversationId = data.activeConversationId;
            renderHistoryList(Array.isArray(data.conversations) ? data.conversations : []);
        } catch { /* ignore */ }
        setStatus('idle');
    }

    function setMode(mode) {
        settings.mode = mode === 'agent' ? 'agent' : (mode === 'test' ? 'test' : 'chat');
        if (settings.mode === 'agent' && boot.opencodeAvailable) {
            settings.useOpencode = true;
        }
        saveSettings();
        syncModeUi();
        syncConnectionUi();
    }

    function syncModeUi() {
        const isAgent = settings.mode === 'agent';
        const isTest = settings.mode === 'test';
        document.documentElement.dataset.mode = settings.mode;
        if (els.modeChat) els.modeChat.classList.toggle('active', !isAgent && !isTest);
        if (els.modeAgent) els.modeAgent.classList.toggle('active', isAgent);
        if (els.modeTest) els.modeTest.classList.toggle('active', isTest);
        if (els.textInput) {
            els.textInput.placeholder = isTest
                ? 'Test mode: type anything and the face will say it...'
                : (isAgent
                    ? 'Ask Alba to find, plan, remember or buy — or type /help for commands...'
                    : 'Type something for the face to say...');
        }
    }

    function openAgent() {
        closeSettings();
        closePython();
        if (!els.agentPanel) return;
        els.agentPanel.classList.add('open');
        els.agentPanel.setAttribute('aria-hidden', 'false');
        if (els.agentBackdrop) {
            els.agentBackdrop.hidden = false;
            requestAnimationFrame(() => els.agentBackdrop.classList.add('show'));
        }
        fillAgentInputs();
    }

    function closeAgent() {
        if (!els.agentPanel) return;
        els.agentPanel.classList.remove('open');
        els.agentPanel.setAttribute('aria-hidden', 'true');
        if (els.agentBackdrop) {
            els.agentBackdrop.classList.remove('show');
            window.setTimeout(() => { if (!els.agentPanel.classList.contains('open')) els.agentBackdrop.hidden = true; }, 320);
        }
    }

    /* ---------------- Python sandbox ---------------- */

    function openPython() {
        closeSettings();
        closeAgent();
        if (!els.pythonPanel) return;
        if (els.pyCode && !els.pyCode.value.trim()) {
            els.pyCode.value = PY_EXAMPLES.chart;
        }
        els.pythonPanel.classList.add('open');
        els.pythonPanel.setAttribute('aria-hidden', 'false');
        if (els.pythonBackdrop) {
            els.pythonBackdrop.hidden = false;
            requestAnimationFrame(() => els.pythonBackdrop.classList.add('show'));
        }
        loadSandboxInfo();
        window.setTimeout(() => { if (els.pyCode) els.pyCode.focus(); }, 220);
    }

    function closePython() {
        if (!els.pythonPanel) return;
        els.pythonPanel.classList.remove('open');
        els.pythonPanel.setAttribute('aria-hidden', 'true');
        if (els.pythonBackdrop) {
            els.pythonBackdrop.classList.remove('show');
            window.setTimeout(() => { if (!els.pythonPanel.classList.contains('open')) els.pythonBackdrop.hidden = true; }, 320);
        }
    }

    async function loadSandboxInfo() {
        try {
            const res = await fetch('api/sandbox.php?action=info');
            const data = await res.json();
            if (!els.pyStatus) return;
            if (data.ok && data.sandboxed) {
                els.pyStatus.textContent = 'Bubblewrap sandbox · ' + data.python + ' · ' + data.timeout + 's limit · no network';
            } else {
                els.pyStatus.textContent = 'Sandbox unavailable: bubblewrap (bwrap) is not installed on the server.';
            }
        } catch {
            /* keep the default hint */
        }
    }

    function formatBytes(bytes) {
        const size = Number(bytes) || 0;
        if (size < 1024) return size + ' B';
        if (size < 1024 * 1024) return (size / 1024).toFixed(1) + ' KB';
        return (size / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function clearSandboxOutput() {
        pyLastRun = null;
        if (els.pyOutput) {
            els.pyOutput.textContent = '';
            els.pyOutput.className = 'py-output';
        }
        if (els.pyFiles) els.pyFiles.textContent = '';
        if (els.pyPreview) {
            els.pyPreview.textContent = '';
            const hint = document.createElement('span');
            hint.className = 'fine-print';
            hint.textContent = 'Run some code that writes an HTML, SVG, PNG or GIF file to preview it here.';
            els.pyPreview.appendChild(hint);
        }
    }

    function setPythonExample(name) {
        const code = PY_EXAMPLES[name];
        if (!code || !els.pyCode) return;
        els.pyCode.value = code;
        clearSandboxOutput();
        if (els.pyStatus) els.pyStatus.textContent = 'Example loaded. Run it to preview the result.';
        els.pyCode.focus();
    }

    function previewSandboxFile(file) {
        if (!els.pyPreview) return;
        els.pyPreview.textContent = '';
        if (!file) {
            const hint = document.createElement('span');
            hint.className = 'fine-print';
            hint.textContent = 'No previewable file was created.';
            els.pyPreview.appendChild(hint);
            return;
        }
        const type = file.type || '';
        if (type.indexOf('html') !== -1) {
            const frame = document.createElement('iframe');
            frame.src = file.url;
            frame.title = file.name;
            frame.setAttribute('sandbox', 'allow-scripts allow-forms allow-modals allow-pointer-lock allow-popups');
            frame.setAttribute('referrerpolicy', 'no-referrer');
            els.pyPreview.appendChild(frame);
            return;
        }
        if (type.indexOf('image/') === 0) {
            const img = document.createElement('img');
            img.src = file.url;
            img.alt = file.name;
            els.pyPreview.appendChild(img);
            return;
        }
        if (type.indexOf('video/') === 0) {
            const video = document.createElement('video');
            video.src = file.url;
            video.controls = true;
            video.autoplay = true;
            video.muted = true;
            video.playsInline = true;
            els.pyPreview.appendChild(video);
            return;
        }
        if (type.indexOf('text/') === 0 || type.indexOf('json') !== -1) {
            const pre = document.createElement('pre');
            pre.className = 'py-output';
            pre.textContent = 'Loading…';
            els.pyPreview.appendChild(pre);
            fetch(file.url)
                .then((res) => res.text())
                .then((text) => { pre.textContent = text.slice(0, 20000); })
                .catch(() => { pre.textContent = 'Could not load ' + file.name; });
            return;
        }
        const link = document.createElement('a');
        link.className = 'py-file-link';
        link.href = file.url;
        link.target = '_blank';
        link.rel = 'noopener';
        link.textContent = 'Open ' + file.name;
        els.pyPreview.appendChild(link);
    }

    function renderSandboxResult(data) {
        pyLastRun = data;
        const files = Array.isArray(data.files) ? data.files : [];
        let output = data.stdout || '';
        if (data.stderr) output += (output ? '\n' : '') + data.stderr;
        if (!output.trim()) output = '(no console output)';
        if (data.timedOut) output += '\n\nStopped: the sandbox hit its time limit.';
        if (data.truncated) output += '\n\n(output was truncated)';

        if (els.pyOutput) {
            els.pyOutput.textContent = output;
            els.pyOutput.className = 'py-output' + ((data.exitCode !== 0 || data.timedOut) ? ' error' : '');
        }
        if (els.pyStatus) {
            const count = files.length;
            const state = data.exitCode === 0 && !data.timedOut ? 'Finished' : 'Stopped';
            els.pyStatus.textContent = state + ' in ' + (data.durationMs || 0) + ' ms · exit ' + data.exitCode
                + ' · ' + count + (count === 1 ? ' file' : ' files');
        }

        if (els.pyFiles) {
            els.pyFiles.textContent = '';
            for (const file of files) {
                const row = document.createElement('div');
                row.className = 'list-item';
                const wrap = document.createElement('div');
                wrap.className = 'list-text';
                const link = document.createElement('a');
                link.className = 'py-file-link';
                link.href = file.url;
                link.target = '_blank';
                link.rel = 'noopener';
                link.textContent = file.name + ' · ' + formatBytes(file.size);
                wrap.appendChild(link);
                row.appendChild(wrap);
                const actions = document.createElement('div');
                actions.className = 'list-actions';
                actions.appendChild(miniButton('Preview', 'Show this file in the preview panel', () => previewSandboxFile(file)));
                row.appendChild(actions);
                els.pyFiles.appendChild(row);
            }
        }

        const preferred = files.find((file) => (file.type || '').indexOf('html') !== -1)
            || files.find((file) => (file.type || '').indexOf('image/') === 0)
            || files.find((file) => (file.type || '').indexOf('video/') === 0)
            || files[0];
        previewSandboxFile(preferred);
    }

    async function runPython() {
        if (pyRunning || !els.pyCode) return;
        const code = els.pyCode.value.trim();
        if (!code) {
            els.pyCode.focus();
            return;
        }
        pyRunning = true;
        if (els.pyRun) els.pyRun.disabled = true;
        if (els.pyStatus) els.pyStatus.textContent = 'Running in the sandbox…';
        if (els.pyOutput) {
            els.pyOutput.className = 'py-output';
            els.pyOutput.textContent = 'Running…';
        }
        if (els.pyFiles) els.pyFiles.textContent = '';
        if (els.pyPreview) {
            els.pyPreview.textContent = '';
            const hint = document.createElement('span');
            hint.className = 'fine-print';
            hint.textContent = 'Running…';
            els.pyPreview.appendChild(hint);
        }
        try {
            const res = await fetch('api/sandbox.php?action=run', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Face-CSRF': bootCsrf },
                body: JSON.stringify({ code }),
            });
            let data = {};
            try { data = await res.json(); } catch { /* ignore */ }
            if (!res.ok || data.error) {
                throw new Error(data.error || 'The sandbox run failed.');
            }
            renderSandboxResult(data);
        } catch (err) {
            pyLastRun = null;
            if (els.pyOutput) {
                els.pyOutput.className = 'py-output error';
                els.pyOutput.textContent = err.message;
            }
            if (els.pyStatus) els.pyStatus.textContent = 'Sandbox error.';
        } finally {
            pyRunning = false;
            if (els.pyRun) els.pyRun.disabled = false;
        }
    }

    async function generatePython() {
        if (!els.pyPrompt || !els.pyCode) return;
        const prompt = els.pyPrompt.value.trim();
        if (!prompt) {
            els.pyPrompt.focus();
            return;
        }
        if (!boot.opencodeAvailable) {
            if (els.pyStatus) els.pyStatus.textContent = 'Add OPENCODE_API_KEY to .env to generate code with AI.';
            return;
        }
        const button = els.pyGenerate;
        if (button) button.disabled = true;
        if (els.pyStatus) els.pyStatus.textContent = 'Asking OpenCode to draft the code…';
        const system = 'You write Python for a browser sandbox. Return ONLY one fenced python code block and no explanation. '
            + 'The code runs in a temporary directory with no network access. Use only the Python standard library plus these helpers: '
            + 'from face_sandbox import bar_chart, line_chart, pie_chart, scatter_chart, write_html, write_text, write_json. '
            + 'For charts, call those helpers with filename="chart.svg". '
            + 'For games or animations, write a complete self-contained HTML file with write_html("game.html", page) or write_html("animation.html", page), using inline CSS and JavaScript only (no external CDNs). '
            + 'Always write at least one output file and print a short confirmation.';
        try {
            const res = await fetch('api/chat.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Face-CSRF': bootCsrf },
                body: JSON.stringify({
                    messages: [{ role: 'user', content: 'Write Python sandbox code for: ' + prompt }],
                    mode: 'chat',
                    web: false,
                    rag: false,
                    cache: false,
                    system,
                }),
            });
            let data = {};
            try { data = await res.json(); } catch { /* ignore */ }
            if (!res.ok || !data.text) {
                throw new Error(data.error || 'OpenCode did not return any code.');
            }
            const text = String(data.text);
            const match = text.match(/```(?:python|py)?\s*\n([\s\S]*?)```/i);
            const code = (match ? match[1] : text).trim();
            els.pyCode.value = code;
            clearSandboxOutput();
            if (els.pyStatus) els.pyStatus.textContent = 'Code drafted. Review it, then click Run code.';
        } catch (err) {
            if (els.pyStatus) els.pyStatus.textContent = 'Generate failed: ' + err.message;
        } finally {
            if (button) button.disabled = false;
        }
    }

    async function saveProfile() {
        try {
            const profile = {
                name: els.agentName ? els.agentName.value : '',
                location: els.agentLocation ? els.agentLocation.value : '',
                currency: els.agentCurrency ? els.agentCurrency.value : '',
                ebaySite: els.agentEbaySite ? els.agentEbaySite.value : settings.ebaySite,
                ebayExclusions: els.agentEbayExclusions ? els.agentEbayExclusions.value : settings.ebayExclusions,
            };
            const data = await agentRequest('profile.save', { profile });
            agentData.profile = data.profile || profile;
            settings.ebaySite = agentData.profile.ebaySite || settings.ebaySite;
            settings.ebayExclusions = agentData.profile.ebayExclusions || settings.ebayExclusions;
            saveSettings();
            fillAgentInputs();
            flashButton(els.saveProfile, 'Saved');
        } catch (err) {
            flashButton(els.saveProfile, 'Failed');
            addLog('face', 'Profile: ' + err.message, true);
        }
    }

    async function switchUser() {
        let wanted = els.agentUsername ? els.agentUsername.value.trim() : '';
        if (!wanted) {
            wanted = window.prompt('Username (letters, numbers, - and _)', currentUsername) || '';
        }
        if (!wanted || wanted.trim() === currentUsername) return;
        const username = wanted.trim();
        if (!/^[A-Za-z0-9][A-Za-z0-9_-]{1,31}$/.test(username)) {
            addLog('face', 'Username must be 2-32 letters, numbers, - or _. ', true);
            return;
        }
        if (!window.confirm('Switch to the "' + username + '" profile? This loads that profile folder.')) return;
        try {
            const data = await agentRequest('set-username', { username });
            bootCsrf = data.csrf || bootCsrf;
            currentUsername = data.username || username;
            chatLoaded = false;
            await loadAgentData({ resetChat: true });
            addLog('face', 'Switched to profile: ' + currentUsername);
        } catch (err) {
            addLog('face', 'Profile: ' + err.message, true);
        }
    }

    async function exportAgentData() {
        try {
            const data = await agentRequest('data.export');
            const blob = new Blob([JSON.stringify(data.data, null, 2)], { type: 'application/json' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'face-assistant-' + currentUsername + '.json';
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 2000);
            flashButton(els.exportData, 'Exported');
        } catch {
            flashButton(els.exportData, 'Failed');
        }
    }

    function promptForAgentItem(store, promptText) {
        const value = window.prompt(promptText, '');
        if (!value || !value.trim()) return;
        addAgentItem(store, value.trim()).catch((err) => addLog('face', 'Save: ' + err.message, true));
    }

    function promptEbay() {
        const value = window.prompt('eBay search terms', lastUserText || '');
        if (value && value.trim()) runEbaySearch(value.trim(), { save: false });
    }

    function addFromInput(input, store) {
        if (!input) return;
        const value = input.value.trim();
        if (!value) return;
        input.value = '';
        addAgentItem(store, value).catch((err) => addLog('face', 'Save: ' + err.message, true));
    }

    function bindAgentInput(input, store) {
        if (!input) return;
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                addFromInput(input, store);
            }
        });
    }

    /* ---------------- conversation history ---------------- */

    function historyTime(ts) {
        if (!ts) return '';
        try {
            return new Date(ts * 1000).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' });
        } catch {
            return '';
        }
    }

    function renderHistoryList(conversations) {
        if (!els.historyList) return;
        els.historyList.textContent = '';
        const list = Array.isArray(conversations) ? conversations : [];
        if (!list.length) {
            els.historyList.appendChild(emptyRow('No conversations yet.'));
            return;
        }
        for (const convo of list.slice(0, 40)) {
            const row = document.createElement('div');
            row.className = 'list-item' + (convo.id === currentConversationId ? ' history-active' : '');
            const textWrap = document.createElement('div');
            textWrap.className = 'list-text';
            const title = document.createElement('strong');
            title.textContent = convo.title || 'New conversation';
            const meta = document.createElement('span');
            meta.className = 'history-snippet';
            meta.textContent = (convo.messageCount || 0) + ' messages · ' + historyTime(convo.updated) + (convo.preview ? ' · ' + convo.preview : '');
            textWrap.append(title, meta);
            row.appendChild(textWrap);
            const actions = document.createElement('div');
            actions.className = 'list-actions';
            actions.appendChild(miniButton('Open', 'Open and carry on this conversation', () => openConversation(convo.id)));
            actions.appendChild(miniButton('Share', 'Copy a public share link', (event) => shareConversation(convo.id, event.currentTarget)));
            actions.appendChild(miniButton('Delete', 'Delete this conversation', () => deleteConversation(convo.id), 'danger'));
            row.appendChild(actions);
            els.historyList.appendChild(row);
        }
    }

    async function refreshHistory() {
        try {
            const data = await agentRequest('conversations.list');
            if (data.activeConversationId) currentConversationId = data.activeConversationId;
            renderHistoryList(data.conversations || []);
        } catch { /* ignore */ }
    }

    async function openConversation(id) {
        try {
            const data = await agentRequest('conversations.open', { id });
            currentConversationId = data.activeConversationId || id;
            history.length = 0;
            els.chatLog.textContent = '';
            els.chatLog.classList.remove('has-items');
            lastAssistantText = '';
            lastUserText = '';
            chatLoaded = true;
            restoreChat(Array.isArray(data.chat) ? data.chat : []);
            renderHistoryList(data.conversations || []);
            closeSettings();
            setStatus('idle');
        } catch (err) {
            addLog('face', 'History: ' + err.message, true);
        }
    }

    async function newConversation() {
        try {
            const data = await agentRequest('conversations.new');
            currentConversationId = data.activeConversationId || '';
            history.length = 0;
            els.chatLog.textContent = '';
            els.chatLog.classList.remove('has-items');
            lastAssistantText = '';
            lastUserText = '';
            chatLoaded = true;
            if (els.replayBtn) els.replayBtn.disabled = true;
            renderHistoryList(data.conversations || []);
            closeSettings();
            closePython();
            setCaption('');
            setStatus('idle');
        } catch (err) {
            addLog('face', 'History: ' + err.message, true);
        }
    }

    async function deleteConversation(id) {
        if (!window.confirm('Delete this conversation? This cannot be undone.')) return;
        const wasActive = id === currentConversationId;
        try {
            const data = await agentRequest('conversations.delete', { id });
            currentConversationId = data.activeConversationId || '';
            renderHistoryList(data.conversations || []);
            if (wasActive && currentConversationId) {
                const opened = await agentRequest('conversations.open', { id: currentConversationId });
                history.length = 0;
                els.chatLog.textContent = '';
                els.chatLog.classList.remove('has-items');
                lastAssistantText = '';
                lastUserText = '';
                chatLoaded = true;
                restoreChat(Array.isArray(opened.chat) ? opened.chat : []);
            }
        } catch (err) {
            addLog('face', 'History: ' + err.message, true);
        }
    }

    async function shareConversation(id, button) {
        try {
            const data = await agentRequest('conversations.share', { id });
            if (!data.url) throw new Error('No share link returned.');
            await copyToClipboard(data.url, button);
            setCaption('Share link copied to clipboard.');
            if (!navigator.clipboard || !window.isSecureContext) {
                window.prompt('Share link (copy it):', data.url);
            }
        } catch (err) {
            addLog('face', 'Share: ' + err.message, true);
        }
    }

    async function clearAllHistory() {
        if (!window.confirm('Clear all conversation history? This cannot be undone.')) return;
        try {
            const data = await agentRequest('conversations.clear');
            currentConversationId = data.activeConversationId || '';
            history.length = 0;
            els.chatLog.textContent = '';
            els.chatLog.classList.remove('has-items');
            lastAssistantText = '';
            lastUserText = '';
            chatLoaded = true;
            if (els.replayBtn) els.replayBtn.disabled = true;
            renderHistoryList(data.conversations || []);
            renderHistorySearchResults([], '');
            setStatus('idle');
        } catch (err) {
            addLog('face', 'History: ' + err.message, true);
        }
    }

    function renderHistorySearchResults(results, query) {
        if (!els.historySearchResults) return;
        els.historySearchResults.textContent = '';
        const list = Array.isArray(results) ? results : [];
        if (!query) return;
        if (!list.length) {
            els.historySearchResults.appendChild(emptyRow('No history matches.'));
            return;
        }
        for (const result of list) {
            const row = document.createElement('div');
            row.className = 'list-item';
            const textWrap = document.createElement('div');
            textWrap.className = 'list-text';
            const title = document.createElement('strong');
            title.textContent = result.title || 'Conversation';
            textWrap.appendChild(title);
            if (result.snippet) {
                const snippet = document.createElement('span');
                snippet.className = 'history-snippet';
                snippet.textContent = result.snippet;
                textWrap.appendChild(snippet);
            }
            row.appendChild(textWrap);
            row.appendChild(miniButton('Open', 'Open this conversation', () => openConversation(result.id)));
            els.historySearchResults.appendChild(row);
        }
    }

    async function searchHistoryInConversations() {
        const query = els.historySearch ? els.historySearch.value.trim() : '';
        if (!query) {
            renderHistorySearchResults([], '');
            return;
        }
        try {
            const data = await agentRequest('conversations.search', { query });
            renderHistorySearchResults(data.results || [], query);
        } catch (err) {
            addLog('face', 'History search: ' + err.message, true);
        }
    }

    /* ---------------- RAG knowledge base ---------------- */

    async function ragRequest(action, payload = {}) {
        const res = await fetch('api/rag.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Face-CSRF': bootCsrf },
            body: JSON.stringify({ action, ...payload }),
        });
        let data = {};
        try { data = await res.json(); } catch { /* ignore */ }
        if (!res.ok) throw new Error(data.error || 'Knowledge base request failed.');
        return data;
    }

    function readFileAsDataURL(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(String(reader.result || ''));
            reader.onerror = () => reject(new Error('Could not read the file.'));
            reader.readAsDataURL(file);
        });
    }

    function renderRagDocs() {
        if (!els.ragDocs) return;
        els.ragDocs.textContent = '';
        if (!ragDocs.length) {
            els.ragDocs.appendChild(emptyRow('No documents uploaded yet.'));
            return;
        }
        for (const doc of ragDocs) {
            const row = document.createElement('div');
            row.className = 'list-item';
            const span = document.createElement('span');
            span.className = 'list-text';
            span.textContent = doc.name + ' · ' + (doc.chunkCount || 0) + ' chunks · ' + (doc.provider || 'local');
            row.appendChild(span);
            row.appendChild(miniButton('Delete', 'Delete this document', () => deleteRagDoc(doc.id), 'danger'));
            els.ragDocs.appendChild(row);
        }
    }

    async function loadRagDocs() {
        try {
            const data = await ragRequest('list');
            ragDocs = Array.isArray(data.docs) ? data.docs : [];
            renderRagDocs();
            if (els.ragStatus && !ragDocs.length) {
                els.ragStatus.textContent = 'Upload a document, then turn on RAG documents.';
            }
        } catch (err) {
            if (els.ragStatus) els.ragStatus.textContent = 'Knowledge base: ' + err.message;
        }
    }

    async function uploadRag() {
        const input = els.ragFile;
        const file = input && input.files && input.files[0];
        if (!file) {
            if (els.ragStatus) els.ragStatus.textContent = 'Choose a document first.';
            return;
        }
        const maxMb = 4;
        if (file.size > maxMb * 1024 * 1024) {
            if (els.ragStatus) els.ragStatus.textContent = 'File is too large. Limit is ' + maxMb + ' MB.';
            return;
        }
        if (els.ragUpload) {
            els.ragUpload.disabled = true;
            els.ragUpload.textContent = 'Embedding…';
        }
        if (els.ragStatus) els.ragStatus.textContent = 'Reading and embedding "' + file.name + '"... this can take a moment.';
        try {
            const dataUrl = await readFileAsDataURL(file);
            const data = await ragRequest('upload', { name: file.name, data: dataUrl });
            ragDocs = Array.isArray(data.docs) ? data.docs : ragDocs;
            renderRagDocs();
            if (input) input.value = '';
            const added = (data.docs || []).find((doc) => doc.name === file.name);
            if (els.ragStatus) {
                els.ragStatus.textContent = 'Added "' + file.name + '". ' + ((added && added.chunkCount) || '') + ' chunks embedded.';
            }
            settings.useRag = true;
            saveSettings();
            syncConnectionUi();
        } catch (err) {
            if (els.ragStatus) els.ragStatus.textContent = 'Upload failed: ' + err.message;
        } finally {
            if (els.ragUpload) {
                els.ragUpload.disabled = false;
                els.ragUpload.textContent = 'Upload';
            }
        }
    }

    async function deleteRagDoc(id) {
        if (!window.confirm('Delete this document from the knowledge base?')) return;
        try {
            const data = await ragRequest('delete', { id });
            ragDocs = Array.isArray(data.docs) ? data.docs : [];
            renderRagDocs();
            if (els.ragStatus) els.ragStatus.textContent = 'Document deleted.';
        } catch (err) {
            if (els.ragStatus) els.ragStatus.textContent = 'Delete failed: ' + err.message;
        }
    }

    /* ---------------- refresh / leave guard ---------------- */

    function hasWorkToLose() {
        return Boolean((els.textInput && els.textInput.value.trim() !== '') || history.length > 0);
    }

    function showLeaveModal(action) {
        if (!hasWorkToLose()) {
            if (typeof action === 'function') action();
            return;
        }
        pendingLeaveAction = action;
        if (!els.leaveModal) {
            if (window.confirm('Leave and lose any text still in the message box?')) {
                allowUnload = true;
                if (typeof action === 'function') action();
            }
            return;
        }
        els.leaveModal.hidden = false;
        if (els.leaveStay) els.leaveStay.focus();
    }

    function hideLeaveModal() {
        if (els.leaveModal) els.leaveModal.hidden = true;
        pendingLeaveAction = null;
    }

    function initLeaveGuard() {
        window.addEventListener('beforeunload', (event) => {
            if (allowUnload) return;
            if (!hasWorkToLose()) return;
            event.preventDefault();
            event.returnValue = '';
        });
        document.addEventListener('keydown', (event) => {
            const key = event.key.toLowerCase();
            if ((event.ctrlKey || event.metaKey) && key === 'r') {
                event.preventDefault();
                showLeaveModal(() => window.location.reload());
            } else if (event.key === 'F5') {
                event.preventDefault();
                showLeaveModal(() => window.location.reload());
            }
        });
        if (els.leaveStay) els.leaveStay.addEventListener('click', hideLeaveModal);
        if (els.leaveRefresh) els.leaveRefresh.addEventListener('click', () => {
            allowUnload = true;
            hideLeaveModal();
            window.location.reload();
        });
        if (els.leaveConfirm) els.leaveConfirm.addEventListener('click', () => {
            const action = pendingLeaveAction;
            allowUnload = true;
            hideLeaveModal();
            if (typeof action === 'function') action();
        });
        if (els.leaveModal) {
            els.leaveModal.addEventListener('click', (event) => {
                if (event.target === els.leaveModal) hideLeaveModal();
            });
        }
        document.addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (!link || link.target === '_blank' || link.hasAttribute('download')) return;
            const url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin) {
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                return;
            }
            if (url.pathname === window.location.pathname && url.search === window.location.search) return;
            if (hasWorkToLose()) {
                event.preventDefault();
                showLeaveModal(() => { window.location.href = url.href; });
            }
        }, true);
    }

    /* ---------------- input helpers ---------------- */

    function autoGrow() {
        const input = els.textInput;
        input.style.height = 'auto';
        input.style.height = Math.min(132, input.scrollHeight) + 'px';
    }

    /* ---------------- init ---------------- */

    function init() {
        // ranges
        for (const config of RANGE_CONFIG) bindRange(config);
        bindToggles();

        // voice select
        if (els.voiceSelect) {
            els.voiceSelect.addEventListener('change', () => {
                settings.voice = els.voiceSelect.value;
                saveSettings();
            });
        }

        // settings open/close
        els.settingsBtn.addEventListener('click', openSettings);
        els.closeSettings.addEventListener('click', closeSettings);
        els.settingsBackdrop.addEventListener('click', closeSettings);
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeSettings();
                closeAgent();
                closePython();
            }
        });

        // test / reset
        els.testVoice.addEventListener('click', () => {
            speak('Hello. This is how I sound. Let me tell you a little story about the weather today.', { delay: 120 });
        });

        els.resetSettings.addEventListener('click', () => {
            settings = { ...DEFAULTS };
            saveSettings();
            applySettingsToUi();
        });

        // composer
        els.composer.addEventListener('submit', (event) => {
            event.preventDefault();
            handleSend();
        });

        els.textInput.addEventListener('input', autoGrow);
        els.textInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                handleSend();
            }
        });

        els.micBtn.addEventListener('click', toggleRecord);

        // mode / replay / assistant tools
        if (els.modeChat) els.modeChat.addEventListener('click', () => setMode('chat'));
        if (els.modeAgent) els.modeAgent.addEventListener('click', () => setMode('agent'));
        if (els.modeTest) els.modeTest.addEventListener('click', () => setMode('test'));
        if (els.newConvoBtn) els.newConvoBtn.addEventListener('click', () => newConversation());
        if (els.toolsBtn) els.toolsBtn.addEventListener('click', openAgent);
        if (els.closeAgent) els.closeAgent.addEventListener('click', closeAgent);
        if (els.agentBackdrop) els.agentBackdrop.addEventListener('click', closeAgent);

        // python sandbox
        if (els.pythonBtn) els.pythonBtn.addEventListener('click', openPython);
        if (els.closePython) els.closePython.addEventListener('click', closePython);
        if (els.pythonBackdrop) els.pythonBackdrop.addEventListener('click', closePython);
        if (els.pyRun) els.pyRun.addEventListener('click', runPython);
        if (els.pyClear) els.pyClear.addEventListener('click', clearSandboxOutput);
        if (els.pyGenerate) els.pyGenerate.addEventListener('click', generatePython);
        if (els.pyPrompt) {
            els.pyPrompt.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    generatePython();
                }
            });
        }
        if (els.pyCode) {
            els.pyCode.addEventListener('keydown', (event) => {
                if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
                    event.preventDefault();
                    runPython();
                } else if (event.key === 'Tab') {
                    event.preventDefault();
                    const start = els.pyCode.selectionStart;
                    const end = els.pyCode.selectionEnd;
                    els.pyCode.value = els.pyCode.value.slice(0, start) + '    ' + els.pyCode.value.slice(end);
                    els.pyCode.selectionStart = els.pyCode.selectionEnd = start + 4;
                }
            });
        }
        if (els.pythonPanel) {
            els.pythonPanel.addEventListener('click', (event) => {
                const button = event.target.closest('[data-example]');
                if (!button) return;
                setPythonExample(button.dataset.example);
            });
        }
        if (els.replayBtn) els.replayBtn.addEventListener('click', () => { if (lastAssistantText) speak(lastAssistantText); });
        if (els.saveProfile) els.saveProfile.addEventListener('click', saveProfile);
        if (els.switchUser) els.switchUser.addEventListener('click', switchUser);
        if (els.exportData) els.exportData.addEventListener('click', exportAgentData);
        if (els.quickEbay) els.quickEbay.addEventListener('click', promptEbay);
        if (els.quickNote) els.quickNote.addEventListener('click', () => promptForAgentItem('notes', 'New note'));
        if (els.quickTask) els.quickTask.addEventListener('click', () => promptForAgentItem('tasks', 'New task'));
        if (els.quickMemory) els.quickMemory.addEventListener('click', () => promptForAgentItem('memory', 'What should I remember?'));
        if (els.clearChat) els.clearChat.addEventListener('click', () => { if (window.confirm('Clear the conversation?')) clearChat(); });
        if (els.refreshAgent) els.refreshAgent.addEventListener('click', () => loadAgentData());
        if (els.addNote) els.addNote.addEventListener('click', () => addFromInput(els.noteInput, 'notes'));
        if (els.addTask) els.addTask.addEventListener('click', () => addFromInput(els.taskInput, 'tasks'));
        if (els.addWish) els.addWish.addEventListener('click', () => addFromInput(els.wishInput, 'wishlist'));
        if (els.addMemory) els.addMemory.addEventListener('click', () => addFromInput(els.memoryInput, 'memory'));
        bindAgentInput(els.noteInput, 'notes');
        bindAgentInput(els.taskInput, 'tasks');
        bindAgentInput(els.wishInput, 'wishlist');
        bindAgentInput(els.memoryInput, 'memory');
        if (els.quickBar) {
            els.quickBar.addEventListener('click', (event) => {
                const button = event.target.closest('[data-quick]');
                if (!button) return;
                const action = button.dataset.quick;
                if (action === 'new') newConversation();
                else if (action === 'python') openPython();
                else if (action === 'ebay') promptEbay();
                else if (action === 'replay') { if (lastAssistantText) speak(lastAssistantText); }
                else if (action === 'note') promptForAgentItem('notes', 'New note');
                else if (action === 'task') promptForAgentItem('tasks', 'New task');
                else if (action === 'memory') promptForAgentItem('memory', 'What should I remember?');
                else if (action === 'clear') { if (window.confirm('Clear the conversation?')) clearChat(); }
            });
        }

        // conversation history
        if (els.newConversation) els.newConversation.addEventListener('click', newConversation);
        if (els.refreshHistory) els.refreshHistory.addEventListener('click', refreshHistory);
        if (els.clearHistory) els.clearHistory.addEventListener('click', clearAllHistory);
        if (els.searchHistory) els.searchHistory.addEventListener('click', searchHistoryInConversations);
        if (els.historySearch) {
            els.historySearch.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    searchHistoryInConversations();
                }
            });
        }

        // RAG knowledge base
        if (els.ragUpload) els.ragUpload.addEventListener('click', uploadRag);
        if (els.ragFile) {
            els.ragFile.addEventListener('change', () => {
                if (els.ragStatus && els.ragFile.files && els.ragFile.files[0]) {
                    els.ragStatus.textContent = 'Ready to upload: ' + els.ragFile.files[0].name;
                }
            });
        }

        initLeaveGuard();

        // gaze follows the pointer
        document.addEventListener('pointermove', (event) => {
            const rect = els.faceWrap.getBoundingClientRect();
            if (!rect.width) return;
            const centerX = rect.left + rect.width / 2;
            const centerY = rect.top + rect.height * 0.42;
            gazeTargetX = clamp((event.clientX - centerX) / (rect.width * 0.55), -1, 1);
            gazeTargetY = clamp((event.clientY - centerY) / (rect.height * 0.55), -1, 1);
            lastPointerAt = performance.now();
        }, { passive: true });

        // start overlay
        els.startBtn.addEventListener('click', async () => {
            await resumeAudio();
            els.startOverlay.classList.add('hidden');
            window.setTimeout(() => { els.startOverlay.style.display = 'none'; }, 500);
            els.textInput.focus();
            await speak(boot.welcome || 'Welcome.', { delay: 220 });
        });

        applySettingsToUi();
        loadVoices();
        loadAgentData();
        setStatus('idle');
        scheduleNextBlink(performance.now());
        requestAnimationFrame(tick);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
