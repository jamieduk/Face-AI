PHP Face

PHP Face (js and css and php that can use text input and says welcome by default if nothing inout yet

https://github.com/jamieduk/Face-AI/

<img width="1071" height="848" alt="Screenshot From 2026-12-02 05-53-38" src="https://github.com/user-attachments/assets/53fc8717-e1b4-4972-bcdf-7ab2ec4eafc9" />

Project Location /home/jay/Documents/Scripts/AI/Opencode/Projects/WEB-APPS/face/

js, css php, animated natual face that moves / animates with voice (test with tts form input under the face to text it out (make it human looking face that looks like it speaking and mouth moving realistically cssand js and php that i can test with a tts engine piper (i have already got the server set up and running here

This should use local piper to help test the face aswell as output


local piper /piper-venv/bin/piper full location /home/jay/Documents/Apps/ai-voice-chat/piper-venv/


The actual location for this is /var/www/html/apps/nexus-ai/piper-venv/ live location https://jnetai.com/apps/nexus-ai/piper-venv/


piper voice   = .../voices/en_GB-alba-medium.onnx full location /home/jay/Documents/Apps/ai-voice-chat/voices/en_GB-alba-medium.onnx

(feel free to crrate the .env file and put the following data in)

# Whisper (local speech-to-text)
WHISPER_SERVER_PORT=8182
# Paths set automatically by setup.sh (reuses prep.sh install if found).
WHISPER_PATH=/home/jay/Documents/Apps/ai-voice-chat/whisper.cpp/build/bin/whisper-cli
WHISPER_MODEL=/home/jay/Documents/Apps/ai-voice-chat/whisper.cpp/models/ggml-base.en.bin
PIPER_PATH=/home/jay/Documents/Apps/ai-voice-chat/piper-venv/bin/piper
PIPER_VOICE=/home/jay/Documents/Apps/ai-voice-chat/voices/en_GB-alba-medium.onnx

# End oF .ENV


Add Settings Menu (button is a nice big icon) and add option to also allow to use local whisper endpoint (default off)

Start Now and continue if interupted.

---

## Running

```bash
./start.sh            # http://127.0.0.1:8090
./start.sh 9000       # custom port
HOST=0.0.0.0 ./start.sh 8090
```

Open the printed URL, click **Tap to begin**, and the face speaks the welcome message.

## How it works

- `index.php` – page shell and the animated SVG face.
- `assets/face.js` – lip-sync (Web Audio analyser), blinking, gaze, speech pipeline, settings.
- `assets/style.css` – layout and face/UI styling.
- `api/tts.php` – runs local Piper and returns a WAV.
- `api/stt.php` – forwards microphone audio to local whisper-server.
- `api/chat.php` – optional OpenCode reply text (`x-opencode-session` header).
- `api/voices.php` – lists the Piper voices in `PIPER_VOICES_DIR`.
- `api/sandbox.php` – runs Python in a bubblewrap sandbox and serves its output files.
- `sandbox/face_sandbox.py` – dependency-free chart/HTML helpers available to sandbox code.
- `personality.txt` – if present, its contents are added as context for OpenCode.
- `.env` – Piper, Whisper and OpenCode paths/keys.

## Modes

- **Chat** – the typed text is spoken, or answered by OpenCode when enabled.
- **Agent** – OpenCode with the assistant tools (notes, tasks, wishlist, memory).
- **Test** – the face says exactly what you type, bypassing prompts and commands.

The top bar and quick bar also have a **New convo** button that starts a blank conversation.

## Python sandbox

Open the code icon in the top bar (or the **Python** quick action). You can:

- describe what you want and let OpenCode draft the Python;
- edit and run it with **Run code** (Ctrl/Cmd+Enter);
- preview generated SVG/PNG/GIF charts, HTML animations and small games in the panel.

Runs happen server-side through `api/sandbox.php` using **bubblewrap** (`bwrap`):
no network, read-only system mounts, a temporary workspace, a CPU/memory/time
limit, and only artefact files are served back. Install `bwrap` if it is missing:

```bash
sudo apt install bubblewrap
```

The sandbox works with plain `/usr/bin/python3`. Charts use the bundled
`sandbox/face_sandbox.py` helper, so matplotlib is optional. To allow extra
packages, create a venv and point `SANDBOX_PYTHON` at it in `.env`/`env.php`.

## Settings (gear icon)

- Voice, speech rate, volume, sentence pause, reply delay.
- Mouth sensitivity/smoothing, blink rate, idle motion.
- Use local Whisper (off by default) + editable whisper endpoint.
- Use OpenCode replies (off by default) and auto-send transcriptions.
- Settings are saved in the browser via localStorage; **Reset settings** restores defaults.

If Piper or Whisper is unreachable, the page shows the error and speech falls back to
the browser's built-in text-to-speech so the face still animates.



