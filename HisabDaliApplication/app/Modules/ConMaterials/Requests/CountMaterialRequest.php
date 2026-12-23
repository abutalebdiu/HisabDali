<?php

namespace App\Modules\ConMaterials\Requests;

use App\Modules\ConMaterials\Models\ConMaterialLine;
use App\Support\FieldRules;

/** M45.04 Counted on the site: what is there (0 may be), and whether what is missing was used or is gone. Added by hand (batch 28). */
class CountMaterialRequest extends MaterialRequest
{
    public function rules(): array
    {
        return ['rows.*.qty' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999.999'], 'rows.*.part' => ['nullable', ...FieldRules::oneOf([ConMaterialLine::USE, ConMaterialLine::LOSS])], 'loss_reason' => ['nullable', ...FieldRules::shortText(200)]] + parent::rules();
    }

    public function saysLost(): bool
    {
        return collect($this->rows())->contains('part', ConMaterialLine::LOSS);
    }

    public function details(): array
    {
        return parent::details() + ['loss_reason' => $this->validated('loss_reason')];
    }
}
