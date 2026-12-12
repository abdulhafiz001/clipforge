<?php

namespace App\Services;

class SubtitleGeneratorService
{
    public function generateSRT(array $segments, float $offset = 0): string
    {
        $lines = [];
        $index = 1;

        foreach ($segments as $segment) {
            $start = max(0, ((float) ($segment['start'] ?? 0)) - $offset);
            $end = max($start + 0.1, ((float) ($segment['end'] ?? 0)) - $offset);
            $text = trim($segment['text'] ?? '');

            if ($text === '') {
                continue;
            }

            $lines[] = (string) $index;
            $lines[] = $this->formatSrtTime($start).' --> '.$this->formatSrtTime($end);
            $lines[] = $text;
            $lines[] = '';
            $index++;
        }

        return implode("\n", $lines);
    }

    public function generateASS(array $words, string $style, float $offset = 0): string
    {
        $header = $this->assHeader($style);
        $events = $this->generateWordEvents($words, $style, $offset);

        return $header."\n".$events;
    }

    public function filterSegmentsForClip(array $segments, float $start, float $end): array
    {
        $filtered = [];

        foreach ($segments as $segment) {
            $segStart = (float) ($segment['start'] ?? 0);
            $segEnd = (float) ($segment['end'] ?? 0);

            if ($segEnd <= $start || $segStart >= $end) {
                continue;
            }

            $filtered[] = [
                'start' => max(0, $segStart - $start),
                'end' => max(0.1, $segEnd - $start),
                'text' => trim($segment['text'] ?? ''),
                'words' => $this->filterWordsForClip($segment['words'] ?? [], $start, $end),
            ];
        }

        return $filtered;
    }

    public function filterWordsForClip(array $words, float $clipStart, float $clipEnd): array
    {
        $filtered = [];

        foreach ($words as $word) {
            $start = (float) ($word['start'] ?? 0);
            $end = (float) ($word['end'] ?? 0);

            if ($end <= $clipStart || $start >= $clipEnd) {
                continue;
            }

            $filtered[] = [
                'word' => trim($word['word'] ?? ''),
                'start' => max(0, $start - $clipStart),
                'end' => max(0.05, $end - $clipStart),
            ];
        }

        return $filtered;
    }

    private function assHeader(string $style): string
    {
        $styleLine = match ($style) {
            'animated-popup' => 'Style: Default,Arial,26,&H00FFFFFF,&H000000FF,&H00000000,&H80000000,1,0,0,0,100,100,0,0,1,3,2,5,10,10,30,1',
            default => 'Style: Default,Arial,22,&H00FFFFFF,&H000000FF,&H00000000,&H80000000,1,0,0,0,100,100,0,0,1,2,1,2,10,10,30,1',
        };

        return <<<ASS
[Script Info]
Title: ClipForge Captions
ScriptType: v4.00+
WrapStyle: 0
PlayResX: 1920
PlayResY: 1080
ScaledBorderAndShadow: yes

[V4+ Styles]
Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding
{$styleLine}

[Events]
Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text
ASS;
    }

    private function generateWordEvents(array $words, string $style, float $offset): string
    {
        if (empty($words)) {
            return '';
        }

        $events = [];

        if ($style === 'word-highlight') {
            $grouped = $this->groupWordsIntoLines($words);

            foreach ($grouped as $lineWords) {
                if (empty($lineWords)) {
                    continue;
                }

                $lineStart = (float) $lineWords[0]['start'] - $offset;
                $lineEnd = (float) end($lineWords)['end'] - $offset;
                $textParts = [];

                foreach ($lineWords as $word) {
                    $wStart = max(0, ((float) $word['start']) - $offset);
                    $wEnd = max($wStart + 0.05, ((float) $word['end']) - $offset);
                    $wordText = trim($word['word'] ?? '');

                    if ($wordText === '') {
                        continue;
                    }

                    $highlightStart = $this->assTime($wStart);
                    $highlightEnd = $this->assTime($wEnd);
                    $textParts[] = "{\\c&H00FFFFFF&}{\\t({$highlightStart},{$highlightEnd},\\c&H0000FFFF&)}" . $this->escapeAss($wordText) . "{\\c&H00FFFFFF&}";
                }

                if (! empty($textParts)) {
                    $events[] = sprintf(
                        'Dialogue: 0,%s,%s,Default,,0,0,0,,%s',
                        $this->assTime($lineStart),
                        $this->assTime($lineEnd),
                        implode(' ', $textParts)
                    );
                }
            }
        } else {
            foreach ($words as $word) {
                $wordText = trim($word['word'] ?? '');

                if ($wordText === '') {
                    continue;
                }

                $start = max(0, ((float) $word['start']) - $offset);
                $end = max($start + 0.15, ((float) $word['end']) - $offset);
                $escaped = $this->escapeAss($wordText);
                $text = "{\\fscx0\\fscy0\\t(0,150,\\fscx100\\fscy100)}{\\fad(100,100)}" . $escaped;

                $events[] = sprintf(
                    'Dialogue: 0,%s,%s,Default,,0,0,0,,%s',
                    $this->assTime($start),
                    $this->assTime($end + 0.3),
                    $text
                );
            }
        }

        return implode("\n", $events);
    }

    private function groupWordsIntoLines(array $words, int $maxWordsPerLine = 6): array
    {
        $lines = [];
        $current = [];

        foreach ($words as $word) {
            $current[] = $word;

            if (count($current) >= $maxWordsPerLine) {
                $lines[] = $current;
                $current = [];
            }
        }

        if (! empty($current)) {
            $lines[] = $current;
        }

        return $lines;
    }

    private function formatSrtTime(float $seconds): string
    {
        $hours = (int) floor($seconds / 3600);
        $minutes = (int) floor(fmod($seconds, 3600) / 60);
        $secs = (int) floor(fmod($seconds, 60));
        $ms = (int) round(fmod($seconds, 1) * 1000);

        return sprintf('%02d:%02d:%02d,%03d', $hours, $minutes, $secs, $ms);
    }

    private function assTime(float $seconds): string
    {
        $hours = (int) floor($seconds / 3600);
        $minutes = (int) floor(fmod($seconds, 3600) / 60);
        $secs = (int) floor(fmod($seconds, 60));
        $centis = (int) round(fmod($seconds, 1) * 100);

        return sprintf('%d:%02d:%02d.%02d', $hours, $minutes, $secs, $centis);
    }

    private function escapeAss(string $text): string
    {
        return str_replace(["\n", "\r", '{', '}'], [' ', '', '', ''], $text);
    }
}
