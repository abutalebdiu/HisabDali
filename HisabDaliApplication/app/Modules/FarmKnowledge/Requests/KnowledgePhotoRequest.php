<?php

namespace App\Modules\FarmKnowledge\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FarmKnowledge\Models\KnowledgePhoto;
use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
use App\Support\FieldRules;

/** M27.03 A picture of an entry: no picture without who took it and the right to use it. Added by hand (batch 25). */
class KnowledgePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['caption', 'taken_by', 'right_note'];
    }

    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.KnowledgeSettings::get('photo_kb')],
            'caption' => ['nullable', ...FieldRules::shortText(160)],
            'taken_by' => ['required', ...FieldRules::shortText(120)],
            'right' => ['required', ...FieldRules::oneOf(KnowledgePhoto::RIGHTS)],
            'right_note' => ['nullable', 'required_unless:right,own', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array{caption: ?string, taken_by: string, right: string, right_note: ?string} */
    public function values(): array
    {
        return array_replace(['caption' => null, 'right_note' => null], $this->safe(['caption', 'taken_by', 'right', 'right_note']));
    }

    public function attributes(): array
    {
        return __('farm_knowledge.photo');
    }

    public function messages(): array
    {
        return ['right_note.required_unless' => __('farm_knowledge.errors.right_note')];
    }
}
