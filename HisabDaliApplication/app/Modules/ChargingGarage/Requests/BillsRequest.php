<?php

namespace App\Modules\ChargingGarage\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Budgets\Support\Months;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** M40.04 The bills of a month: the ticked vehicles, what is taken off and why. Added by hand (batch 26). */
class BillsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['day', 'rows.*.price', 'rows.*.less'];
    }

    protected function textFields(): array
    {
        return ['rows.*.reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['month' => BanglaInput::digits($this->input('month'))]);
    }

    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.Months::now()], 'day' => ['required', ...FieldRules::businessDate()], 'paid_by' => ['required', ...FieldRules::oneOf(['credit', 'now'])], 'account_id' => ['nullable', 'required_if:paid_by,now', 'uuid'],
            'picked' => ['nullable', 'array', 'max:'.(int) ChargingSettings::get('rows_max')], 'picked.*' => ['string', 'max:36'], 'rows' => ['nullable', 'array', 'max:'.(int) ChargingSettings::get('rows_max')], 'rows.*' => ['array'],
            'rows.*.price' => ['nullable', 'string', 'max:30'], 'rows.*.less' => ['nullable', 'string', 'max:30'], 'rows.*.reason' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @return array{0: array<string, array{price: ?int, less: int, reason: ?string}>, 1: array<string, array{0: string, 1: string}>} good rows and what is wrong with the others, by vehicle */
    public function picked(): array
    {
        [$good, $errors] = [[], []];

        foreach (array_unique(array_filter((array) $this->validated('picked'), fn ($id) => Str::isUuid($id))) as $id) {
            $row = (array) ($this->validated('rows')[$id] ?? []);
            $check = Validator::make($row, ['price' => ['nullable', ...FieldRules::money()], 'less' => ['nullable', ...FieldRules::moneyOrZero()]], [], ['price' => __('charging.fields.price'), 'less' => __('charging.fields.less')]);

            if ($check->fails()) {
                $field = array_key_first($check->errors()->toArray());
                $errors[$id] = [$field, (string) $check->errors()->first($field)];
            } else {
                $paisa = fn (string $f): ?int => blank($row[$f] ?? null) ? null : Money::toPaisa((string) $row[$f]);
                $good[$id] = ['price' => $paisa('price'), 'less' => $paisa('less') ?? 0, 'reason' => $row['reason'] ?? null];
            }
        }

        return [$good, $errors];
    }

    public function attributes(): array
    {
        return (array) __('charging.fields');
    }
}
