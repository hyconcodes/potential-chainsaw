<?php

namespace App\Exceptions;

use RuntimeException;

class InvalidPinException extends RuntimeException
{
    public function __construct(public readonly int $attemptsLeft)
    {
        parent::__construct($attemptsLeft > 0
            ? "That PIN is not correct. {$attemptsLeft} attempt(s) left."
            : 'That PIN is not correct. Your PIN is now locked for 15 minutes.');
    }
}
