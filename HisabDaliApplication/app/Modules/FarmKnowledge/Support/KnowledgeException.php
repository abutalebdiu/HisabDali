<?php

namespace App\Modules\FarmKnowledge\Support;

use RuntimeException;

/** M27.03 Why a step with an entry is refused; the words are farm_knowledge.errors.*. Added by hand (batch 25). */
class KnowledgeException extends RuntimeException
{
    /** @param array<string, string> $with */
    public function __construct(public readonly string $reason, public readonly array $with = [], public readonly string $field = 'state')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('farm_knowledge.errors.'.$this->reason, $this->with);
    }
}
