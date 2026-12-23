<?php

namespace App\Modules\FreeTime\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeTime\Support\Minutes;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M47.01 Hours typed by hand: "২ ঘণ্টা ৩০ মিনিট", 2:30 or ২.৫. Added by hand (batch 29). */
class FreeTimeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware) and in the controller.
        return true;
    }

    protected function textFields(): array
    {
        return ['hours', 'words'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['nullable', 'uuid'],
            'project_id' => ['required', 'uuid'],
            'on_day' => ['required', ...FieldRules::businessDate()],
            'hours' => ['required', 'string', 'max:40'],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'billable' => ['nullable', 'boolean'],
            // "m:<membership>" or "p:<party>"; only for whoever may write the hours of others.
            'person' => ['nullable', 'string', 'regex:/^[mp]:[0-9a-f\-]{36}$/'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (filled($this->input('hours')) && Minutes::parse($this->input('hours')) === null) {
                $validator->errors()->add('hours', __('free_time.errors.hours_read'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();

        return ['on_day' => $data['on_day'], 'minutes' => (int) Minutes::parse($data['hours']), 'words' => $data['words'] ?? null, 'billable' => (bool) ($data['billable'] ?? false), 'form_key' => $data['form_key'] ?? null];
    }

    public function attributes(): array
    {
        return (array) __('free_time.fields');
    }
}
