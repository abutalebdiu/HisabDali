<?php

namespace App\Modules\YearClose\Support;

use App\Models\Business;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\Cashbook\Models\CashCount;
use App\Modules\Cheques\Models\Cheque;
use App\Modules\BankRecon\Models\BankRecon;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Pos\Models\PosShift;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Sync\Models\SyncConflict;
use App\Modules\Sync\Models\SyncFailure;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M13.20 What is looked at before a year is closed. Added by hand (batch 21).
 *
 *  must: has to be right, else the year cannot be closed
 *    over       the last day has passed (Asia/Dhaka)
 *    balanced   debit and credit of all entries up to the last day are equal
 *    earlier    no income or expense of an earlier year is still open
 *    shifts     no POS shift that began in the year is still open
 *    pay_runs   no salary sheet of the year waits for its approval
 *
 *  look: only shown when there is something; the owner ticks each as seen
 *    cash_count, cash_differs   a cash account not counted, or counted with a difference that was not written
 *    bank                       a bank or mobile account without a finished statement up to the last day
 *    cheques                    cheques not cleared yet
 *    bills                      bills of the year not paid
 *    negative                   a money account below zero on the last day
 *    stock                      goods on the books and no count around the last day
 *    depreciation               a period of the year whose depreciation is not written (M33.05, batch 25)
 *    ai_drafts                  entries the AI drafted and nobody saved
 *    phones                     entries of a phone that wait to be matched or are stuck
 */
final class YearChecks
{
    /**
     * @param  array{name: string, starts_on: string, ends_on: string}  $year
     * @return array{must: array<string, array{ok: bool, text: string, names: list<string>, link: ?array{route: string, key: string, params: array<string, string>}}>,
     *               look: array<string, array{text: string, count: int, names: list<string>, link: ?array{route: string, key: string, params: array<string, string>}}>, ready: bool}
     */
    public static function run(Business $business, array $year, ?Collection $balances = null): array
    {
        $id = (string) $business->getKey();
        $balances ??= YearBooks::balances($id, $year['ends_on']);
        $must = [];

        $over = $year['ends_on'] < YearBooks::today();
        $must['over'] = self::must('over', $over, ['date' => self::day($year['ends_on'])]);

        $equal = (int) $balances->sum('debit') === (int) $balances->sum('credit');
        $must['balanced'] = self::must('balanced', $equal, [], [], ['panel.trial_balance.index', 'core.ledger.account.view', ['as_of' => min($year['ends_on'], YearBooks::today())]]);

        $must['earlier'] = self::must('earlier', ! YearBooks::openBefore($id, $year['starts_on']), []);

        $shifts = PosShift::query()->withoutGlobalScope('business')->where('business_id', $id)->where('status', PosShift::OPEN)
            ->where('opened_at', '<', self::after($year['ends_on']))->orderBy('opened_at')->pluck('number')->all();
        $must['shifts'] = self::must('shifts', $shifts === [], ['count' => self::n(count($shifts))], $shifts, ['panel.pos_shifts.index', 'commerce.pos.shift.view', []]);

        $runs = PayRun::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('state', [PayRun::DRAFT, PayRun::CHECKED])
            ->whereBetween('month', [substr($year['starts_on'], 0, 7), substr($year['ends_on'], 0, 7)])->with('bonus')->orderBy('month')->get()->map(fn (PayRun $r) => (string) $r->title())->all();
        $must['pay_runs'] = self::must('pay_runs', $runs === [], ['count' => self::n(count($runs))], $runs, ['panel.payroll.index', 'hr.salary.view', []]);

        // Batch 33 (M54.05): after the year is closed the parts of the members could not be written any more.
        if (\App\Modules\Mess\Support\Mess::on($business)) {
            $months = \App\Modules\MessMoney\Support\Months::waiting($business, CarbonImmutable::parse($year['ends_on'])->addDay()->format('Y-m'));
            $must['mess_months'] = self::must('mess_months', $months === [], ['count' => self::n(count($months))], array_map(\App\Modules\MessMoney\Support\Months::label(...), $months), ['panel.mess_months.index', 'home.mess.account.view', []]);
        }

        return ['must' => $must, 'look' => self::look($id, $year, $balances), 'ready' => collect($must)->every('ok')];
    }

