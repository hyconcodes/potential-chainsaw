<?php

namespace App\Exceptions;

use App\Enums\WalletBucket;
use RuntimeException;

class InsufficientCoinsException extends RuntimeException
{
    public function __construct(
        public readonly int $required,
        public readonly int $available,
        public readonly ?WalletBucket $bucket = null,
    ) {
        $context = $bucket instanceof WalletBucket
            ? " in the {$bucket->value} bucket"
            : '';

        parent::__construct("Insufficient coins: {$required} required, {$available} available{$context}.");
    }
}
