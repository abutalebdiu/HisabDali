<?php

namespace App\Modules\RestWaste\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\RestWaste\Support\Waste;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;

/** M82.04 Food that was not sold, and taking a row back; the route says which. Added by hand (batch 46). */
class WasteRequest extends FormRequest
{
    public const ROWS = 40;

    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['day', 'dishes.*.qty', 'goods.*.qty'];
    }

    protected function textFields(): array
    {
        return ['reason_words', 'why'];
    }

    public function rules(): array
    {
        if ($this->route()?->getName() !== 'panel.rest_waste.store') {
            return ['why' => ['required', 'string', 'min:'.VoucherSettings::range('reason')[0], 'max:'.VoucherSettings::range('reason')[1]]];
        }

        $rows = ['nullable', 'array', 'max:'.self::ROWS];

        return [
            'form_key' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'reason' => ['required', ...FieldRules::oneOf(Waste::REASONS)], 'reason_words' => ['nullable', 'required_if:reason,'.Waste::OTHER, ...FieldRules::shortText(60)],
            'dishes' => $rows, 'dishes.*' => ['array'], 'dishes.*.item_id' => ['nullable', 'uuid'], 'dishes.*.qty' => ['nullable', ...FieldRules::shortText(20)],
            'goods' => $rows, 'goods.*' => ['array'], 'goods.*.item_id' => ['nullable', 'uuid'], 'goods.*.qty' => ['nullable', ...FieldRules::shortText(40)], 'goods.*.unit_id' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        $f = (array) __('rest_waste.fields');

        return $f + ['dishes.*.item_id' => $f['dish'], 'dishes.*.qty' => $f['plates'], 'goods.*.item_id' => $f['thing'], 'goods.*.qty' => $f['qty'], 'goods.*.unit_id' => $f['unit_id']];
    }

    public function messages(): array
    {
        return ['reason_words.required_if' => __('rest_waste.errors.reason_words')];
    }
}
