<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$username=face_current_username();
$profile=face_user_profile($username);

$boot=[
    'welcome' => cfg('WELCOME_TEXT', 'Welcome. I am Alba. Type something below and I will speak it for you.'),
    'defaultVoice' => basename(face_default_voice()),
    'whisperEndpoint' => face_whisper_endpoint(),
    'opencodeModel' => cfg('OPENCODE_MODEL', ''),
    'opencodeAvailable' => cfg('OPENCODE_API_KEY', '') !== '',
    'username' => $username,
    'csrf' => face_csrf_token(),
    'ebaySite' => $profile['ebaySite'] ?? 'ebay.co.uk',
    'ebayExclusions' => $profile['ebayExclusions'] ?? '-broken -faulty',
    'ebaySites' => face_ebay_sites(),
];
?>
<!doctype html>
<html lang="en">
<head>
<link rel="icon" type="image/x-icon" href="/images/favicon.ico">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Face AI</title>
    <meta name="theme-color" content="#0b1220">
    <link rel="stylesheet" href="assets/style.css?v=5">
</head>
<body>
<div class="ambient" aria-hidden="true">
    <span class="orb orb-a"></span>
    <span class="orb orb-b"></span>
    <span class="orb orb-c"></span>
</div>

<main id="app">
    <header class="topbar">
        <div class="brand">
            <span class="brand-dot"></span>
            <span>Face AI</span>
        </div>
        <div class="top-actions">
            <div class="mode-switch" role="group" aria-label="Assistant mode">
                <button id="modeChat" class="mode-btn active" type="button" title="Chat mode">Chat</button>
                <button id="modeAgent" class="mode-btn" type="button" title="Agent mode">Agent</button>
                <button id="modeTest" class="mode-btn" type="button" title="Test mode — the face says exactly what you type">Test</button>
            </div>
            <span id="statusPill" class="status idle">Idle</span>
            <button id="newConvoBtn" class="icon-btn small" type="button" title="Start a new conversation" aria-label="Start a new conversation">
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true">
                    <path fill="currentColor" d="M12 3a9 9 0 0 0-7.4 13.9L3 21l4.2-1.5A9 9 0 1 0 12 3Zm0 2a7 7 0 1 1-3.7 12.9l-.5-.3-2 .7.7-1.9-.3-.5A7 7 0 0 1 12 5Zm-1 3h2v3h3v2h-3v3h-2v-3H8v-2h3V8Z"/>
                </svg>
            </button>
            <button id="pythonBtn" class="icon-btn" type="button" title="Python sandbox" aria-label="Open Python sandbox">
                <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true">
                    <path fill="currentColor" d="M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm2.3 4.3L4.6 11l1.7 1.7 1.4-1.4L7.4 11l1.3-1.3-1.4-1.4ZM9 14.5h6V13H9v1.5Z"/>
                </svg>
            </button>
            <button id="toolsBtn" class="icon-btn small" type="button" title="Assistant tools" aria-label="Open assistant tools">
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true">
                    <path fill="currentColor" d="M4 4h7v7H4V4Zm9 0h7v7h-7V4ZM4 13h7v7H4v-7Zm9 0h7v7h-7v-7Z"/>
                </svg>
            </button>
            <button id="settingsBtn" class="icon-btn" type="button" title="Settings" aria-label="Open settings">
                <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true">
                    <path fill="currentColor" d="M19.14 12.94a7.5 7.5 0 0 0 .05-.94 7.5 7.5 0 0 0-.05-.94l2.03-1.58a.5.5 0 0 0 .12-.64l-1.92-3.32a.5.5 0 0 0-.6-.22l-2.39.96a7.1 7.1 0 0 0-1.62-.94l-.36-2.54a.5.5 0 0 0-.5-.42h-3.84a.5.5 0 0 0-.5.42l-.36 2.54c-.58.24-1.12.56-1.62.94l-2.39-.96a.5.5 0 0 0-.6.22L2.66 8.85a.5.5 0 0 0 .12.64l2.03 1.58c-.03.31-.05.62-.05.94 0 .32.02.63.05.94l-2.03 1.58a.5.5 0 0 0-.12.64l1.92 3.32c.13.22.39.3.6.22l2.39-.96c.5.38 1.04.7 1.62.94l.36 2.54c.04.24.25.42.5.42h3.84c.25 0 .46-.18.5-.42l.36-2.54c.58-.24 1.12-.56 1.62-.94l2.39.96c.21.08.47 0 .6-.22l1.92-3.32a.5.5 0 0 0-.12-.64l-2.03-1.58ZM12 15.5A3.5 3.5 0 1 1 12 8.5a3.5 3.5 0 0 1 0 7Z"/>
                </svg>
            </button>
        </div>
    </header>

    <section class="stage">
        <div class="face-wrap" id="faceWrap">
            <svg id="faceSvg" viewBox="0 0 420 500" role="img" aria-label="Animated speaking face" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <radialGradient id="skinGrad" cx="50%" cy="36%" r="72%">
                        <stop offset="0%" stop-color="#f8cfae"/>
                        <stop offset="52%" stop-color="#eeb391"/>
                        <stop offset="100%" stop-color="#d79673"/>
                    </radialGradient>
                    <linearGradient id="hairGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#533429"/>
                        <stop offset="60%" stop-color="#38221c"/>
                        <stop offset="100%" stop-color="#26150f"/>
                    </linearGradient>
                    <radialGradient id="irisGrad" cx="40%" cy="34%" r="72%">
                        <stop offset="0%" stop-color="#a9e6d8"/>
                        <stop offset="55%" stop-color="#4aa598"/>
                        <stop offset="100%" stop-color="#1f6159"/>
                    </radialGradient>
                    <linearGradient id="lipGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#cd7370"/>
                        <stop offset="100%" stop-color="#a94b4f"/>
                    </linearGradient>
                    <radialGradient id="blushGrad">
                        <stop offset="0%" stop-color="#e8687b" stop-opacity=".5"/>
                        <stop offset="100%" stop-color="#e8687b" stop-opacity="0"/>
                    </radialGradient>
                    <radialGradient id="auraGrad">
                        <stop offset="60%" stop-color="#38d6c0" stop-opacity="0"/>
                        <stop offset="85%" stop-color="#38d6c0" stop-opacity=".28"/>
                        <stop offset="100%" stop-color="#38d6c0" stop-opacity="0"/>
                    </radialGradient>
                    <clipPath id="mouthClip">
                        <ellipse id="mouthClipShape" cx="210" cy="320" rx="36" ry="3"/>
                    </clipPath>
                </defs>

                <circle id="aura" cx="210" cy="250" r="196" fill="url(#auraGrad)" opacity="0"/>

                <g id="headGroup">
                    <!-- neck and shoulders -->
                    <rect x="182" y="350" width="56" height="86" rx="26" fill="url(#skinGrad)"/>
                    <path d="M120 500 C126 430 168 404 210 404 C252 404 294 430 300 500 Z" fill="#1d2a44"/>

                    <!-- ears -->
                    <g id="earL">
                        <ellipse cx="90" cy="248" rx="21" ry="38" fill="url(#skinGrad)"/>
                        <path d="M92 226 C100 236 100 262 92 272" fill="none" stroke="rgba(150,84,62,.35)" stroke-width="4" stroke-linecap="round"/>
                    </g>
                    <g id="earR">
                        <ellipse cx="330" cy="248" rx="21" ry="38" fill="url(#skinGrad)"/>
                        <path d="M328 226 C320 236 320 262 328 272" fill="none" stroke="rgba(150,84,62,.35)" stroke-width="4" stroke-linecap="round"/>
                    </g>

                    <!-- head -->
                    <ellipse cx="210" cy="238" rx="122" ry="150" fill="url(#skinGrad)"/>

                    <!-- forehead highlight -->
                    <ellipse cx="180" cy="150" rx="66" ry="40" fill="#ffffff" opacity=".08"/>

                    <!-- hair -->
                    <path d="M84 244 C76 138 140 76 210 76 C280 76 344 138 336 244 C330 202 320 172 300 152 C284 134 250 122 210 122 C170 122 136 134 120 152 C100 172 90 202 84 244 Z" fill="url(#hairGrad)"/>
                    <path d="M120 132 C150 108 190 100 225 104 C196 112 168 126 148 150 C136 140 128 136 120 132 Z" fill="#6a4433" opacity=".55"/>

                    <!-- eyebrows -->
                    <path class="brow" id="browL" d="M140 192 Q166 181 192 190" fill="none" stroke="#4a2c22" stroke-width="5.5" stroke-linecap="round"/>
                    <path class="brow" id="browR" d="M228 190 Q254 181 280 192" fill="none" stroke="#4a2c22" stroke-width="5.5" stroke-linecap="round"/>

                    <!-- eyes -->
                    <g class="eye" id="eyeL">
                        <g id="eyeBallL">
                            <ellipse cx="170" cy="212" rx="28" ry="18" fill="#fbf6f1"/>
                            <g class="gaze" id="gazeL">
                                <circle cx="170" cy="212" r="13" fill="url(#irisGrad)"/>
                                <circle cx="170" cy="212" r="6" fill="#17120f"/>
                                <circle cx="166" cy="208" r="3" fill="#ffffff" opacity=".9"/>
                            </g>
                        </g>
                        <path d="M144 200 Q170 189 196 200" fill="none" stroke="#3a241d" stroke-width="3" stroke-linecap="round" opacity=".75"/>
                        <path class="closed-lid" id="closedLidL" d="M144 212 Q170 220 196 212" fill="none" stroke="#5b3a2c" stroke-width="3" stroke-linecap="round" opacity="0"/>
                    </g>
                    <g class="eye" id="eyeR">
                        <g id="eyeBallR">
                            <ellipse cx="250" cy="212" rx="28" ry="18" fill="#fbf6f1"/>
                            <g class="gaze" id="gazeR">
                                <circle cx="250" cy="212" r="13" fill="url(#irisGrad)"/>
                                <circle cx="250" cy="212" r="6" fill="#17120f"/>
                                <circle cx="246" cy="208" r="3" fill="#ffffff" opacity=".9"/>
                            </g>
                        </g>
                        <path d="M224 200 Q250 189 276 200" fill="none" stroke="#3a241d" stroke-width="3" stroke-linecap="round" opacity=".75"/>
                        <path class="closed-lid" id="closedLidR" d="M224 212 Q250 220 276 212" fill="none" stroke="#5b3a2c" stroke-width="3" stroke-linecap="round" opacity="0"/>
                    </g>

                    <!-- nose -->
                    <path d="M210 224 C206 250 199 274 207 285 C213 293 223 289 228 281" fill="none" stroke="rgba(150,88,66,.4)" stroke-width="3.4" stroke-linecap="round"/>
                    <ellipse cx="201" cy="285" rx="3.4" ry="2.4" fill="rgba(120,64,48,.35)"/>
                    <ellipse cx="221" cy="286" rx="3.4" ry="2.4" fill="rgba(120,64,48,.35)"/>

                    <!-- cheeks -->
                    <ellipse class="blush" id="blushL" cx="146" cy="278" rx="30" ry="20" fill="url(#blushGrad)" opacity=".55"/>
                    <ellipse class="blush" id="blushR" cx="274" cy="278" rx="30" ry="20" fill="url(#blushGrad)" opacity=".55"/>

                    <!-- mouth -->
                    <g id="mouth">
                        <ellipse id="mouthInner" cx="210" cy="320" rx="36" ry="3" fill="#531c24"/>
                        <g clip-path="url(#mouthClip)">
                            <ellipse id="tongue" cx="210" cy="334" rx="24" ry="9" fill="#b4535c"/>
                            <rect id="teeth" x="184" y="320" width="52" height="8" rx="3" fill="#f8f3e9" opacity="0"/>
                        </g>
                        <path id="upperLip" d="M172 318 Q190 300 210 309 Q230 300 248 318 Q210 323 172 318 Z" fill="url(#lipGrad)"/>
                        <path id="lowerLip" d="M174 318 Q210 322 246 318 Q210 350 174 318 Z" fill="url(#lipGrad)"/>
                    </g>

                    <!-- chin -->
                    <path d="M186 372 Q210 382 234 372" fill="none" stroke="rgba(150,88,66,.22)" stroke-width="3" stroke-linecap="round" opacity=".7"/>
                </g>
            </svg>
        </div>

        <p id="caption" class="caption" aria-live="polite"></p>
    </section>

    <section class="controls">
        <div id="chatLog" class="chat-log" aria-live="polite"></div>

        <form id="composer" class="composer" autocomplete="off">
            <button id="micBtn" type="button" class="mic-btn" title="Record with Whisper (enable in settings)" aria-label="Record voice">
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true">
                    <path fill="currentColor" d="M12 15a3 3 0 0 0 3-3V6a3 3 0 0 0-6 0v6a3 3 0 0 0 3 3Zm5-3a1 1 0 1 0-2 0 3 3 0 0 1-6 0 1 1 0 1 0-2 0 5 5 0 0 0 4 4.9V20H8a1 1 0 1 0 0 2h8a1 1 0 1 0 0-2h-3v-3.1A5 5 0 0 0 17 12Z"/>
                </svg>
            </button>
            <textarea id="textInput" rows="1" placeholder="Type something for the face to say..." maxlength="8000"></textarea>
            <button id="replayBtn" type="button" class="replay-btn" title="Replay last reply without spending tokens" aria-label="Replay last reply" disabled>
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M12 5V2L7 6l5 4V7a5 5 0 1 1-5 5H5a7 7 0 1 0 7-7Z"/></svg>
            </button>
            <button type="submit" id="sendBtn" class="send-btn">
                <span>Speak</span>
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M3.4 20.4 21 12 3.4 3.6 3 10l12.5 2L3 14l.4 6.4Z"/></svg>
            </button>
        </form>

        <div id="quickBar" class="quick-bar" aria-label="Quick assistant actions">
            <button class="chip" type="button" data-quick="new" title="Start a new blank conversation">New convo</button>
            <button class="chip" type="button" data-quick="python" title="Open the Python sandbox">Python</button>
            <button class="chip" type="button" data-quick="ebay" title="Build a one-click eBay search">eBay search</button>
            <button class="chip agent-only" type="button" data-quick="note" title="Save a note">Save note</button>
            <button class="chip agent-only" type="button" data-quick="task" title="Add a task">Add task</button>
            <button class="chip agent-only" type="button" data-quick="memory" title="Remember something">Remember</button>
            <button class="chip" type="button" data-quick="replay" title="Replay last reply">Replay</button>
            <button class="chip agent-only" type="button" data-quick="clear" title="Clear the conversation">Clear</button>
        </div>

        <div class="hint">
            <span id="engineHint">Piper · local voice</span>
            <span class="hint-sep">·</span>
            <span id="micHint">Whisper off</span>
        </div>
    </section>
