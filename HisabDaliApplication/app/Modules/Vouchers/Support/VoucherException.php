<?php

namespace App\Modules\Vouchers\Support;

/**
 * A voucher the engine or its type refuses. codeKey is the SRS rule or
 * error ("paid_above_total", "same_account", "already_reversed" ...);
 * the message is for people, already in the page language.
 */
final class VoucherException extends \RuntimeException
{
    /** @param array<string, mixed> $values details for the caller (field name, numbers) */
    public function __construct(public readonly string $codeKey, string $message, public readonly array $values = [])
    {
        parent::__construct($message);
    }

    /** The field a form should show the message under, when the thrower named one. */
    public function field(): ?string
    {
        return isset($this->values['field']) ? (string) $this->values['field'] : null;
    }
}
