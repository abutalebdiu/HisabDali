<?php

namespace App\Modules\LaundryWork\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryWork\Support\WorkSteps;
use App\Support\FieldRules;

/** M43.03 The steps a laundry uses, each with its place in the row (1, 2, 3 …; empty = not used), after how many days clothes count as not collected, and how long addresses of trips stay. Added by hand (batch 27). */
class WorkSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['steps.*', 'uncollected_days', 'trip_keep_months'];
    }

    public function rules(): array
    {
        [$least, $most] = (array) LaundrySettings::get('uncollected_range');
        [$from, $to] = (array) LaundrySettings::get('trip_keep_range');

        return ['steps' => ['required', 'array:'.implode(',', WorkSteps::ALL)], 'steps.*' => ['nullable', ...FieldRules::count(1, count(WorkSteps::ALL))], 'uncollected_days' => ['required', ...FieldRules::count($least, $most)],
            'trip_keep_months' => ['required', ...FieldRules::count($from, $to)]];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $places = array_filter((array) $this->input('steps'), filled(...));

            if ($places === []) {
                $v->errors()->add('steps', __('laundry_work.errors.no_steps'));
            } elseif (count(array_unique($places)) !== count($places)) {
                $v->errors()->add('steps', __('laundry_work.errors.same_place'));
            }
        });
    }

    /** @return array{work_steps: list<string>, uncollected_days: int, trip_keep_months: int} */
    public function values(): array
    {
        $places = array_map(intval(...), array_filter((array) $this->validated('steps'), filled(...)));
        asort($places);

        return ['work_steps' => array_keys($places), 'uncollected_days' => (int) $this->validated('uncollected_days'), 'trip_keep_months' => (int) $this->validated('trip_keep_months')];
    }

    public function attributes(): array
    {
        return (array) __('laundry_work.fields') + array_combine(array_map(fn ($s) => 'steps.'.$s, WorkSteps::ALL), array_map(WorkSteps::label(...), WorkSteps::ALL));
    }
}
