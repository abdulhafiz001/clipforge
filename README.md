# ClipForge

AI-powered video clipping app. Upload a long-form video, get transcribed, analyzed by GPT-4o (GitHub Models), and receive short-form clips with social captions ready to download.

## Requirements

- PHP 8.2+
- MySQL 8+
- Node.js 18+
- Composer
- **FFmpeg** — `sudo apt install ffmpeg` (or install via [ffmpeg.org](https://ffmpeg.org))
- **Python 3.10+** — `sudo apt install python3 python3-pip`
- **OpenAI Whisper** — `pip install openai-whisper`
- Minimum VPS: 4 vCPU, 8GB RAM, 50GB storage (for production)

## Quick Start (Local)

```bash
# Install PHP dependencies
composer install

# Install frontend dependencies
npm install

# Configure environment — add your secrets to .env:
#   GITHUB_AI_API_KEY=your_github_models_key
#   APP_PASSWORD=your_chosen_password

# Run migrations
php artisan migrate

# Link storage for thumbnails
php artisan storage:link

# Build frontend assets
npm run build
```

## Running the App

You need **four processes** running:

```bash
# Terminal 1 — Web server
php artisan serve

# Terminal 2 — Queue worker (handles transcription, AI, clip rendering)
php artisan queue:work database --queue=default,clips,captions --timeout=7200 --tries=2 --memory=512

# Terminal 3 — WebSocket server (real-time progress updates)
php artisan reverb:start

# Terminal 4 — Vite dev server (development only)
npm run dev
```

Or use the combined dev script:

```bash
composer dev
```

Then open [http://localhost:8000/login](http://localhost:8000/login) and enter your studio password.

## Environment Variables (Secrets Only)

| Variable | Description |
|---|---|
| `GITHUB_AI_API_KEY` | GitHub Models API key for GPT-4o |
| `APP_PASSWORD` | Password for the studio login gate |

Everything else (Whisper model, FFmpeg paths, GitHub Models URL, Reverb settings) is hardcoded in `config/clipforge.php`.

## How It Works

1. **Upload** — Drop a video (MP4, MOV, MKV, AVI, up to 2GB) via FilePond chunked upload
2. **Transcribe** — FFmpeg extracts audio, Whisper transcribes with word-level timestamps
3. **Analyze** — GPT-4o finds 3–6 best clip segments from the transcript
4. **Render** — FFmpeg extracts each clip + thumbnail in parallel
5. **Captions** — Optionally burn in word-highlight, sentence, or popup captions
6. **Download** — Preview and download clips with editable social captions

## Production (VPS)

Use Supervisor to keep workers alive. Example config:

```ini
[program:clipforge-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/clipforge/artisan queue:work database --queue=default,clips,captions --sleep=3 --tries=2 --timeout=7200 --memory=512
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/clipforge/storage/logs/worker.log

[program:clipforge-reverb]
command=php /var/www/clipforge/artisan reverb:start
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/clipforge/storage/logs/reverb.log
```

## File Storage

```
storage/app/videos/{uuid}/
├── original.mp4
├── transcript.json
├── clips/
│   ├── clip_1.mp4
│   ├── clip_1_captioned.mp4
│   └── ...
└── thumbnails/
    └── clip_1.jpg
```

Thumbnails are symlinked to `public/storage/` for display. Video downloads stream through authenticated controllers.

## Troubleshooting

- **"Could not transcribe audio"** — Video has no clear speech or Whisper isn't installed
- **"GitHub AI API key is not configured"** — Add `GITHUB_AI_API_KEY` to `.env`
- **Clips stuck on "Creating..."** — Make sure the queue worker is running
- **No live updates** — Make sure Reverb is running (`php artisan reverb:start`)
- **FFmpeg errors** — Ensure FFmpeg is in your PATH (`ffmpeg -version`)
