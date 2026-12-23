<?php

namespace App\Modules\Budgets\Support;

use RuntimeException;

/** M23.07 A refusal of the budget, with the words for the person (budgets.errors.*). Added by hand (batch 23). */
final class BudgetException extends RuntimeException
{
    public function __construct(public readonly string $reason, array $replace = [], public readonly string $field = 'month')
    {
        parent::__construct(__('budgets.errors.'.$reason, $replace));
    }
}
