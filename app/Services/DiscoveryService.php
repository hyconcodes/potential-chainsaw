<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Distance;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DiscoveryService
{
    /**
     * One batch of discovery cards for the viewer.
     *
     * Coordinates stay on the server: the returned members carry a distance
     * label only. Ordering and the distance filter use a flat-earth squared
     * expression (portable to SQLite), while the displayed distance uses the
     * Haversine formula.
     *
     * @param  array{school_id?: int|null, age_min?: int|null, age_max?: int|null, distance_km?: int|null}  $filters
     * @return array{profiles: Collection<int, User>, has_more: bool}
     */
    public function page(User $viewer, array $filters, int $batch, int $perPage): array
    {
        $viewer->loadMissing(['profile']);
        $coordinates = $viewer->profile?->coordinates();

        $query = User::query()
            ->select('users.*')
            ->join('profiles', 'profiles.user_id', '=', 'users.id')
            ->with(['profile.school', 'profile.avatar', 'profile.profilePicture'])
            ->where('users.id', '!=', $viewer->getKey())
            ->where('users.role', UserRole::User->value)
            ->whereNull('users.suspended_at')
            ->whereNull('users.banned_at')
            ->whereNotNull('profiles.onboarded_at')
            ->where('profiles.is_incognito', false)
            ->whereNotExists(function ($query) use ($viewer): void {
                $query->select(DB::raw(1))
                    ->from('blocks')
                    ->where(function ($query) use ($viewer): void {
                        $query->whereColumn('blocks.blocker_id', 'users.id')
                            ->where('blocks.blocked_id', $viewer->getKey());
                    })
                    ->orWhere(function ($query) use ($viewer): void {
                        $query->whereColumn('blocks.blocked_id', 'users.id')
                            ->where('blocks.blocker_id', $viewer->getKey());
                    });
            });

        $interestedIn = $viewer->profile?->interested_in;

        if ($interestedIn !== null) {
            $query->where('profiles.gender', $interestedIn->value);
        }

        if (! empty($filters['school_id'])) {
            $query->where('profiles.school_id', (int) $filters['school_id']);
        }

        if (! empty($filters['age_min'])) {
            $query->whereDate('profiles.date_of_birth', '<=', now()->subYears((int) $filters['age_min'])->toDateString());
        }

        if (! empty($filters['age_max'])) {
            $query->whereDate('profiles.date_of_birth', '>', now()->subYears((int) $filters['age_max'] + 1)->toDateString());
        }

        if ($coordinates !== null) {
            [$expression, $bindings] = $this->distanceExpression($coordinates);

            $query->orderByRaw('case when profiles.lat is null or profiles.lng is null then 1 else 0 end');

            $maxDistance = (int) ($filters['distance_km'] ?? 0);

            if ($maxDistance > 0) {
                $query->whereRaw(
                    '('.$expression.') * ? <= ?',
                    [...$bindings, 111.32 ** 2, $maxDistance ** 2],
                );
            }

            $query->orderByRaw($expression, $bindings);
        }

        $query->orderByDesc('users.last_active_at')->orderByDesc('users.id');

        $limit = max(1, $perPage * max(1, $batch));
        $rows = $query->limit($limit + 1)->get();

        $profiles = $rows->take($limit)->values();
        $hasMore = $rows->count() > $limit;

        foreach ($profiles as $profile) {
            $target = $profile->profile?->coordinates();

            $kilometres = $coordinates === null || $target === null
                ? null
                : Distance::kilometres($coordinates['lat'], $coordinates['lng'], $target['lat'], $target['lng']);

            $profile->setAttribute('distance_km', $kilometres);
            $profile->setAttribute('distance_label', Distance::label($kilometres));
        }

        return [
            'profiles' => $profiles,
            'has_more' => $hasMore,
        ];
    }

    /**
     * A portable ordering/filtering expression. The constant is applied later.
     *
     * @param  array{lat: float, lng: float}  $origin
     * @return array{0: string, 1: array<int, float>}
     */
    private function distanceExpression(array $origin): array
    {
        return [
            '((profiles.lat - ?) * (profiles.lat - ?) + ((profiles.lng - ?) * ? * (profiles.lng - ?)))',
            [$origin['lat'], $origin['lat'], $origin['lng'], cos(deg2rad($origin['lat'])), $origin['lng']],
        ];
    }
}
