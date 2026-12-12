# ClipForge — AI-Powered Video Clipping App
## Complete Cursor Build Prompt

---

## PROJECT OVERVIEW

Build **ClipForge**, a personal AI-powered video clipping web application. The user uploads a long-form video, the system transcribes it, sends the transcript to an AI (GitHub Models — GPT-4o), which intelligently identifies the best segments to clip into short-form videos (6 clips max, or proportional to video length). Each clip gets captions burned in (user picks style per clip), and the AI generates social media captions + descriptions for every clip. The user can preview and download all clips.

This is a **single-user personal tool** — no auth/registration system needed beyond a simple password gate.

---

## TECH STACK

| Layer | Technology |
|---|---|
| Backend Framework | Laravel 12 |
| Frontend | Blade + Alpine.js + Tailwind CSS v4 |
| Queue/Jobs | Laravel Queues with database driver |
| Video Processing | FFmpeg (via PHP `symfony/process`) |
| Transcription | OpenAI Whisper (Python CLI, called via Laravel job) |
| AI Intelligence | GitHub Models API — GPT-4o (`github/gpt-4o`) |
| Database | MySQL |
| File Storage | Local disk (with symlink) — `storage/app/videos` |
| Real-time Updates | Laravel Echo + Reverb (WebSockets) for progress updates |
| Job Monitoring | Laravel Horizon (optional, for queue visibility) |

---

## SERVER REQUIREMENTS (document in README)

```
- FFmpeg installed: sudo apt install ffmpeg
- Python 3.10+: sudo apt install python3 pip
- Whisper installed: pip install openai-whisper
- PHP 8.3+
- MySQL 8+
- Node.js 18+ (for Vite)
- Minimum VPS: 4 vCPU, 8GB RAM, 50GB storage
```

---

## ENVIRONMENT VARIABLES (.env additions)

```env
GITHUB_AI_API_KEY=your_github_models_key
GITHUB_AI_BASE_URL=https://models.inference.ai.azure.com
GITHUB_AI_MODEL=gpt-4o

WHISPER_PYTHON_PATH=/usr/bin/python3
WHISPER_MODEL=base  # options: tiny, base, small, medium

APP_PASSWORD=your_chosen_password

BROADCAST_DRIVER=reverb
QUEUE_CONNECTION=database
```

---

## DATABASE SCHEMA

### Table: `videos`
```sql
id                  BIGINT PK
original_filename   VARCHAR(255)
stored_filename     VARCHAR(255)       -- UUID-based filename
file_path           VARCHAR(500)       -- relative to storage/app
file_size           BIGINT            -- bytes
duration_seconds    INT
status              ENUM('uploaded', 'transcribing', 'analyzing', 'clipping', 'ready', 'failed')
error_message       TEXT NULL
transcript          LONGTEXT NULL      -- full raw transcript
transcript_json     LONGTEXT NULL      -- Whisper JSON with timestamps
ai_analysis         LONGTEXT NULL      -- raw GPT response JSON
created_at, updated_at
```

### Table: `clips`
```sql
id                  BIGINT PK
video_id            BIGINT FK
clip_number         INT               -- 1, 2, 3...
title               VARCHAR(255)      -- AI-generated short title
start_time          DECIMAL(10,3)     -- seconds
end_time            DECIMAL(10,3)     -- seconds
duration            DECIMAL(10,3)     -- computed
file_path           VARCHAR(500) NULL -- path to rendered clip file
thumbnail_path      VARCHAR(500) NULL
caption_style       ENUM('none', 'word-highlight', 'full-sentence', 'animated-popup') DEFAULT 'none'
caption_applied     BOOLEAN DEFAULT false
social_caption      TEXT NULL         -- AI-generated IG/TikTok caption
social_description  TEXT NULL         -- AI-generated longer description
hashtags            TEXT NULL         -- AI-generated hashtags
status              ENUM('pending', 'rendering', 'ready', 'failed')
render_progress     INT DEFAULT 0     -- 0-100
why_this_clip       TEXT NULL         -- AI explanation of why this segment was chosen
created_at, updated_at
```

### Table: `sessions` (for simple auth)
```sql
Standard Laravel sessions table
```

