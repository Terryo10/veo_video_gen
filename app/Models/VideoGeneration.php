<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class VideoGeneration extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'prompt',
        'negative_prompt',
        'model',
        'duration_seconds',
        'aspect_ratio',
        'resolution',
        'status',
        'operation_name',
        'video_path',
        'video_url',
        'thumbnail_path',
        'error_message',
        'poll_attempts',
        'generation_started_at',
        'generation_completed_at',
    ];

    protected $casts = [
        'generation_started_at'   => 'datetime',
        'generation_completed_at' => 'datetime',
        'duration_seconds'        => 'integer',
        'poll_attempts'           => 'integer',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(GenerationImage::class)->orderBy('sort_order');
    }

    // ─── Accessors ────────────────────────────────────────────────────────────

    public function getPublicVideoUrlAttribute(): ?string
    {
        if ($this->video_url) {
            return $this->video_url;
        }
        if ($this->video_path) {
            return Storage::disk('public')->url($this->video_path);
        }
        return null;
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        if ($this->thumbnail_path) {
            return Storage::disk('public')->url($this->thumbnail_path);
        }
        return null;
    }

    public function getDisplayTitleAttribute(): string
    {
        return $this->title ?: \Str::limit($this->prompt, 50);
    }

    public function getGenerationDurationAttribute(): ?int
    {
        if ($this->generation_started_at && $this->generation_completed_at) {
            return $this->generation_started_at->diffInSeconds($this->generation_completed_at);
        }
        return null;
    }

    // ─── Scopes ───────────────────────────────────────────────────────────────

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', ['pending', 'processing']);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    public function isPending(): bool   { return $this->status === 'pending'; }
    public function isProcessing(): bool { return $this->status === 'processing'; }
    public function isCompleted(): bool  { return $this->status === 'completed'; }
    public function isFailed(): bool     { return $this->status === 'failed'; }

    public function markProcessing(string $operationName): void
    {
        $this->update([
            'status'                => 'processing',
            'operation_name'        => $operationName,
            'generation_started_at' => now(),
        ]);
    }

    public function markCompleted(string $videoPath, ?string $videoUrl = null): void
    {
        $this->update([
            'status'                    => 'completed',
            'video_path'                => $videoPath,
            'video_url'                 => $videoUrl,
            'generation_completed_at'   => now(),
        ]);
    }

    public function markFailed(string $errorMessage): void
    {
        $this->update([
            'status'        => 'failed',
            'error_message' => $errorMessage,
            'generation_completed_at' => now(),
        ]);
    }
}
