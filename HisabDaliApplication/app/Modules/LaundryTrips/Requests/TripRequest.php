<?php

namespace App\Modules\LaundryTrips\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaundryTrips\Models\LaundryTrip;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M43.04 Fetching or bringing: whose clothes, where, when, who goes and what it costs. Added by hand (batch 27). */
class TripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['fee'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'address', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => BanglaInput::digits($this->input('day')), 'from_time' => self::clock($this->input('from_time')), 'to_time' => self::clock($this->input('to_time')), 'keep_address' => $this->boolean('keep_address')]);
    }

    public function rules(): array
    {
        $new = $this->route('trip') === null;
        $clock = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        return [
            'kind' => [$new ? 'required' : 'nullable', ...FieldRules::oneOf(LaundryTrip::KINDS)], 'order_id' => ['nullable', 'uuid', 'required_if:kind,bring'], 'party_id' => ['nullable', 'uuid'],
            'name' => ['nullable', ...FieldRules::personName()], 'mobile' => ['nullable', ...FieldRules::mobile()],
            'address' => ['nullable', ...FieldRules::longText(250)], 'keep_address' => ['boolean'], 'area_id' => ['nullable', 'uuid'], 'fee' => ['nullable', ...FieldRules::moneyOrZero()],
            'day' => ['required', 'date_format:Y-m-d'], 'from_time' => $clock, 'to_time' => $clock, 'who' => ['nullable', 'regex:/^[pm]:[0-9a-f-]{36}$/'], 'note' => ['nullable', ...FieldRules::longText(250)], 'key' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, mixed> as Trips::ask() */
    public function values(): array
    {
        $v = $this->validated();

        return ['fee_paisa' => filled($v['fee'] ?? null) ? Money::toPaisa((string) $v['fee']) : null] + array_diff_key($v, ['fee' => 0]);
    }

    public function attributes(): array
    {
        return (array) __('laundry_trips.fields');
    }

    public function messages(): array
    {
        return ['order_id.required_if' => __('laundry_trips.errors.order')];
    }

    /** "৯:৩০" to "09:30". */
    private static function clock(mixed $typed): ?string
    {
        $time = is_string($typed) ? trim((string) BanglaInput::digits($typed)) : '';

        return $time === '' ? null : (preg_match('/^\d:\d{2}$/', $time) === 1 ? '0'.$time : $time);
    }
}
