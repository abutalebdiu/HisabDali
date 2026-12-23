<?php

namespace App\Modules\FreeTeam\Support;

use App\Modules\FreeProjects\Support\FreeException;

/** M47.04 What the pages of the team refuse; the words are lang free_team.errors.<reason>. Added by hand (batch 29). */
final class Refuse
{
    /** @param array<string, mixed> $values */
    public static function because(string $reason, array $values = [], string $field = 'form'): FreeException
    {
        return new FreeException($reason, $values, $field, 'free_team');
    }
}
