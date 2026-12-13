<?php

namespace App\Modules\Loans\Support;

/**
 * A loan rule refused the entry (MSG-M13.05-*). The message is a lang key
 * of loans.php with its values; field is the form field to show it under.
 */
final class LoanException extends \RuntimeException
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
