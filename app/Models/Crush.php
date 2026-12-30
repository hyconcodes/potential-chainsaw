<?php

namespace App\Models;

use App\Enums\CrushStatus;
use Database\Factories\CrushFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'sender_id',
    'recipient_id',
    'crush_type_id',
    'type_name',
    'type_emoji',
    'price_coins',
    'recipient_coins',
    'decline_placeholder',
    'decline_suggestions',
    'status',
    'pending_key',
    'decline_reason',
    'accepted_at',
    'declined_at',
])]
class Crush extends Model
{
    /** @use HasFactory<CrushFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CrushStatus::class,
            'decline_suggestions' => 'array',
            'price_coins' => 'integer',
            'recipient_coins' => 'integer',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
        ];
    }

    public static function pendingKeyForUsers(int $senderId, int $recipientId): string
    {
        return $senderId.'-'.$recipientId;
    }

    public function pendingKeyForPair(): string
    {
        return self::pendingKeyForUsers((int) $this->sender_id, (int) $this->recipient_id);
    }

    public function isPending(): bool
    {
        return $this->status === CrushStatus::Pending;
    }

    public function isAccepted(): bool
    {
        return $this->status === CrushStatus::Accepted;
    }

    public function isDeclined(): bool
    {
        return $this->status === CrushStatus::Declined;
    }

    public function platformCoins(): int
    {
        return max(0, $this->price_coins - $this->recipient_coins);
    }

    /**
     * @param  Builder<Crush>  $query
     * @return Builder<Crush>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', CrushStatus::Pending);
    }

    /**
     * @param  Builder<Crush>  $query
     * @return Builder<Crush>
     */
    public function scopeReceivedBy(Builder $query, User $user): Builder
    {
        return $query->where('recipient_id', $user->getKey());
    }

    /**
     * @param  Builder<Crush>  $query
     * @return Builder<Crush>
     */
    public function scopeSentBy(Builder $query, User $user): Builder
    {
        return $query->where('sender_id', $user->getKey());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /**
     * @return BelongsTo<CrushType, $this>
     */
    public function crushType(): BelongsTo
    {
        return $this->belongsTo(CrushType::class);
    }
}
