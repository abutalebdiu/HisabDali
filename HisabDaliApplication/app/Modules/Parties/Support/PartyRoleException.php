<?php

namespace App\Modules\Parties\Support;

use RuntimeException;

/** A role that cannot be closed now (MSG-M10.04-03, -04, -07); the message is ready to show. */
class PartyRoleException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly string $role = '')
    {
        parent::__construct($message);
    }
}