### Table: `jobs`, `failed_jobs`, `job_batches`
```sql
Standard Laravel queue tables (php artisan queue:table)
```

---

## APPLICATION FLOW (Step by Step)

### STEP 1 — Upload
1. User visits `/` → sees upload page
2. User drags/drops or selects a video file (mp4, mov, mkv, avi — max 2GB)
3. Upload uses chunked upload (Filepond JS library) to handle large files
4. On complete: create `Video` record with status `uploaded`, store file to `storage/app/videos/{uuid}.mp4`
5. Dispatch `ProcessVideoJob` to queue
6. Redirect user to `/videos/{id}` — the processing dashboard page

### STEP 2 — Transcription (ProcessVideoJob Phase 1)
1. Update video status → `transcribing`
2. Broadcast progress event to frontend (0%)
3. Extract audio from video using FFmpeg:
   ```
   ffmpeg -i input.mp4 -vn -acodec pcm_s16le -ar 16000 -ac 1 audio.wav
   ```
4. Run Whisper on the WAV file:
   ```
   python3 -m whisper audio.wav --model base --output_format json --output_dir /tmp/
   ```
5. Parse the Whisper JSON output — it contains segments with `start`, `end`, `text`
6. Save full transcript text + JSON to `videos.transcript` and `videos.transcript_json`
7. Broadcast progress event (35%)

### STEP 3 — AI Analysis (ProcessVideoJob Phase 2)
1. Update video status → `analyzing`
2. Prepare prompt for GitHub Models GPT-4o (see AI PROMPTS section)
3. Send transcript with timestamps to GPT-4o via GitHub Models API
4. GPT returns a JSON array of clip recommendations (start_time, end_time, title, why, social_caption, social_description, hashtags)
5. Validate the JSON response — ensure times don't exceed video duration, clips don't overlap
6. Create `Clip` records for each recommended segment (status: `pending`)
7. Save raw AI response to `videos.ai_analysis`
8. Broadcast progress event (60%)

### STEP 4 — Clip Rendering (ProcessVideoJob Phase 3)
1. Update video status → `clipping`
2. For each clip, dispatch individual `RenderClipJob` (run in parallel using job batches)
3. Each `RenderClipJob`:
   a. Extract clip from video using FFmpeg (no re-encode for speed, then re-encode for captions):
      ```
      ffmpeg -i input.mp4 -ss {start} -to {end} -c:v libx264 -c:a aac clip_{n}.mp4
      ```
   b. Generate thumbnail at 1 second into clip:
      ```
      ffmpeg -i clip.mp4 -ss 00:00:01 -vframes 1 thumbnail.jpg
      ```
   c. If `caption_style` is NOT `none`, apply caption rendering (see CAPTION RENDERING section)
   d. Update clip status → `ready`, set file_path and thumbnail_path
   e. Broadcast per-clip progress event
4. When all clips done → update video status → `ready`
5. Broadcast final event → UI refreshes to show all clips

---

## AI PROMPTS

### Clip Analysis Prompt (sent to GitHub Models GPT-4o)

```
System:
You are a professional video editor and social media content strategist. 
Your job is to analyze video transcripts and identify the most engaging, 
self-contained segments that will perform well as short-form content on 
platforms like TikTok, Instagram Reels, and YouTube Shorts.

A good clip must:
- Make complete sense on its own (no dangling context)
- Have a clear hook in the first 5 seconds
- Be between 30 seconds and 90 seconds long (ideal: 45-75 seconds)
- Contain a single clear idea, story, fact, or moment
- End with a natural conclusion or punchline — not mid-sentence

Return ONLY valid JSON, no markdown, no explanation outside the JSON.

User:
Video duration: {duration_seconds} seconds

Transcript with timestamps:
{transcript_json_segments}

Based on this transcript, identify the best clips to extract. 
Return between 3 and 6 clips depending on how much strong content exists.
Do not force clips if the content doesn't support them.

Return this exact JSON structure:
{
  "clips": [
    {
      "clip_number": 1,
      "title": "Short catchy title for this clip",
      "start_time": 12.5,
      "end_time": 67.3,
      "why_this_clip": "One sentence explaining why this segment works as a standalone clip",
      "social_caption": "Ready-to-post caption for TikTok/Instagram Reels (max 150 chars, punchy, with 1 emoji)",
      "social_description": "Longer description for YouTube Shorts or Facebook (2-3 sentences, adds context)",
      "hashtags": "#relevant #hashtags #here #max10"
    }
  ]
}
```

