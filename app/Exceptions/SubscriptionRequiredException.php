<?php

namespace App\Exceptions;

use RuntimeException;

class SubscriptionRequiredException extends RuntimeException
{
    public function __construct(string $message = 'Buy a coin plan before using this feature.')
    {
        parent::__construct($message);
    }
}
