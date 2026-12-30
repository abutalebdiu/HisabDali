<?php

namespace App\Modules\FishDaily\Requests;

use App\Modules\FishDaily\Support\PondCosts;
use App\Support\FieldRules;

/** M85.03 One other cost of one or several ponds. Added by hand (batch 47). */
class PondCostRequest extends PondForm
{
    protected function numericFields(): array
    {
        return ['cost'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return $this->pondRules() + ['kind' => ['required', ...FieldRules::oneOf(array_keys(PondCosts::KINDS))], 'words' => ['nullable', 'required_if:kind,other', ...FieldRules::shortText(200)]] + $this->payRules(true);
    }
}
