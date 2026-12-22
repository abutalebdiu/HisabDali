<?php

namespace App\Modules\Payroll\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Support\FieldRules;

/** M79.05 Piece counts and commission of one employee for the month. Added by hand (batch 19). */
class PayTypedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['pieces.*', 'commission'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'pieces' => ['array', 'max:200'],
            'pieces.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:10000000'],
            'commission' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.(int) PayrollSettings::get('max_taka')],
            'reason' => ['nullable', ...FieldRules::shortText((int) PayrollSettings::get('reason')[1])],
        ];
    }

    /** Thousandths of a piece, by piece. @return array<string, int> */
    public function pieces(): array
    {
        $out = [];

        foreach ((array) ($this->validated('pieces') ?? []) as $id => $qty) {
            if (filled($qty) && \Illuminate\Support\Str::isUuid($id)) {
                [$whole, $part] = array_pad(explode('.', (string) $qty), 2, '');
                $out[(string) $id] = (int) $whole * 1000 + (int) str_pad($part, 3, '0');
            }
        }

        return $out;
    }

    public function commission(): ?int
    {
        $value = $this->validated('commission');

        return filled($value) ? Money::toPaisa((string) $value) : null;
    }

    public function attributes(): array
    {
        return ['pieces.*' => __('payroll.fields.pieces'), 'commission' => __('payroll.fields.commission'), 'reason' => __('payroll.fields.reason')];
    }
}