---

## CAPTION RENDERING

Captions are burned into the video using FFmpeg's `drawtext` filter, driven by the Whisper word-level timestamps. This happens only when the user explicitly applies a caption style to a clip.

Caption styles use FFmpeg subtitle/drawtext filters:

### Style 1: Word-by-Word Highlight (CapCut style)
- Each word appears and gets highlighted (color change) as it's spoken
- Uses FFmpeg `subtitles` filter with ASS subtitle format
- Bold white text, highlighted word turns yellow, black outline
- Font: Impact or Arial Bold, size 18-22px relative to 1080p

### Style 2: Full Sentence Subtitles
- Full sentences displayed at bottom, timed per Whisper segment
- Standard SRT subtitle format burned in via FFmpeg
- White text, semi-transparent black background bar
- Font: Arial, clean and readable

### Style 3: Animated Pop-up Style
- Words "pop" in with slight scale animation using ASS format
- Bold, centered text, outline + drop shadow
- High contrast white + black border

**Caption Rendering Flow:**
1. When user selects a caption style on the clips page and clicks "Apply Captions"
2. Dispatch `ApplyCaptionsJob` for that specific clip
3. Job generates ASS/SRT subtitle file from clip's Whisper timestamp data
4. Runs FFmpeg with subtitle filter to burn captions into the clip
5. Saves new captioned file, updates clip record
6. Broadcast completion event

---

## ROUTES

```php
// Simple password gate
GET  /login                  → Auth login page
POST /login                  → Authenticate (session-based)
POST /logout                 → Destroy session

// Protected routes (middleware: simple_auth)
GET  /                       → Dashboard / upload page
POST /videos/upload          → Handle upload (Filepond endpoint)
GET  /videos                 → List all uploaded videos
GET  /videos/{id}            → Video processing page + clips view
DELETE /videos/{id}          → Delete video + all clips + files

GET  /videos/{id}/clips      → API: return clips JSON (polled by frontend)
POST /clips/{id}/caption     → Apply caption style to a clip
GET  /clips/{id}/download    → Stream clip file as download
DELETE /clips/{id}           → Delete individual clip

// WebSocket
Broadcast channel: video.{video_id}  → VideoProgressEvent
Broadcast channel: clip.{clip_id}    → ClipReadyEvent
```

---

## LARAVEL JOBS

### `ProcessVideoJob`
- Queue: `default`
- Timeout: 1800 seconds (30 min for long videos)
- Handles: transcription → AI analysis → dispatches RenderClipJob batch
- On failure: update video status to `failed`, store error message, broadcast failure event

### `RenderClipJob`
- Queue: `clips` (separate queue for parallelism)
- Timeout: 600 seconds
- Handles: FFmpeg clip extraction + thumbnail generation
- Runs in a `Bus::batch()` for parallel rendering

### `ApplyCaptionsJob`
- Queue: `captions`
- Timeout: 600 seconds
- Handles: ASS/SRT generation + FFmpeg caption burning

**Queue worker command (run as supervisor process):**
```bash
php artisan queue:work --queue=default,clips,captions --timeout=1800 --tries=2
```

---

## BROADCAST EVENTS

### `VideoProgressEvent`
```php
// Broadcasts on channel: video.{video_id}
public $data = [
    'status'   => 'transcribing',   // current phase
    'progress' => 35,               // overall 0-100
    'message'  => 'Transcribing audio...',
    'clips'    => [],               // populated when ready
];
```

### `ClipReadyEvent`
```php
// Broadcasts on channel: clip.{clip_id}
public $data = [
    'clip_id'    => 5,
    'status'     => 'ready',
    'thumbnail'  => '/storage/thumbnails/clip_5.jpg',
    'duration'   => 52.3,
];
```

---

## UI PAGES & DESIGN

