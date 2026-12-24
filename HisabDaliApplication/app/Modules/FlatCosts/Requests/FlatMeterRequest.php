<?php

namespace App\Modules\FlatCosts\Requests;

use App\Http\Requests\FormRequest;

/** M50.03 Which reading goes to which flat; an empty box = not now. Added by hand (batch 31). */
class FlatMeterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:'.now('Asia/Dhaka')->addMonths(3)->toDateString()],
            'pick' => ['required', 'array', 'max:300'], 'pick.*' => ['uuid'],
            'flat' => ['required', 'array', 'max:300'], 'flat.*' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('flat_costs.fields');
    }

    /** reading => flat, only those that were ticked. @return array<string, string> */
    public function pairs(): array
    {
        $flats = array_change_key_case((array) $this->validated('flat'));

        return collect($this->validated('pick'))->map(strtolower(...))->unique()->mapWithKeys(fn (string $id) => [$id => (string) ($flats[$id] ?? '')])->all();
    }
}
