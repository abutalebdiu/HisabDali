<?php

namespace App\Modules\FurnitureOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Support\FurnitureSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M71.01 One step of an order: it is ordered, the work goes on, pictures, money, the bill, calling it off. Added by hand (batch 42). */
class FurnitureStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['paid', 'keep', 'back', 'ready_on', 'billed_on'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'reason', 'override_reason'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999999'];
        $words = ['nullable', ...FieldRules::shortText(200)];

        return match (true) {
            $this->routeIs('panel.furniture_orders.step') => ['to' => ['required', 'string', Rule::in(FurnitureOrder::OPEN)]],
            $this->routeIs('panel.furniture_orders.fits') => ['yes' => ['required', 'boolean']],
            $this->routeIs('panel.furniture_orders.copy') => ['form_key' => ['required', 'uuid']],
            $this->routeIs('panel.furniture_orders.decline') => ['reason' => $words],
            $this->routeIs('panel.furniture_orders.photos') => ['photos' => ['required', 'array', 'max:'.FurnitureSettings::get('photos')], 'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.FurnitureSettings::get('photo_kb'), 'dimensions:max_width=12000,max_height=12000']],
            $this->routeIs('panel.furniture_orders.order') => ['party_id' => ['nullable', 'uuid'], 'name' => ['nullable', ...FieldRules::shortText(100)], 'mobile' => ['nullable', ...FieldRules::mobile()], 'same_person' => ['nullable', 'boolean'], 'ready_on' => ['nullable', 'date_format:Y-m-d']],
            default => ['form_key' => ['required', 'uuid'], 'paid' => $money, 'keep' => $money, 'back' => $money, 'billed_on' => ['nullable', 'date_format:Y-m-d'], 'delivered' => ['nullable', 'boolean'], 'reason' => $words, 'override_reason' => $words, 'stay' => ['nullable', 'boolean'],
                'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')]],
        };
    }

    /** @return array<string, mixed> with amount (taka), keep_paisa and back_paisa */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (string $f) => filled($v[$f] ?? null) ? Money::toPaisa((string) $v[$f]) : 0;

        return $v + ['amount' => $v['paid'] ?? null, 'keep_paisa' => $paisa('keep'), 'back_paisa' => $paisa('back')];
    }

    public function attributes(): array
    {
        return (array) __('furniture_orders.fields') + ['photos.*' => (string) __('furniture_orders.fields.photos')];
    }
}
