<?php

namespace App\Modules\Lots\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Lots\Support\LotSettings;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * Validation for M08.02 lot split (FR-M08.02-10): which store, how much
 * (in a unit of the item), and the new lot's grade, moisture and note.
 * Added by hand (batch 7). The quantity against the lot's balance is
 * checked in LotSplits (MSG-M08.02-04).
 */
class LotSplitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'moisture_pct'];
    }

    protected function textFields(): array
    {
        return ['notes'];
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        [$min, $max] = LotSettings::range('moisture');

        return [
            'stock_location_id' => ['required', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', $business)->where('status', StockLocation::ACTIVE)],
            'qty' => ['required', ...FieldRules::quantity()],
            'unit_id' => ['required', 'uuid', Rule::exists('units', 'id')],
            'grade' => ['nullable', ...FieldRules::oneOf((array) LotSettings::get('grades'))],
            'moisture_pct' => ['nullable', 'numeric', 'decimal:0,1', "min:{$min}", "max:{$max}"],
            'notes' => ['nullable', ...FieldRules::longText((int) LotSettings::get('split_notes_max'))],
        ];
    }

    public function attributes(): array
    {
        return [
            'stock_location_id' => __('lots.fields.store'),
            'qty' => __('lots.split.qty'),
            'unit_id' => __('lots.split.unit'),
            'grade' => __('lots.fields.grade'),
            'moisture_pct' => __('lots.fields.moisture_pct'),
            'notes' => __('lots.fields.notes'),
        ];
    }
}
