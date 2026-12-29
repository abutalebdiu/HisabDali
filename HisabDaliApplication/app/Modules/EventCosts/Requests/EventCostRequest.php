<?php

namespace App\Modules\EventCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\EventCosts\Support\CostSettings;
use App\Modules\EventTeams\Models\EventTeamJob;
use App\Modules\Ledger\Support\Money;
use App\Modules\RentRepairs\Requests\RentCostRequest;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;

/** M68.04 The forms of the costs and jobs of an event; the route says which one it is. Added by hand (batch 40). */
class EventCostRequest extends FormRequest
{
    public const PAID = ['all', 'none', 'part'];

    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware) and by Costs.
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'paid_now', 'qty', 'days', 'day', 'back_on', 'agreed', 'rows.*.sum', 'goods.*.qty', 'back.*'];
    }

    protected function textFields(): array
    {
        return ['words', 'who', 'note', 'receipt_no', 'reason', 'rows.*.words', 'rows.*.qty', 'new.*.words', 'new.*.qty', 'list.*.words', 'list.*.qty'];
    }

    public function rules(): array
    {
        $sum = [...FieldRules::money(), 'max:'.CostSettings::get('max_sum')];
        $pay = [
            'form_key' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'paid' => ['required', ...FieldRules::oneOf(self::PAID)], 'paid_now' => ['nullable', 'required_if:paid,part', ...$sum], 'account_id' => ['nullable', 'uuid'],
            'note' => ['nullable', ...FieldRules::shortText(200)], 'receipt_no' => ['nullable', ...FieldRules::shortText(40)], 'photo' => RentCostRequest::photoRules(),
        ];
        $some = ['nullable', 'numeric', 'gt:0', 'max:999999'];
        $words = fn (int $max) => ['nullable', ...FieldRules::shortText($max)];

        return match ($this->form()) {
            'store' => $pay + [
                'event' => ['required', 'uuid'], 'kind' => ['required', ...FieldRules::oneOf(array_keys(Costs::KINDS))], 'words' => $words(120), 'amount' => ['nullable', ...$sum],
                'rows' => ['nullable', 'array', 'max:'.CostSettings::get('bazar_max')], 'rows.*' => ['array'], 'rows.*.words' => $words(120), 'rows.*.qty' => $words(40), 'rows.*.sum' => ['nullable', ...$sum],
                'party_id' => ['nullable', 'uuid'], 'who' => $words(100), 'person_id' => ['nullable', 'uuid'], 'qty' => [...$some, 'decimal:0,2'], 'days' => ['nullable', 'numeric', 'gt:0', 'max:999', 'decimal:0,1'], 'back_on' => ['nullable', ...FieldRules::planDate()],
            ],
            'bill.store' => $pay + ['amount' => ['required', ...$sum]],
            'use.store' => ['form_key' => ['required', 'uuid'], 'event' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'note' => $words(200),
                'goods' => ['required', 'array', 'max:'.CostSettings::get('use_max')], 'goods.*' => ['array'], 'goods.*.item_id' => ['nullable', 'uuid'], 'goods.*.unit_id' => ['nullable', 'uuid'], 'goods.*.qty' => [...$some, 'decimal:0,3']],
            'back' => ['back' => ['required', 'array', 'max:200'], 'back.*' => ['nullable', 'numeric', 'min:0', 'max:999999', 'decimal:0,3']],
            'hire' => ['back' => ['required', 'boolean']],
            'buy.store' => ['list' => ['nullable', 'array', 'max:'.CostSettings::get('buy_max')], 'list.*' => ['array'], 'list.*.words' => $words(80), 'list.*.qty' => $words(40), 'list.*.bought' => ['nullable', 'boolean'],
                'new' => ['nullable', 'array', 'max:'.CostSettings::get('buy_max')], 'new.*' => ['array'], 'new.*.words' => $words(80), 'new.*.qty' => $words(40)],
            'buy.copy' => ['from' => ['required', 'uuid']],
            'jobs.store', 'jobs.update' => ['event' => [$this->form() === 'jobs.store' ? 'required' : 'nullable', 'uuid'], 'team_id' => [$this->form() === 'jobs.store' ? 'required' : 'nullable', 'uuid'], 'words' => $words(120), 'agreed' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.CostSettings::get('max_sum')], 'state' => ['required', ...FieldRules::oneOf(EventTeamJob::STATES)]],
            default => ['reason' => ['required', 'string', 'min:'.VoucherSettings::range('reason')[0], 'max:'.VoucherSettings::range('reason')[1]]],
        };
    }

    /** panel.event_costs.use.store is the form "use.store", panel.event_teams.jobs.store "jobs.store". */
    public function form(): string
    {
        return str_replace(['panel.event_costs.', 'panel.event_teams.'], '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        $f = (array) __('event_costs.fields');

        return $f + ['rows.*.words' => $f['words'], 'rows.*.qty' => $f['row_qty'], 'rows.*.sum' => $f['amount'], 'goods.*.item_id' => $f['item_id'], 'goods.*.qty' => $f['row_qty'], 'goods.*.unit_id' => $f['unit_id'], 'back.*' => $f['back'], 'list.*.words' => $f['words'], 'list.*.qty' => $f['row_qty'], 'new.*.words' => $f['words'], 'new.*.qty' => $f['row_qty']];
    }

    public function messages(): array
    {
        return ['paid_now.required_if' => __('event_costs.errors.paid_now')];
    }

    /** For Costs::write() and Teams::bill(). @return array<string, mixed> */
    public function cost(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $n) => blank($n) ? 0 : Money::toPaisa((string) $n);

        return ['paisa' => $paisa($v['amount'] ?? null), 'rows' => array_map(fn (array $r) => ['words' => $r['words'] ?? null, 'qty' => $r['qty'] ?? null, 'paisa' => $paisa($r['sum'] ?? null)], (array) ($v['rows'] ?? [])),
            'paid_paisa' => match ($v['paid']) {
                'all' => null, 'none' => 0, default => $paisa($v['paid_now'] ?? null)
            }] + $v;
    }

    /** Goods with a quantity, for Uses::take(); the rows keep their numbers for the words of a refusal. @return array<int, array{item_id: ?string, qty: string, unit_id: ?string}> */
    public function goods(): array
    {
        return collect((array) $this->validated('goods'))->filter(fn (array $r) => filled($r['qty'] ?? null) || filled($r['item_id'] ?? null))->map(fn (array $r) => ['item_id' => $r['item_id'] ?? null, 'qty' => (string) ($r['qty'] ?? '0'), 'unit_id' => $r['unit_id'] ?? null])->all();
    }

    /** For Teams::job(). @return array{team_id: ?string, words: ?string, agreed_paisa: ?int, state: string} */
    public function job(): array
    {
        $v = $this->validated();

        return ['team_id' => $v['team_id'] ?? null, 'words' => $v['words'] ?? null, 'agreed_paisa' => blank($v['agreed'] ?? null) ? null : Money::toPaisa((string) $v['agreed']), 'state' => $v['state']];
    }
}
