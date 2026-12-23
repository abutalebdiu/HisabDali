<?php

namespace App\Modules\ServiceJobs\Support;

use RuntimeException;

/** Something a step of a job or a quote refuses; the words are lang service_job.errors.<reason>. Added by hand (batch 23). */
final class JobException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'job')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('service_job.errors.'.$this->reason, $this->values);
    }
}
