<?php

namespace App\Modules\Imports\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Imports\Support\ImportSettings;

/** M26.10 Undo (BR-M26.10-02): the reason, which every reversal carries. Added by hand. */
class ImportUndoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = ImportSettings::range('undo_reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function attributes(): array
    {
        return ['reason' => __('imports.fields.reason')];
    }
}
