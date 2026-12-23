<?php

namespace App\Modules\FreeProjects\Support;

use RuntimeException;

/**
 * Something the freelancer modules (M47) refuse. The words are lang
 * <file>.errors.<reason>: free_projects unless the part names its own,
 * for example new FreeException('too_much', ['left' => …], 'amount', 'free_invoices').
 * Added by hand (batch 29).
 */
final class FreeException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'project', public readonly string $texts = 'free_projects')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __($this->texts.'.errors.'.$this->reason, $this->values);
    }
}
