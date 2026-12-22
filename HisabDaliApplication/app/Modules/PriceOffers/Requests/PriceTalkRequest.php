<?php

namespace App\Modules\PriceOffers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M16.05 May the price of these rows be talked about, from which quantity, and the lowest price. Added by hand (batch 17). */
class PriceTalkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.min_qty', 'rows.*.lowest'];
    }

    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'max:100'],
            'rows.*.is_on' => ['nullable', 'boolean'],
            'rows.*.min_qty' => ['required', ...FieldRules::quantity()],
            'rows.*.lowest' => ['nullable', ...FieldRules::money()],
            'rows.*.auto_accept' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, array{is_on: bool, min_qty: string, lowest: ?string, auto_accept: bool}> */
    public function rows(): array
    {
        return array_map(fn (array $r) => [
            'is_on' => (bool) ($r['is_on'] ?? false), 'min_qty' => (string) $r['min_qty'], 'lowest' => filled($r['lowest'] ?? null) ? (string) $r['lowest'] : null, 'auto_accept' => (bool) ($r['auto_accept'] ?? false),
        ], (array) $this->validated('rows'));
    }

    public function attributes(): array
    {
        return ['rows.*.min_qty' => __('price_offer.talk.min_qty'), 'rows.*.lowest' => __('price_offer.talk.lowest')];
    }
}
