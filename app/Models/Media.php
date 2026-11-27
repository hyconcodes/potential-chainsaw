<?php

namespace App\Models;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'user_id',
    'type',
    'is_profile_picture',
    'disk',
    'path',
    'original_name',
    'mime_type',
    'size_bytes',
    'status',
    'requires_review',
    'sort_order',
])]
class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'status' => MediaStatus::class,
            'is_profile_picture' => 'boolean',
            'requires_review' => 'boolean',
            'size_bytes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Post, $this>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_media')
            ->withPivot('sort_order')
            ->withTimestamps();
    }

    /**
     * The authorised route that serves the original file. Never expose a raw
     * storage path or public disk URL for member media.
     */
    public function url(): string
    {
        return route('media.show', $this);
    }

    public function isPhoto(): bool
    {
        return $this->type === MediaType::Photo;
    }

    public function isVideo(): bool
    {
        return $this->type === MediaType::Video;
    }

    public function isApproved(): bool
    {
        return $this->status === MediaStatus::Approved;
    }
}
