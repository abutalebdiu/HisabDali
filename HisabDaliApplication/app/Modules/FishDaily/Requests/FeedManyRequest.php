<?php

namespace App\Modules\FishDaily\Requests;

use App\Modules\FishDaily\Support\Feed;
use App\Support\Access\Access;
use App\Support\FieldRules;

/** M85.03 The same feed for several ponds. Added by hand (batch 47). */
class FeedManyRequest extends PondForm
{
    protected function numericFields(): array
    {
        return ['feed', 'cost', 'bag_kg'];
    }

    protected function textFields(): array
    {
        return ['name', 'note'];
    }

    public function rules(): array
    {
        $buys = Access::allows('agri.livestock.money.create');

        return $this->pondRules() + [
            'feed' => ['required', ...FieldRules::quantity(), 'gt:0', 'max:9999999'], 'unit' => ['required', ...FieldRules::oneOf(Feed::UNITS)], 'from' => ['nullable', 'string', 'regex:/^('.($buys ? 'bought|' : '').'[0-9a-f-]{36})$/i'], 'name' => ['nullable', ...FieldRules::shortText(100)],
            'bag_kg' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:1000'], 'stock_location_id' => ['nullable', 'uuid'], 'note' => ['nullable', ...FieldRules::longText(300)],
        ] + $this->payRules($this->input('from') === 'bought');
    }
}
