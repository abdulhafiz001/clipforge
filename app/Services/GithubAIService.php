<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GithubAIService
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
You are a professional video editor and social media content strategist.
Your job is to analyze video transcripts and identify the most engaging,
self-contained segments that will perform well as short-form content on
platforms like TikTok, Instagram Reels, and YouTube Shorts.

A good clip must:
- Make complete sense on its own (no dangling context)
- Have a clear hook in the first 5 seconds
- Be between 15 seconds and 90 seconds long (ideal: 30-75 seconds)
- Contain a single clear idea, story, fact, or moment
- End with a natural conclusion or punchline — not mid-sentence

Return ONLY valid JSON, no markdown, no explanation outside the JSON.
PROMPT;

    public function analyzeTranscript(string $transcript, array $segments, int $duration, bool $retry = false): array
    {
        Log::info('[GitHubAI] Analyzing transcript', [
            'duration' => $duration,
            'segment_count' => count($segments),
            'retry' => $retry,
        ]);

        $segmentText = $this->formatSegmentsForPrompt($segments);
        $userPrompt = $this->buildUserPrompt($duration, $segmentText, $retry);

        $content = $this->callApi($userPrompt, self::SYSTEM_PROMPT);
        $parsed = $this->parseResponse($content);

        return $this->validateClips($parsed, $duration);
    }

    private function buildUserPrompt(int $duration, string $segments, bool $retry): string
    {
        $retryNote = $retry
            ? "\n\nIMPORTANT: Your previous response was invalid JSON. Return ONLY the JSON object, no markdown fences."
            : '';

        return <<<PROMPT
Video duration: {$duration} seconds

Transcript with timestamps:
{$segments}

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
      "social_caption": "Short punchy caption for TikTok/Reels (max 80 chars, 1 emoji max)",
      "social_description": "One short sentence for YouTube Shorts (max 120 chars)",
      "hashtags": "#tag1 #tag2 #tag3 (max 5 tags)"
    }
  ]
}
{$retryNote}
PROMPT;
    }

    private function formatSegmentsForPrompt(array $segments): string
    {
        $lines = [];

        foreach ($segments as $segment) {
            $start = number_format((float) ($segment['start'] ?? 0), 1);
            $end = number_format((float) ($segment['end'] ?? 0), 1);
            $text = trim($segment['text'] ?? '');
            $lines[] = "[{$start}s - {$end}s] {$text}";
        }

        return implode("\n", $lines);
    }

    private function callApi(string $prompt, string $systemPrompt): string
    {
        $config = config('clipforge.github_ai');
        $key = $config['key'] ?? null;

        if (! $key) {
            throw new \RuntimeException('GitHub AI API key is not configured.');
        }

        Log::info('[GitHubAI] Sending request to API');

        $response = Http::timeout(120)
            ->withHeaders([
                'Authorization' => 'Bearer '.$key,
                'Content-Type' => 'application/json',
            ])
            ->post(rtrim($config['base_url'], '/').'/chat/completions', [
                'model' => $config['model'],
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'max_tokens' => 4000,
                'temperature' => 0.3,
            ]);

        if ($response->failed()) {
            Log::error('[GitHubAI] API error', ['body' => $response->body()]);
            throw new \RuntimeException('GitHub AI API error: '.$response->body());
        }

        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || $content === '') {
            throw new \RuntimeException('GitHub AI returned an empty response.');
        }

        Log::info('[GitHubAI] Response received', ['length' => strlen($content)]);

        return $content;
    }

    private function parseResponse(string $content): array
    {
        $content = trim($content);
        $content = preg_replace('/^```json\s*/i', '', $content);
        $content = preg_replace('/^```\s*/i', '', $content);
        $content = preg_replace('/\s*```$/', '', $content);

        $data = json_decode($content, true);

        if (! is_array($data) || ! isset($data['clips']) || ! is_array($data['clips'])) {
            throw new \RuntimeException('AI response is not valid JSON with a clips array.');
        }

        return $data;
    }

    public function validateClips(array $data, int $duration): array
    {
        $clips = [];
        $lastEnd = 0;

        foreach ($data['clips'] as $index => $clip) {
            $start = (float) ($clip['start_time'] ?? 0);
            $end = (float) ($clip['end_time'] ?? 0);

            if ($start < 0 || $end > $duration + 1 || $end <= $start) {
                Log::warning('[GitHubAI] Skipping invalid clip times', ['clip' => $clip]);
                continue;
            }

            if ($start < $lastEnd - 2) {
                Log::warning('[GitHubAI] Skipping overlapping clip', ['clip' => $clip]);
                continue;
            }

            $clipDuration = $end - $start;
            $minDuration = config('clipforge.clips.min_duration', 15);
            $maxDuration = config('clipforge.clips.max_duration', 90);

            if ($clipDuration < $minDuration - 5 || $clipDuration > $maxDuration + 10) {
                Log::warning('[GitHubAI] Skipping clip with invalid duration', [
                    'duration' => $clipDuration,
                    'clip' => $clip,
                ]);
                continue;
            }

            $clips[] = [
                'clip_number' => (int) ($clip['clip_number'] ?? ($index + 1)),
                'title' => (string) ($clip['title'] ?? 'Clip '.($index + 1)),
                'start_time' => round($start, 3),
                'end_time' => round($end, 3),
                'duration' => round($clipDuration, 3),
                'why_this_clip' => self::shorten((string) ($clip['why_this_clip'] ?? ''), 120),
                'social_caption' => self::shorten((string) ($clip['social_caption'] ?? ''), 80),
                'social_description' => self::shorten((string) ($clip['social_description'] ?? ''), 120),
                'hashtags' => self::shorten((string) ($clip['hashtags'] ?? ''), 80),
            ];

            $lastEnd = $end;
        }

        if (empty($clips)) {
            throw new \RuntimeException('AI could not find strong clip segments in this video.');
        }

        $maxCount = config('clipforge.clips.max_count', 6);

        return array_slice($clips, 0, $maxCount);
    }

    private static function shorten(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        if (strlen($text) <= $max) {
            return $text;
        }

        return rtrim(substr($text, 0, $max - 1)).'…';
    }
}
