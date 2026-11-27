<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\ProfileVisibility;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'school_id',
    'avatar_id',
    'visibility',
    'gender',
    'interested_in',
    'date_of_birth',
    'bio',
    'department',
    'level',
    'work',
    'lat',
    'lng',
    'city',
    'state',
    'details',
    'onboarded_at',
])]
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visibility' => ProfileVisibility::class,
            'gender' => Gender::class,
            'interested_in' => Gender::class,
            'date_of_birth' => 'date',
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'details' => 'array',
            'onboarded_at' => 'datetime',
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
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * @return BelongsTo<Avatar, $this>
     */
    public function avatar(): BelongsTo
    {
        return $this->belongsTo(Avatar::class);
    }

    /**
     * @return HasMany<Media, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class, 'user_id', 'user_id');
    }

    /**
     * @return HasOne<Media, $this>
     */
    public function profilePicture(): HasOne
    {
        return $this->hasOne(Media::class, 'user_id', 'user_id')
            ->where('is_profile_picture', true)
            ->where('type', 'photo');
    }

    public function isPublic(): bool
    {
        return $this->visibility === ProfileVisibility::Public;
    }

    public function isPrivate(): bool
    {
        return $this->visibility === ProfileVisibility::Private;
    }

    public function isOnboarded(): bool
    {
        return $this->onboarded_at !== null;
    }

    public function age(): ?int
    {
        return $this->date_of_birth?->age;
    }

    /**
     * The profile's server-side coordinates. Never expose these to the browser.
     *
     * @return array{lat: float, lng: float}|null
     */
    public function coordinates(): ?array
    {
        if ($this->lat === null || $this->lng === null) {
            return null;
        }

        return [
            'lat' => (float) $this->lat,
            'lng' => (float) $this->lng,
        ];
    }

    /**
     * The badge line shown on cards and profile headers.
     */
    public function locationLabel(): ?string
    {
        if (filled($this->city) && filled($this->state)) {
            return $this->city.', '.$this->state;
        }

        return $this->city ?: ($this->state ?: null);
    }
}
