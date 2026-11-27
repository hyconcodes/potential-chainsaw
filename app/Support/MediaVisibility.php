<?php

namespace App\Support;

use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Support\Media\AvatarView;
use App\Support\Media\ProfileView;
use Illuminate\Support\Collection;

/**
 * The single place that decides whether a viewer sees a member's real
 * identity or their chosen avatar. Views must never make this call themselves.
 */
class MediaVisibility
{
    public function forViewer(?User $viewer, User $owner): ProfileView
    {
        $owner->loadMissing(['profile.avatar']);

        $canView = $this->canView($viewer, $owner);

        return new ProfileView(
            locked: ! $canView,
            canView: $canView,
            avatar: $this->avatarFor($viewer, $owner),
            media: $canView ? $this->approvedMedia($owner) : collect(),
        );
    }

    public function canView(?User $viewer, User $owner): bool
    {
        if ($viewer !== null && $viewer->is($owner)) {
            return true;
        }

        if ($viewer !== null && $viewer->isBlockedWith($owner)) {
            return false;
        }

        $profile = $owner->profile;

        if ($profile === null || ! $profile->isOnboarded()) {
            return false;
        }

        if ($profile->isPublic()) {
            return true;
        }

        if ($viewer === null) {
            return false;
        }

        return ProfileUnlock::query()
            ->where('viewer_id', $viewer->getKey())
            ->where('owner_id', $owner->getKey())
            ->exists();
    }

    public function avatarFor(?User $viewer, User $owner): AvatarView
    {
        $owner->loadMissing(['profile.avatar']);

        $profile = $owner->profile;
        $canView = $this->canView($viewer, $owner);

        $url = null;

        if ($canView) {
            $picture = $profile?->profilePicture;

            if ($picture !== null && $picture->isApproved()) {
                $url = $picture->url();
            }
        }

        if ($url === null && $profile?->avatar !== null && $profile->avatar->is_active) {
            $url = $profile->avatar->url();
        }

        return new AvatarView(
            url: $url,
            locked: ! $canView && (bool) $profile?->isPrivate(),
            initial: $this->initialFor($owner),
            gradientClass: 'ph-'.(($owner->getKey() ?? 0) % 5),
        );
    }

    /**
     * @return Collection<int, Media>
     */
    public function approvedMedia(User $owner): Collection
    {
        return $owner->media()
            ->where('status', MediaStatus::Approved)
            ->whereDoesntHave('posts')
            ->orderByDesc('is_profile_picture')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    private function initialFor(User $owner): string
    {
        $name = $owner->username ?: $owner->name;

        return mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1));
    }
}
