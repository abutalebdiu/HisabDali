<?php

namespace App\Modules\TravelBookings\Requests\Concerns;

use App\Modules\Ledger\Support\Money;
use App\Modules\TravelBookings\Support\BookingSettings;
use App\Modules\TravelBookings\Support\Dues;
use App\Support\FieldRules;

/** M44.03 The boxes of a plan of instalments: once, by month, or own days and sums. Added by hand (batch 27). */
trait TypesPlan
{
    private const PLAN_NUMBERS = ['first', 'times', 'from_on', 'on_day', 'rows.*.amount', 'rows.*.due_on'];

    /** Only the boxes of the chosen plan count; rows without a day and a sum are left out. */
    private function cleanPlan(): void
    {
        $plan = $this->input('plan');
        $rows = $plan === 'own' ? array_values(array_filter((array) $this->input('rows'), fn ($row) => is_array($row) && (filled($row['amount'] ?? null) || filled($row['due_on'] ?? null)))) : [];
        $this->merge(['rows' => $rows] + ($plan === 'once' ? [] : ['on_day' => null]) + ($plan === 'months' ? [] : ['first' => null, 'times' => null, 'from_on' => null]));
    }

    /** @return array<string, mixed> */
    private function planRules(): array
    {
        return [
            'plan' => ['required', ...FieldRules::oneOf(Dues::KINDS)],
            'on_day' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:'.BookingSettings::today()],
            'first' => ['nullable', ...FieldRules::moneyOrZero()], 'times' => ['nullable', 'required_if:plan,months', ...FieldRules::count(1, (int) BookingSettings::get('max_dues'))], 'from_on' => ['nullable', ...FieldRules::planDate()],
            'rows' => ['array', 'max:'.(int) BookingSettings::get('max_dues')], 'rows.*.due_on' => ['required', ...FieldRules::planDate()], 'rows.*.amount' => ['nullable', ...FieldRules::money()],
        ];
    }

    /** @return array<string, mixed> as Dues::plan */
    public function plan(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka): ?int => blank($taka) ? null : Money::toPaisa((string) $taka);

        return ['kind' => $v['plan'], 'first_paisa' => $paisa($v['first'] ?? null) ?? 0, 'times' => (int) ($v['times'] ?? 0), 'from_on' => $v['plan'] === 'once' ? ($v['on_day'] ?? null) : ($v['from_on'] ?? null),
            'rows' => array_map(fn (array $r) => ['due_on' => $r['due_on'], 'paisa' => $paisa($r['amount'] ?? null)], (array) ($v['rows'] ?? []))];
    }
}
