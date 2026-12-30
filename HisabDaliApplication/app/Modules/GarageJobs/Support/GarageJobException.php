<?php

namespace App\Modules\GarageJobs\Support;

use RuntimeException;

/** Something the pages of a job card refuse, said in the user's language: lang garage_jobs.errors.<reason>. Added by hand (batch 47). */
final class GarageJobException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('garage_jobs.errors.'.$this->reason, $this->values);
    }
}
