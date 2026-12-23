<?php

namespace App\Modules\TravelBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelBookings\Support\BookingSettings;
use App\Support\FieldRules;

/** M44.03 People, prices, group or discount of a booking changed; first looked at, then written (seen). Added by hand (batch 27). */
class ChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['counts.*', 'discount'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'group_id' => ['required', 'uuid'], 'lines' => ['array', 'max:200'], 'lines.*' => ['array'], 'lines.*.price_id' => ['nullable', 'uuid'], 'lines.*.out' => ['nullable', 'boolean'],
            'counts' => ['array', 'max:60'], 'counts.*' => ['nullable', ...FieldRules::count(0, (int) BookingSettings::get('max_people'))],
            'discount' => ['nullable', ...FieldRules::moneyOrZero()], 'note' => ['nullable', ...FieldRules::longText(500)], 'seen' => ['nullable', 'string', 'max:64'],
        ];
    }

    /** @return array<string, mixed> as Bookings::draft */
    public function values(): array
    {
        $v = $this->validated();

        return ['group_id' => $v['group_id'], 'lines' => array_map(fn (array $l) => ['price_id' => $l['price_id'] ?? null, 'out' => (bool) ($l['out'] ?? false)], (array) ($v['lines'] ?? [])),
            'counts' => array_map('intval', (array) ($v['counts'] ?? [])), 'discount_paisa' => blank($v['discount'] ?? null) ? 0 : Money::toPaisa((string) $v['discount']), 'note' => $v['note'] ?? null];
    }

    public function attributes(): array
    {
        return (array) __('travel_bookings.fields') + ['lines.*.price_id' => __('travel_bookings.fields.price')];
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.travel_bookings.edit', array_filter(['booking' => $this->route('booking'), 'group' => is_string($this->input('group_id')) ? $this->input('group_id') : null]));
    }
}
