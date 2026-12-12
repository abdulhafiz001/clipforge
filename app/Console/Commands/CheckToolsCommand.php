<?php

namespace App\Console\Commands;

use App\Support\SystemPath;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class CheckToolsCommand extends Command
{
    protected $signature = 'clipforge:check-tools';

    protected $description = 'Verify FFmpeg, Python, and Whisper are available for ClipForge';

    public function handle(): int
    {
        $this->info('Checking ClipForge tools on '.PHP_OS_FAMILY.'...');
        $this->newLine();

        $allOk = true;

        $allOk = $this->checkBinary('FFmpeg', config('clipforge.ffmpeg.binary', 'ffmpeg'), ['-version']) && $allOk;
        $allOk = $this->checkBinary('FFprobe', config('clipforge.ffmpeg.ffprobe', 'ffprobe'), ['-version']) && $allOk;

        $python = config('clipforge.whisper.python', 'python');
        $allOk = $this->checkBinary('Python', $python, ['--version']) && $allOk;
        $allOk = $this->checkWhisper($python) && $allOk;

        $tempDir = SystemPath::ensureDirectory(config('clipforge.whisper.output_dir', storage_path('app/temp')));
        $this->line("Whisper output dir: {$tempDir}");
        $this->line('Writable: '.(is_writable($tempDir) ? 'yes' : 'no'));
        $this->newLine();

        if ($allOk) {
            $this->info('All tools look good. Ready to process videos.');

            return self::SUCCESS;
        }

        $this->error('Some tools are missing. Fix the items above before uploading a video.');
        $this->line('Tip: FFmpeg must be in your system PATH, or set the full path in config/clipforge.php');

        return self::FAILURE;
    }

    private function checkBinary(string $label, string $binary, array $args): bool
    {
        $this->line("Checking {$label} ({$binary})...");

        $process = new Process(array_merge([$binary], $args));
        $process->setTimeout(30);
        $process->run();

        if ($process->isSuccessful()) {
            $output = trim($process->getOutput() ?: $process->getErrorOutput());
            $this->info("  OK — ".strtok($output, "\n"));

            return true;
        }

        $this->error("  FAILED — ".trim($process->getErrorOutput() ?: $process->getOutput() ?: 'command not found'));

        return false;
    }

    private function checkWhisper(string $python): bool
    {
        $this->line("Checking Whisper ({$python} -m whisper)...");

        $process = new Process([$python, '-c', 'import whisper; print(whisper.__version__)'], null, \App\Support\SystemPath::processEnvironment());
        $process->setTimeout(30);
        $process->run();

        if ($process->isSuccessful()) {
            $this->info('  OK — whisper '.trim($process->getOutput()));

            return true;
        }

        $this->error('  FAILED — '.trim($process->getErrorOutput() ?: $process->getOutput() ?: 'whisper module not found'));

        return false;
    }
}
