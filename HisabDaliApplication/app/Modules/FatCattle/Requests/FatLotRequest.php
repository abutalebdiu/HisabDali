<?php

namespace App\Modules\FatCattle\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M59.01 A lot of animals. Generated with hisab:crud, changed by hand (batch 36). */
class FatLotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['starts_on', 'sell_on'] as $day) {
            is_string($this->input($day)) && $this->merge([$day => trim((string) BanglaInput::digits($this->input($day)))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', ...FieldRules::shortText(100), Rule::unique('fat_lots', 'name')->where('business_id', CurrentBusiness::id())->ignore($this->route('fatLot'))],
            'starts_on' => ['required', ...FieldRules::businessDate()],
            // A day to come: he types it himself.
            'sell_on' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:starts_on'],
            'note' => ['nullable', ...FieldRules::longText(500)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('fat_lots.fields');
    }
}
