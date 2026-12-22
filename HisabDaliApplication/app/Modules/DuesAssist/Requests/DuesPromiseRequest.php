<?php

namespace App\Modules\DuesAssist\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DuesAssist\Support\DuesAssistSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;

/** M36.05 The day a customer said they would pay. Added by hand (batch 15). */
class DuesPromiseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['promised_on' => trim((string) BanglaInput::digits((string) $this->input('promised_on')))]);
    }

    public function rules(): array
    {
        $today = Carbon::now('Asia/Dhaka');

        return [
            'promised_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays((int) DuesAssistSettings::get('promise_days'))->toDateString()],
            'amount' => ['nullable', ...FieldRules::money()],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('dues_assist.fields');
    }
}
