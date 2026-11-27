<?php

namespace App\Support\Media;

use App\Models\Media;
use Illuminate\Support\Collection;

final readonly class ProfileView
{
    /**
     * @param  Collection<int, Media>  $media
     */
    public function __construct(
        public bool $locked,
        public bool $canView,
        public AvatarView $avatar,
        public Collection $media,
    ) {}
}
