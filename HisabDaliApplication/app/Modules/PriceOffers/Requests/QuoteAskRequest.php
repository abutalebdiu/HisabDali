<?php

namespace App\Modules\PriceOffers\Requests;

use App\Modules\Ledger\Support\Money;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M16.05 A buyer asks a shop for the price of several goods, or of something that is not in its list. Added by hand (batch 17). */
class QuoteAskRequest extends PriceAskRequest
{
    protected function numericFields(): array
    {
        return ['lines.*.qty', 'lines.*.rate'];
    }

    protected function textFields(): array
    {
        return ['note', 'words.*'];
    }

    /** Rows with no product chosen are empty rows of the form. */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'lines' => array_filter((array) $this->input('lines', []), fn ($r) => is_array($r) && filled($r['variant_id'] ?? null)),
            'words' => array_filter((array) $this->input('words', []), fn ($w) => is_string($w) && filled($w)),
        ]);
    }

    public function rules(): array
    {
        return [
            'lines' => ['nullable', 'array', 'max:'.(int) PriceOfferSettings::get('quote_lines')],
            'lines.*.variant_id' => ['required', 'uuid'],
            'lines.*.qty' => ['required', ...FieldRules::quantity()],
            'lines.*.rate' => ['nullable', ...FieldRules::money()],
            'words' => ['nullable', 'array', 'max:'.(int) PriceOfferSettings::get('quote_words')],
            'words.*' => ['string', 'min:3', 'max:200'],
        ] + self::shared();
    }

    /** What PriceOffers::askQuote takes; the keys stay, so an error finds its row. @return array<int, array<string, mixed>> */
    public function lines(): array
    {
        $lines = array_map(fn (array $r) => [
            'variant_id' => (string) $r['variant_id'], 'qty' => Num::parse((string) $r['qty'], Num::QTY), 'rate' => filled($r['rate'] ?? null) ? Money::toPaisa((string) $r['rate']) : null,
        ], (array) $this->validated('lines', []));

        foreach ((array) $this->validated('words', []) as $words) {
            $lines[] = ['words' => (string) $words];
        }

        return $lines;
    }
}
