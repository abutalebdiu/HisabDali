<?php

namespace App\Modules\MarketPrices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M29.01 The quick sheet of a market: rows[subject id][low|high], empty rows are left alone. Added by hand (batch 25). */
class PriceSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['day'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $rows = array_filter((array) $this->input('rows'), is_array(...));
        $this->merge(['rows' => array_map(fn (array $row) => array_map(BanglaInput::number(...), array_intersect_key($row, ['low' => 1, 'high' => 1])), $rows)]);
    }

    public function rules(): array
    {
        return [
            'market' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'kind' => ['required', ...FieldRules::oneOf(MarketPrice::KINDS)],
            'rows' => ['nullable', 'array', 'max:500'],
            'rows.*.low' => ['nullable', 'required_with:rows.*.high', ...FieldRules::money(), 'max:10000000'],
            'rows.*.high' => ['nullable', ...FieldRules::money(), 'max:10000000', 'gte:rows.*.low'],
        ];
    }

    /** Rows with a sum: subject id => [low, high] in paisa. @return array<string, array{0: int, 1: int}> */
    public function typed(): array
    {
        $out = [];

        foreach ((array) $this->validated('rows') as $id => $row) {
            if (filled($row['low'] ?? null)) {
                $low = Money::toPaisa((string) $row['low']);
                $out[(string) $id] = [$low, filled($row['high'] ?? null) ? Money::toPaisa((string) $row['high']) : $low];
            }
        }

        return $out;
    }

    public function attributes(): array
    {
        $words = (array) __('market_prices.fields');

        return $words + ['rows.*.low' => $words['low'], 'rows.*.high' => $words['high']];
    }

    public function messages(): array
    {
        return ['rows.*.high.gte' => __('market_prices.errors.order'), 'rows.*.low.required_with' => __('market_prices.errors.low_missing')];
    }
}
