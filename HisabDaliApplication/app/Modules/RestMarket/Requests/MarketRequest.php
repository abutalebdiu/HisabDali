<?php

namespace App\Modules\RestMarket\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\RestMarket\Support\MarketSettings;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;

/** M82.04 The forms of the market: a new one, the list to buy, taking one back; the route says which. Added by hand (batch 46). */
class MarketRequest extends FormRequest
{
    public const PAID = ['all', 'none', 'part'];

    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware) and by Markets.
        return true;
    }

    protected function numericFields(): array
    {
        return ['day', 'paid_now', 'goods.*.qty', 'goods.*.sum', 'loose.*.sum'];
    }

    protected function textFields(): array
    {
        return ['who', 'bought_by', 'note', 'reason', 'goods.*.name', 'loose.*.words', 'list.*.words', 'list.*.qty', 'new.*.words', 'new.*.qty'];
    }

    public function rules(): array
    {
        $sum = ['nullable', ...FieldRules::money(), 'max:'.MarketSettings::get('max_sum')];
        $words = fn (int $max) => ['nullable', ...FieldRules::shortText($max)];

        return match ($this->form()) {
            'store' => [
                'form_key' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'paid' => ['required', ...FieldRules::oneOf(self::PAID)], 'paid_now' => ['nullable', 'required_if:paid,part', ...$sum], 'account_id' => ['nullable', 'uuid'],
                'goods' => ['nullable', 'array', 'max:'.MarketSettings::get('rows_max')], 'goods.*' => ['array'], 'goods.*.name' => $words(100), 'goods.*.qty' => $words(40), 'goods.*.unit_id' => ['nullable', 'uuid'], 'goods.*.sum' => $sum, 'goods.*.new' => ['nullable', 'boolean'],
                'loose' => ['nullable', 'array', 'max:'.MarketSettings::get('loose_max')], 'loose.*' => ['array'], 'loose.*.words' => $words(100), 'loose.*.sum' => $sum,
                'party_id' => ['nullable', 'uuid'], 'who' => $words(100), 'bought_by' => $words(60), 'note' => $words(200), 'buy' => ['nullable', 'array', 'max:'.MarketSettings::get('buy_max')], 'buy.*' => ['uuid'],
            ],
            'list.store' => [
                'list' => ['nullable', 'array', 'max:'.MarketSettings::get('buy_max')], 'list.*' => ['array'], 'list.*.words' => $words(80), 'list.*.qty' => $words(40), 'list.*.bought' => ['nullable', 'boolean'],
                'new' => ['nullable', 'array', 'max:'.MarketSettings::get('buy_max')], 'new.*' => ['array'], 'new.*.words' => $words(80), 'new.*.qty' => $words(40), 'low' => ['nullable', 'array', 'max:'.MarketSettings::get('buy_max')], 'low.*' => ['uuid'],
            ],
            default => ['reason' => ['required', 'string', 'min:'.VoucherSettings::range('reason')[0], 'max:'.VoucherSettings::range('reason')[1]]],
        };
    }

    /** panel.rest_market.list.store is the form "list.store". */
    public function form(): string
    {
        return str_replace('panel.rest_market.', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        $f = (array) __('rest_market.fields');

        return $f + ['goods.*.name' => $f['name'], 'goods.*.qty' => $f['qty'], 'goods.*.unit_id' => $f['unit_id'], 'goods.*.sum' => $f['sum'], 'loose.*.words' => $f['words'], 'loose.*.sum' => $f['sum'], 'list.*.words' => $f['name'], 'list.*.qty' => $f['qty'], 'new.*.words' => $f['name'], 'new.*.qty' => $f['qty']];
    }

    public function messages(): array
    {
        return ['paid_now.required_if' => __('rest_market.errors.paid_now')];
    }

    /** For Markets::write(). @return array<string, mixed> */
    public function market(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $n) => blank($n) ? 0 : Money::toPaisa((string) $n);

        return ['goods' => array_map(fn (array $r) => ['paisa' => $paisa($r['sum'] ?? null)] + $r, (array) ($v['goods'] ?? [])), 'loose' => array_map(fn (array $r) => ['paisa' => $paisa($r['sum'] ?? null)] + $r, (array) ($v['loose'] ?? [])),
            'paid_paisa' => match ($v['paid']) {
                'all' => null, 'none' => 0, default => $paisa($v['paid_now'] ?? null)
            }] + $v;
    }
}
