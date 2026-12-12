<?php

namespace App\Services;

use App\Support\SystemPath;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class FFmpegService
{
    public function extractAudio(string $videoPath, string $outputPath): void
    {
        $videoPath = SystemPath::normalize($videoPath);
        $outputPath = SystemPath::normalize($outputPath);
        SystemPath::ensureDirectory(dirname($outputPath));

        Log::info('[FFmpeg] Extracting audio', ['video' => $videoPath, 'output' => $outputPath]);

        $this->run([
            $this->ffmpeg(),
            '-y',
            '-i', $videoPath,
            '-vn',
            '-acodec', 'pcm_s16le',
            '-ar', '16000',
            '-ac', '1',
            $outputPath,
        ], 600);
    }

    public function extractClip(string $videoPath, float $start, float $end, string $outputPath): void
    {
        $videoPath = SystemPath::normalize($videoPath);
        $outputPath = SystemPath::normalize($outputPath);
        SystemPath::ensureDirectory(dirname($outputPath));

        Log::info('[FFmpeg] Extracting clip', [
            'video' => $videoPath,
            'start' => $start,
            'end' => $end,
            'output' => $outputPath,
        ]);

        $this->run([
            $this->ffmpeg(),
            '-y',
            '-ss', (string) $start,
            '-to', (string) $end,
            '-i', $videoPath,
            '-c', 'copy',
            '-avoid_negative_ts', 'make_zero',
            '-movflags', '+faststart',
            $outputPath,
        ], 600);
    }

    public function generateThumbnail(string $videoPath, string $outputPath, int $atSecond = 1): void
    {
        $videoPath = SystemPath::normalize($videoPath);
        $outputPath = SystemPath::normalize($outputPath);
        SystemPath::ensureDirectory(dirname($outputPath));

        Log::info('[FFmpeg] Generating thumbnail', [
            'video' => $videoPath,
            'output' => $outputPath,
            'at' => $atSecond,
        ]);

        $this->run([
            $this->ffmpeg(),
            '-y',
            '-ss', sprintf('00:00:%02d', $atSecond),
            '-i', $videoPath,
            '-vframes', '1',
            '-q:v', '2',
            $outputPath,
        ], 120);
    }

    public function applyWordHighlightCaptions(string $clipPath, array $words, string $outputPath, string $assPath): void
    {
        Log::info('[FFmpeg] Applying word-highlight captions', ['clip' => $clipPath]);

        $this->burnSubtitles($clipPath, $assPath, $outputPath);
    }

    public function applySentenceCaptions(string $clipPath, array $segments, string $outputPath, string $srtPath): void
    {
        $clipPath = SystemPath::normalize($clipPath);
        $outputPath = SystemPath::normalize($outputPath);
        $srtPath = SystemPath::normalize($srtPath);
        SystemPath::ensureDirectory(dirname($outputPath));

        Log::info('[FFmpeg] Applying sentence captions', ['clip' => $clipPath]);

        $escaped = $this->escapeFilterPath($srtPath);

        $this->run([
            $this->ffmpeg(),
            '-y',
            '-i', $clipPath,
            '-vf', "subtitles='{$escaped}':force_style='FontSize=18,PrimaryColour=&H00FFFFFF,OutlineColour=&H00000000,BackColour=&H80000000,Outline=2,Shadow=1,Alignment=2,Bold=0'",
            '-c:v', 'libx264',
            '-preset', 'fast',
            '-c:a', 'copy',
            $outputPath,
        ], 600);
    }

    public function applyAnimatedPopupCaptions(string $clipPath, array $words, string $outputPath, string $assPath): void
    {
        Log::info('[FFmpeg] Applying animated popup captions', ['clip' => $clipPath]);

        $this->burnSubtitles($clipPath, $assPath, $outputPath);
    }

    public function getVideoDuration(string $videoPath): float
    {
        $videoPath = SystemPath::normalize(realpath($videoPath) ?: $videoPath);

        Log::info('[FFmpeg] Probing video duration', ['video' => $videoPath]);

        $process = new Process([
            $this->ffprobe(),
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $videoPath,
        ]);

        $process->setTimeout(120);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        return (float) trim($process->getOutput());
    }

    private function burnSubtitles(string $clipPath, string $subtitlePath, string $outputPath): void
    {
        $clipPath = SystemPath::normalize($clipPath);
        $subtitlePath = SystemPath::normalize($subtitlePath);
        $outputPath = SystemPath::normalize($outputPath);
        SystemPath::ensureDirectory(dirname($outputPath));

        $escaped = $this->escapeFilterPath($subtitlePath);

        $this->run([
            $this->ffmpeg(),
            '-y',
            '-i', $clipPath,
            '-vf', "ass='{$escaped}'",
            '-c:v', 'libx264',
            '-preset', 'fast',
            '-c:a', 'copy',
            $outputPath,
        ], 600);
    }

    private function escapeFilterPath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = str_replace(':', '\\:', $path);

        return str_replace("'", "\\'", $path);
    }

    private function run(array $command, int $timeout): void
    {
        Log::debug('[FFmpeg] Running command', ['command' => implode(' ', $command)]);

        $process = new Process($command);
        $process->setTimeout($timeout);
        $process->run();

        if (! $process->isSuccessful()) {
            Log::error('[FFmpeg] Command failed', [
                'error' => $process->getErrorOutput(),
                'output' => $process->getOutput(),
            ]);
            throw new ProcessFailedException($process);
        }
    }

    private function ffmpeg(): string
    {
        return config('clipforge.ffmpeg.binary', 'ffmpeg');
    }

    private function ffprobe(): string
    {
        return config('clipforge.ffmpeg.ffprobe', 'ffprobe');
    }
}
