<?php

namespace App\Models;

use Database\Factories\SchoolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'state', 'is_active', 'sort_order'])]
class School extends Model
{
    /** @use HasFactory<SchoolFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<School>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * A compact label for grid cards. Seeded universities get their familiar
     * short names; schools added later fall back to initials.
     */
    public function shortLabel(): string
    {
        $known = [
            'University of Lagos' => 'UNILAG',
            'University of Ibadan' => 'UI',
            'Obafemi Awolowo University' => 'OAU',
            'University of Nigeria, Nsukka' => 'UNN',
            'Ahmadu Bello University' => 'ABU',
            'University of Benin' => 'UNIBEN',
            'University of Port Harcourt' => 'UNIPORT',
            'Covenant University' => 'Covenant',
            'Lagos State University' => 'LASU',
            'University of Ilorin' => 'UNILORIN',
            'Federal University of Technology, Akure' => 'FUTA',
            'Nnamdi Azikiwe University' => 'UNIZIK',
            'University of Calabar' => 'UNICAL',
            'Bayero University Kano' => 'BUK',
            'Babcock University' => 'Babcock',
            'Federal University of Technology, Minna' => 'FUTMINNA',
            'University of Jos' => 'UNIJOS',
            'Delta State University' => 'DELSU',
            'Ekiti State University' => 'EKSU',
            'Rivers State University' => 'RSU',
        ];

        if (isset($known[$this->name])) {
            return $known[$this->name];
        }

        $words = preg_split('/[\s,]+/', $this->name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $skip = ['of', 'the', 'and', 'for'];

        $initials = collect($words)
            ->reject(fn (string $word): bool => in_array(str($word)->lower()->value(), $skip, true))
            ->map(fn (string $word): string => str($word)->upper()->substr(0, 1)->value())
            ->take(6)
            ->implode('');

        return $initials !== '' ? $initials : str($this->name)->upper()->substr(0, 3)->value();
    }

    /**
     * @return HasMany<Profile, $this>
     */
    public function profiles(): HasMany
    {
        return $this->hasMany(Profile::class);
    }
}
