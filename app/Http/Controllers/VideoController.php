<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessVideoJob;
use App\Models\Clip;
use App\Models\Video;
use App\Services\FFmpegService;
use App\Support\ClipPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VideoController extends Controller
{
    public function dashboard(): View
    {
        $videos = Video::query()
            ->withCount('clips')
            ->latest()
            ->take(6)
            ->get();

        return view('dashboard', compact('videos'));
    }

    public function index(): View
    {
        $videos = Video::query()
            ->withCount('clips')
            ->latest()
            ->paginate(12);

        return view('videos.index', compact('videos'));
    }

    public function show(Video $video): View
    {
        $video->load('clips');

        return view('videos.show', [
            'video' => $video,
            'clipsJson' => ClipPresenter::forBroadcast($video->clips),
        ]);
    }

    public function clips(Video $video): JsonResponse
    {
        $video->load('clips');

        return response()->json([
            'status' => $video->status,
            'progress' => $this->progressForStatus($video),
            'message' => $this->messageForStatus($video),
            'error_message' => \App\Support\UserFacingErrors::map($video->error_message ?? ''),
            'clips' => ClipPresenter::forBroadcast($video->clips),
        ]);
    }

    public function upload(Request $request, ?string $uploadId = null)
    {
        Log::info('[Upload] Incoming request', [
            'method' => $request->method(),
            'upload_id' => $uploadId,
            'has_file' => $request->hasFile('filepond'),
        ]);

        if ($request->isMethod('PATCH') && $uploadId) {
            return $this->handleChunk($request, $uploadId);
        }

        if ($request->hasFile('filepond')) {
            return $this->finalizeUpload($request, $uploadId);
        }

        if ($request->isMethod('POST') && ! $uploadId) {
            $uploadId = Str::uuid()->toString();
            Storage::disk('local')->makeDirectory('chunks');
            touch(Storage::disk('local')->path('chunks/'.$uploadId));

            Log::info('[Upload] Created chunk session', ['upload_id' => $uploadId]);

            return response($uploadId);
        }

        if ($uploadId && file_exists($this->chunkPath($uploadId))) {
            return $this->finalizeFromChunk($uploadId, $request);
        }

        return response('Invalid upload request', 422);
    }

    public function revert(Request $request)
    {
        $uploadId = trim($request->getContent());

        if ($uploadId) {
            @unlink($this->chunkPath($uploadId));
            Log::info('[Upload] Reverted chunk session', ['upload_id' => $uploadId]);
        }

        return response('', 200);
    }

    public function stream(Video $video): StreamedResponse
    {
        $path = $video->absolutePath();

        abort_unless(file_exists($path), 404);

        return response()->stream(function () use ($path) {
            $stream = fopen($path, 'rb');
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => 'video/mp4',
            'Accept-Ranges' => 'bytes',
        ]);
    }

    public function destroy(Video $video)
    {
        Log::info('[Video] Deleting', ['video_id' => $video->id]);

        $this->deleteVideoFiles($video);
        $video->delete();

        return redirect('/videos')->with('success', 'Video deleted.');
    }

    public function retry(Video $video)
    {
        if ($video->status !== Video::STATUS_FAILED) {
            return back()->with('error', 'Only failed videos can be retried.');
        }

        $video->update([
            'status' => Video::STATUS_UPLOADED,
            'error_message' => null,
        ]);

        $video->clips()->delete();

        ProcessVideoJob::dispatch($video);

        Log::info('[Video] Retry dispatched', ['video_id' => $video->id]);

        return redirect()->route('videos.show', $video);
    }

    private function handleChunk(Request $request, string $uploadId)
    {
        $offset = (int) $request->header('Upload-Offset', 0);
        $uploadLength = (int) $request->header('Upload-Length', 0);
        $path = $this->chunkPath($uploadId);

        Storage::disk('local')->makeDirectory('chunks');

        $file = fopen($path, $offset === 0 ? 'wb' : 'c+b');
        fseek($file, $offset);
        fwrite($file, $request->getContent() ?: '');
        fclose($file);

        $currentSize = filesize($path);

        Log::info('[Upload] Chunk saved', [
            'upload_id' => $uploadId,
            'offset' => $offset,
            'current_size' => $currentSize,
            'upload_length' => $uploadLength,
        ]);

        if ($uploadLength > 0 && $currentSize >= $uploadLength) {
            return $this->finalizeFromChunk($uploadId, $request);
        }

        return response($uploadId);
    }

    private function finalizeUpload(Request $request, ?string $uploadId)
    {
        $file = $request->file('filepond');
        $extension = strtolower($file->getClientOriginalExtension() ?: 'mp4');
        $uuid = Str::uuid()->toString();
        $dir = 'videos/'.$uuid;
        $storedFilename = $uuid.'.'.$extension;
        $relativePath = $dir.'/original.'.$extension;

        Storage::disk('local')->makeDirectory($dir);
        $file->move(Storage::disk('local')->path($dir), 'original.'.$extension);

        if ($uploadId) {
            @unlink($this->chunkPath($uploadId));
        }

        return $this->createVideoRecord(
            $request,
            $file->getClientOriginalName(),
            $storedFilename,
            $relativePath,
            filesize(Storage::disk('local')->path($relativePath)),
            $extension,
        );
    }

    private function finalizeFromChunk(string $uploadId, Request $request)
    {
        $chunkPath = $this->chunkPath($uploadId);
        $originalName = $request->header('Upload-Name', 'video.mp4');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION) ?: 'mp4');
        $uuid = Str::uuid()->toString();
        $dir = 'videos/'.$uuid;
        $storedFilename = $uuid.'.'.$extension;
        $relativePath = $dir.'/original.'.$extension;

        Storage::disk('local')->makeDirectory($dir);
        rename($chunkPath, Storage::disk('local')->path($relativePath));

        return $this->createVideoRecord(
            $request,
            $originalName,
            $storedFilename,
            $relativePath,
            filesize(Storage::disk('local')->path($relativePath)),
            $extension,
        );
    }

    private function createVideoRecord(
        Request $request,
        string $originalFilename,
        string $storedFilename,
        string $relativePath,
        int $fileSize,
        string $extension,
    ): JsonResponse {
        $duration = 0;

        try {
            $duration = (int) round(app(FFmpegService::class)->getVideoDuration(
                Storage::disk('local')->path($relativePath)
            ));
        } catch (\Throwable $e) {
            Log::warning('[Upload] Could not probe duration', ['error' => $e->getMessage()]);
        }

        $video = Video::create([
            'original_filename' => $originalFilename,
            'stored_filename' => $storedFilename,
            'file_path' => $relativePath,
            'file_size' => $fileSize,
            'duration_seconds' => $duration,
            'status' => Video::STATUS_UPLOADED,
        ]);

        ProcessVideoJob::dispatch($video);

        Log::info('[Upload] Video created and job dispatched', ['video_id' => $video->id]);

        return response()->json([
            'id' => $video->id,
            'redirect' => route('videos.show', $video),
        ]);
    }

    private function chunkPath(string $uploadId): string
    {
        return Storage::disk('local')->path('chunks/'.$uploadId);
    }

    private function deleteVideoFiles(Video $video): void
    {
        $dir = $video->storageDirectory();
        Storage::disk('local')->deleteDirectory($dir);

        foreach ($video->clips as $clip) {
            if ($clip->thumbnail_path) {
                Storage::disk('public')->delete($clip->thumbnail_path);
            }
        }
    }

    private function progressForStatus(Video $video): int
    {
        return match ($video->status) {
            Video::STATUS_UPLOADED => 5,
            Video::STATUS_TRANSCRIBING => 25,
            Video::STATUS_ANALYZING => 50,
            Video::STATUS_CLIPPING => max(65, min(99, 65 + (int) round(
                ($video->clips()->where('status', 'ready')->count() / max(1, $video->clips()->count())) * 35
            ))),
            Video::STATUS_READY => 100,
            Video::STATUS_FAILED => 0,
            default => 0,
        };
    }

    private function messageForStatus(Video $video): string
    {
        if ($video->status === Video::STATUS_CLIPPING) {
            $total = $video->clips()->count();
            $ready = $video->clips()->where('status', Clip::STATUS_READY)->count();

            if ($total > 0 && $ready < $total) {
                return "Creating your clips — {$ready} of {$total} done...";
            }
        }

        return match ($video->status) {
            Video::STATUS_UPLOADED => 'Getting started...',
            Video::STATUS_TRANSCRIBING => 'Listening to your video...',
            Video::STATUS_ANALYZING => 'Finding the best moments...',
            Video::STATUS_CLIPPING => 'Creating your clips...',
            Video::STATUS_READY => 'All clips are ready!',
            Video::STATUS_FAILED => \App\Support\UserFacingErrors::map($video->error_message ?? ''),
            default => 'Processing...',
        };
    }
}