</main>

<div id="startOverlay" class="start-overlay">
    <div class="start-card">
        <div class="start-mark" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="34" height="34"><path fill="currentColor" d="M12 2a4 4 0 0 1 4 4v1h1a3 3 0 0 1 3 3v3a3 3 0 0 1-3 3h-.6A6.5 6.5 0 0 1 12 19a6.5 6.5 0 0 1-4.4-2H7a3 3 0 0 1-3-3V10a3 3 0 0 1 3-3h1V6a4 4 0 0 1 4-4Zm-2 8a1.2 1.2 0 1 0 0 2.4A1.2 1.2 0 0 0 10 10Zm4 0a1.2 1.2 0 1 0 0 2.4A1.2 1.2 0 0 0 14 10Zm-3.6 5.2a1 1 0 0 0 1.2 1.1c.5-.1.9-.5 1-1.1H10.4Z"/></svg>
        </div>
        <h1>Face AI</h1>
        <p>An animated face that speaks with your local Piper voice.</p>
        <button id="startBtn" class="start-btn" type="button">Tap to begin</button>
        <small>Browsers need a click before they allow audio.</small>
    </div>
</div>

<div id="settingsBackdrop" class="settings-backdrop" hidden></div>
<aside id="settings" class="settings" aria-hidden="true" aria-label="Face settings">
    <div class="settings-head">
        <h2>Settings</h2>
        <button id="closeSettings" class="icon-btn small" type="button" aria-label="Close settings">
            <svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12 19 6.4 17.6 5 12 10.6 6.4 5Z"/></svg>
        </button>
    </div>

    <div class="settings-body">
        <fieldset>
            <legend>Voice &amp; speech</legend>

            <label class="field">
                <span>Voice</span>
                <select id="voiceSelect"></select>
            </label>

            <label class="field range-field">
                <span>Speech rate <output id="speedOut">1.00×</output></span>
                <input id="speed" type="range" min="0.6" max="1.8" step="0.05" value="1">
            </label>

            <label class="field range-field">
                <span>Volume <output id="volumeOut">100%</output></span>
                <input id="volume" type="range" min="0" max="1.5" step="0.05" value="1">
            </label>

            <label class="field range-field">
                <span>Sentence pause <output id="sentencePauseOut">280 ms</output></span>
                <input id="sentencePause" type="range" min="0" max="1500" step="20" value="280">
            </label>

            <label class="field range-field">
                <span>Reply delay <output id="responseDelayOut">350 ms</output></span>
                <input id="responseDelay" type="range" min="0" max="4000" step="50" value="350">
            </label>
        </fieldset>

        <fieldset>
            <legend>Face animation</legend>

            <label class="field range-field">
                <span>Mouth sensitivity <output id="mouthSensitivityOut">1.0</output></span>
                <input id="mouthSensitivity" type="range" min="0.3" max="3" step="0.05" value="1">
            </label>

            <label class="field range-field">
                <span>Mouth smoothing <output id="mouthSmoothingOut">0.55</output></span>
                <input id="mouthSmoothing" type="range" min="0" max="0.9" step="0.01" value="0.55">
            </label>

            <label class="field range-field">
                <span>Blink rate <output id="blinkRateOut">10 /min</output></span>
                <input id="blinkRate" type="range" min="1" max="30" step="1" value="10">
            </label>

            <label class="field range-field">
                <span>Idle motion <output id="idleMotionOut">1.0</output></span>
                <input id="idleMotion" type="range" min="0" max="2" step="0.05" value="1">
            </label>
        </fieldset>

        <fieldset>
            <legend>Connections</legend>

            <label class="toggle-field">
                <span>
                    <strong>Use local Whisper</strong>
                    <small>Transcribe the microphone through whisper-server.</small>
                </span>
                <input id="useWhisper" type="checkbox">
                <span class="switch" aria-hidden="true"></span>
            </label>

            <label class="field">
                <span>Whisper endpoint</span>
                <input id="whisperEndpoint" type="url" spellcheck="false">
            </label>

            <label class="toggle-field">
                <span>
                    <strong>Use OpenCode replies</strong>
                    <small id="opencodeNote">Let the model answer, then the face speaks it.</small>
                </span>
                <input id="useOpencode" type="checkbox">
                <span class="switch" aria-hidden="true"></span>
            </label>

            <label class="toggle-field">
                <span>
                    <strong>Auto-send transcription</strong>
                    <small>Speak immediately after Whisper finishes.</small>
                </span>
                <input id="autoSendStt" type="checkbox">
                <span class="switch" aria-hidden="true"></span>
            </label>

            <label class="toggle-field">
                <span>
                    <strong>Use free web tools</strong>
                    <small>Search and scrape public pages without a paid API.</small>
                </span>
                <input id="useWebTools" type="checkbox">
                <span class="switch" aria-hidden="true"></span>
            </label>

            <label class="toggle-field">
                <span>
                    <strong>Use RAG documents</strong>
                    <small>Search your uploaded knowledge base when answering.</small>
                </span>
                <input id="useRag" type="checkbox">
                <span class="switch" aria-hidden="true"></span>
            </label>

            <label class="toggle-field">
                <span>
                    <strong>Cache answers</strong>
                    <small>Reuse unchanged answers to save tokens and time.</small>
                </span>
                <input id="useCache" type="checkbox">
                <span class="switch" aria-hidden="true"></span>
            </label>
        </fieldset>

        <fieldset>
            <legend>History</legend>
            <div class="button-row">
                <button id="newConversation" class="ghost-btn" type="button">New conversation</button>
                <button id="refreshHistory" class="ghost-btn" type="button">Refresh</button>
            </div>
            <div class="button-row">
                <button id="clearHistory" class="ghost-btn danger" type="button">Clear history</button>
            </div>
            <div class="inline-form">
                <input id="historySearch" type="search" maxlength="200" placeholder="Search conversation history..." autocomplete="off">
                <button id="searchHistory" class="ghost-btn" type="button">Search</button>
            </div>
            <div id="historySearchResults" class="list"></div>
            <div id="historyList" class="list"></div>
        </fieldset>

        <fieldset>
            <legend>Test &amp; reset</legend>
            <div class="button-row">
                <button id="testVoice" class="ghost-btn" type="button">Test voice</button>
                <button id="resetSettings" class="ghost-btn danger" type="button">Reset settings</button>
            </div>
        </fieldset>
    </div>
