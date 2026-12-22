<?php

namespace App\Modules\Couriers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Couriers\Support\Couriers;
use App\Modules\Couriers\Support\CourierSettings;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M19.04 A packed order goes with a courier company: booked at its server or written by hand. Added by hand (batch 17). */
class ParcelNewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['kg'];
    }

    protected function textFields(): array
    {
        return ['tracking_no', 'note'];
    }

    public function rules(): array
    {
        return [
            // Left out for one booked before: its company is known.
            'courier_id' => ['nullable', ...FieldRules::oneOf(Couriers::active()->map(fn ($c) => (string) $c->getKey())->all())],
            'kg' => ['nullable', ...FieldRules::quantity(), 'max:'.intdiv((int) CourierSettings::get('max_grams'), 1000)],
            'tracking_no' => ['nullable', ...FieldRules::shortText(60)],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array{grams: ?int, tracking_no: ?string, note: ?string} */
    public function parcel(): array
    {
        return ['grams' => filled($this->validated('kg')) ? Num::parse((string) $this->validated('kg'), 3) : null, 'tracking_no' => $this->validated('tracking_no') ?: null, 'note' => $this->validated('note') ?: null];
    }

    public function attributes(): array
    {
        return (array) __('parcel.fields');
    }
}
