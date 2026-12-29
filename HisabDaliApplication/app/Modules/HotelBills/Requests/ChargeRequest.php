<?php

namespace App\Modules\HotelBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelBills\Support\BillSettings;
use App\Modules\HotelBills\Support\StayItems;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M69.04 "On the room": goods with a number, services in words with a price. Added by hand (batch 41). */
class ChargeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['goods.*.qty', 'goods.*.rate', 'services.*.qty', 'services.*.rate'];
    }

    protected function textFields(): array
    {
        return ['services.*.name', 'override_reason'];
    }

    public function rules(): array
    {
        $qty = ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:'.BillSettings::get('qty_max')];
        $rate = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.BillSettings::get('price_max')];

        return ['form_key' => ['required', 'uuid'], 'room_id' => ['nullable', 'uuid'], 'day' => ['nullable', 'date_format:Y-m-d'], 'override_reason' => ['nullable', ...FieldRules::shortText(200)], 'from' => ['nullable', 'in:stay'],
            'goods' => ['nullable', 'array', 'max:'.(BillSettings::get('goods_shown') + BillSettings::get('rows_max'))], 'goods.*' => ['array'], 'goods.*.item_id' => ['nullable', 'uuid', Rule::exists('items', 'id')->where('business_id', CurrentBusiness::id())->where('status', 'active')], 'goods.*.qty' => $qty, 'goods.*.rate' => $rate,
            'services' => ['nullable', 'array', 'max:'.BillSettings::get('rows_max')], 'services.*' => ['array'], 'services.*.kind' => ['nullable', ...FieldRules::oneOf(StayItems::SERVICES)], 'services.*.name' => ['nullable', ...FieldRules::shortText(150)], 'services.*.qty' => $qty, 'services.*.rate' => $rate];
    }

    /** Only goods with a number count: every good has a box on the page. @return array<string, mixed> as StayMoney::charge() takes it */
    public function values(): array
    {
        $v = $this->validated();

        return ['goods' => array_filter((array) ($v['goods'] ?? []), fn ($r) => filled($r['item_id'] ?? null) && filled($r['qty'] ?? null)), 'services' => (array) ($v['services'] ?? [])] + $v;
    }

    public function attributes(): array
    {
        $words = (array) __('hotel_bills.fields');

        return $words + ['goods.*.qty' => $words['qty'], 'goods.*.rate' => $words['rate'], 'goods.*.item_id' => $words['good'], 'services.*.qty' => $words['qty'], 'services.*.rate' => $words['rate'], 'services.*.name' => $words['service'], 'services.*.kind' => $words['service']];
    }
}
