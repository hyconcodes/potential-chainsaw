<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Notifications\SchoolVerificationNotification;
use App\Notifications\WithdrawalStatusNotification;
use App\Services\SettingsService;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

#[Fillable([
    'name',
    'username',
    'email',
    'password',
    'role',
    'pin_hash',
    'pin_failed_attempts',
    'pin_locked_until',
    'school_email',
    'school_verified_at',
    'campus_email_domain',
    'campus_institution',
    'campus_email_hash',
    'campus_verified_at',
    'terms_accepted_at',
    'privacy_accepted_at',
    'consent_version',
    'warned_at',
    'suspended_at',
    'banned_at',
])]
#[Hidden(['password', 'remember_token', 'pin_hash'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'has_subscribed_at' => 'datetime',
            'last_active_at' => 'datetime',
            'password' => 'hashed',
            'pin_hash' => 'hashed',
            'pin_failed_attempts' => 'integer',
            'pin_locked_until' => 'datetime',
            'school_verified_at' => 'datetime',
            'campus_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
            'warned_at' => 'datetime',
            'suspended_at' => 'datetime',
            'banned_at' => 'datetime',
            'role' => UserRole::class,
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function hasSubscribed(): bool
    {
        return $this->has_subscribed_at !== null;
    }

    public function hasPin(): bool
    {
        return filled($this->pin_hash);
    }

    public function isCampusVerified(): bool
    {
        return $this->campus_verified_at !== null;
    }

    /**
     * Kept for older call sites while the campus flow replaces school emails.
     */
    public function isSchoolVerified(): bool
    {
        return $this->isCampusVerified();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    /**
     * Suspended and banned accounts keep their data but cannot use the app.
     */
    public function isActive(): bool
    {
        return ! $this->isSuspended() && ! $this->isBanned();
    }

    /**
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function isOnboarded(): bool
    {
        return $this->profile?->isOnboarded() ?? false;
    }

    public function age(): ?int
    {
        return $this->profile?->age();
    }

    /**
     * @return HasOne<Wallet, $this>
     */
    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasOne<BankAccount, $this>
     */
    public function bankAccount(): HasOne
    {
        return $this->hasOne(BankAccount::class);
    }

    /**
     * @return HasMany<Withdrawal, $this>
     */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class);
    }

    /**
     * @return HasMany<Media, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * @return HasMany<Like, $this>
     */
    public function likes(): HasMany
    {
        return $this->hasMany(Like::class);
    }

    /**
     * Members who follow this member.
     *
     * @return BelongsToMany<User, $this>
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'following_id', 'follower_id')
            ->withTimestamps();
    }

    /**
     * Members this member follows.
     *
     * @return BelongsToMany<User, $this>
     */
    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'following_id')
            ->withTimestamps();
    }

    public function isFollowing(User $other): bool
    {
        if ($this->relationLoaded('following')) {
            return $this->following->contains('id', $other->getKey());
        }

        return $this->following()->whereKey($other->getKey())->exists();
    }

    /**
     * @return HasMany<Block, $this>
     */
    public function blocksMade(): HasMany
    {
        return $this->hasMany(Block::class, 'blocker_id');
    }

    /**
     * @return HasMany<Block, $this>
     */
    public function blocksReceived(): HasMany
    {
        return $this->hasMany(Block::class, 'blocked_id');
    }

    /**
     * @return HasMany<Crush, $this>
     */
    public function crushesSent(): HasMany
    {
        return $this->hasMany(Crush::class, 'sender_id');
    }

    /**
     * @return HasMany<Crush, $this>
     */
    public function crushesReceived(): HasMany
    {
        return $this->hasMany(Crush::class, 'recipient_id');
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversationsAsOne(): HasMany
    {
        return $this->hasMany(Conversation::class, 'user_one_id');
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversationsAsTwo(): HasMany
    {
        return $this->hasMany(Conversation::class, 'user_two_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function hasBlocked(User $other): bool
    {
        if ($this->relationLoaded('blocksMade')) {
            return $this->blocksMade->contains('blocked_id', $other->getKey());
        }

        return $this->blocksMade()->where('blocked_id', $other->getKey())->exists();
    }

    public function isBlockedBy(User $other): bool
    {
        if ($this->relationLoaded('blocksReceived')) {
            return $this->blocksReceived->contains('blocker_id', $other->getKey());
        }

        return $this->blocksReceived()->where('blocker_id', $other->getKey())->exists();
    }

    public function isBlockedWith(User $other): bool
    {
        return $this->hasBlocked($other) || $this->isBlockedBy($other);
    }

    /**
     * Whether this member has accepted the current legal terms and privacy
     * notice. Admins are exempt from the member consent gate.
     */
    /**
     * Notifications whose feature is currently visible to members.
     */
    public function visibleNotifications(): MorphMany
    {
        $query = $this->notifications();
        $settings = app(SettingsService::class);

        if (! (bool) $settings->get('campus_verification_enabled')) {
            $query->where('type', '!=', SchoolVerificationNotification::class);
        }

        if (! (bool) $settings->get('withdraw_enabled')) {
            $query->where('type', '!=', WithdrawalStatusNotification::class);
        }

        return $query;
    }

    public function visibleUnreadCount(): int
    {
        return $this->visibleNotifications()->whereNull('read_at')->count();
    }

    public function hasAcceptedConsent(): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->terms_accepted_at !== null
            && $this->privacy_accepted_at !== null
            && $this->consent_version === config('legal.version');
    }
}
