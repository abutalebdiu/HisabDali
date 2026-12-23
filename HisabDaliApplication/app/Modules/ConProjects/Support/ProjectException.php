<?php

namespace App\Modules\ConProjects\Support;

use RuntimeException;

/** Something the projects of a contractor refuse; the words are lang con_projects.errors.<reason>. Added by hand (batch 28). */
final class ProjectException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'project')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('con_projects.errors.'.$this->reason, $this->values);
    }
}
