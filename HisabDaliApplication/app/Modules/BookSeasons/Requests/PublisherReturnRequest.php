<?php

namespace App\Modules\BookSeasons\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BookSeasons\Support\PublisherReturns;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M66.04 Which goods and how many go back to a publisher. Added by hand (batch 40). */
class PublisherReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['returned_on', 'qty.*'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'supplier' => ['required', 'uuid'],
            'form_key' => ['required', 'uuid'],
            'returned_on' => ['required', ...FieldRules::businessDate()],
            'qty' => ['required', 'array', 'max:3000'],
            'qty.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999'],
            'late_ok' => ['nullable', 'boolean'],
            'over_ok' => ['nullable', 'boolean'],
            'rest' => ['nullable', 'string', Rule::in(PublisherReturns::REST)],
            'account_id' => ['nullable', 'required_if:rest,money', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    /** As PublisherReturns::write() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return ['returned_on' => $v['returned_on'], 'form_key' => strtolower($v['form_key']), 'note' => $v['note'] ?? null, 'late_ok' => (bool) ($v['late_ok'] ?? false), 'over_ok' => (bool) ($v['over_ok'] ?? false), 'rest' => $v['rest'] ?? 'keep', 'account_id' => $v['account_id'] ?? null,
            'qty' => array_filter(array_map(fn ($q) => filled($q) ? Num::parse((string) $q, Num::QTY) : 0, $v['qty']), fn (int $n) => $n > 0)];
    }

    /** A page that was shown after a press has no address of its own: back to the list of his goods. */
    protected function getRedirectUrl(): string
    {
        return route('panel.publisher_returns.create', array_filter(['supplier' => is_string($this->input('supplier')) ? $this->input('supplier') : null]));
    }

    public function attributes(): array
    {
        return (array) __('publisher_returns.fields') + ['qty.*' => __('publisher_returns.fields.qty')];
    }
}
