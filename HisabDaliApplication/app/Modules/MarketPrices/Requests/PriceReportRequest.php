<?php

namespace App\Modules\MarketPrices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Support\PriceUnits;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M29.01 A price somebody tells. Limits a day, and what waits: Support\Prices::tell. Added by hand (batch 25). */
class PriceReportRequest extends FormRequest
{
    use TakesSums;

    public function authorize(): bool
    {
        // Who may tell a price is checked on the route (permission middleware).
        return true;
    }

    /** Back to the form with the thing picked, also when the address before it is lost. */
    protected function getRedirectUrl(): string
    {
        return route('panel.price_reports.create', is_string($this->input('subject')) ? ['subject' => $this->input('subject')] : []);
    }

    protected function numericFields(): array
    {
        return ['low', 'high', 'day'];
    }

    protected function textFields(): array
    {
        return ['note', 'grade'];
    }

    public function rules(): array
    {
        return [
            'subject' => ['required', 'uuid', Rule::exists('price_subjects', 'id')],
            'market' => ['required', 'uuid', Rule::exists('price_markets', 'id')->where('state', PriceMarket::ACTIVE)],
            'kind' => ['required', ...FieldRules::oneOf(MarketPrice::KINDS)],
            'unit' => ['required', ...FieldRules::oneOf(array_keys(PriceUnits::UNITS))],
            'day' => ['required', ...FieldRules::businessDate()],
            'low' => ['required', ...FieldRules::money(), 'max:10000000'],
            'high' => ['nullable', ...FieldRules::money(), 'max:10000000', 'gte:low'],
            'grade' => ['nullable', ...FieldRules::shortText(40)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('market_prices.fields');
    }

    public function messages(): array
    {
        return ['high.gte' => __('market_prices.errors.order')];
    }
}
