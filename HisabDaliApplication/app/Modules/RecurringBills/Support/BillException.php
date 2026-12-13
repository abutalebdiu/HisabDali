<?php

namespace App\Modules\RecurringBills\Support;

/**
 * A recurring-bill rule refused the step (MSG-M13.13-*, run_status ...).
 * The message is a lang key of recurring_bills.php with its values; field
 * is the form field to show it under. Added by hand.
 */
final class BillException extends \RuntimeException
{
    /** @param array<string, mixed> $params */
    public function __construct(public readonly string $key, public readonly array $params = [], public readonly ?string $fieldName = null)
    {
        parent::__construct($key);
    }

    public function userMessage(): string
    {
        return (string) __($this->key, $this->params);
    }

    public function field(): string
    {
        return $this->fieldName ?? 'amount';
    }
}
