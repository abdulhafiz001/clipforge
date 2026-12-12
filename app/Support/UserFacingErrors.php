<?php

namespace App\Support;

class UserFacingErrors
{
    private const PHASE_LABELS = [
        'uploaded' => 'While getting started',
        'transcribing' => 'While listening to your video',
        'analyzing' => 'While finding the best moments',
        'clipping' => 'While creating your clips',
    ];

    public static function map(string $technicalMessage, ?string $phase = null): string
    {
        $detail = self::resolveDetail($technicalMessage);
        $prefix = $phase ? (self::PHASE_LABELS[$phase] ?? 'While processing your video') : null;

        if ($prefix) {
            return $prefix.': '.$detail;
        }

        return $detail;
    }

    private static function resolveDetail(string $technicalMessage): string
    {
        if ($technicalMessage === '') {
            return 'Something unexpected happened. Please try again.';
        }

        if (! self::looksTechnical($technicalMessage)) {
            return $technicalMessage;
        }

        $message = strtolower($technicalMessage);

        if (str_contains($message, 'github ai api key')) {
            return 'The AI service is not connected yet. Check your setup and try again.';
        }

        if (str_contains($message, 'github ai api error')) {
            return 'The AI service rejected the request. Check your API key and try again.';
        }

        if (str_contains($message, 'json output file') || str_contains($message, 'json transcript')) {
            return 'We could not generate a transcript. Make sure the video has clear speech and try again.';
        }

        if (str_contains($message, 'could not transcribe') || str_contains($message, 'clear speech')) {
            return 'We could not hear clear speech in this video. Try a video with spoken content.';
        }

        if (str_contains($message, 'audio file was not found')) {
            return 'The audio track could not be extracted from your video. Try re-exporting as MP4.';
        }

        if (str_contains($message, 'clip segments') || str_contains($message, 'strong clip')) {
            return 'We could not find strong standalone moments in this video. Try one with more spoken content.';
        }

        if (str_contains($message, 'ffmpeg') || str_contains($message, 'ffprobe')) {
            return 'We had trouble reading your video file. Try re-exporting it as MP4.';
        }

        if (str_contains($message, 'whisper')) {
            return 'Speech recognition failed. Make sure your video has a clear audio track with speech.';
        }

        if (str_contains($message, 'class') && str_contains($message, 'not found')) {
            return 'Your video file could not be opened for processing. Try uploading it again.';
        }

        if (str_contains($message, 'file not found') || str_contains($message, 'filenotfound') || str_contains($message, 'winerror 2')) {
            return 'A required file went missing during processing. Please upload the video again.';
        }

        if (str_contains($message, 'invalid json') || str_contains($message, 'not valid json')) {
            return 'The AI returned an unexpected response. Please try again.';
        }

        if (str_contains($message, 'batchable') || str_contains($message, 'batch job')) {
            return 'Something went wrong while saving your clips. Please try again.';
        }

        if (str_contains($message, 'all clips failed')) {
            return 'None of your clips could be created. Try a different video or format.';
        }

        if (str_contains($message, 'timed out') || str_contains($message, 'timeout') || str_contains($message, 'maximum execution')) {
            return 'This video is taking longer than expected to process. Try a shorter video, or hit Try again and let it keep running.';
        }

        $summary = self::summarize($technicalMessage);

        return $summary !== ''
            ? $summary
            : 'Something unexpected happened. Please try again.';
    }

    private static function summarize(string $message): string
    {
        $clean = preg_replace('/[A-Z]:[\\\\\\/][^\s,\'"]+/i', '', $message);
        $clean = preg_replace('/App\\\\[^\s]+/', '', $clean ?? '');
        $clean = preg_replace('/\s+/', ' ', trim($clean ?? ''));

        if ($clean === '') {
            return '';
        }

        $clean = rtrim($clean, '.');

        return ucfirst(strtolower(substr($clean, 0, 160))).'.';
    }

    private static function looksTechnical(string $message): bool
    {
        return (bool) preg_match('/[\\\\\\/]|whisper|ffmpeg|ffprobe|runtimeexception|github ai|json output|filenotfound|winerror|class .+ not found|processfailedexception|invalid json/i', $message);
    }
}
