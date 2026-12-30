<?php

namespace App\Modules\FishDaily\Requests;

use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\FieldRules;

/** M85.03 Fish that died, with the reason in the farmer's words. Added by hand (batch 47). */
class FishDeathRequest extends PondForm
{
    protected function numericFields(): array
    {
        return ['heads'];
    }

    protected function textFields(): array
    {
        return ['cause', 'note'];
    }

    public function rules(): array
    {
        return ['batch' => ['required', 'uuid'], 'kind_id' => ['nullable', 'uuid'], 'heads' => ['required', ...FieldRules::count(1, (int) LivestockSettings::get('heads_max'))], 'cause' => ['nullable', ...FieldRules::shortText(200)], 'note' => ['nullable', ...FieldRules::longText(300)]]
            + array_intersect_key($this->pondRules(), array_flip(['form_key', 'done_on']));
    }
}
