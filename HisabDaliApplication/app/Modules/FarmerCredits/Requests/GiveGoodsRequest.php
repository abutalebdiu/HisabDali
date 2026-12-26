<?php

namespace App\Modules\FarmerCredits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FarmerCredits\Support\FarmerSettings;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M60.02 Goods on credit for a batch. Empty lines of the form are left out. Added by hand (batch 36). */
class GiveGoodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['carriage', 'paid', 'lines.*.qty', 'lines.*.rate'];
    }

    protected function textFields(): array
    {
        return ['note', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $lines = is_array($this->input('lines')) ? array_filter($this->input('lines'), 'is_array') : [];
        $this->merge([
            'done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on'),
            'lines' => array_filter($lines, fn (array $l) => filled($l['what'] ?? null) || filled($l['qty'] ?? null)),
        ]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'batch_id' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'lines' => ['required', 'array', 'max:'.(int) FarmerSettings::get('lines')],
            'lines.*.what' => ['required', 'string', 'max:80', 'regex:/^[0-9a-f-]{36}:[0-9a-f-]{36}$/'],
            'lines.*.qty' => ['required', ...FieldRules::quantity(), 'gt:0'],
            'lines.*.rate' => ['nullable', ...FieldRules::money()],
            'carriage' => ['nullable', ...FieldRules::moneyOrZero()],
            'paid' => ['nullable', ...FieldRules::moneyOrZero()],
            'payment_account_id' => ['nullable', ...FieldRules::oneOf(array_keys(SalesBook::paymentAccounts(CurrentBusiness::get())))],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
            ...\App\Modules\ExpiryWatch\Support\Knowingly::rules(), // batch 37 (M60.04)
        ];
    }

    public function messages(): array
    {
        return ['lines.required' => __('farmer_credits.errors.lines'), 'batch_id.required' => __('farmer_credits.errors.batch'), 'lines.*.what.required' => __('farmer_credits.errors.goods'), 'lines.*.qty.required' => __('farmer_credits.errors.qty')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('farmer_credits.give.fields'));

        return $f + ['expired_note' => __('expiry_watch.knowingly.note'), 'lines.*.what' => $f['what'], 'lines.*.qty' => $f['qty'], 'lines.*.rate' => $f['rate']];
    }
}
