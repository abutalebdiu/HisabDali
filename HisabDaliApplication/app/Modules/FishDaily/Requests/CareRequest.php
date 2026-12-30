<?php

namespace App\Modules\FishDaily\Requests;

use App\Modules\FishDaily\Support\Care;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;

/** M85.03 Medicine, lime, fertiliser or other work on the water. Added by hand (batch 47). */
class CareRequest extends PondForm
{
    protected function numericFields(): array
    {
        return ['qty', 'cost', 'wait_days'];
    }

    protected function textFields(): array
    {
        return ['name', 'seen', 'by_whom', 'note'];
    }

    public function rules(): array
    {
        $source = $this->input('source');
        $stock = $source === 'stock';

        return $this->pondRules() + [
            'what' => ['required', ...FieldRules::oneOf(Care::WHAT)], 'name' => ['nullable', 'required_if:what,medicine', ...FieldRules::shortText(100)],
            'source' => ['required', ...FieldRules::oneOf(Access::allows('agri.livestock.money.create') ? ['none', 'stock', 'bought'] : ['none', 'stock'])],
            'qty' => [$stock ? 'required' : 'nullable', ...FieldRules::quantity(), 'gt:0', 'max:9999999'], 'unit' => $stock ? ['exclude'] : ['nullable', ...FieldRules::oneOf(array_keys((array) __('livestock.units')))],
            'item_id' => $stock ? ['required', 'uuid'] : ['exclude'], 'stock_location_id' => $stock ? ['nullable', 'uuid'] : ['exclude'],
            'seen' => ['nullable', ...FieldRules::shortText(300)], 'by_whom' => ['nullable', ...FieldRules::shortText(100)], 'wait_days' => ['nullable', ...FieldRules::count(0, (int) LivestockSettings::get('wait_max_days'))], 'note' => ['nullable', ...FieldRules::longText(300)],
        ] + $this->payRules($source === 'bought');
    }
}