</aside>

<div id="agentBackdrop" class="settings-backdrop" hidden></div>
<aside id="agentPanel" class="settings agent-panel" aria-hidden="true" aria-label="Assistant tools">
    <div class="settings-head">
        <h2>Assistant tools</h2>
        <button id="closeAgent" class="icon-btn small" type="button" aria-label="Close assistant tools">
            <svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12 19 6.4 17.6 5 12 10.6 6.4 5Z"/></svg>
        </button>
    </div>

    <div class="settings-body">
        <fieldset>
            <legend>Profile</legend>
            <label class="field">
                <span>Username</span>
                <input id="agentUsername" type="text" maxlength="32" spellcheck="false" autocomplete="off">
            </label>
            <div class="button-row">
                <button id="switchUser" class="ghost-btn" type="button">Switch user</button>
                <span id="agentUserHint" class="fine-print">Type a username, then click Switch user.</span>
            </div>
            <label class="field">
                <span>Display name</span>
                <input id="agentName" type="text" maxlength="80" autocomplete="off">
            </label>
            <label class="field">
                <span>Location</span>
                <input id="agentLocation" type="text" maxlength="80" autocomplete="off">
            </label>
            <label class="field">
                <span>Currency</span>
                <input id="agentCurrency" type="text" maxlength="8" autocomplete="off">
            </label>
            <label class="field">
                <span>eBay site</span>
                <select id="agentEbaySite"></select>
            </label>
            <label class="field">
                <span>eBay exclusions</span>
                <input id="agentEbayExclusions" type="text" maxlength="160" placeholder="-broken -faulty" autocomplete="off">
            </label>
            <div class="button-row">
                <button id="saveProfile" class="ghost-btn" type="button">Save profile</button>
                <button id="exportData" class="ghost-btn" type="button">Export data</button>
            </div>
        </fieldset>

        <fieldset>
            <legend>Quick actions</legend>
            <div class="button-row">
                <button id="quickEbay" class="ghost-btn" type="button">eBay search</button>
                <button id="quickNote" class="ghost-btn" type="button">New note</button>
                <button id="quickTask" class="ghost-btn" type="button">New task</button>
                <button id="quickMemory" class="ghost-btn" type="button">Remember</button>
            </div>
            <div class="button-row">
                <button id="clearChat" class="ghost-btn danger" type="button">Clear chat</button>
                <button id="refreshAgent" class="ghost-btn" type="button">Refresh</button>
            </div>
        </fieldset>

        <fieldset>
            <legend>Notes</legend>
            <div class="inline-form">
                <input id="noteInput" type="text" maxlength="2000" placeholder="Add a note..." autocomplete="off">
                <button id="addNote" class="ghost-btn" type="button">Add</button>
            </div>
            <div id="notesList" class="list"></div>
        </fieldset>

        <fieldset>
            <legend>Tasks</legend>
            <div class="inline-form">
                <input id="taskInput" type="text" maxlength="2000" placeholder="Add a task..." autocomplete="off">
                <button id="addTask" class="ghost-btn" type="button">Add</button>
            </div>
            <div id="tasksList" class="list"></div>
        </fieldset>

        <fieldset>
            <legend>eBay wishlist</legend>
            <div class="inline-form">
                <input id="wishInput" type="text" maxlength="500" placeholder="ps5 console -broken -faulty" autocomplete="off">
                <button id="addWish" class="ghost-btn" type="button">Add</button>
            </div>
            <div id="wishlistList" class="list"></div>
        </fieldset>

        <fieldset>
            <legend>Memory</legend>
            <div class="inline-form">
                <input id="memoryInput" type="text" maxlength="2000" placeholder="Something to remember..." autocomplete="off">
                <button id="addMemory" class="ghost-btn" type="button">Remember</button>
            </div>
            <div id="memoryList" class="list"></div>
        </fieldset>

        <fieldset>
            <legend>Knowledge base (RAG)</legend>
            <div class="inline-form">
                <input id="ragFile" type="file" accept=".txt,.md,.markdown,.csv,.tsv,.json,.log,.xml,.html,.htm,.pdf,.docx">
                <button id="ragUpload" class="ghost-btn" type="button">Upload</button>
            </div>
            <label class="toggle-field">
                <span>
                    <strong>Use RAG documents</strong>
                    <small>Include knowledge base excerpts in answers.</small>
                </span>
                <input id="ragToggle" type="checkbox">
                <span class="switch" aria-hidden="true"></span>
            </label>
            <div id="ragStatus" class="fine-print">Upload a document, then turn on RAG documents.</div>
            <div id="ragDocs" class="list"></div>
        </fieldset>
    </div>
