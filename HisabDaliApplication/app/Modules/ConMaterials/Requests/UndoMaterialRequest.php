<?php

namespace App\Modules\ConMaterials\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M45.04 Why a paper of materials is crossed out. Added by hand (batch 28). */
class UndoMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return ['reason' => ['required', ...FieldRules::shortText(200), 'min:5']];
    }

    public function attributes(): array
    {
        return ['reason' => __('con_materials.fields.reason')];
    }
}
