<?php

namespace App\Modules\AiQuestions\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Cheques\Models\Cheque;
use App\Modules\CoreReports\Support\ExpenseReport;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\CoreReports\Support\SalesReport;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\SellerDashboard\Support\SellerFigures;
use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

/**
 * M36.04 The answers. Every figure is that of the report or page it links
 * to, read by the same service at this moment; the AI has no part in it.
 * The sentence is a text of the language files with the figures put in.
 *
 * An answer: text (the sentence), notes, columns (key => label), rows
 * (key => shown text), links (label, url: where it can be checked); of:
 * how many rows there are when not all are shown.
 *
 * Read only: Questions runs these in a transaction the database itself
 * keeps from writing. The permission was looked at before. Added by hand
 * (batch 16).
 */
final class QuestionAnswers
{
    /**
     * @param  array{party_id?: string, item_id?: string, heading_id?: string, from?: string, to?: string}  $args
     * @return array{text: string, notes: list<string>, columns: array<string, string>, rows: list<array<string, string>>, links: list<array{label: string, url: string}>}
     */
    public static function of(Business $b, User $u, string $tool, array $args): array
    {
        $answer = match ($tool) {
            'party_balance' => self::partyBalance($b, $u, $args['party_id']),
            'receivables' => self::dues($b, DuesBook::RECEIVE),
            'payables' => self::dues($b, DuesBook::PAY),
            'sales' => self::sales($b, $args),
            'purchases' => self::purchases($b, $args),
            'expenses' => self::expenses($b, $args),
            'profit' => self::profit($b, $args),
            'cash_bank' => self::cashBank($b),
            'item_stock' => self::itemStock($b, $args['item_id']),
            'low_stock' => self::lowStock($b),
            'best_sellers' => self::bestSellers($b, $args),
            'due_soon' => self::dueSoon($b, $u),
            'online_orders' => self::onlineOrders($b),
            'online_money' => self::onlineMoney($b),
        };

        $answer['links'] = array_values(array_filter($answer['links'] ?? []));
        $answer += ['notes' => [], 'columns' => [], 'rows' => []];

        if (($answer['of'] ?? 0) > count($answer['rows'])) {
            $answer['notes'][] = (string) __('ai_questions.answer.more');
        }

        return $answer;
    }

    // ---------------------------------------------------------------- dues

    private static function partyBalance(Business $b, User $u, string $partyId): array
    {
        $rows = DuesBook::forParty((string) $b->getKey(), $partyId, self::today());
        $sum = fn (string $side) => array_sum(array_column(array_filter($rows, fn (array $r) => $r['side'] === $side), 'amount'));
        [$receive, $pay] = [$sum(DuesBook::RECEIVE), $sum(DuesBook::PAY)];
        $name = QuestionNames::label($b, 'party', $partyId);

        return [
            'text' => self::say('party_balance.'.match (true) {
                $receive > 0 && $pay > 0 => 'both', $receive > 0 => 'receive', $pay > 0 => 'pay', default => 'none'
            }, ['name' => $name, 'receive' => Money::show($receive), 'pay' => Money::show($pay)]),
            'columns' => self::columns('group', 'side', 'amount', 'oldest'),
            'rows' => array_map(fn (array $r) => [
                'group' => __('dues.groups.'.$r['group']).($r['account_label'] ? ' · '.$r['account_label'] : ''), 'side' => __('dues.sides.'.$r['side']),
                'amount' => Money::show($r['amount']), 'oldest' => $r['oldest'] === null ? '—' : self::day($r['oldest']),
            ], $rows),
            'links' => [ReportAccess::holds($b, $u, 'core.ledger.dues.view') ? self::link('dues', 'panel.dues.show', ['party' => $partyId])
                : (ReportAccess::holds($b, $u, 'core.party.party.view') ? self::link('party', 'panel.parties.show', ['party' => $partyId]) : null)],
        ];
    }

