<?php

namespace App\Modules\StaffMoney\Requests\Concerns;

use App\Modules\Hr\Support\Employees;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/** M79.06 Taka typed on a form as whole paisa, and a month of the salary near today. Added by hand (batch 19). */
trait TakaAndMonths
{
    /** ".5" and "500." pass the number rules too. */
    protected function paisa(mixed $taka): int
    {
        [$whole, $part] = array_pad(explode('.', ltrim((string) $taka, '+')), 2, '');

        return Money::toPaisa(($whole === '' ? '0' : $whole).($part === '' ? '' : '.'.$part));
    }

    /** Bangla digits in dates and months. @param list<string> $fields */
    protected function digitsIn(array $fields): void
    {
        $this->merge(collect($this->only($fields))->map(fn ($v) => is_string($v) ? trim((string) BanglaInput::digits($v)) : $v)->all());
    }

    /** From two months ago (that salary may still be to come) to two years ahead. */
    protected function checkMonth(Validator $validator, string $field): void
    {
        $month = (string) $this->input($field);
        $today = Carbon::parse(Employees::today())->startOfMonth();

        if (! $validator->errors()->has($field) && $month !== '' && ($month < $today->copy()->subMonths(2)->format('Y-m') || $month > $today->copy()->addMonths(24)->format('Y-m'))) {
            $validator->errors()->add($field, __('staff_money.errors.month_far'));
        }
    }
}
