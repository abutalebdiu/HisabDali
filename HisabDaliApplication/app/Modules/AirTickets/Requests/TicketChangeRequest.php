<?php

namespace App\Modules\AirTickets\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonPackages\Requests\Concerns\PaysNow;
use App\Support\FieldRules;

/** M44.04 Other days of a ticket, with the airline's fee and what the customer pays for it. Added by hand (batch 27). */
class TicketChangeRequest extends FormRequest
{
    use PaysNow;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['cost', 'price', 'payments.*.amount'];
    }

    protected function textFields(): array
    {
        return ['reason', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['ticket_number' => AirTicketSaleRequest::number($this->input('ticket_number'))]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'departs_on' => ['nullable', ...FieldRules::planDate()],
            'returns_on' => ['nullable', ...FieldRules::planDate(), ...(filled($this->input('departs_on')) ? ['after_or_equal:departs_on'] : [])],
            'ticket_number' => ['nullable', 'string', 'regex:/^[A-Z0-9]{3,20}$/'],
            'cost' => ['nullable', ...FieldRules::moneyOrZero()],
            'price' => ['nullable', ...FieldRules::moneyOrZero()],
            'below_ok' => ['nullable', 'boolean'],
            'reason' => ['nullable', ...FieldRules::shortText(200)],
        ] + $this->payRules();
    }

    public function messages(): array
    {
        return ['ticket_number.regex' => __('air_tickets.errors.number')];
    }

    public function attributes(): array
    {
        return ['departs_on' => __('air_tickets.fields.departs_on'), 'returns_on' => __('air_tickets.fields.returns_on'), 'ticket_number' => __('air_tickets.fields.ticket_number'), 'cost' => __('air_tickets.change.cost'), 'price' => __('air_tickets.change.price'), 'reason' => __('air_tickets.reason')] + $this->payNames();
    }

    /** @return array<string, mixed> as TicketChanges::change() */
    public function details(): array
    {
        $data = $this->safe()->except(['payments', 'override_reason']) + $this->pay();

        return ['cost' => AirTicketSaleRequest::paisa($data['cost'] ?? 0), 'price' => AirTicketSaleRequest::paisa($data['price'] ?? 0)] + $data;
    }
}
