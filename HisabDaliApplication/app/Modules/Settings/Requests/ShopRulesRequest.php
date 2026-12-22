<?php

namespace App\Modules\Settings\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;
use App\Modules\Settings\ShopRules;
use App\Support\Site\SampleCatalog;
use App\Support\Site\ShopCategories;
use Illuminate\Validation\Validator;

/**
 * Shop delivery and listing rules (M19.09, M15.13, M15.14) at
 * /admin/settings/shop. Amounts are whole taka and accept Bangla digits.
 */
class ShopRulesRequest extends FormRequest
{
    /** Time limits of an order and how many one mobile may have open (M17.07, M17.04, M17.02; batch 13). */
    private const ORDER_LIMITS = ['answer_hours', 'cancel_hours', 'near_days', 'far_days', 'pickup_days', 'wrong_days', 'max_open_orders',
        // Batch 14: real weight (M17.08), paid at the door (M18.10), the code and coming again (M19.02, M19.03).
        'weight_less', 'change_hours', 'cod_max', 'cod_guest_max', 'cod_refused', 'cod_refused_days', 'door_code_tries', 'delivery_tries', 'pickup_more_days',
        // Batch 15: heavy goods (M19.08), paid online (M18.03, M18.04).
        'heavy_from_kg', 'heavy_district', 'heavy_division', 'heavy_country', 'unpaid_minutes', 'release_days', 'refund_hours'];

    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['charge_upazila', 'charge_district', 'charge_division', 'charge_country', 'free_min', 'vehicle_fee', 'vehicle_days', 'review_first', ...self::ORDER_LIMITS];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // An unticked box sends nothing; read it as false.
        $this->merge([
            'upazila_enabled' => $this->boolean('upazila_enabled'),
            'free_enabled' => $this->boolean('free_enabled'),
            'seller_may_narrow' => $this->boolean('seller_may_narrow'),
            'vehicle_fee_enabled' => $this->boolean('vehicle_fee_enabled'),
            'cancel_unsent' => $this->boolean('cancel_unsent'),
            'guest_orders' => $this->boolean('guest_orders'),
            'door_code' => $this->boolean('door_code'),
            'heavy_enabled' => $this->boolean('heavy_enabled'),
            'heavy_when_free' => $this->boolean('heavy_when_free'),
        ]);
    }

    /** Categories whose sale area the admin sets; vehicles are always pickup only. */
    public static function editableCategories(): array
    {
        // The shop's own list (M04.02); the sample one while there is none (batch 12).
        return array_values(array_filter(ShopCategories::all(), fn (array $c) => $c['slug'] !== 'vehicles'));
    }

    public function rules(): array
    {
        $rules = [
            'charge_upazila' => ['required', ...FieldRules::count(0, 5000)],
            'charge_district' => ['required', ...FieldRules::count(0, 5000)],
            'charge_division' => ['required', ...FieldRules::count(0, 5000)],
            'charge_country' => ['required', ...FieldRules::count(0, 5000)],
            'upazila_enabled' => ['required', 'boolean'],
            'basis' => ['required', ...FieldRules::oneOf(ShopRules::BASES)],
            'free_enabled' => ['required', 'boolean'],
            'free_min' => ['required', ...FieldRules::count(1, 10000000)],
            'seller_may_narrow' => ['required', 'boolean'],
            'scope' => ['required', 'array'],
            'vehicle_fee_enabled' => ['required', 'boolean'],
            'vehicle_fee' => ['required', ...FieldRules::count(0, 1000000)],
            'vehicle_days' => ['required', ...FieldRules::count(1, 365)],
            // M15.12 The first products of a new seller the admin looks at (batch 12); 0 = none.
            'review_first' => ['nullable', ...FieldRules::count(0, 100)],
            'answer_hours' => ['nullable', ...FieldRules::count(1, 720)],
            'cancel_hours' => ['nullable', ...FieldRules::count(0, 720)],
            'near_days' => ['nullable', ...FieldRules::count(1, 60)],
            'far_days' => ['nullable', ...FieldRules::count(1, 60)],
            'pickup_days' => ['nullable', ...FieldRules::count(1, 60)],
            'wrong_days' => ['nullable', ...FieldRules::count(0, 60)],
            'max_open_orders' => ['nullable', ...FieldRules::count(0, 100)],
            'weight_less' => ['nullable', ...FieldRules::count(0, 50)],
            'change_hours' => ['nullable', ...FieldRules::count(1, 168)],
            'cod_max' => ['nullable', ...FieldRules::count(0, 10000000)],
            'cod_guest_max' => ['nullable', ...FieldRules::count(0, 10000000)],
            'cod_refused' => ['nullable', ...FieldRules::count(0, 50)],
            'cod_refused_days' => ['nullable', ...FieldRules::count(1, 1000)],
            'door_code_tries' => ['nullable', ...FieldRules::count(3, 20)],
            'delivery_tries' => ['nullable', ...FieldRules::count(1, 10)],
            'pickup_more_days' => ['nullable', ...FieldRules::count(0, 30)],
            'heavy_from_kg' => ['nullable', ...FieldRules::count(0, 10000)],
            'heavy_district' => ['nullable', ...FieldRules::count(0, 1000)],
            'heavy_division' => ['nullable', ...FieldRules::count(0, 1000)],
            'heavy_country' => ['nullable', ...FieldRules::count(0, 1000)],
            'heavy_enabled' => ['required', 'boolean'],
            'heavy_when_free' => ['required', 'boolean'],
            'unpaid_minutes' => ['nullable', ...FieldRules::count(10, 1440)],
            'release_days' => ['nullable', ...FieldRules::count(0, 30)],
            'refund_hours' => ['nullable', ...FieldRules::count(1, 240)],
            'door_code' => ['required', 'boolean'],
            'cancel_unsent' => ['required', 'boolean'],
            'guest_orders' => ['required', 'boolean'],
        ];

        foreach (self::editableCategories() as $category) {
            $rules['scope.'.$category['slug']] = ['required', ...FieldRules::oneOf(ShopRules::SCOPES)];
        }

        return $rules;
    }

    /** A wider area never costs less than a narrower one, and a fee that is on is above zero. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $tiers = ['district', 'division', 'country'];
                if ($this->boolean('upazila_enabled')) {
                    array_unshift($tiers, 'upazila');
                }
                for ($i = 1; $i < count($tiers); $i++) {
                    if ((int) $this->input('charge_'.$tiers[$i]) < (int) $this->input('charge_'.$tiers[$i - 1])) {
                        $validator->errors()->add('charge_'.$tiers[$i], __('settings.shop.errors.tier_order', [
                            'wide' => __('site.shop.tiers.'.$tiers[$i]),
                            'narrow' => __('site.shop.tiers.'.$tiers[$i - 1]),
                        ]));
                    }
                }

                if ($this->boolean('vehicle_fee_enabled') && (int) $this->input('vehicle_fee') === 0) {
                    $validator->errors()->add('vehicle_fee', __('settings.shop.errors.fee_zero'));
                }

                $limit = fn (string $key) => filled($this->input($key)) ? (int) $this->input($key) : (int) ShopRules::get($key);

                if ($limit('cancel_hours') > 0 && $limit('cancel_hours') < $limit('answer_hours')) {
                    $validator->errors()->add('cancel_hours', __('settings.shop.errors.cancel_before_late'));
                }
                if ($limit('cod_max') > 0 && $limit('cod_guest_max') > $limit('cod_max')) {
                    $validator->errors()->add('cod_guest_max', __('settings.shop.errors.guest_over_max'));
                }
                if ($limit('heavy_division') < $limit('heavy_district')) {
                    $validator->errors()->add('heavy_division', __('settings.shop.errors.heavy_order'));
                }
                if ($limit('heavy_country') < $limit('heavy_division')) {
                    $validator->errors()->add('heavy_country', __('settings.shop.errors.heavy_order'));
                }
                if ($this->boolean('heavy_enabled') && $limit('heavy_country') === 0) {
                    $validator->errors()->add('heavy_country', __('settings.shop.errors.fee_zero'));
                }
                if ($limit('far_days') < $limit('near_days')) {
                    $validator->errors()->add('far_days', __('settings.shop.errors.far_before_near'));
                }
            },
        ];
    }

    /** The rules in the shape ShopRules keeps them. */
    public function rulesToSave(): array
    {
        $scope = ['vehicles' => 'pickup'];
        foreach (self::editableCategories() as $category) {
            $scope[$category['slug']] = $this->input('scope.'.$category['slug']);
        }

        return [
            'charges' => [
                'upazila' => (int) $this->input('charge_upazila'),
                'district' => (int) $this->input('charge_district'),
                'division' => (int) $this->input('charge_division'),
                'country' => (int) $this->input('charge_country'),
            ],
            'upazila_enabled' => $this->boolean('upazila_enabled'),
            'basis' => $this->input('basis'),
            'free_enabled' => $this->boolean('free_enabled'),
            'free_min' => (int) $this->input('free_min'),
            'seller_may_narrow' => $this->boolean('seller_may_narrow'),
            'category_scope' => $scope,
            'vehicle_fee_enabled' => $this->boolean('vehicle_fee_enabled'),
            'vehicle_fee' => (int) $this->input('vehicle_fee'),
            'vehicle_days' => (int) $this->input('vehicle_days'),
            'review_first' => filled($this->input('review_first')) ? (int) $this->input('review_first') : (int) ShopRules::get('review_first'),
            'cancel_unsent' => $this->boolean('cancel_unsent'),
            'guest_orders' => $this->boolean('guest_orders'),
            'door_code' => $this->boolean('door_code'),
            'heavy_enabled' => $this->boolean('heavy_enabled'),
            'heavy_when_free' => $this->boolean('heavy_when_free'),
        ] + collect(self::ORDER_LIMITS)->mapWithKeys(fn (string $k) => [$k => filled($this->input($k)) ? (int) $this->input($k) : (int) ShopRules::get($k)])->all();
    }

    public function attributes(): array
    {
        $attributes = [];
        foreach (['charge_upazila', 'charge_district', 'charge_division', 'charge_country', 'basis', 'free_min', 'vehicle_fee', 'vehicle_days', 'review_first', ...self::ORDER_LIMITS] as $field) {
            $attributes[$field] = __('settings.shop.fields.'.$field);
        }
        foreach (self::editableCategories() as $category) {
            $attributes['scope.'.$category['slug']] = SampleCatalog::t($category);
        }

        return $attributes;
    }
}
