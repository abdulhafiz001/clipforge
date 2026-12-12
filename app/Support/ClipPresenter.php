<?php

namespace App\Support;

use App\Models\Clip;

class ClipPresenter
{
    public static function forBroadcast($clips): array
    {
        return collect($clips)->map(function (Clip $clip) {
            return [
                'id' => $clip->id,
                'clip_number' => $clip->clip_number,
                'title' => $clip->title,
                'start_time' => $clip->start_time,
                'end_time' => $clip->end_time,
                'duration' => $clip->duration,
                'status' => $clip->status,
                'render_progress' => $clip->render_progress,
                'why_this_clip' => $clip->why_this_clip,
                'social_caption' => $clip->social_caption,
                'social_description' => $clip->social_description,
                'hashtags' => $clip->hashtags,
                'caption_style' => $clip->caption_style,
                'caption_applied' => $clip->caption_applied,
                'thumbnail' => $clip->thumbnailUrl(),
            ];
        })->values()->all();
    }
}
