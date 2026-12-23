<?php

namespace App\Modules\PriceBoard\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\PriceUnits;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M29.02 Follow a price: where, by how many percent, and the sums to hear of. Added by hand (batch 25). */
class WatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['percent', 'above', 'below'];
    }

    public function rules(): array
    {
        return [
            'market' => ['nullable', 'uuid', Rule::exists('price_markets', 'id')->where('state', PriceMarket::ACTIVE)],
            'news_on' => ['nullable', 'boolean'],
            'percent' => ['required', ...FieldRules::count(1, 90)],
            'unit' => ['required', Rule::in(array_keys(PriceUnits::UNITS))],
            'above' => ['nullable', ...FieldRules::money(), 'max:9999999'],
            'below' => ['nullable', ...FieldRules::money(), 'max:9999999'],
        ];
    }

    public function market(): ?PriceMarket
    {
        return $this->validated('market') === null ? null : PriceMarket::query()->find($this->validated('market'));
    }

    /** @return array{news_on: bool, percent: int, above_milli: ?int, below_milli: ?int, unit: string} */
    public function watch(PriceSubject $subject): array
    {
        // A unit that does not fit the thing cannot come from the form.
        $unit = (string) $this->validated('unit');
        abort_unless(in_array($unit, $subject->units(), true), 422);
        $milli = fn (string $field) => $this->validated($field) === null ? null : PriceUnits::toMilli(Money::toPaisa((string) $this->validated($field)), $unit);

        return ['news_on' => $this->boolean('news_on'), 'percent' => (int) $this->validated('percent'), 'above_milli' => $milli('above'), 'below_milli' => $milli('below'), 'unit' => $unit];
    }

    public function attributes(): array
    {
        return (array) __('price_board.watch.fields');
    }
}
