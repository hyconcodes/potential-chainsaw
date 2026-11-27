<?php

namespace App\Exceptions;

use RuntimeException;

class PinLockedException extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Your PIN is locked for now. Try again in '.max(1, (int) ceil($retryAfterSeconds / 60)).' minute(s).');
    }
}
