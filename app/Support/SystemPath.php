<?php

namespace App\Support;

class SystemPath
{
    /**
     * Normalize file paths for external CLI tools on Windows.
     * Forward slashes work reliably with Python, FFmpeg, and Whisper.
     */
    public static function normalize(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    public static function ensureDirectory(string $path): string
    {
        $normalized = self::normalize($path);

        if (! is_dir($normalized)) {
            mkdir($normalized, 0755, true);
        }

        return $normalized;
    }

    /**
     * Build a subprocess environment with FFmpeg available on PATH (required by Whisper on Windows).
     */
    public static function processEnvironment(): array
    {
        $env = [];

        foreach (array_merge($_SERVER, $_ENV) as $key => $value) {
            if (is_string($key) && (is_string($value) || is_numeric($value))) {
                $env[$key] = (string) $value;
            }
        }

        $ffmpegBinary = config('clipforge.ffmpeg.binary', 'ffmpeg');

        if (PHP_OS_FAMILY === 'Windows' && is_file($ffmpegBinary)) {
            $ffmpegDir = str_replace('\\', '/', dirname($ffmpegBinary));
            $currentPath = $env['Path'] ?? $env['PATH'] ?? '';
            $env['Path'] = $ffmpegDir.';'.$currentPath;
            $env['PATH'] = $env['Path'];
        }

        return $env;
    }
}