    /** @return array<string, array<string, mixed>> only those with something to look at */
    private static function look(string $id, array $year, Collection $balances): array
    {
        $end = $year['ends_on'];
        $look = [];
        $add = function (string $key, array $names, ?array $link, ?int $count = null) use (&$look) {
            if (($count ??= count($names)) > 0) {
                $look[$key] = ['text' => (string) __('year_close.look.'.$key, ['count' => self::n($count)]), 'count' => $count, 'names' => self::some($names), 'link' => self::link($link)];
            }
        };

        // Cash: counted some days around the last day?
        $cash = $balances->filter(fn ($a) => $a->is_payment_account && $a->subtype === 'cash' && $a->net !== 0);
        [$before, $after] = YearCloseSettings::pair('cash_count_days');
        $counts = $cash->isEmpty() ? collect() : CashCount::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('account_id', $cash->pluck('id')->all())
            ->where('status', '<>', CashCount::REVERSED)->whereBetween('counted_on', self::around($end, $before, $after))->orderBy('created_at')->get()->keyBy(fn (CashCount $c) => (string) $c->account_id);
        $add('cash_count', $cash->reject(fn ($a) => $counts->has($a->id))->map(fn ($a) => self::account($a))->values()->all(), ['panel.cash_counts.index', 'core.ledger.ledger.view', []]);
        $add('cash_differs', $cash->filter(fn ($a) => $counts->get($a->id)?->status === CashCount::RECORDED)->map(fn ($a) => self::account($a))->values()->all(), ['panel.cash_counts.index', 'core.ledger.ledger.view', []]);

        // Bank and mobile accounts used in the year: a finished statement that reaches the last day?
        $used = DB::table('ledger_lines')->where('business_id', $id)->whereBetween('entry_date', [$year['starts_on'], $end])->distinct()->pluck('account_id')->map(fn ($v) => (string) $v)->flip();
        $banks = $balances->filter(fn ($a) => $a->is_payment_account && $a->subtype !== 'cash' && $used->has($a->id));
        $done = $banks->isEmpty() ? [] : BankRecon::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('account_id', $banks->pluck('id')->all())
            ->where('state', BankRecon::DONE)->where('ends_on', '>=', $end)->pluck('account_id')->map(fn ($v) => (string) $v)->all();
        $add('bank', $banks->reject(fn ($a) => in_array($a->id, $done, true))->map(fn ($a) => self::account($a))->values()->all(), ['panel.bank_recon.index', 'core.ledger.bank_recon.view', []]);

        $cheques = Cheque::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('status', Cheque::OPEN)->where('entry_date', '<=', $end)->orderBy('cheque_date')->pluck('cheque_no')
            ->map(fn ($no) => Display::digits((string) $no))->all();
        $add('cheques', $cheques, ['panel.cheques.index', 'core.ledger.cheque.view', []]);

        $bills = RecurringBillRun::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('status', [RecurringBillRun::DUE, RecurringBillRun::OVERDUE])
            ->where('bill_date', '<=', $end)->orderBy('bill_date')->pluck('name')->all();
        $add('bills', array_values(array_unique($bills)), ['panel.recurring_bills.index', 'core.ledger.bill.view', []], count($bills));

        $add('negative', $balances->filter(fn ($a) => $a->is_payment_account && $a->net < 0)->map(fn ($a) => self::account($a))->values()->all(), ['panel.money_accounts.index', 'core.ledger.ledger.view', []]);

        [$before, $after] = YearCloseSettings::pair('stock_count_days');
        $goods = $balances->filter(fn ($a) => $a->subtype === 'inventory' && $a->net !== 0);
        $counted = $goods->isNotEmpty() && StockEntry::query()->withoutGlobalScope('business')->where('business_id', $id)->where('kind', 'count')->where('status', StockEntry::POSTED)
            ->whereBetween('entry_date', self::around($end, $before, $after))->exists();
        $add('stock', $counted ? [] : $goods->map(fn ($a) => self::account($a))->values()->all(), ['panel.stock.index', 'core.inventory.stock.view', []]);

        // Batch 25 (M33.05).
        $add('depreciation', \App\Modules\Depreciation\Support\YearLook::names($id, $end), ['panel.depreciation.runs.index', 'core.asset.depreciation.view', []]);

        $drafts = AiDraft::query()->withoutGlobalScope('business')->where('business_id', $id)->where('status', AiDraft::DRAFTED)
            ->whereBetween('created_at', [self::start($year['starts_on']), self::after($end)])->count();
        $add('ai_drafts', [], null, $drafts);

        // Of any day: what waits may well be of this year, and is written once it is settled.
        $waiting = SyncConflict::query()->withoutGlobalScope('business')->where('business_id', $id)->where('status', SyncConflict::OPEN)->where('entity', 'voucher')->count()
            + SyncFailure::query()->withoutGlobalScope('business')->where('business_id', $id)->open()->whereIn('entity', ['voucher', 'activity', 'harvest'])->count();
        $add('phones', [], ['panel.sync_conflicts.index', 'core.business.profile.view', []], $waiting);

        return $look;
    }

    // ------------------------------------------------------------------ small helpers

    /** @param list<string> $names */
    private static function must(string $key, bool $ok, array $fill, array $names = [], ?array $link = null): array
    {
        return ['ok' => $ok, 'text' => (string) __('year_close.must.'.$key.'.'.($ok ? 'ok' : 'no'), $fill), 'names' => $ok ? [] : self::some($names), 'link' => $ok ? null : self::link($link)];
    }

    /** @return array{route: string, key: string, params: array<string, string>}|null */
    private static function link(?array $link): ?array
    {
        return $link === null ? null : ['route' => $link[0], 'key' => $link[1], 'params' => $link[2]];
    }

    /** @param list<string> $names @return list<string> */
    private static function some(array $names): array
    {
        return array_slice(array_values($names), 0, max(1, (int) YearCloseSettings::get('named')));
    }

    private static function account(object $a): string
    {
        return $a->name;
    }

    /** @return array{0: string, 1: string} */
    private static function around(string $day, int $before, int $after): array
    {
        $d = CarbonImmutable::parse($day);

        return [$d->subDays($before)->toDateString(), $d->addDays($after)->toDateString()];
    }

    /** The first moment of a day in Dhaka, as the database keeps moments. */
    private static function start(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, 'Asia/Dhaka')->startOfDay()->setTimezone(config('app.timezone'));
    }

    private static function after(string $day): CarbonImmutable
    {
        return self::start(CarbonImmutable::parse($day)->addDay()->toDateString());
    }

    private static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    private static function n(int $count): string
    {
        return Display::number($count);
    }
}
