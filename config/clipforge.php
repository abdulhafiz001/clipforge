<?php

return [

    'studio_password' => env('APP_PASSWORD', 'clipforge'),

    'github_ai' => [
        'key' => env('GITHUB_AI_API_KEY'),
        'base_url' => 'https://models.inference.ai.azure.com',
        'model' => 'gpt-4o',
    ],

    'whisper' => [
        'python' => PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3',
        // tiny on Windows laptop CPU for speed; base on Linux VPS for accuracy
        'model' => PHP_OS_FAMILY === 'Windows' ? 'tiny' : 'base',
        'output_dir' => storage_path('app/temp'),
    ],

    'ffmpeg' => [
        'binary' => (static function (): string {
            if (PHP_OS_FAMILY !== 'Windows') {
                return 'ffmpeg';
            }

            $candidates = array_filter([
                getenv('LOCALAPPDATA') ? getenv('LOCALAPPDATA').'\Microsoft\WinGet\Links\ffmpeg.exe' : null,
                'C:\ffmpeg\bin\ffmpeg.exe',
                'C:\Program Files\ffmpeg\bin\ffmpeg.exe',
            ]);

            foreach ($candidates as $path) {
                if (file_exists($path)) {
                    return str_replace('\\', '/', $path);
                }
            }

            return 'ffmpeg';
        })(),
        'ffprobe' => (static function (): string {
            if (PHP_OS_FAMILY !== 'Windows') {
                return 'ffprobe';
            }

            $candidates = array_filter([
                getenv('LOCALAPPDATA') ? getenv('LOCALAPPDATA').'\Microsoft\WinGet\Links\ffprobe.exe' : null,
                'C:\ffmpeg\bin\ffprobe.exe',
                'C:\Program Files\ffmpeg\bin\ffprobe.exe',
            ]);

            foreach ($candidates as $path) {
                if (file_exists($path)) {
                    return str_replace('\\', '/', $path);
                }
            }

            return 'ffprobe';
        })(),
    ],

    'upload' => [
        'max_size_bytes' => 2 * 1024 * 1024 * 1024,
        'allowed_mimes' => ['video/mp4', 'video/quicktime', 'video/x-matroska', 'video/avi', 'video/x-msvideo'],
        'allowed_extensions' => ['mp4', 'mov', 'mkv', 'avi'],
    ],

    'clips' => [
        'min_count' => 3,
        'max_count' => 6,
        'min_duration' => 15,
        'max_duration' => 90,
    ],

    'timeouts' => [
        'queue_worker' => 7200,
        'process_video_job' => 7200,
        'whisper' => 7200,
        'render_clip_job' => 600,
        'apply_captions_job' => 600,
    ],

];
