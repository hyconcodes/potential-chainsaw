<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['user_id', 'body', 'quoted_post_id', 'is_anonymous', 'anon_name'])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_anonymous' => 'boolean',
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
     * The original post of a quote-repost. Trashed originals stay resolvable so
     * the quote can render its "This post was deleted" placeholder.
     *
     * @return BelongsTo<Post, $this>
     */
    public function quotedPost(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'quoted_post_id')->withTrashed();
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function reposts(): HasMany
    {
        return $this->hasMany(Post::class, 'quoted_post_id');
    }

    /**
     * @return BelongsToMany<Media, $this>
     */
    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'post_media')
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderBy('post_media.sort_order')
            ->orderBy('post_media.id');
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function topLevelComments(): HasMany
    {
        return $this->comments()->whereNull('parent_id')->oldest();
    }

    /**
     * @return MorphMany<Like, $this>
     */
    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    public function likedBy(User $user): bool
    {
        return $this->likes()->where('user_id', $user->getKey())->exists();
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->user_id === (int) $user->getKey();
    }

    public function isQuote(): bool
    {
        return $this->quoted_post_id !== null;
    }
}
