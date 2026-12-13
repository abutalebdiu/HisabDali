<?php

namespace App\Modules\AiDrafts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Support\FieldRules;

/**
 * The draft card as the user changed it (FR-M36.02-15 to -19): only the
 * shape is checked here; EntryDrafts / DraftForm check every value against
 * the business's own records and say which field stops the save. Number
 * boxes may hold Bangla digits (DraftForm::clean turns them into English).
 */
class AiDraftCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['discount'];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return ['new_party_name', 'notes', 'supplier_memo_no', 'receipt_no'];
    }

    public function rules(): array
    {
        return [
            'voucher_date' => ['nullable', 'string', 'max:10'],
            'party_id' => ['nullable', 'uuid'],
            'new_party_name' => ['nullable', ...FieldRules::shortText(100)],
            'lines' => ['nullable', 'array', 'max:20'],
            'lines.*.item_id' => ['nullable', 'uuid'],
            'lines.*.account_id' => ['nullable', 'uuid'],
            'lines.*.unit_id' => ['nullable', 'uuid'],
            'lines.*.unit_key' => ['nullable', 'string', 'max:20'],
            'lines.*.qty' => ['nullable', 'string', 'max:20'],
            'lines.*.rate' => ['nullable', 'string', 'max:20'],
            'lines.*.amount' => ['nullable', 'string', 'max:20'],
            'discount' => ['nullable', 'string', 'max:20'],
            'payment_state' => ['nullable', ...FieldRules::oneOf(['full', 'partial', 'none'])],
            'payments' => ['nullable', 'array', 'max:'.(int) AiDraftSettings::get('max_lines.payments')],
            'payments.*.account_id' => ['nullable', 'uuid'],
            'payments.*.amount' => ['nullable', 'string', 'max:20'],
            'operation_id' => ['nullable', 'uuid'],
            'asset_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', ...FieldRules::longText(200)],
            'supplier_memo_no' => ['nullable', ...FieldRules::shortText(40)],
            'receipt_no' => ['nullable', ...FieldRules::shortText(40)],
            'checks_seen' => ['nullable', 'boolean'],
            'add_line' => ['nullable'],
            'add_payment' => ['nullable'],
        ];
    }

    public function attributes(): array
    {
        return [
            'voucher_date' => __('ai_drafts.fields.voucher_date'),
            'new_party_name' => __('ai_drafts.fields.new_party_name'),
            'notes' => __('ai_drafts.fields.notes'),
        ];
    }

    /** The card's values without the buttons' own fields. */
    public function values(): array
    {
        return $this->safe()->except(['checks_seen', 'add_line', 'add_payment']);
    }
}