    private static function dues(Business $b, string $side): array
    {
        $list = DuesBook::filter(DuesBook::rows((string) $b->getKey(), self::today()), ['side' => $side]);
        $total = $list['totals'][$side];
        $old = $total['buckets']['91_plus'];

        return [
            'text' => self::say(($side === DuesBook::RECEIVE ? 'receivables.' : 'payables.').($total['amount'] === 0 ? 'none' : 'some'), [
                'amount' => Money::show($total['amount']), 'count' => Display::number($total['parties']),
                'name' => $list['rows'][0]['party_name'] ?? '', 'most' => Money::show($list['rows'][0]['amount'] ?? 0),
            ]),
            'notes' => $old > 0 ? [self::say('dues_old', ['amount' => Money::show($old)])] : [],
            'columns' => self::columns('name', 'group', 'amount', 'oldest'),
            'rows' => array_map(fn (array $r) => [
                'name' => $r['party_name'], 'group' => __('dues.groups.'.$r['group']), 'amount' => Money::show($r['amount']), 'oldest' => $r['oldest'] === null ? '—' : self::day($r['oldest']),
            ], self::top($list['rows'])),
            'of' => count($list['rows']),
            'links' => [self::link('dues_list', 'panel.dues.index', ['side' => $side])],
        ];
    }

    // --------------------------------------------------- sales, purchases, costs, profit

    private static function sales(Business $b, array $args): array
    {
        $party = $args['party_id'] ?? null;
        $item = $args['item_id'] ?? null;
        $totals = self::sold($b, $args, $item === null ? 'voucher' : 'item')['totals'];
        $values = [
            'days' => self::days($args), 'amount' => Money::signed($totals['net']), 'count' => Display::number($totals['count']),
            'name' => $party === null ? '' : QuestionNames::label($b, 'party', $party), 'item' => $item === null ? '' : QuestionNames::label($b, 'item', $item),
        ];
        $text = self::say('sales.'.match (true) {
            $party !== null && $item !== null => 'party_item', $item !== null => 'item', $party !== null => 'party', default => 'all'
        }, $values);
        $filter = array_filter(['party_id' => $party, 'item_id' => $item]);
        $link = self::link('sales', 'panel.reports.sales', self::period($args) + ['group_by' => 'voucher'] + ($filter === [] ? [] : ['filter' => $filter]));

        // What was paid and is left belongs to whole bills, not to one product of them.
        return $item !== null ? ['text' => $text, 'notes' => [self::say('returns_off')], 'links' => [$link]] : [
            'text' => $text, 'notes' => [self::say('returns_off')], 'columns' => self::columns('what', 'amount'),
            'rows' => array_map(fn (string $k) => ['what' => self::say('sales.rows.'.$k), 'amount' => Money::signed($totals[$k])], ['net', 'received', 'due_at_sale']),
            'links' => [$link],
        ];
    }

    private static function bestSellers(Business $b, array $args): array
    {
        $rows = array_values(array_filter(self::sold($b, $args, 'item')['rows'], fn (array $r) => $r['net'] > 0));
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_column($rows, 'key'))->with('baseUnit')->get()->keyBy(fn (Item $i) => (string) $i->id);

