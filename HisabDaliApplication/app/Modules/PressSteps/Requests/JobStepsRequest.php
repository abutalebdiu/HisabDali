<?php

namespace App\Modules\PressSteps\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\FieldRules;

/** M46.03 The steps of one job as its page sends them. Added by hand (batch 29). */
class JobStepsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['steps.*.order'];
    }

    protected function textFields(): array
    {
        return ['steps.*.name'];
    }

    public function rules(): array
    {
        return [
            'steps' => ['required', 'array', 'max:'.(2 * (int) PressSettings::get('job_steps_max'))],
            'steps.*.id' => ['nullable', 'uuid'],
            'steps.*.step_id' => ['nullable', 'uuid'],
            'steps.*.name' => ['nullable', 'string', 'max:60'],
            'steps.*.order' => ['nullable', ...FieldRules::count(0, 999)],
            'steps.*.keep' => ['nullable', 'boolean'],
            'steps.*.needs_proof' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<array{id: ?string, name: string, order: ?int, keep: bool, needs_proof: bool, step_id: ?string}> */
    public function rows(): array
    {
        return array_values(array_map(fn (array $r) => ['id' => $r['id'] ?? null, 'step_id' => $r['step_id'] ?? null, 'name' => (string) ($r['name'] ?? ''), 'order' => filled($r['order'] ?? null) ? (int) $r['order'] : null, 'keep' => (bool) ($r['keep'] ?? false), 'needs_proof' => (bool) ($r['needs_proof'] ?? false)], $this->validated('steps')));
    }

    public function attributes(): array
    {
        return ['steps' => __('press_steps.title'), 'steps.*.name' => __('press_steps.fields.name'), 'steps.*.order' => __('press_steps.fields.sort')];
    }
}
