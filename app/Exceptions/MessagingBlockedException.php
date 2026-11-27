<?php

namespace App\Exceptions;

use RuntimeException;

class MessagingBlockedException extends RuntimeException
{
    public function __construct(string $message = 'You cannot message this member.')
    {
        parent::__construct($message);
    }
}
