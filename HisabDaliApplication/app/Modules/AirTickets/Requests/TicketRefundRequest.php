<?php

namespace App\Modules\AirTickets\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M44.04 A ticket given back: first the sum is shown (GET), then it is written (POST). Added by hand (batch 27). */
class TicketRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['airline', 'charge', 'own', 'money'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'airline' => ['nullable', ...FieldRules::moneyOrZero()],
            'charge' => ['nullable', ...FieldRules::moneyOrZero()],
            'own' => ['nullable', ...FieldRules::moneyOrZero()],
            'money' => ['nullable', ...FieldRules::moneyOrZero()],
            'account_id' => ['nullable', 'uuid', Rule::requiredIf(fn () => is_numeric($this->input('money')) && (float) $this->input('money') > 0), Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'part' => ['nullable', 'boolean'],
            'reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function attributes(): array
    {
        return ['airline' => __('air_tickets.refund.airline'), 'charge' => __('air_tickets.refund.charge'), 'own' => __('air_tickets.refund.own'), 'money' => __('air_tickets.refund.money'), 'account_id' => __('air_tickets.refund.account'), 'reason' => __('air_tickets.reason')];
    }

    /** @return array<string, mixed> as TicketChanges::refund() */
    public function details(): array
    {
        $data = $this->validated();

        foreach (['airline', 'charge', 'own', 'money'] as $sum) {
            $data[$sum] = AirTicketSaleRequest::paisa($data[$sum] ?? 0);
        }

        return $data;
    }
}
