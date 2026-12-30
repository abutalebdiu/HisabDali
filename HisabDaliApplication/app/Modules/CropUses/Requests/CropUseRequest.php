<?php

namespace App\Modules\CropUses\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CropUses\Support\CropUseSettings;
use Illuminate\Validation\Rule;

/**
 * M08.05 The other-use form (PG-A30) and its "ঠিক করুন" form. Added by
 * hand (batch 8). The shape is checked here; the rules of the use (crop
 * only, landlord of the cycle, seed item, spoilage reason, units) are
 * checked by CropUses. Amounts, rates and totals are never taken from the
 * form (FR-M08.05-03, rule server_computed). "reason" is needed only on
 * the correct route.
 */
class CropUseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.qty'];
    }

    public function rules(): array
    {
        $max = (int) CropUseSettings::get('max_lines') + (int) CropUseSettings::get('blank_rows');
        $correcting = $this->routeIs('panel.crop_uses.correct');

        return [
            'use_kind' => ['required', Rule::in(CropUseSettings::kinds())],
            'voucher_date' => ['required', 'date', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()], // Dhaka's day: "today" alone is UTC's (batch 51)
            'operation_id' => ['nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:'.(int) CropUseSettings::get('notes_max')],
            'lines' => ['required', 'array', 'max:'.$max],
            'lines.*.item_id' => ['nullable', 'uuid'],
            'lines.*.lot_id' => ['nullable', 'uuid'],
            'lines.*.stock_location_id' => ['nullable', 'uuid'],
            'lines.*.qty' => ['nullable', 'numeric', 'gt:0', 'max:99999999999.999', 'decimal:0,3'],
            'lines.*.unit_id' => ['nullable', 'uuid'],
            'lines.*.seed_item_id' => ['nullable', 'string', 'max:40'],
            'confirm_expired' => ['nullable', 'boolean'],
            'confirm' => ['nullable', 'boolean'],
            'reason' => $correcting ? ['required', 'string', 'min:10', 'max:250'] : ['prohibited'],
            'amount' => ['prohibited'],
            'rate' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'total' => ['prohibited'],
            'lines.*.amount' => ['prohibited'],
            'lines.*.rate' => ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return [
            'use_kind' => __('crop_uses.fields.use_kind'),
            'voucher_date' => __('crop_uses.fields.voucher_date'),
            'notes' => __('crop_uses.fields.notes'),
            'reason' => __('crop_uses.fields.reason'),
            'lines.*.item_id' => __('crop_uses.fields.item_id'),
            'lines.*.qty' => __('crop_uses.fields.qty'),
            'lines.*.unit_id' => __('crop_uses.fields.unit_id'),
            'lines.*.stock_location_id' => __('crop_uses.fields.stock_location_id'),
            'lines.*.lot_id' => __('crop_uses.fields.lot_id'),
            'lines.*.seed_item_id' => __('crop_uses.fields.seed_item_id'),
        ];
    }

    /** The form as CropUses::record takes it; empty rows dropped, the expired-lot tick on every row. */
    public function useData(): array
    {
        $v = $this->validated();
        $confirm = (bool) $this->boolean('confirm_expired');

        $v['lines'] = array_values(array_map(
            fn (array $row) => $row + ['confirm_expired' => $confirm],
            array_filter((array) ($v['lines'] ?? []), fn ($row) => is_array($row) && (filled($row['item_id'] ?? null) || filled($row['qty'] ?? null))),
        ));

        unset($v['confirm'], $v['confirm_expired'], $v['reason']);

        return $v;
    }
}
