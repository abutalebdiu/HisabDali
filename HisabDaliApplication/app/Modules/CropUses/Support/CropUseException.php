<?php

namespace App\Modules\CropUses\Support;

/**
 * A refusal of an other use of crop, with the language key under
 * crop_uses.msg and the form field it belongs to. Added by hand (batch 8).
 */
final class CropUseException extends \RuntimeException
{
    public function __construct(public readonly string $rule, public readonly array $values = [], public readonly ?string $field = null)
    {
        parent::__construct($rule);
    }

    public function userMessage(): string
    {
        return (string) __('crop_uses.msg.'.$this->rule, $this->values);
    }
}
