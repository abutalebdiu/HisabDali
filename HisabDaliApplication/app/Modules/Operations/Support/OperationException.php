<?php

namespace App\Modules\Operations\Support;

use RuntimeException;

/**
 * A refusal of the operations services (M41.01-03, M06.01-04), with the
 * lang key of its message and the values for it, so a controller turns it
 * into a form error and an API into VALIDATION_FAILED / INVALID_TRANSITION.
 * Added by hand.
 *
 * Keys are "operations.<key>" (lang/bn|en/operations.php of this module) or
 * "crop_cycles.<key>" for the crop pages; field names the form field the
 * error belongs to.
 */
class OperationException extends RuntimeException
{
    public const INVALID_TRANSITION = 'INVALID_TRANSITION';

    public const VALIDATION_FAILED = 'VALIDATION_FAILED';

    public const FORBIDDEN = 'FORBIDDEN';

    /** @param array<string, scalar|null> $replace */
    public function __construct(
        public readonly string $key,
        public readonly array $replace = [],
        public readonly string $field = 'status',
        public readonly string $errorCode = self::VALIDATION_FAILED,
    ) {
        parent::__construct($key);
    }

    public static function transition(string $from, string $to): self
    {
        return new self('operations.msg.transition_not_allowed', ['from' => $from, 'to' => $to], 'status', self::INVALID_TRANSITION);
    }

    /** Text for the person, in the page language. */
    public function text(): string
    {
        return (string) __($this->key, array_map(fn ($v) => (string) $v, $this->replace));
    }
}
