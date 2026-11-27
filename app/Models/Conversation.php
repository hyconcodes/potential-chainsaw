<?php

namespace App\Models;

use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['user_one_id', 'user_two_id', 'pair_key', 'last_message_at'])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
        ];
    }

    /**
     * The canonical key shared by both members of a pair, with the lower id first.
     */
    public static function pairKeyForIds(int $firstUserId, int $secondUserId): string
    {
        $low = min($firstUserId, $secondUserId);
        $high = max($firstUserId, $secondUserId);

        return $low.'-'.$high;
    }

    public static function pairKeyFor(User $first, User $second): string
    {
        return self::pairKeyForIds((int) $first->getKey(), (int) $second->getKey());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function userOne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_one_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function userTwo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_two_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return HasOne<Message, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    public function scopeForUser(Builder $query, User $user): void
    {
        $query->where(function (Builder $query) use ($user): void {
            $query->where('user_one_id', $user->getKey())
                ->orWhere('user_two_id', $user->getKey());
        });
    }

    public function involves(User $user): bool
    {
        $id = (int) $user->getKey();

        return (int) $this->user_one_id === $id || (int) $this->user_two_id === $id;
    }

    public function otherUser(User $user): User
    {
        return $this->involves($user)
            ? ($this->userOne->is($user) ? $this->userTwo : $this->userOne)
            : $this->userTwo;
    }

    public function otherUserId(User $user): int
    {
        return (int) $this->user_one_id === (int) $user->getKey()
            ? (int) $this->user_two_id
            : (int) $this->user_one_id;
    }

    public function unreadCountFor(User $user): int
    {
        return $this->messages()
            ->where('sender_id', '!=', $user->getKey())
            ->whereNull('read_at')
            ->count();
    }
}
