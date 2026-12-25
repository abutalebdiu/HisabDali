<?php

namespace App\Modules\MyTasks\Support;

use RuntimeException;

/** Something of the to-do list that cannot be done, in plain words: a key of my_tasks.errors; field = where the form shows it. Added by hand (batch 34). */
class TaskException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly string $field = 'form', array $values = [])
    {
        parent::__construct((string) __('my_tasks.errors.'.$reason, $values));
    }
}
