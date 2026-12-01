<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Raised when an attendance action is refused. The reason code is logged; the message is user facing.
 */
class AttendanceDeniedException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