### Design Language
**ClipForge** visual identity:
- **Background:** Deep dark (#0D0F14) — near-black, not pure black
- **Primary accent:** Electric violet (#7C3AED) — for buttons, progress, active states
- **Secondary accent:** Cyan (#06B6D4) — for highlights, AI-generated badge
- **Surface cards:** (#161B27) with 1px border (#1E2535)
- **Text:** White (#F8FAFC) for headings, muted (#94A3B8) for secondary
- **Success:** (#10B981) for ready/complete states
- **Font:** `Inter` for body, `Cal Sans` or `Space Grotesk` for display headings
- **Vibe:** Dark-mode tool, professional but energetic — feels like a creative studio app

---

### PAGE 1: Login (`/login`)
Simple centered card:
- ClipForge logo (scissor + lightning bolt icon, SVG)
- "Your private clipping studio" tagline
- Single password input
- "Enter Studio" button (violet gradient)

---

### PAGE 2: Dashboard / Upload (`/`)
**Header:** Logo left, "My Videos" nav link right, user avatar placeholder

**Hero Upload Zone (center, large):**
- Dashed border card with upload icon
- "Drop your video here" heading
- Supported formats badge: MP4 · MOV · MKV · AVI
- Max file size badge: 2GB
- FilePond integration for chunked upload
- Upload progress bar (violet, animated) during upload
- Shows filename + file size after selection

**Recent Videos Grid (below):**
- Card grid (3 cols desktop, 1 col mobile)
- Each card: thumbnail or placeholder, video title, duration, status badge (color-coded), date, "View Clips" button
- Status badges: `Uploaded` (gray) → `Transcribing` (blue, pulse) → `Analyzing` (violet, pulse) → `Clipping` (cyan, pulse) → `Ready` (green) → `Failed` (red)

---

### PAGE 3: Video Processing Page (`/videos/{id}`)

**Split layout:**

**LEFT PANEL — Video + Progress**
- Video player (native HTML5 player) for the original video
- Current processing status card with animated stepper:
  ```
  [✓] Uploaded  →  [●] Transcribing  →  [ ] Analyzing  →  [ ] Clipping  →  [ ] Ready
  ```
- Large progress ring (SVG animated) showing overall % 
- Status message: "Analyzing transcript with AI..." etc.
- Error display if failed (red card with error message + retry button)

**RIGHT PANEL — Clips (appear as they're ready)**
- "AI-Generated Clips" heading with count badge
- Clips appear one by one as they render (WebSocket-driven)
- Each clip card (see CLIP CARD below)

**CLIP CARD component:**
```
┌─────────────────────────────────────────┐
│  [Thumbnail]     Clip 1 · 0:52          │
│                  "Why Success Needs..." │
│                  ★ "Good hook + complete│
│                     story arc"          │
├─────────────────────────────────────────┤
│  Caption Style:                         │
│  [None] [Word HL] [Sentence] [Popup]    │
│  [Apply Captions] (if not none)         │
├─────────────────────────────────────────┤
│  📱 Social Caption (editable textarea)  │
│  "This is the key insight..."           │
│                                         │
│  📄 Description (editable textarea)     │
│  "In this clip, we explore..."          │
│                                         │
│  🏷 Hashtags (editable)                 │
│  #productivity #tips #growth            │
├─────────────────────────────────────────┤
│  [▶ Preview]          [⬇ Download .mp4] │
└─────────────────────────────────────────┘
```
- Caption style buttons are pill toggles (radio-style)
- Social caption, description, hashtags are all **inline editable** (Alpine.js)
- Download button streams the file directly
- Preview opens a modal with the clip in a video player
- "AI" badge on caption/description fields to indicate AI-generated

**Status states for clip card:**
- Rendering: skeleton loader with "Rendering clip..." shimmer
- Ready: full card appears with slide-in animation
- Failed: red error card with "This clip failed to render"

---

### PAGE 4: My Videos (`/videos`)
- Table/grid view of all uploaded videos
- Columns: Thumbnail, Filename, Duration, Clips Count, Status, Date, Actions
- Delete button with confirmation modal
- Click row → go to video page

---

## LARAVEL SERVICES

### `GithubAIService`
```php
class GithubAIService {
    public function analyzeTranscript(string $transcript, array $segments, int $duration): array
    // Calls GitHub Models API
    // Returns parsed array of clip recommendations
    // Handles JSON parsing + validation
    // Throws exception on invalid response
}
```

### `WhisperService`
```php
class WhisperService {
    public function transcribe(string $audioPath): array
    // Calls Python Whisper via symfony/process
    // Returns ['text' => string, 'segments' => array]
    // Segments: [{id, start, end, text, words}]
}
```

### `FFmpegService`
```php
class FFmpegService {
    public function extractAudio(string $videoPath, string $outputPath): void
    public function extractClip(string $videoPath, float $start, float $end, string $outputPath): void
    public function generateThumbnail(string $videoPath, string $outputPath, int $atSecond = 1): void
    public function applyWordHighlightCaptions(string $clipPath, array $words, string $outputPath): void
    public function applySentenceCaptions(string $clipPath, array $segments, string $outputPath): void
    public function applyAnimatedPopupCaptions(string $clipPath, array $words, string $outputPath): void
    public function getVideoDuration(string $videoPath): float
}
```

### `SubtitleGeneratorService`
```php
class SubtitleGeneratorService {
    public function generateSRT(array $segments): string         // for sentence style
    public function generateASS(array $words, string $style): string  // for word-highlight & popup
    // ASS format supports per-word timing and styling
}
```

---

## GITHUB MODELS API CALL (reference implementation)

```php
// GithubAIService.php
private function callApi(string $prompt, string $systemPrompt): string
{
    $response = Http::withHeaders([
        'Authorization' => 'Bearer ' . config('services.github_ai.key'),
        'Content-Type'  => 'application/json',
    ])->post(config('services.github_ai.base_url') . '/chat/completions', [
        'model'    => config('services.github_ai.model'),  // 'gpt-4o'
        'messages' => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user',   'content' => $prompt],
        ],
        'max_tokens'  => 4000,
        'temperature' => 0.3,  // lower = more consistent JSON output
    ]);

    if ($response->failed()) {
        throw new \Exception('GitHub AI API error: ' . $response->body());
    }

    return $response->json('choices.0.message.content');
}
```

---

## FFMPEG CAPTION EXAMPLES (for FFmpegService implementation)

### Word Highlight (ASS format key fields)
```
Style: Name=Default,Fontname=Arial,Fontsize=22,PrimaryColour=&H00FFFFFF,
       OutlineColour=&H00000000,BackColour=&H80000000,Bold=1,Outline=2
       
Each word gets its own timed override tag:
{\c&H00FFFF00&}highlighted_word{\c&H00FFFFFF&} next_word
```

### Sentence Subtitles (SRT → burned with subtitles filter)
```bash
ffmpeg -i clip.mp4 -vf "subtitles=subs.srt:force_style='FontSize=18,
PrimaryColour=&H00FFFFFF,OutlineColour=&H00000000,BackColour=&H80000000,
Outline=2,Shadow=1,Alignment=2'" -c:v libx264 -c:a aac output.mp4
```

### Animated Popup (ASS with \t transform for scale animation)
```
{\fscx0\fscy0\t(0,150,\fscx100\fscy100)}word  -- scales from 0 to 100% over 150ms
```

---

## FILE STORAGE STRUCTURE

```
storage/app/
├── videos/
│   ├── {uuid}/
│   │   ├── original.mp4          ← uploaded file
│   │   ├── audio.wav             ← extracted audio (temp, deleted after transcription)
│   │   ├── transcript.json       ← Whisper output
│   │   ├── clips/
│   │   │   ├── clip_1.mp4
│   │   │   ├── clip_1_captioned.mp4
│   │   │   ├── clip_2.mp4
│   │   │   └── ...
│   │   └── thumbnails/
│   │       ├── clip_1.jpg
│   │       └── ...
```

Public symlink: `storage/app/videos` → `public/storage/videos` (for thumbnails only)
Downloads stream through the controller (not direct public links, for control).

---

## FILEPOND CHUNKED UPLOAD CONFIG

```javascript
// resources/js/upload.js
FilePond.create(document.querySelector('#video-input'), {
    server: {
        process: '/videos/upload',
        revert: '/videos/revert',
        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }
    },
    chunkUploads: true,
    chunkSize: 5000000,  // 5MB chunks
    allowMultiple: false,
    acceptedFileTypes: ['video/mp4', 'video/quicktime', 'video/x-matroska', 'video/avi'],
    maxFileSize: '2GB',
    labelIdle: 'Drop your video here or <span class="filepond--label-action">Browse</span>',
});
```

---

## LARAVEL SUPERVISOR CONFIG (for VPS)

```ini
[program:clipforge-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/clipforge/artisan queue:work database --queue=default,clips,captions --sleep=3 --tries=2 --timeout=1800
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

---

## LARAVEL PACKAGES TO INSTALL

```bash
composer require laravel/reverb          # WebSockets
composer require symfony/process         # For running FFmpeg + Python
composer require intervention/image      # For image manipulation if needed

npm install filepond                     # Chunked file uploads
npm install filepond-plugin-file-validate-type
npm install filepond-plugin-file-validate-size
```

---

## ERROR HANDLING

- If Whisper fails (no speech detected, corrupt audio): mark video `failed`, message: "Could not transcribe audio. Ensure the video has clear speech."
- If AI returns invalid JSON: retry once with simplified prompt. If still fails: mark `failed`.
- If FFmpeg fails on a clip: mark that clip `failed`, continue with others. Don't fail the whole video.
- If video has no good clip segments (AI returns 0 clips): show message "AI could not find strong clip segments in this video."
- All job failures are logged to `failed_jobs` table and shown in UI.

---

## SIMPLE AUTH MIDDLEWARE

```php
// app/Http/Middleware/SimpleAuth.php
public function handle($request, Closure $next) {
    if (!session('authenticated')) {
        return redirect('/login');
    }
    return $next($request);
}

// AuthController
public function login(Request $request) {
    if ($request->password === config('app.studio_password')) {
        session(['authenticated' => true]);
        return redirect('/');
    }
    return back()->withErrors(['password' => 'Incorrect password']);
}
```

---

## FEATURE CHECKLIST (build in this order)

- [ ] Laravel project setup, DB migrations, queue tables
- [ ] Simple password auth middleware
- [ ] Video upload with FilePond (chunked)
- [ ] ProcessVideoJob skeleton (status updates only)
- [ ] WhisperService + audio extraction via FFmpeg
- [ ] GithubAIService + clip analysis prompt
- [ ] Clip record creation from AI response
- [ ] FFmpegService — clip extraction + thumbnails
- [ ] RenderClipJob with Bus::batch()
- [ ] Laravel Reverb WebSocket setup
- [ ] VideoProgressEvent + ClipReadyEvent broadcasts
- [ ] Full UI — Dashboard/Upload page
- [ ] Full UI — Video processing page with real-time updates
- [ ] Clip card with editable social captions
- [ ] Caption style selection UI
- [ ] ApplyCaptionsJob + SubtitleGeneratorService
- [ ] Word-highlight ASS caption generation
- [ ] Sentence SRT caption generation
- [ ] Animated popup ASS caption generation
- [ ] Download endpoint (stream file)
- [ ] My Videos list page
- [ ] Delete video + files (cleanup)
- [ ] Error states in UI
- [ ] README with server setup instructions

---

## NOTES FOR CURSOR

1. Use **Alpine.js** for all reactive UI (caption style toggles, inline editing, modal preview). No Vue/React needed.
2. Use **Laravel Reverb** (built-in WebSockets) not Pusher — it's self-hosted and free.
3. All FFmpeg commands must be run via `symfony/process` with proper timeout settings.
4. The Whisper command must use `--output_format json` to get word-level timestamps for caption sync.
5. When rendering captions, always output to a **new file** (never overwrite the clean clip) so the user can switch styles without re-extracting.
6. The video player on the processing page should load the original video immediately — don't wait for processing to finish.
7. All long-running operations MUST be in queue jobs — never in the HTTP request cycle.
8. Clip cards should animate in with a subtle slide-up + fade when they become ready (CSS transitions, not JS libraries).
9. The design is **dark mode only**. Do not add a light mode toggle.
10. All text areas for social captions are editable by the user — changes are saved via a simple PATCH request debounced at 1 second.
