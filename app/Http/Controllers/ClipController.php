<?php

namespace App\Http\Controllers;

use App\Jobs\ApplyCaptionsJob;
use App\Models\Clip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClipController extends Controller
{
    public function applyCaption(Request $request, Clip $clip): JsonResponse
    {
        $request->validate([
            'caption_style' => ['required', 'in:none,word-highlight,full-sentence,animated-popup'],
        ]);

        $style = $request->input('caption_style');

        Log::info('[Clip] Caption style requested', [
            'clip_id' => $clip->id,
            'style' => $style,
        ]);

        if ($style === Clip::CAPTION_NONE) {
            $clip->update([
                'caption_style' => Clip::CAPTION_NONE,
                'caption_applied' => false,
            ]);

            return response()->json(['message' => 'Captions removed.', 'clip' => $clip->fresh()]);
        }

        if ($clip->status !== Clip::STATUS_READY) {
            return response()->json(['message' => 'This clip is still being prepared.'], 422);
        }

        $clip->update(['caption_style' => $style]);

        ApplyCaptionsJob::dispatch($clip->fresh(), $style);

        return response()->json(['message' => 'Adding captions...', 'clip' => $clip->fresh()]);
    }

    public function update(Request $request, Clip $clip): JsonResponse
    {
        $data = $request->validate([
            'social_caption' => ['nullable', 'string', 'max:2000'],
            'social_description' => ['nullable', 'string', 'max:5000'],
            'hashtags' => ['nullable', 'string', 'max:1000'],
        ]);

        $clip->update($data);

        Log::info('[Clip] Social copy updated', ['clip_id' => $clip->id]);

        return response()->json(['message' => 'Saved.', 'clip' => $clip->fresh()]);
    }

    public function download(Clip $clip): StreamedResponse
    {
        $path = $clip->absolutePlaybackPath();

        abort_unless($path && file_exists($path), 404);

        $filename = 'clipforge_clip_'.$clip->clip_number.'.mp4';

        return response()->streamDownload(function () use ($path) {
            $stream = fopen($path, 'rb');
            fpassthru($stream);
            fclose($stream);
        }, $filename, [
            'Content-Type' => 'video/mp4',
        ]);
    }

    public function stream(Clip $clip): StreamedResponse
    {
        $path = $clip->absolutePlaybackPath();

        abort_unless($path && file_exists($path), 404);

        return response()->stream(function () use ($path) {
            $stream = fopen($path, 'rb');
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => 'video/mp4',
            'Accept-Ranges' => 'bytes',
        ]);
    }

    public function destroy(Clip $clip)
    {
        Log::info('[Clip] Deleting', ['clip_id' => $clip->id]);

        if ($clip->file_path) {
            Storage::disk('local')->delete($clip->file_path);
        }

        if ($clip->captioned_file_path) {
            Storage::disk('local')->delete($clip->captioned_file_path);
        }

        if ($clip->thumbnail_path) {
            Storage::disk('public')->delete($clip->thumbnail_path);
        }

        $clip->delete();

        return back()->with('success', 'Clip deleted.');
    }
}
