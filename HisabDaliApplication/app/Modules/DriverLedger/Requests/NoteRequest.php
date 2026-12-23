<?php

namespace App\Modules\DriverLedger\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DriverLedger\Support\LedgerSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M38.06 "The account does not match", written by the driver: a day and a few words. Added by hand (batch 24). */
class NoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['body'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => BanglaInput::digits($this->input('day'))]);
    }

    public function rules(): array
    {
        [$min, $max] = (array) LedgerSettings::get('note');

        return ['day' => ['required', ...FieldRules::businessDate()], 'body' => ['required', 'string', 'min:'.$min, 'max:'.$max], 'form_key' => ['required', 'uuid']];
    }

    public function attributes(): array
    {
        return ['day' => __('driver_account.note.day'), 'body' => __('driver_account.note.body')];
    }
}
