<?php

namespace App\Modules\ShopOffers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopOffers\Models\ShopOffer;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M21.02 A seller's offer. The limits, the days and the prices are checked by ShopOffers. Added by hand (batch 18). */
class ShopOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['percent', 'off'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['starts_on' => BanglaInput::digits($this->input('starts_on')), 'ends_on' => BanglaInput::digits($this->input('ends_on'))]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', ...FieldRules::shortText(100)],
            'kind' => ['required', ...FieldRules::oneOf(ShopOffer::KINDS)],
            'percent' => ['nullable', 'required_if:kind,percent', ...FieldRules::percent(), 'min:0.01', 'max:99.99'],
            'off' => ['nullable', 'required_if:kind,amount', ...FieldRules::money()],
            'scope' => ['required', ...FieldRules::oneOf(ShopOffer::SCOPES)],
            'listings' => ['nullable', 'required_if:scope,listings', 'array', 'max:'.(int) PromotionSettings::get('pick_products')],
            'listings.*' => ['uuid'],
            'starts_on' => ['required', ...FieldRules::planDate()],
            'ends_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:starts_on'],
            'shop_campaign_id' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, mixed> as ShopOffers::save() takes them */
    public function values(): array
    {
        $in = $this->validated();
        $percent = $in['kind'] === ShopOffer::PERCENT;

        return [
            'name' => $in['name'], 'kind' => $in['kind'], 'percent_bp' => $percent ? Num::parse((string) $in['percent'], 2) : null, 'off_paisa' => $percent ? null : Num::parse((string) $in['off'], 2),
            'scope' => $in['scope'], 'starts_on' => $in['starts_on'], 'ends_on' => $in['ends_on'], 'shop_campaign_id' => ($in['shop_campaign_id'] ?? null) ?: null, 'listings' => array_values($in['listings'] ?? []),
        ];
    }

    public function attributes(): array
    {
        return __('shop_offer.fields');
    }

    public function messages(): array
    {
        return ['listings.required_if' => __('shop_offer.errors.no_products'), 'percent.required_if' => __('shop_offer.errors.need_off'), 'off.required_if' => __('shop_offer.errors.need_off')];
    }
}
