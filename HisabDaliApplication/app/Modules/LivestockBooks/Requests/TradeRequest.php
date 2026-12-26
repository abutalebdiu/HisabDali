<?php

namespace App\Modules\LivestockBooks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M30.02 One buying, selling, eating at home or giving away. Empty rows are
 * dropped before the rules. The price is typed, or worked out from a rate
 * (per kilo when a weight is there, else per head). A new name is only for
 * those who may add parties. Added by hand (batch 25).
 */
class TradeRequest extends FormRequest
{
    public const PARTY_KEY = 'core.party.party.create';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.heads', 'lines.*.qty', 'lines.*.rate', 'lines.*.amount', 'paid', 'commission', 'transport'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'note', 'wait_reason', 'lines.*.name', 'lines.*.kind_name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on'),
            // The number of the row stays, so that a message stands at its own row.
            'lines' => array_filter((array) $this->input('lines', []), fn ($row) => is_array($row) && array_filter(['heads', 'qty', 'rate', 'amount', 'kind_name'], fn (string $k) => filled($row[$k] ?? null)) !== []),
        ]);
    }

    public function rules(): array
    {
        $kind = $this->input('kind');
        $money = in_array($kind, [LivestockTrade::BUY, LivestockTrade::SALE], true);
        $priced = $kind !== LivestockTrade::GIVE;
        $heads = $this->input('what') === LivestockTradeLine::HEADS;

        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(LivestockTrade::KINDS)],
            'of' => ['nullable', 'string', 'max:40'],
            'what' => ['required', ...FieldRules::oneOf([LivestockTradeLine::HEADS, ...array_keys((array) LivestockBooksSettings::get('produce'))])],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'counted' => ['nullable', 'boolean'],
            'lines' => ['nullable', 'array', 'max:'.(int) LivestockBooksSettings::get('fish_rows_max')],
            'lines.*.kind_id' => ['nullable', 'uuid'],
            'lines.*.kind_name' => ['nullable', ...FieldRules::shortText(60)],
            'lines.*.name' => $this->input('what') === 'other' ? ['required', ...FieldRules::shortText(80)] : ['exclude'],
            'lines.*.unit' => $this->input('what') === 'other' ? ['required', ...FieldRules::oneOf((array) LivestockBooksSettings::get('units'))] : ['exclude'],
            'lines.*.heads' => $heads ? ['nullable', 'integer', 'min:1', 'max:'.(int) LivestockBooksSettings::get('heads_max')] : ['exclude'],
            'lines.*.qty' => ['nullable', ...FieldRules::quantity(), 'gt:0', 'max:9999999'],
            'lines.*.rate' => $priced ? ['nullable', ...FieldRules::money()] : ['exclude'],
            'lines.*.amount' => $priced ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'party_name' => Access::allows(self::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'pay' => $money ? ['required', ...FieldRules::oneOf(['now', 'part', 'due'])] : ['exclude'],
            'paid' => $money && $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => $money ? ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
            'commission' => $kind === LivestockTrade::SALE ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'transport' => $money ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'wait_ok' => ['nullable', 'boolean'],
            'kept' => $this->input('of') === 'all-milk' ? ['nullable', 'boolean'] : ['exclude'], // batch 36
            'wait_reason' => ['nullable', ...FieldRules::shortText(200)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $kinds = [];

            foreach ((array) $this->input('lines', []) as $i => $line) {
                $by = self::byRate($line);
                $amount = filled($line['amount'] ?? null) ? Money::toPaisa((string) $line['amount']) : null;

                // A few poisha of rounding are no mistake; a taka is.
                if ($by !== null && $amount !== null && abs($by - $amount) >= 100) {
                    $validator->errors()->add('lines.'.$i.'.amount', __('livestock_books.errors.rate_total', ['total' => Money::show($by)]));
                }

                $kind = ($line['kind_id'] ?? '') ?: mb_strtolower(trim((string) ($line['kind_name'] ?? '')));

                if ($kind !== '' && in_array($kind, $kinds, true)) {
                    $validator->errors()->add('lines.'.$i.'.kind_id', __('livestock_books.errors.same_kind'));
                }

                $kinds[] = $kind;
            }
        }];
    }

    /** Rate x weight, or rate x heads without a weight (one animal is one); null without a rate. @param array<string, mixed> $line */
    public static function byRate(array $line): ?int
    {
        if (blank($line['rate'] ?? null)) {
            return null;
        }

        $qty = filled($line['qty'] ?? null) ? $line['qty'] : (filled($line['heads'] ?? null) ? $line['heads'] : 1);

        return Num::mulDiv(Num::parse((string) $qty, Num::QTY), Money::toPaisa((string) $line['rate']), 1000);
    }

    /** @return array<string, mixed> as Trades::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => blank($taka) ? 0 : Money::toPaisa((string) $taka);

        return [
            'form_key' => strtolower((string) $v['form_key']), 'kind' => (string) $v['kind'], 'what' => (string) $v['what'], 'done_on' => (string) $v['done_on'], 'counted' => (bool) ($v['counted'] ?? false),
            'lines' => array_map(fn (array $l) => [
                'kind_id' => ($l['kind_id'] ?? '') ?: null, 'kind_name' => ($l['kind_name'] ?? '') ?: null, 'name' => ($l['name'] ?? '') ?: null, 'unit' => ($l['unit'] ?? '') ?: null, 'heads' => (int) ($l['heads'] ?? 0),
                'qty' => blank($l['qty'] ?? null) ? null : (string) $l['qty'], 'amount_paisa' => blank($l['amount'] ?? null) ? (int) self::byRate($l) : $paisa($l['amount']),
            ], (array) ($v['lines'] ?? [])),
            'party_id' => ($v['party_id'] ?? '') ?: null, 'party_name' => $v['party_name'] ?? null, 'pay' => $v['pay'] ?? 'now', 'paid_paisa' => $paisa($v['paid'] ?? null), 'payment_account_id' => ($v['payment_account_id'] ?? '') ?: null,
            'commission_paisa' => $paisa($v['commission'] ?? null), 'transport_paisa' => $paisa($v['transport'] ?? null), 'wait_ok' => (bool) ($v['wait_ok'] ?? false), 'kept' => (bool) ($v['kept'] ?? false), 'wait_reason' => ($v['wait_reason'] ?? '') ?: null, 'note' => ($v['note'] ?? '') ?: null,
        ];
    }

    public function attributes(): array
    {
        $f = (array) __('livestock_books.fields');

        return $f + ['lines.*.heads' => $f['heads'], 'lines.*.qty' => $f['qty'], 'lines.*.rate' => $f['rate'], 'lines.*.amount' => $f['amount'], 'lines.*.name' => $f['name'], 'lines.*.unit' => $f['unit'], 'lines.*.kind_id' => $f['kind_id'], 'lines.*.kind_name' => $f['kind_name']];
    }
}
