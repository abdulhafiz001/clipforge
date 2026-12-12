<?php

namespace App\Jobs;

use App\Events\VideoProgressEvent;
use App\Models\Clip;
use App\Models\Video;
use App\Support\ClipPresenter;
use App\Services\FFmpegService;
use App\Services\GithubAIService;
use App\Services\WhisperService;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessVideoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout;

    public int $tries = 2;

    public function __construct(public Video $video)
    {
        $this->timeout = (int) config('clipforge.timeouts.process_video_job', 7200);
    }

    public function handle(
        FFmpegService $ffmpeg,
        WhisperService $whisper,
        GithubAIService $githubAi,
    ): void {
        Log::info('[ProcessVideoJob] Starting', ['video_id' => $this->video->id]);

        try {
            $this->phaseTranscribe($ffmpeg, $whisper);
        } catch (Throwable $e) {
            $this->handleFailure($e, 'transcribing');
            throw $e;
        }

        try {
            $clips = $this->phaseAnalyze($githubAi);
        } catch (Throwable $e) {
            $this->handleFailure($e, 'analyzing');
            throw $e;
        }

        try {
            $this->phaseRenderClips($clips);
        } catch (Throwable $e) {
            $this->handleFailure($e, 'clipping');
            throw $e;
        }
    }

    private function handleFailure(Throwable $e, string $phase): void
    {
        Log::error('[ProcessVideoJob] Failed', [
            'video_id' => $this->video->id,
            'phase' => $phase,
            'error' => $e->getMessage(),
        ]);

        $this->video->refresh();
        $this->video->markFailed($e->getMessage(), $phase);

        $this->broadcast([
            'status' => Video::STATUS_FAILED,
            'progress' => 0,
            'message' => $this->video->error_message,
            'clips' => [],
        ]);
    }

    private function phaseTranscribe(FFmpegService $ffmpeg, WhisperService $whisper): void
    {
        $video = $this->video->fresh();
        $video->update(['status' => Video::STATUS_TRANSCRIBING]);

        $this->broadcast([
            'status' => Video::STATUS_TRANSCRIBING,
            'progress' => 5,
            'message' => 'Preparing your video...',
            'clips' => [],
        ]);

        $dir = $video->storageDirectory();
        Storage::disk('local')->makeDirectory($dir);

        $audioPath = Storage::disk('local')->path($dir.'/audio.wav');

        Log::info('[ProcessVideoJob] Extracting audio', ['video_id' => $video->id]);
        $ffmpeg->extractAudio($video->absolutePath(), $audioPath);

        $this->broadcast([
            'status' => Video::STATUS_TRANSCRIBING,
            'progress' => 15,
            'message' => 'Listening to your video — longer videos can take a few minutes...',
            'clips' => [],
        ]);

        $result = $whisper->transcribe($audioPath);

        $transcriptJsonPath = $dir.'/transcript.json';
        Storage::disk('local')->put($transcriptJsonPath, json_encode($result['raw'], JSON_PRETTY_PRINT));

        $video->update([
            'transcript' => $result['text'],
            'transcript_json' => json_encode($result['raw']),
        ]);

        @unlink($audioPath);

        $this->broadcast([
            'status' => Video::STATUS_TRANSCRIBING,
            'progress' => 35,
            'message' => 'Transcript ready. Finding the best moments...',
            'clips' => [],
        ]);
    }

    private function phaseAnalyze(GithubAIService $githubAi): array
    {
        $video = $this->video->fresh();
        $video->update(['status' => Video::STATUS_ANALYZING]);

        $this->broadcast([
            'status' => Video::STATUS_ANALYZING,
            'progress' => 40,
            'message' => 'Analyzing transcript with AI...',
            'clips' => [],
        ]);

        $segments = $video->transcriptSegments();

        try {
            $clips = $githubAi->analyzeTranscript(
                $video->transcript ?? '',
                $segments,
                $video->duration_seconds,
            );
        } catch (\RuntimeException $e) {
            Log::warning('[ProcessVideoJob] AI retry after invalid response', ['error' => $e->getMessage()]);
            $clips = $githubAi->analyzeTranscript(
                $video->transcript ?? '',
                $segments,
                $video->duration_seconds,
                retry: true,
            );
        }

        $video->update(['ai_analysis' => json_encode(['clips' => $clips])]);

        $createdClips = [];

        foreach ($clips as $index => $clipData) {
            $createdClips[] = Clip::create([
                'video_id' => $video->id,
                'clip_number' => $clipData['clip_number'] ?? ($index + 1),
                'title' => $clipData['title'],
                'start_time' => $clipData['start_time'],
                'end_time' => $clipData['end_time'],
                'duration' => $clipData['duration'],
                'why_this_clip' => $clipData['why_this_clip'],
                'social_caption' => $clipData['social_caption'],
                'social_description' => $clipData['social_description'],
                'hashtags' => $clipData['hashtags'],
                'status' => Clip::STATUS_PENDING,
            ]);
        }

        $this->broadcast([
            'status' => Video::STATUS_ANALYZING,
            'progress' => 60,
            'message' => 'Found '.count($createdClips).' great clips. Rendering now...',
            'clips' => $this->formatClipsForBroadcast($createdClips),
        ]);

        return $createdClips;
    }

    private function phaseRenderClips(array $clips): void
    {
        $video = $this->video->fresh();
        $video->update(['status' => Video::STATUS_CLIPPING]);

        $this->broadcast([
            'status' => Video::STATUS_CLIPPING,
            'progress' => 65,
            'message' => 'Creating your clips...',
            'clips' => $this->formatClipsForBroadcast($video->clips),
        ]);

        $jobs = collect($clips)->map(fn (Clip $clip) => new RenderClipJob($clip))->all();

        $videoId = $video->id;

        Bus::batch($jobs)
            ->name('Render clips for video '.$videoId)
            ->onQueue('clips')
            ->finally(function (Batch $batch) use ($videoId) {
                $video = Video::find($videoId);

                if (! $video) {
                    return;
                }

                $totalCount = $video->clips()->count();
                $readyCount = $video->clips()->where('status', Clip::STATUS_READY)->count();
                $failedCount = $video->clips()->where('status', Clip::STATUS_FAILED)->count();

                Log::info('[ProcessVideoJob] Clip batch finished', [
                    'video_id' => $videoId,
                    'batch_id' => $batch->id,
                    'ready' => $readyCount,
                    'failed' => $failedCount,
                    'total' => $totalCount,
                ]);

                if ($readyCount === 0 && $failedCount > 0) {
                    $video->markFailed('All clips failed to render. Please try again.');
                    broadcast(new VideoProgressEvent($videoId, [
                        'status' => Video::STATUS_FAILED,
                        'progress' => 0,
                        'message' => 'All clips failed to render.',
                        'clips' => ClipPresenter::forBroadcast($video->clips),
                    ]));

                    return;
                }

                if ($readyCount + $failedCount < $totalCount) {
                    Log::warning('[ProcessVideoJob] Batch finished but clips still in progress', [
                        'video_id' => $videoId,
                        'ready' => $readyCount,
                        'failed' => $failedCount,
                        'total' => $totalCount,
                    ]);

                    broadcast(new VideoProgressEvent($videoId, [
                        'status' => Video::STATUS_CLIPPING,
                        'progress' => max(65, min(99, 65 + (int) round(($readyCount / max(1, $totalCount)) * 35))),
                        'message' => "Finishing up — {$readyCount} of {$totalCount} clips done...",
                        'clips' => ClipPresenter::forBroadcast($video->fresh()->clips),
                    ]));

                    return;
                }

                $video->update(['status' => Video::STATUS_READY]);

                broadcast(new VideoProgressEvent($videoId, [
                    'status' => Video::STATUS_READY,
                    'progress' => 100,
                    'message' => $readyCount === 1
                        ? 'Your clip is ready!'
                        : "All {$readyCount} clips are ready!",
                    'clips' => ClipPresenter::forBroadcast($video->fresh()->clips),
                ]));
            })
            ->dispatch();
    }

    private function formatClipsForBroadcast($clips): array
    {
        return ClipPresenter::forBroadcast($clips);
    }

    private function broadcast(array $data): void
    {
        broadcast(new VideoProgressEvent($this->video->id, $data));
    }
}
