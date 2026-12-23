<?php

namespace App\Modules\ConMaterials\Support;

use RuntimeException;

/** Something the pages of materials refuse; the words are lang con_materials.errors.<reason>. Added by hand (batch 28). */
final class MaterialException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('con_materials.errors.'.$this->reason, $this->values);
    }
}
