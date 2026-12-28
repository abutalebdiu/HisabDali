<?php

namespace App\Modules\MfsFloats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\MfsSettings;
use App\Support\FieldRules;

/** M65.01 "শুরু করুন": the companies he ticks, what is in each now, and the cash. rows[agent.bkash][on], [now], [low]. Added by hand (batch 39). */
class StartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['cash', 'cash_low', 'rows.*.now', 'rows.*.low'];
    }

    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'max:40'],
            'rows.*' => ['array'],
            'rows.*.on' => ['nullable', 'boolean'],
            'rows.*.now' => ['nullable', ...FieldRules::moneyOrZero()],
            'rows.*.low' => ['nullable', ...FieldRules::moneyOrZero()],
            'cash' => ['nullable', ...FieldRules::moneyOrZero()],
            'cash_low' => ['nullable', ...FieldRules::moneyOrZero()],
        ];
    }

    /** The ticked ones, or those with a sum. @return list<array{kind: string, provider: string, name: string, now: int, low: ?int}> */
    public function chosen(): array
    {
        $out = [];

        foreach (MfsFloat::KINDS as $kind) {
            foreach (MfsSettings::providers($kind) as $provider => $label) {
                $row = (array) $this->validated('rows.'.$kind.'-'.$provider, []);
                $now = isset($row['now']) ? Money::toPaisa((string) $row['now']) : 0;

                if (! empty($row['on']) || $now > 0) {
                    $out[] = ['kind' => $kind, 'provider' => (string) $provider, 'name' => (string) __('mfs_floats.names.'.$kind, ['company' => $label]), 'now' => $now, 'low' => isset($row['low']) ? Money::toPaisa((string) $row['low']) : null];
                }
            }
        }

        return $out;
    }

    public function sum(string $field): ?int
    {
        return $this->validated($field) === null ? null : Money::toPaisa((string) $this->validated($field));
    }

    public function attributes(): array
    {
        return ['rows' => __('mfs_floats.start.which'), 'rows.*.now' => __('mfs_floats.fields.now'), 'rows.*.low' => __('mfs_floats.fields.low_paisa'), 'cash' => __('mfs_floats.start.cash'), 'cash_low' => __('mfs_floats.fields.low_paisa')];
    }
}
