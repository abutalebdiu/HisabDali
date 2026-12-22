<?php

namespace App\Modules\PriceOffers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M16.05 Figures for the lines of an offer, from the seller or the buyer. A line without "give" is left out. Added by hand (batch 17). */
class PriceAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.qty', 'lines.*.rate'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['lines' => array_filter((array) $this->input('lines', []), fn ($r) => is_array($r) && filter_var($r['give'] ?? false, FILTER_VALIDATE_BOOLEAN))]);
    }

    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'max:50'],
            'lines.*.variant_id' => ['nullable', 'uuid'],
            'lines.*.qty' => ['required', ...FieldRules::quantity()],
            'lines.*.rate' => ['required', ...FieldRules::money()],
            'note' => ['nullable', 'string', 'max:'.((array) PriceOfferSettings::get('note'))[1]],
            'quotation' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, array{qty: int, rate: int, variant_id: ?string}> by line id */
    public function figures(): array
    {
        return array_map(fn (array $r) => [
            'qty' => Num::parse((string) $r['qty'], Num::QTY), 'rate' => Money::toPaisa((string) $r['rate']), 'variant_id' => $r['variant_id'] ?? null,
        ], (array) $this->validated('lines'));
    }

    public function messages(): array
    {
        return ['lines.required' => __('price_offer.errors.nothing_given')];
    }

    public function attributes(): array
    {
        return ['lines.*.qty' => __('price_offer.fields.qty'), 'lines.*.rate' => __('price_offer.fields.rate'), 'note' => __('price_offer.fields.note')];
    }
}
