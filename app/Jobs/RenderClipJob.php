<?php

namespace App\Jobs;

use App\Events\ClipReadyEvent;
use App\Events\VideoProgressEvent;
use App\Models\Clip;
use App\Models\Video;
use App\Support\ClipPresenter;
use App\Services\FFmpegService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RenderClipJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 2;

    public function __construct(public Clip $clip) {}

    public function handle(FFmpegService $ffmpeg): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $clip = $this->clip->fresh();
        $video = $clip->video;

        Log::info('[RenderClipJob] Starting', [
            'clip_id' => $clip->id,
            'video_id' => $video->id,
        ]);

        $clip->update([
            'status' => Clip::STATUS_RENDERING,
            'render_progress' => 10,
        ]);

        $this->broadcastClipProgress($clip, 10);

        try {
            $dir = $video->storageDirectory();
            $clipsDir = $dir.'/clips';
            $thumbsDir = $dir.'/thumbnails';

            Storage::disk('local')->makeDirectory($clipsDir);
            Storage::disk('local')->makeDirectory($thumbsDir);

            $clipFile = $clipsDir.'/clip_'.$clip->clip_number.'.mp4';
            $thumbFile = $thumbsDir.'/clip_'.$clip->clip_number.'.jpg';

            $clipAbsolute = Storage::disk('local')->path($clipFile);
            $thumbAbsolute = Storage::disk('local')->path($thumbFile);

            $clip->update(['render_progress' => 30]);
            $this->broadcastClipProgress($clip, 30);

            $ffmpeg->extractClip(
                $video->absolutePath(),
                (float) $clip->start_time,
                (float) $clip->end_time,
                $clipAbsolute,
            );

            $clip->update(['render_progress' => 70]);
            $this->broadcastClipProgress($clip, 70);

            $ffmpeg->generateThumbnail($clipAbsolute, $thumbAbsolute, 1);

            $publicThumbPath = str_replace('videos/', 'videos/', $thumbFile);

            Storage::disk('public')->makeDirectory(dirname($publicThumbPath));
            copy($thumbAbsolute, Storage::disk('public')->path($publicThumbPath));

            $clip->update([
                'file_path' => $clipFile,
                'thumbnail_path' => $publicThumbPath,
                'status' => Clip::STATUS_READY,
                'render_progress' => 100,
            ]);

            Log::info('[RenderClipJob] Complete', ['clip_id' => $clip->id]);

            broadcast(new ClipReadyEvent($clip->id, array_merge(
                ClipPresenter::forBroadcast(collect([$clip->fresh()]))[0],
                ['clip_id' => $clip->id, 'video_id' => $video->id],
            )));

            $this->broadcastVideoClipsUpdate($video);
        } catch (Throwable $e) {
            Log::error('[RenderClipJob] Failed', [
                'clip_id' => $clip->id,
                'error' => $e->getMessage(),
            ]);

            $clip->update([
                'status' => Clip::STATUS_FAILED,
                'render_progress' => 0,
            ]);

            broadcast(new ClipReadyEvent($clip->id, [
                'clip_id' => $clip->id,
                'video_id' => $video->id,
                'status' => Clip::STATUS_FAILED,
                'thumbnail' => null,
                'duration' => $clip->duration,
                'render_progress' => 0,
            ]));

            $this->broadcastVideoClipsUpdate($video);
        }
    }

    private function broadcastClipProgress(Clip $clip, int $progress): void
    {
        broadcast(new ClipReadyEvent($clip->id, [
            'clip_id' => $clip->id,
            'video_id' => $clip->video_id,
            'status' => Clip::STATUS_RENDERING,
            'thumbnail' => $clip->thumbnailUrl(),
            'duration' => $clip->duration,
            'render_progress' => $progress,
        ]));
    }

    private function broadcastVideoClipsUpdate(Video $video): void
    {
        $video = $video->fresh();
        $readyCount = $video->clips()->where('status', Clip::STATUS_READY)->count();
        $totalCount = $video->clips()->count();
        $progress = $totalCount > 0 ? (int) round(65 + (($readyCount / $totalCount) * 35)) : 65;

        broadcast(new VideoProgressEvent($video->id, [
            'status' => $video->status,
            'progress' => min(99, $progress),
            'message' => "Rendered {$readyCount} of {$totalCount} clips...",
            'clips' => ClipPresenter::forBroadcast($video->clips),
        ]));
    }
}
