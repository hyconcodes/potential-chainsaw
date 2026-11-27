<?php

namespace App\Exceptions;

use RuntimeException;

class ProfileLockedException extends RuntimeException
{
    public function __construct(string $message = 'Unlock this profile before saying hi.')
    {
        parent::__construct($message);
    }
}
