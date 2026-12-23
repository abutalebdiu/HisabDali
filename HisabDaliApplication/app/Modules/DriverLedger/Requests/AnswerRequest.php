<?php

namespace App\Modules\DriverLedger\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DriverLedger\Support\LedgerSettings;

/** M38.06 The answer of the business to a driver's note. Added by hand (batch 24). */
class AnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['answer'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) LedgerSettings::get('note');

        return ['answer' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function attributes(): array
    {
        return ['answer' => __('driver_ledger.notes.answer')];
    }
}
