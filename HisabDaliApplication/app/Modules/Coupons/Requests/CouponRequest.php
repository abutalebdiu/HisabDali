<?php

namespace App\Modules\Coupons\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Coupons\Models\Coupon;
use App\Modules\Coupons\Support\CouponCount;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use App\Support\Site\ShopCategories;
use Illuminate\Validation\Rule;

/** M21.01 A coupon of a seller (panel) or of HisabDali (admin: needs a limit of money, has no chosen products). Added by hand (batch 18). */
class CouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function platform(): bool
    {
        return $this->routeIs('admin.*');
    }

    protected function numericFields(): array
    {
        return ['percent', 'off', 'max_off', 'min_items', 'max_uses', 'per_buyer', 'budget'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'code' => CouponCount::clean($this->input('code')),
            'starts_on' => BanglaInput::digits($this->input('starts_on')), 'ends_on' => BanglaInput::digits($this->input('ends_on')),
        ]);
    }

    public function rules(): array
    {
        [$least, $most] = (array) PromotionSettings::get('code');

        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9]+$/', 'min:'.$least, 'max:'.$most],
            'name' => ['required', ...FieldRules::shortText(100)],
            'kind' => ['required', ...FieldRules::oneOf(Coupon::KINDS)],
            'percent' => ['nullable', 'required_if:kind,percent', ...FieldRules::percent(), 'min:0.01', 'max:99.99'],
            'off' => ['nullable', 'required_if:kind,amount', ...FieldRules::money()],
            'max_off' => ['nullable', ...FieldRules::money()],
            'min_items' => ['nullable', ...FieldRules::moneyOrZero()],
            'category_id' => ['nullable', Rule::in(array_map(strval(...), array_keys(ShopCategories::options())))],
            'starts_on' => ['required', ...FieldRules::planDate()],
            'ends_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:starts_on'],
            'max_uses' => ['nullable', ...FieldRules::count(1, 1000000)],
            'per_buyer' => ['required', ...FieldRules::count(1, 100)],
            'first_order' => ['nullable', 'boolean'],
            'is_public' => ['nullable', 'boolean'],
        ] + ($this->platform() ? ['budget' => ['required', ...FieldRules::money()]] : [
            'scope' => ['required', ...FieldRules::oneOf([Coupon::ALL, Coupon::LISTINGS])],
            'listings' => ['nullable', 'required_if:scope,listings', 'array', 'max:'.(int) PromotionSettings::get('pick_products')],
            'listings.*' => ['uuid'],
        ]);
    }

    /** @return array<string, mixed> as Coupons::save() takes them */
    public function values(): array
    {
        $in = $this->validated();
        $percent = $in['kind'] === Coupon::PERCENT;
        $paisa = fn (string $key) => filled($in[$key] ?? null) ? Num::parse((string) $in[$key], 2) : null;

        return [
            'code' => $in['code'], 'name' => $in['name'], 'kind' => $in['kind'],
            'percent_bp' => $percent ? $paisa('percent') : null, 'off_paisa' => $percent ? null : $paisa('off'), 'max_off_paisa' => $percent ? $paisa('max_off') : null,
            'min_items_paisa' => $paisa('min_items') ?? 0, 'category_id' => ($in['category_id'] ?? null) ?: null, 'starts_on' => $in['starts_on'], 'ends_on' => $in['ends_on'],
            'max_uses' => filled($in['max_uses'] ?? null) ? (int) $in['max_uses'] : null, 'per_buyer' => (int) $in['per_buyer'],
            'first_order' => $this->boolean('first_order'), 'is_public' => $this->boolean('is_public'),
        ] + ($this->platform() ? ['scope' => Coupon::ALL, 'budget_paisa' => $paisa('budget')] : ['scope' => $in['scope'], 'listings' => array_values($in['listings'] ?? [])]);
    }

    public function attributes(): array
    {
        return __('coupon.fields');
    }

    public function messages(): array
    {
        return ['code.regex' => __('coupon.errors.code_letters'), 'listings.required_if' => __('shop_offer.errors.no_products'), 'percent.required_if' => __('shop_offer.errors.need_off'), 'off.required_if' => __('shop_offer.errors.need_off')];
    }
}
