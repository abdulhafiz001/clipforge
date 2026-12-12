<?php

namespace App\Jobs;

use App\Events\ClipReadyEvent;
use App\Models\Clip;
use App\Support\ClipPresenter;
use App\Services\FFmpegService;
use App\Services\SubtitleGeneratorService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ApplyCaptionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 2;

    public function __construct(
        public Clip $clip,
        public string $captionStyle,
    ) {}

    public function handle(
        FFmpegService $ffmpeg,
        SubtitleGeneratorService $subtitles,
    ): void {
        $clip = $this->clip->fresh();
        $video = $clip->video;

        Log::info('[ApplyCaptionsJob] Starting', [
            'clip_id' => $clip->id,
            'style' => $this->captionStyle,
        ]);

        if (! $clip->file_path) {
            throw new \RuntimeException('Clip file is not ready yet.');
        }

        $clip->update([
            'caption_style' => $this->captionStyle,
            'status' => Clip::STATUS_RENDERING,
            'render_progress' => 10,
        ]);

        try {
            $segments = $video->transcriptSegments();
            $clipSegments = $subtitles->filterSegmentsForClip(
                $segments,
                (float) $clip->start_time,
                (float) $clip->end_time,
            );

            $allWords = [];
            foreach ($clipSegments as $segment) {
                foreach ($segment['words'] ?? [] as $word) {
                    $allWords[] = $word;
                }
            }

            $dir = $video->storageDirectory().'/clips';
            $sourcePath = $clip->absoluteSourcePath();
            $outputRelative = $dir.'/clip_'.$clip->clip_number.'_captioned.mp4';
            $outputPath = Storage::disk('local')->path($outputRelative);

            if ($this->captionStyle === Clip::CAPTION_FULL_SENTENCE) {
                $srtPath = Storage::disk('local')->path($dir.'/clip_'.$clip->clip_number.'.srt');
                file_put_contents($srtPath, $subtitles->generateSRT($clipSegments));
                $ffmpeg->applySentenceCaptions($sourcePath, $clipSegments, $outputPath, $srtPath);
            } else {
                $assPath = Storage::disk('local')->path($dir.'/clip_'.$clip->clip_number.'.ass');
                $style = $this->captionStyle === Clip::CAPTION_ANIMATED_POPUP ? 'animated-popup' : 'word-highlight';
                file_put_contents($assPath, $subtitles->generateASS($allWords, $style));

                if ($this->captionStyle === Clip::CAPTION_ANIMATED_POPUP) {
                    $ffmpeg->applyAnimatedPopupCaptions($sourcePath, $allWords, $outputPath, $assPath);
                } else {
                    $ffmpeg->applyWordHighlightCaptions($sourcePath, $allWords, $outputPath, $assPath);
                }
            }

            $clip->update([
                'captioned_file_path' => $outputRelative,
                'caption_applied' => true,
                'caption_style' => $this->captionStyle,
                'status' => Clip::STATUS_READY,
                'render_progress' => 100,
            ]);

            Log::info('[ApplyCaptionsJob] Complete', ['clip_id' => $clip->id]);

            broadcast(new ClipReadyEvent($clip->id, array_merge(
                ClipPresenter::forBroadcast(collect([$clip->fresh()]))[0],
                ['clip_id' => $clip->id, 'video_id' => $video->id],
            )));
        } catch (Throwable $e) {
            Log::error('[ApplyCaptionsJob] Failed', [
                'clip_id' => $clip->id,
                'error' => $e->getMessage(),
            ]);

            $clip->update([
                'status' => Clip::STATUS_READY,
                'render_progress' => 100,
            ]);

            throw $e;
        }
    }
}
