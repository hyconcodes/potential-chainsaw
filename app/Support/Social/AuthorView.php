<?php

namespace App\Support\Social;

final readonly class AuthorView
{
    public function __construct(
        public bool $anonymous,
        public bool $locked,
        public bool $isSelf,
        public bool $showAnonymousChip,
        public ?int $userId,
        public ?string $username,
        public string $name,
        public ?string $avatarUrl,
        public string $initial,
        public string $gradientClass,
    ) {}
}
