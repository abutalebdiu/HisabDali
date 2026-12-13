<?php

namespace App\Modules\InputUse\Support;

/**
 * A refusal of the input-use rules (M06.03): the lang key under
 * input_uses.msg, its values and the form field it belongs to.
 * The API code is VALIDATION_FAILED with the rule in $code.
 */
final class InputUseException extends \RuntimeException
{
    public function __construct(
        public readonly string $rule,
        public readonly array $values = [],
        public readonly ?string $field = null,
    ) {
        parent::__construct($rule);
    }

    public function userMessage(): string
    {
        return (string) __('input_uses.msg.'.$this->rule, $this->values);
    }
}
