<?php

namespace App\Modules\Instalments\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Instalments\Support\InstalmentSettings;
use App\Support\FieldRules;

/** M13.10 Why an entry is reversed or a plan cancelled. Added by hand (batch 21). */
class InstalmentReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The field: cancel_reason on the form that cancels the plan. */
    public function reasonField(): string
    {
        return $this->routeIs('panel.instalments.cancel') ? 'cancel_reason' : 'reason';
    }

    protected function textFields(): array
    {
        return ['reason', 'cancel_reason'];
    }

    public function rules(): array
    {
        [$min, $max] = InstalmentSettings::range('reason');

        return [
            $this->reasonField() => ['required', ...FieldRules::shortText($max), "min:{$min}"],
            'voucher_id' => $this->routeIs('panel.instalments.cancel') ? ['exclude'] : ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('instalments.fields');
    }

    public function reason(): string
    {
        return (string) $this->validated($this->reasonField());
    }
}
