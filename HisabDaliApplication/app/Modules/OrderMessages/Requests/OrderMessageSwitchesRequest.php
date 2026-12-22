<?php

namespace App\Modules\OrderMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\OrderMessages\Support\OrderMessageSettings;
use App\Support\FieldRules;

/** M22.04 Which events go which way, and the SMS limits, with a reason for the audit log. Added by hand (batch 15). */
class OrderMessageSwitchesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['max_per_order', 'daily_max'];
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) OrderMessageSettings::get('reason');

        return [
            'on' => ['nullable', 'array:buyer,seller'],
            'on.*' => ['array'],
            'on.*.*' => ['array'],
            'max_per_order' => ['required', ...FieldRules::count(1, 20)],
            'daily_max' => ['required', ...FieldRules::count(0, 1000000)],
            'change_reason' => ['required', ...FieldRules::shortText($max), 'min:'.$min],
        ];
    }

    /** Every switch; one that was not ticked is off. @return array<string, array<string, array<string, bool>>> */
    public function switches(): array
    {
        $out = [];

        foreach (OrderMessageSettings::all()['switches'] as $side => $events) {
            foreach ($events as $event => $channels) {
                foreach (array_keys($channels) as $channel) {
                    $out[$side][$event][$channel] = (bool) $this->input('on.'.$side.'.'.$event.'.'.$channel);
                }
            }
        }

        return $out;
    }

    /** @return array<string, int> */
    public function limits(): array
    {
        return ['max_per_order' => (int) $this->validated('max_per_order'), 'daily_max' => (int) $this->validated('daily_max')];
    }

    public function attributes(): array
    {
        return (array) __('order_messages.fields');
    }
}
