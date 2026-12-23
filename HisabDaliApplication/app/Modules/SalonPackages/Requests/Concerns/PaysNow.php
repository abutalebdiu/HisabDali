<?php

namespace App\Modules\SalonPackages\Requests\Concerns;

use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M42.03 The money a customer hands over (bill, package, card): up to three ways of paying. One way with no sum = all of it; 0 = nothing now, the whole stays on the account. Added by hand (batch 26). */
trait PaysNow
{
    /** @return array<string, mixed> */
    protected function payRules(): array
    {
        return [
            'payments' => ['nullable', 'array', 'max:3'],
            'payments.*.account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'payments.*.amount' => ['nullable', ...FieldRules::moneyOrZero()],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array<string, string> */
    protected function payNames(): array
    {
        return ['payments.*.account_id' => __('salon_packages.pay.account'), 'payments.*.amount' => __('salon_packages.pay.amount'), 'override_reason' => __('parties.credit.override_reason')];
    }

    /** @return array{payments: list<array{account_id: string, amount: ?string}>, auto_pay: bool, override_reason: ?string} */
    protected function pay(): array
    {
        $rows = array_values(array_filter((array) $this->validated('payments'), fn ($r) => filled($r['account_id'] ?? null)));
        // Only one way of paying can mean "all of it"; beside another one an empty sum is none.
        $typed = array_values(array_filter($rows, fn ($r) => filled($r['amount'] ?? null)));
        $all = $rows !== [] && $typed === [];

        return ['payments' => $all ? [['account_id' => $rows[0]['account_id'], 'amount' => null]] : $typed, 'auto_pay' => $all, 'override_reason' => $this->validated('override_reason')];
    }
}
