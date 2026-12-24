<?php

namespace App\Modules\HomeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HomeMoney\Support\Entries;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M52.01 Why an entry is taken away: a reason to tap, own words only for "other". Added by hand (batch 32). */
class UndoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['why_words'];
    }

    public function rules(): array
    {
        return ['why' => ['required', Rule::in(Entries::REASONS)], 'why_words' => ['nullable', ...FieldRules::shortText(150)]];
    }

    public function attributes(): array
    {
        return ['why' => __('home_money.undo.why'), 'why_words' => __('home_money.undo.words')];
    }
}