        return [
            'text' => self::say('best_sellers.'.($rows === [] ? 'none' : 'some'), ['days' => self::days($args), 'item' => $rows[0]['label'] ?? '', 'amount' => Money::show($rows[0]['net'] ?? 0)]),
            'columns' => self::columns('item', 'qty', 'amount'),
            'rows' => array_map(fn (array $r) => [
                'item' => $r['label'], 'qty' => $items->has($r['key']) ? Fmt::qty($r['qty_base'], $items[$r['key']]->unitSymbol()) : '—', 'amount' => Money::show($r['net']),
            ], self::top($rows)),
            'of' => count($rows),
            'links' => [self::link('sales', 'panel.reports.sales', self::period($args) + ['group_by' => 'item'])],
        ];
    }

    /** @return array{rows: list<array<string, mixed>>, totals: array<string, int>} the sales report's own rows and totals */
    private static function sold(Business $b, array $args, string $by): array
    {
        $rows = SalesReport::voucherRows((string) $b->getKey(), $args['from'], $args['to'], [
            'group_by' => $by, 'party_id' => $args['party_id'] ?? null, 'item_id' => $args['item_id'] ?? null, 'item_type' => null, 'operation_id' => null,
            'settlement' => 'all', 'include_returns' => true, 'hide_reversed' => false,
        ]);

        return SalesReport::grouped((string) $b->getKey(), $rows, $by);
    }

    /** The sum of the purchase list with the same days and supplier. */
    private static function purchases(Business $b, array $args): array
    {
        $party = $args['party_id'] ?? null;
        $total = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->ofType('purchase')->posted()
            ->whereDate('voucher_date', '>=', $args['from'])->whereDate('voucher_date', '<=', $args['to'])->when($party, fn ($q) => $q->where('party_id', $party))
            ->toBase()->selectRaw('count(*) as n, coalesce(sum(total_paisa), 0) as total, coalesce(sum(paid_paisa), 0) as paid')->first();
        $paid = (int) $total->paid;

        return [
            'text' => self::say('purchases.'.($party === null ? 'all' : 'party'), [
                'days' => self::days($args), 'amount' => Money::show((int) $total->total), 'count' => Display::number((int) $total->n), 'name' => $party === null ? '' : QuestionNames::label($b, 'party', $party),
            ]),
            'columns' => self::columns('what', 'amount'),
            'rows' => [
                ['what' => self::say('purchases.rows.total'), 'amount' => Money::show((int) $total->total)],
                ['what' => self::say('purchases.rows.paid'), 'amount' => Money::show($paid)],
                ['what' => self::say('purchases.rows.due'), 'amount' => Money::show(max(0, (int) $total->total - $paid))],
            ],
            'links' => [self::link('purchases', 'panel.purchases.index', ['from' => $args['from'], 'to' => $args['to']] + ($party === null ? [] : ['party' => $party]))],
        ];
    }

    private static function expenses(Business $b, array $args): array
    {
        $bid = (string) $b->getKey();
        $heading = $args['heading_id'] ?? null;
        // The cost of goods sold and the like are only in the wider report.
        $scope = $heading !== null && ! isset(ExpenseReport::accounts($bid, 'running')[$heading]) ? 'all' : 'running';
        $f = ['scope' => $scope, 'group_by' => 'account', 'account_ids' => $heading === null ? [] : [$heading], 'operation_id' => null, 'asset_id' => null, 'party_id' => null];
        $report = ExpenseReport::build($bid, $args['from'], $args['to'], $f);
        $rows = $report['rows'];
        usort($rows, fn (array $x, array $y) => [$y['amount'], $x['label']] <=> [$x['amount'], $y['label']]);

        return [
            'text' => self::say('expenses.'.($heading === null ? 'all' : 'heading'), [
                'days' => self::days($args), 'amount' => Money::signed($report['total']), 'heading' => $heading === null ? '' : QuestionNames::label($b, 'heading', $heading),
            ]),
            'notes' => $heading === null ? [self::say('expenses.running')] : [],
            'columns' => $heading === null ? self::columns('heading', 'amount') : [],
            'rows' => $heading === null ? array_map(fn (array $r) => ['heading' => $r['label'], 'amount' => Money::signed($r['amount'])], self::top($rows)) : [],
            'of' => $heading === null ? count($rows) : 0,
            'links' => [self::link('expenses', 'panel.reports.expense', self::period($args) + ['scope' => $scope, 'group_by' => $heading === null ? 'account' : 'voucher'] + ($heading === null ? [] : ['filter' => ['account_ids' => [$heading]]]))],
        ];
    }

    private static function profit(Business $b, array $args): array
    {
        $t = ProfitService::totals((string) $b->getKey(), $args['from'], $args['to']);

        return [
            'text' => self::say('profit.'.($t['profit'] <=> 0), ['days' => self::days($args), 'amount' => Money::show(abs($t['profit']))]),
            'columns' => self::columns('what', 'amount'),
            'rows' => array_map(fn (string $k) => ['what' => self::say('profit.rows.'.$k), 'amount' => Money::signed($t[$k])], ['income', 'expense', 'profit']),
            'links' => [self::link('profit', 'panel.profit_loss.index', self::period($args))],
        ];
    }

    // ---------------------------------------------------------------- money and stock

    private static function cashBank(Business $b): array
    {
        $overview = MoneyAccounts::overview($b);

        return [
            'text' => self::say('cash_bank', ['amount' => Money::signed($overview['total'])]),
            'columns' => self::columns('account', 'amount'),
            'rows' => array_map(fn (array $r) => ['account' => $r['account']->label(), 'amount' => Money::signed($r['balance'])], array_merge(...array_values($overview['kinds']))),
            'links' => [self::link('money', 'panel.money_accounts.index')],
        ];
    }

    private static function itemStock(Business $b, string $itemId): array
    {
        $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['baseUnit', 'packUnit', 'stockCost'])->findOrFail($itemId);
        $qty = fn (mixed $q) => StockQty::text($item, $q, $b);

        if (! $item->track_stock) {
            return ['text' => self::say('item_stock.none', ['item' => $item->name]), 'links' => []];
        }

        $stores = StockBalance::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->where('qty_base', '!=', 0)->with('store')->get();
        $state = $item->stockState();

        return [
            'text' => self::say('item_stock.'.($state === 'out' ? 'out' : 'has'), ['item' => $item->name, 'qty' => $qty((string) $item->stockQty())]),
            'notes' => $state === 'low' ? [self::say('item_stock.low', ['qty' => $qty((string) $item->low_stock_qty)])] : [],
            'columns' => $stores->count() > 1 ? self::columns('store', 'qty') : [],
            'rows' => $stores->count() > 1 ? $stores->map(fn (StockBalance $s) => ['store' => (string) $s->store?->label(), 'qty' => $qty($s->qty_base)])->all() : [],
            'links' => [self::link('stock_card', 'panel.stock.card', ['item' => $itemId])],
        ];
    }

    /** The products of the "low" and "out" lists of the product page, by the same rules. */
    private static function lowStock(Business $b): array
    {
        $onHand = Item::onHandSql();
        $query = Item::query()->withoutGlobalScope('business')->where('items.business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)
            ->where(fn ($q) => $q->whereRaw("{$onHand} <= 0")->orWhere(fn ($w) => $w->whereNotNull('low_stock_qty')->whereRaw("{$onHand} <= items.low_stock_qty")));
        $count = (clone $query)->count();
        $out = (clone $query)->whereRaw("{$onHand} <= 0")->count();
        $items = $query->with(['baseUnit', 'packUnit', 'stockCost'])->orderByRaw("{$onHand} / NULLIF(items.low_stock_qty, 0) NULLS FIRST")->orderBy('name')->limit(2 * (int) AiQuestionSettings::get('rows'))->get();

        return [
            'text' => self::say('low_stock.'.($count === 0 ? 'none' : 'some'), ['low' => Display::number($count - $out), 'out' => Display::number($out)]),
            'columns' => self::columns('item', 'qty', 'level'),
            'rows' => $items->map(fn (Item $i) => ['item' => $i->name, 'qty' => StockQty::text($i, (string) $i->stockQty(), $b), 'level' => $i->low_stock_qty === null ? '—' : StockQty::text($i, (string) $i->low_stock_qty, $b)])->all(),
            'of' => $count,
            'links' => [$count > $out ? self::link('low_stock', 'panel.items.index', ['filter' => 'low']) : null, $out > 0 ? self::link('out_of_stock', 'panel.items.index', ['filter' => 'out']) : null,
                $count === 0 ? self::link('stock', 'panel.stock.index') : null],
        ];
    }

    // ---------------------------------------------------------------- bills and cheques, selling online

    /** Bills and cheques of the next days and those whose day is over; only the ones the person may see. */
    private static function dueSoon(Business $b, User $u): array
    {
        $until = CarbonImmutable::parse(self::today())->addDays((int) AiQuestionSettings::get('soon_days'))->toDateString();
        $bills = ReportAccess::holds($b, $u, 'core.ledger.bill.view');
        $cheques = ReportAccess::holds($b, $u, 'core.ledger.cheque.view');
        $rows = [];

        foreach ($bills ? RecurringBillRun::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->open()->where('last_date', '<=', $until)->get() : [] as $run) {
            $rows[] = ['kind' => 'bill', 'name' => (string) $run->name, 'on' => $run->last_date->toDateString(), 'paisa' => $run->openPaisa()];
        }
        foreach ($cheques ? Cheque::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->open()->where('cheque_date', '<=', $until)->with('party')->get() : [] as $cheque) {
            $rows[] = ['kind' => $cheque->direction, 'name' => mb_trim(($cheque->party?->name ?? '').' · '.$cheque->cheque_no, ' ·'), 'on' => $cheque->cheque_date->toDateString(), 'paisa' => (int) $cheque->amount_paisa];
        }

        usort($rows, fn (array $x, array $y) => [$x['on'], $x['name']] <=> [$y['on'], $y['name']]);
        $sum = fn (string ...$kinds) => array_sum(array_column(array_filter($rows, fn (array $r) => in_array($r['kind'], $kinds, true)), 'paisa'));
        $unknown = count(array_filter($rows, fn (array $r) => $r['paisa'] === null));

        return [
            'text' => self::say('due_soon.'.($rows === [] ? 'none' : 'some'), [
                'days' => Display::number((int) AiQuestionSettings::get('soon_days')), 'pay' => Money::show($sum('bill', 'issued')), 'receive' => Money::show($sum('received')), 'count' => Display::number(count($rows)),
            ]),
            'notes' => array_values(array_filter([
                $unknown > 0 ? self::say('due_soon.unknown', ['count' => Display::number($unknown)]) : null,
                $bills && $cheques ? null : self::say($bills ? 'due_soon.only_bills' : 'due_soon.only_cheques'),
            ])),
            'columns' => self::columns('kind', 'name', 'on', 'amount'),
            'rows' => array_map(fn (array $r) => [
                'kind' => self::say('due_soon.kinds.'.$r['kind']), 'name' => $r['name'], 'on' => self::day($r['on']), 'amount' => $r['paisa'] === null ? '—' : Money::show($r['paisa']),
            ], array_slice($rows, 0, 4 * (int) AiQuestionSettings::get('rows'))),
            'of' => count($rows),
            'links' => [$bills ? self::link('bills', 'panel.recurring_bills.index') : null, $cheques ? self::link('cheques', 'panel.cheques.pdc') : null],
        ];
    }

    private static function onlineOrders(Business $b): array
    {
        $todo = array_filter(SellerFigures::todo($b));

        return [
            'text' => $todo === [] ? self::say('online_orders.none') : self::say('online_orders.some', ['list' => implode(', ', array_map(fn (string $k, int $n) => __('seller_dashboard.todo.'.$k).' '.Display::number($n), array_keys($todo), $todo))]),
            'columns' => self::columns('what', 'count'),
            'rows' => array_map(fn (string $k, int $n) => ['what' => __('seller_dashboard.todo.'.$k), 'count' => Display::number($n)], array_keys($todo), array_values($todo)),
            'links' => [self::link('online_orders', 'panel.seller_dashboard.index')],
        ];
    }

    private static function onlineMoney(Business $b): array
    {
        $sums = Holds::summary($b);

        return [
            'text' => self::say('online_money.'.($sums['held']['paisa'] + $sums['due']['paisa'] === 0 ? 'none' : 'some'), ['held' => Money::show($sums['held']['paisa']), 'due' => Money::show($sums['due']['paisa'])]),
            'columns' => self::columns('what', 'count', 'amount'),
            'rows' => array_map(fn (string $k) => ['what' => __('online_payment.seller.sums.'.$k), 'count' => Display::number($sums[$k]['n']), 'amount' => Money::show($sums[$k]['paisa'])], array_keys($sums)),
            'links' => [self::link('online_money', 'panel.online_money.index')],
        ];
    }

    // ---------------------------------------------------------------- small helpers

    private static function say(string $key, array $values = []): string
    {
        return (string) __('ai_questions.answers.'.$key, $values);
    }

    /** @return array<string, string> */
    private static function columns(string ...$keys): array
    {
        return array_combine($keys, array_map(fn (string $k) => (string) __('ai_questions.columns.'.$k), $keys));
    }

    /** @return array{label: string, url: string}|null */
    private static function link(string $key, string $route, array $params = []): ?array
    {
        return Route::has($route) ? ['label' => (string) __('ai_questions.links.'.$key), 'url' => route($route, $params)] : null;
    }

    /** @return array{period: string, from: string, to: string} */
    private static function period(array $args): array
    {
        return ['period' => 'custom', 'from' => $args['from'], 'to' => $args['to']];
    }

    private static function days(array $args): string
    {
        return QuestionPeriods::label($args['from'], $args['to']);
    }

    private static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    private static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    private static function top(array $rows): array
    {
        return array_slice($rows, 0, (int) AiQuestionSettings::get('rows'));
    }
}
