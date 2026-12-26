<?php

namespace App\Modules\SiteCredits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BuildGoods\Support\BuildSettings;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M64.02 Goods for a site. Empty lines of the form are left out. Added by hand (batch 38). */
class SiteGoodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['paid', 'lines.*.qty', 'lines.*.rate', 'lines.*.buy'];
    }

    protected function textFields(): array
    {
        return ['note', 'override_reason', 'over'];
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
            'done_on' => ['required', ...FieldRules::businessDate()],
            'lines' => ['required', 'array', 'max:'.(int) BuildSettings::get('lines')],
            'lines.*.what' => ['required', 'string', 'max:80', 'regex:/^[0-9a-f-]{36}:[0-9a-f-]{36}$/'],
            'lines.*.qty' => ['required', ...FieldRules::quantity()],
            'lines.*.rate' => ['nullable', ...FieldRules::money()],
            'paid' => ['nullable', ...FieldRules::moneyOrZero()],
            'payment_account_id' => ['nullable', ...FieldRules::oneOf(array_keys(SalesBook::paymentAccounts(CurrentBusiness::get())))],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
            'over' => Access::allows('commerce.hardware.site.manage') ? ['nullable', 'min:3', ...FieldRules::shortText(200)] : ['exclude'],
        ];
    }

    public function messages(): array
    {
        return ['lines.required' => __('build_goods.errors.lines'), 'lines.*.what.required' => __('build_goods.errors.goods'), 'lines.*.what.regex' => __('build_goods.errors.goods'), 'lines.*.qty.required' => __('site_credits.errors.qty')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('site_credits.give.fields'));

        return $f + ['lines.*.what' => $f['what'], 'lines.*.qty' => $f['qty'], 'lines.*.rate' => $f['rate'], 'lines.*.buy' => $f['buy']];
    }
}
