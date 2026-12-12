<?php

namespace App\Services;

use App\Support\SystemPath;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class WhisperService
{
    public function transcribe(string $audioPath): array
    {
        $audioPath = SystemPath::normalize(realpath($audioPath) ?: $audioPath);

        if (! file_exists($audioPath)) {
            throw new \RuntimeException('Audio file was not found after extraction: '.$audioPath);
        }

        $outputDir = SystemPath::ensureDirectory(
            config('clipforge.whisper.output_dir', storage_path('app/temp'))
        );

        $python = config('clipforge.whisper.python', 'python');
        $model = config('clipforge.whisper.model', 'base');

        $command = [
            $python,
            '-m', 'whisper',
            $audioPath,
            '--model', $model,
            '--output_format', 'json',
            '--word_timestamps', 'True',
            '--fp16', 'False',
            '--output_dir', $outputDir,
        ];

        $audioMinutes = round(filesize($audioPath) / 16000 / 2 / 60, 1);

        Log::info('[Whisper] Starting transcription', [
            'audio' => $audioPath,
            'audio_bytes' => filesize($audioPath),
            'approx_minutes' => $audioMinutes,
            'output_dir' => $outputDir,
            'model' => $model,
            'python' => $python,
            'os' => PHP_OS_FAMILY,
            'note' => 'CPU transcription can take several minutes — no output until Whisper finishes a pass',
        ]);

        Log::debug('[Whisper] Command', ['command' => $command]);

        $env = SystemPath::processEnvironment();
        $env['PYTHONWARNINGS'] = 'ignore::UserWarning';

        $process = new Process($command, null, $env);
        $process->setTimeout((int) config('clipforge.timeouts.whisper', 7200));
        $process->run(function ($type, $buffer) {
            $line = trim($buffer);

            if ($line === '') {
                return;
            }

            if (str_contains($line, '%|') || str_contains($line, 'Transcrib')) {
                Log::info('[Whisper] '.$line);
            } else {
                Log::debug('[Whisper] '.$line);
            }
        });

        if (! $process->isSuccessful()) {
            Log::error('[Whisper] Transcription failed', [
                'error' => $process->getErrorOutput(),
                'output' => $process->getOutput(),
            ]);
            throw new ProcessFailedException($process);
        }

        $jsonPath = $this->findJsonOutput($outputDir, $audioPath);

        if (! $jsonPath) {
            throw new \RuntimeException('Whisper did not produce a JSON transcript file.');
        }

        $data = json_decode(file_get_contents($jsonPath), true);

        @unlink($jsonPath);

        if (! is_array($data)) {
            throw new \RuntimeException('Whisper JSON output could not be parsed.');
        }

        $text = trim($data['text'] ?? '');
        $segments = $data['segments'] ?? [];

        if ($text === '' && empty($segments)) {
            throw new \RuntimeException('Could not transcribe audio. Ensure the video has clear speech.');
        }

        Log::info('[Whisper] Transcription complete', [
            'segments' => count($segments),
            'text_length' => strlen($text),
        ]);

        return [
            'text' => $text,
            'segments' => $segments,
            'raw' => $data,
        ];
    }

    private function findJsonOutput(string $outputDir, string $audioPath): ?string
    {
        $expected = $outputDir.'/'.pathinfo($audioPath, PATHINFO_FILENAME).'.json';

        if (file_exists($expected)) {
            return $expected;
        }

        $files = glob($outputDir.'/*.json') ?: [];

        if (count($files) === 1) {
            Log::info('[Whisper] Using discovered JSON file', ['path' => $files[0]]);

            return $files[0];
        }

        Log::error('[Whisper] JSON output not found', [
            'expected' => $expected,
            'discovered' => $files,
            'output_dir_listing' => scandir($outputDir) ?: [],
        ]);

        return null;
    }
}
