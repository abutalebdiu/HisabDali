<?php

namespace App\Modules\Privacy\Requests;

use App\Http\Requests\FormRequest;

/**
 * M26.04 Admin moves a data request: start, done (an optional note of what
 * was done) or refuse (a reason of 10 to 500 characters, shown to the
 * person). Added by hand; the action is read from the route name.
 */
class DecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['decision_note'];
    }

    public function rules(): array
    {
        $min = (int) config('hisabdali.privacy.refuse_reason_min', 10);
        $max = (int) config('hisabdali.privacy.refuse_reason_max', 500);

        return [
            'decision_note' => match ($this->action()) {
                'refuse' => ['required', 'string', "min:{$min}", "max:{$max}"],
                'done' => ['nullable', 'string', "max:{$max}"],
                default => ['nullable', 'prohibited'],
            },
        ];
    }

    public function action(): string
    {
        return (string) str($this->route()?->getName())->afterLast('.');
    }

    public function attributes(): array
    {
        return __('data_requests.fields');
    }
}
