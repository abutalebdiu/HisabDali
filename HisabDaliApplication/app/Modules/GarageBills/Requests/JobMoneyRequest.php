<?php

namespace App\Modules\GarageBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M84.03 The small forms with money of a job: an advance or payment, money that goes back or is kept, taking a bill back, handing the vehicle back. Added by hand (batch 47). */
class JobMoneyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['paid', 'back'];
    }

    protected function textFields(): array
    {
        return ['reason', 'taken_by'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.Settings::get('price_max_taka')];

        return [
            'form_key' => ['nullable', 'uuid'], 'paid' => $money, 'back' => $money, 'how' => ['nullable', 'string', 'in:back,keep'], 'reason' => ['nullable', ...FieldRules::shortText(200)], 'taken_by' => ['nullable', ...FieldRules::shortText(60)],
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
        ];
    }

    public function paisa(string $field): int
    {
        return filled($this->validated($field)) ? Money::toPaisa((string) $this->validated($field)) : 0;
    }

    public function attributes(): array
    {
        return (array) __('garage_bills.fields');
    }
}
