<?php

namespace App\Models;

use Database\Factories\CampusEmailDomainFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['domain', 'institution_name', 'is_active'])]
class CampusEmailDomain extends Model
{
    /** @use HasFactory<CampusEmailDomainFactory> */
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
     * @param  Builder<CampusEmailDomain>  $query
     * @return Builder<CampusEmailDomain>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Whether an email domain is this domain or one of its subdomains.
     */
    public function matches(string $emailDomain): bool
    {
        $emailDomain = mb_strtolower(trim($emailDomain));

        return $emailDomain === $this->domain
            || str_ends_with($emailDomain, '.'.$this->domain);
    }
}
