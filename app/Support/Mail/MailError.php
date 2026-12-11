<?php

namespace App\Support\Mail;

use RuntimeException;

/** A mail server problem: kind connect | auth | command. */
class MailError extends RuntimeException
{
    public function __construct(string $message, public string $kind = 'command')
    {
        parent::__construct($message);
    }
}
