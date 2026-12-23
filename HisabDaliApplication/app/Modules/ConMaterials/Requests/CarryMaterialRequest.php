<?php

namespace App\Modules\ConMaterials\Requests;

use App\Modules\ConMaterials\Models\ConMaterialPaper;
use App\Support\FieldRules;

/** M45.04 Goods sent, brought back or moved to another site. Added by hand (batch 28). */
class CarryMaterialRequest extends MaterialRequest
{
    public function rules(): array
    {
        $move = $this->input('kind') === ConMaterialPaper::MOVE;

        return parent::rules() + [
            'kind' => ['required', ...FieldRules::oneOf(ConMaterialPaper::CARRIED)],
            'project_id' => ['required', 'uuid'],
            'to_project_id' => $move ? ['required', 'uuid', 'different:project_id'] : ['exclude'],
            'store_id' => $move ? ['exclude'] : ['required', 'uuid'],
            'carried_by' => ['nullable', ...FieldRules::shortText(80)],
            'vehicle' => ['nullable', ...FieldRules::shortText(80)],
            'used' => ['nullable', 'boolean'],
        ];
    }

    public function details(): array
    {
        $v = $this->validated();

        return parent::details() + ['store_id' => $v['store_id'] ?? null, 'carried_by' => $v['carried_by'] ?? null, 'vehicle' => $v['vehicle'] ?? null, 'used' => $this->boolean('used')];
    }
}