</aside>

<div id="pythonBackdrop" class="settings-backdrop" hidden></div>
<aside id="pythonPanel" class="settings python-panel" aria-hidden="true" aria-label="Python sandbox">
    <div class="settings-head">
        <h2>Python sandbox</h2>
        <button id="closePython" class="icon-btn small" type="button" aria-label="Close Python sandbox">
            <svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12 19 6.4 17.6 5 12 10.6 6.4 5Z"/></svg>
        </button>
    </div>

    <div class="settings-body">
        <fieldset>
            <legend>Describe what you want</legend>
            <div class="inline-form">
                <input id="pyPrompt" type="text" maxlength="500" placeholder="e.g. a bouncing ball animation" autocomplete="off">
                <button id="pyGenerate" class="ghost-btn" type="button">Generate code</button>
            </div>
            <small class="fine-print">Ask OpenCode to draft Python, then edit and run it below.</small>
            <div class="button-row py-examples">
                <button class="ghost-btn" type="button" data-example="greeting">Hello</button>
                <button class="ghost-btn" type="button" data-example="chart">Bar chart</button>
                <button class="ghost-btn" type="button" data-example="line">Line chart</button>
                <button class="ghost-btn" type="button" data-example="animation">Animation</button>
                <button class="ghost-btn" type="button" data-example="game">Mini game</button>
            </div>
        </fieldset>

        <fieldset>
            <legend>Python code</legend>
            <textarea id="pyCode" class="py-code" spellcheck="false" autocomplete="off" autocapitalize="off"></textarea>
            <div class="button-row">
                <button id="pyRun" class="ghost-btn" type="button">Run code</button>
                <button id="pyClear" class="ghost-btn" type="button">Clear output</button>
            </div>
            <small id="pyStatus" class="fine-print">Runs in a private bubblewrap sandbox with no network access.</small>
        </fieldset>

        <fieldset>
            <legend>Output</legend>
            <pre id="pyOutput" class="py-output"></pre>
            <div id="pyFiles" class="list"></div>
        </fieldset>

        <fieldset>
            <legend>Preview</legend>
            <div id="pyPreview" class="py-preview">
                <span class="fine-print">Run some code that writes an HTML, SVG, PNG or GIF file to preview it here.</span>
            </div>
        </fieldset>
    </div>
</aside>

<div id="leaveModal" class="modal-backdrop" hidden>
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="leaveTitle">
        <h2 id="leaveTitle">Leave Face AI?</h2>
        <p>Your conversation is saved automatically, but any text still in the message box will be lost.</p>
        <div class="modal-actions">
            <button id="leaveStay" class="ghost-btn" type="button">Stay</button>
            <button id="leaveRefresh" class="ghost-btn" type="button">Refresh page</button>
            <button id="leaveConfirm" class="ghost-btn danger" type="button">Leave</button>
        </div>
    </div>
</div>

<script>
window.FACE_BOOT=<?= json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="assets/face.js?v=5"></script>
</body>
</html>
