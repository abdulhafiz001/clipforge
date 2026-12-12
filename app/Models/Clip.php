<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Clip extends Model
{
    protected $fillable = [
        'video_id',
        'clip_number',
        'title',
        'start_time',
        'end_time',
        'duration',
        'file_path',
        'captioned_file_path',
        'thumbnail_path',
        'caption_style',
        'caption_applied',
        'social_caption',
        'social_description',
        'hashtags',
        'status',
        'render_progress',
        'why_this_clip',
    ];

    protected $casts = [
        'start_time' => 'float',
        'end_time' => 'float',
        'duration' => 'float',
        'caption_applied' => 'boolean',
        'render_progress' => 'integer',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_RENDERING = 'rendering';
    public const STATUS_READY = 'ready';
    public const STATUS_FAILED = 'failed';

    public const CAPTION_NONE = 'none';
    public const CAPTION_WORD_HIGHLIGHT = 'word-highlight';
    public const CAPTION_FULL_SENTENCE = 'full-sentence';
    public const CAPTION_ANIMATED_POPUP = 'animated-popup';

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function playbackPath(): ?string
    {
        if ($this->caption_applied && $this->captioned_file_path) {
            return $this->captioned_file_path;
        }

        return $this->file_path;
    }

    public function absolutePlaybackPath(): ?string
    {
        $path = $this->playbackPath();

        return $path ? Storage::disk('local')->path($path) : null;
    }

    public function absoluteSourcePath(): ?string
    {
        return $this->file_path ? Storage::disk('local')->path($this->file_path) : null;
    }

    public function thumbnailUrl(): ?string
    {
        if (! $this->thumbnail_path) {
            return null;
        }

        return '/storage/'.$this->thumbnail_path;
    }
}
