<?php

namespace App\Modules\ShopOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderSettings;
use App\Modules\ShopOrders\Support\Cart;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\ShopBag;
use App\Support\Site\Upazilas;

/**
 * M17.02 The checkout's form (PG-W34). The address is asked for only while
 * at least one seller sends the goods; the district sets the charge
 * (M19.08). Added by hand (batch 13).
 */
class CheckoutRequest extends FormRequest
{
    /** @var array<string, mixed>|null */
    private ?array $bag = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'thana', 'address', 'note'];
    }

    /** The bag with the place and the ways of this form. */
    public function bag(): array
    {
        return $this->bag ??= self::bagOf($this->input('district'), $this->input('thana'), $this->input('method'));
    }

    /** From a form or its old input, whatever is in it. */
    public static function bagOf(mixed $district, mixed $upazila, mixed $methods): array
    {
        return ShopBag::make(Cart::items(), is_string($district) ? $district : null, is_string($upazila) ? $upazila : null,
            array_filter(is_array($methods) ? $methods : [], is_string(...)));
    }

    public function rules(): array
    {
        $need = $this->bag()['sends'] ? 'required' : 'nullable';

        return [
            'key' => ['required', 'uuid'],
            'total' => ['required', 'integer', 'min:0', 'max:9000000000000000'],
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['required', ...FieldRules::mobile()],
            'district' => [$need, ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'thana' => [$need, 'string', Upazilas::rule($this->input('district'))],
            'address' => [$need, ...FieldRules::longText(300)],
            'note' => ['nullable', ...FieldRules::longText(300)],
            'payment' => ['required', ...FieldRules::oneOf([...(array) SellerOrderSettings::get('payment_methods'), ...Gateways::forOrder()])],
            'method' => ['nullable', 'array', 'max:'.(int) config('hisabdali.shop_orders.cart_lines')],
            'method.*' => FieldRules::oneOf(SellerOrder::METHODS),
            'save_address' => ['nullable', 'boolean'],
            'book' => ['nullable', 'string', 'regex:/^[0-9a-f-]{36}:[a-z]{2,20}$/'],
        ];
    }

    public function attributes(): array
    {
        return __('site.checkout.fields') + ['method.*' => __('shop_order.how'), 'book' => __('shop_order.book')];
    }
}
