<?php

namespace App\Modules\Locations\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Locations\Support\Import\ImportLevels;
use App\Modules\Locations\Support\Import\PlaceImports;
use App\Modules\Locations\Support\Levels;
use App\Support\FieldRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;

/**
 * M03.05 The upload form: which level, within which place, from where, and
 * the CSV file. "scope" is "country" or a level and an id ("district:..."),
 * must be chosen for unions and lower, and is the country for upazilas and
 * thanas when left empty. Added by hand (batch 50).
 */
class LocationImportRequest extends FormRequest
{
    public const SOURCES = ['bbs', 'gazette', 'admin'];

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['source_note'];
    }

    public function rules(): array
    {
        return [
            'level_type' => ['required', ...FieldRules::oneOf(array_keys(ImportLevels::ALL))],
            'scope' => [in_array($this->input('level_type'), ['upazila', 'thana'], true) ? 'nullable' : 'required', 'string', 'regex:/^(country|(division|district|upazila|union):[0-9a-f-]{36})$/i'],
            'source' => ['required', ...FieldRules::oneOf(self::SOURCES)],
            'source_note' => ['required', 'string', 'min:'.PlaceImports::rule('note_min'), 'max:'.PlaceImports::rule('note_max')],
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:'.PlaceImports::rule('max_kb')],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['scope', 'level_type']) || in_array($this->input('scope'), [null, '', 'country'], true)) {
                return;
            }

            if (! in_array(strtok((string) $this->input('scope'), ':'), ImportLevels::scopes((string) $this->input('level_type')), true)) {
                $validator->errors()->add('scope', __('location_imports.errors.scope_level'));
            } elseif ($this->place()?->isActive() !== true) {
                $validator->errors()->add('scope', __('location_imports.errors.scope_gone'));
            }
        }];
    }

    private function place(): ?Model
    {
        [$level, $id] = explode(':', (string) $this->input('scope')) + [1 => ''];

        return preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $id) === 1 ? Levels::model($level)::query()->find($id) : null;
    }

    /** @return array{level_type: string, scope_level: ?string, scope_location_id: ?string, source: string, source_note: string} */
    public function upload(): array
    {
        $place = in_array($this->input('scope'), [null, '', 'country'], true) ? null : $this->place();

        return ['scope_level' => $place?->level(), 'scope_location_id' => $place?->getKey()] + $this->safe()->only(['level_type', 'source', 'source_note']);
    }

    public function messages(): array
    {
        return ['file.extensions' => __('location_imports.errors.not_csv'), 'file.max' => __('location_imports.errors.too_big'), 'file.uploaded' => __('location_imports.errors.server_limit')];
    }

    public function attributes(): array
    {
        return array_map(fn ($v) => $v, (array) __('location_imports.fields'));
    }
}
