<?php

namespace App\Models;

use App\Support\UserFacingErrors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Video extends Model
{
    protected $fillable = [
        'original_filename',
        'stored_filename',
        'file_path',
        'file_size',
        'duration_seconds',
        'status',
        'error_message',
        'transcript',
        'transcript_json',
        'ai_analysis',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'duration_seconds' => 'integer',
    ];

    public const STATUS_UPLOADED = 'uploaded';
    public const STATUS_TRANSCRIBING = 'transcribing';
    public const STATUS_ANALYZING = 'analyzing';
    public const STATUS_CLIPPING = 'clipping';
    public const STATUS_READY = 'ready';
    public const STATUS_FAILED = 'failed';

    public function clips(): HasMany
    {
        return $this->hasMany(Clip::class)->orderBy('clip_number');
    }

    public function storageDirectory(): string
    {
        return 'videos/'.pathinfo($this->stored_filename, PATHINFO_FILENAME);
    }

    public function absolutePath(): string
    {
        return Storage::disk('local')->path($this->file_path);
    }

    public function transcriptSegments(): array
    {
        if (! $this->transcript_json) {
            return [];
        }

        $data = json_decode($this->transcript_json, true);

        return $data['segments'] ?? [];
    }

    public function markFailed(string $message, ?string $phase = null): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'error_message' => UserFacingErrors::map($message, $phase),
        ]);
    }
}
