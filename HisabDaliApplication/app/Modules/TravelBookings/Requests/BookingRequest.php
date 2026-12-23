<?php

namespace App\Modules\TravelBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelBookings\Requests\Concerns\TypesPlan;
use App\Modules\TravelBookings\Support\BookingSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;

/** M44.03 A new booking: customer, how many people at which price, instalments, and money taken with it. Added by hand (batch 27). */
class BookingRequest extends FormRequest
{
    use TypesPlan;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['counts.*', 'discount', 'pay_amount', 'pay_day', ...self::PLAN_NUMBERS];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->cleanPlan();
        $this->merge(['same_person' => $this->boolean('same_person'), 'wait' => $this->boolean('wait')]);
    }

    public function rules(): array
    {
        return [
            'group_id' => ['required', 'uuid'], 'key' => ['required', 'uuid'],
            'party_id' => ['nullable', 'uuid'], 'mobile' => ['nullable', 'required_without:party_id', ...FieldRules::mobile()], 'name' => ['nullable', 'required_without:party_id', ...FieldRules::personName()], 'same_person' => ['boolean'],
            'counts' => ['required', 'array', 'max:60'], 'counts.*' => ['nullable', ...FieldRules::count(0, (int) BookingSettings::get('max_people'))],
            'discount' => ['nullable', ...FieldRules::moneyOrZero()], 'note' => ['nullable', ...FieldRules::longText(500)], 'wait' => ['boolean'],
            'pay_amount' => ['nullable', ...FieldRules::moneyOrZero()], 'pay_account' => ['nullable', 'uuid'], 'pay_day' => ['nullable', ...FieldRules::businessDate()],
        ] + $this->planRules();
    }

    /** @return array<string, mixed> as Bookings::make */
    public function values(): array
    {
        $v = $this->validated();
        $paid = blank($v['pay_amount'] ?? null) ? 0 : Money::toPaisa((string) $v['pay_amount']);

        return [
            'group_id' => $v['group_id'], 'key' => $v['key'], 'party_id' => $v['party_id'] ?? null, 'name' => $v['name'] ?? null, 'mobile' => $v['mobile'] ?? null, 'same_person' => (bool) $v['same_person'],
            'counts' => array_map('intval', $v['counts']), 'discount_paisa' => blank($v['discount'] ?? null) ? 0 : Money::toPaisa((string) $v['discount']), 'note' => $v['note'] ?? null, 'plan' => $this->plan(), 'wait' => (bool) $v['wait'],
            // Taking money is a right of its own; without it the box is not on the page and counts for nothing.
            'pay' => $paid > 0 && Access::allows('service.travel.money.receive') ? ['amount' => $paid, 'account' => (string) ($v['pay_account'] ?? ''), 'day' => $v['pay_day'] ?? BookingSettings::today()] : null,
        ];
    }

    public function attributes(): array
    {
        return (array) __('travel_bookings.fields');
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.travel_bookings.create', array_filter(['group' => is_string($this->input('group_id')) ? $this->input('group_id') : null]));
    }
}
