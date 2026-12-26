<?php

namespace App\Modules\PoultryFlocks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M57.01 The last day of a flock, and what became of the birds that are still in the book. Added by hand (batch 35). */
class FinishFlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['home', 'given', 'dead'];
    }

    protected function textFields(): array
    {
        return ['left_reason', 'wait_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['on' => is_string($this->input('on')) ? trim((string) BanglaInput::digits($this->input('on'))) : null]);
    }

    public function rules(): array
    {
        $count = FieldRules::count(0, (int) LivestockBooksSettings::get('heads_max'));
        $trade = PoultryFlockRequest::mayBuy();

        return ['on' => ['required', ...FieldRules::businessDate()], 'home' => $trade ? ['nullable', ...$count] : ['exclude'], 'given' => $trade ? ['nullable', ...$count] : ['exclude'], 'dead' => ['nullable', ...$count], 'left_reason' => ['nullable', 'min:3', ...FieldRules::shortText(200)],
            'wait_ok' => ['nullable', 'boolean'], 'wait_reason' => ['nullable', ...FieldRules::shortText(200)]];
    }

    public function attributes(): array
    {
        $words = (array) __('poultry_flocks.fields');

        return ['dead' => $words['dead_left']] + $words;
    }
}
