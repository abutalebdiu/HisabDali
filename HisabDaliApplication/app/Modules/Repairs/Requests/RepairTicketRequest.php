<?php

namespace App\Modules\Repairs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Repairs\Models\RepairTicket as T;
use App\Modules\Repairs\Support\RepairSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M63.03 A thing taken in for repair, or its facts changed. Added by hand (batch 38). */
class RepairTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['price', 'paid', 'warranty_days'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'model', 'colour', 'imei', 'fault', 'look_words', 'came_words', 'notes', 'worker'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.RepairSettings::get('price_max_taka')];

        return [
            'form_key' => [$this->isMethod('POST') ? 'required' : 'nullable', 'uuid'],
            'parent_id' => ['nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'name' => ['nullable', ...FieldRules::shortText(100)],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['nullable', 'boolean'],
            'kind' => ['required', 'string', Rule::in(T::KINDS)],
            'model' => ['required', ...FieldRules::shortText(80)],
            'colour' => ['nullable', ...FieldRules::shortText(30)],
            'imei' => ['nullable', ...FieldRules::shortText(50)],
            'fault_id' => ['nullable', 'uuid'],
            'fault' => ['nullable', 'string', 'max:300'],
            'marks' => ['nullable', 'array', 'max:3'],
            'marks.*' => ['string', Rule::in(T::MARKS)],
            'on' => ['nullable', 'string', 'in:yes,no'],
            'look_words' => ['nullable', ...FieldRules::shortText(200)],
            'came' => ['nullable', 'array', 'max:4'],
            'came.*' => ['nullable', 'string', 'in:kept,given'],
            'came_words' => ['nullable', ...FieldRules::shortText(120)],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'price' => $money,
            'warranty_days' => ['nullable', ...FieldRules::count(0, (int) RepairSettings::get('warranty_days_max'))],
            'worker' => ['nullable', ...FieldRules::shortText(60)],
            'notes' => ['nullable', 'string', 'max:500'],
            'paid' => $money,
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'sms_ok' => ['nullable', 'boolean'],
        ];
    }

    /** As Tickets::create() and Tickets::change() take it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();

        return ['amount' => $v['paid'] ?? null] + (filled($v['price'] ?? null) && (float) $v['price'] > 0 ? ['price_paisa' => Money::toPaisa((string) $v['price'])] : []) + array_diff_key($v, array_flip(['paid', 'price', 'sms_ok']));
    }

    public function attributes(): array
    {
        $words = (array) __('repairs.fields');

        return $words + ['marks.*' => $words['look'], 'came.*' => $words['came']];
    }
}
