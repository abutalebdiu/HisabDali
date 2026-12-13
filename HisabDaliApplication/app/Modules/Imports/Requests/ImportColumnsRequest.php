<?php

namespace App\Modules\Imports\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Support\Importer;
use Illuminate\Validation\Validator;

/**
 * M26.10 Column matching (§7.10 column_map): map[column] = the position
 * of a file column, or empty. Every required column once; one file column
 * used once (Importer::mapErrors). Added by hand.
 */
class ImportColumnsRequest extends FormRequest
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
        return [];
    }

    public function rules(): array
    {
        return [
            'map' => ['required', 'array'],
            'map.*' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $import = $this->route('import');

            if (! $import instanceof Import || $validator->errors()->isNotEmpty()) {
                return;
            }

            foreach (Importer::mapErrors($import, (array) $this->input('map', [])) as $column => $message) {
                $validator->errors()->add('map.'.$column, $message);
            }
        }];
    }

    public function attributes(): array
    {
        return ['map' => __('imports.columns_title')];
    }
}
