<?php

namespace App\Support\Media;

final readonly class AvatarView
{
    public function __construct(
        public ?string $url,
        public bool $locked,
        public string $initial,
        public string $gradientClass,
    ) {}
}
