<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\MessMoney\Models\MessMonth;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M54.05 Finishing a month of a mess: the only writer of mess_months and of
 * the vouchers mess_share. Each member's part is taken off his account on the
 * last day of the month, together exactly the costs, all or none, once. After
 * that the paper shows what was kept then, and the meals, days and costs of
 * the month stay as they are until the month is opened again.
 *
 * Added by hand (batch 33).
 */
final class Months
{
    /** Why a month is opened again: words in mess_money.months.why. */
    public const WHY = ['cost', 'meal', 'member', 'ways', 'other'];

    /** Lines of one voucher; more members than this need a second one. */
    private const LINES = 400;

    /** The keeper lets the vouchers of a month go only while this is set. */
    private static bool $opening = false;

    public static function isClosed(Business $business, string $month): bool
    {
        return self::rows($business)->where('month', $month)->where('state', MessMonth::CLOSED)->exists();
    }

    /** The kept month, or null while it is open. */
    public static function closed(Business $business, string $month): ?MessMonth
    {
        return self::rows($business)->where('month', $month)->where('state', MessMonth::CLOSED)->first();
    }

    /** The newest closed month, the only one that may be opened again. */
    public static function last(Business $business): ?MessMonth
    {
        return self::rows($business)->where('state', MessMonth::CLOSED)->orderByDesc('month')->first();
    }

    /** @return Collection<int, MessMonth> newest first */
    public static function all(Business $business): Collection
    {
        return self::rows($business)->where('state', MessMonth::CLOSED)->with('closer:id,name')->orderByDesc('month')->get()->toBase();
    }

    /** Months with costs that nobody has closed, oldest first. @return list<string> */
    public static function waiting(Business $business, ?string $before = null): array
    {
        $months = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.account_type', 'expense')->where('l.is_closing', false)
            ->when($before !== null, fn ($q) => $q->where('l.entry_date', '<', $before.'-01'))->groupByRaw("to_char(l.entry_date, 'YYYY-MM'), l.account_id")->havingRaw('SUM(l.debit) <> SUM(l.credit)')
            ->selectRaw("to_char(l.entry_date, 'YYYY-MM') as month")->pluck('month')->unique()->sort()->values()->all();

        return array_values(array_diff($months, self::rows($business)->where('state', MessMonth::CLOSED)->pluck('month')->map(fn ($m) => trim((string) $m))->all()));
    }

    /** Refuses a day of a month that is closed. */
    public static function needOpen(Business $business, string $day, string $field = 'day'): void
    {
        $month = substr($day, 0, 7);

        if (self::isClosed($business, $month)) {
            throw new MessException('mess_money.errors.closed', $field, ['month' => self::label($month)]);
        }
    }

    /** "ডিসেম্বর ২০২৬" */
    public static function label(string $month): string
    {
        return __('mess.months.'.(int) substr($month, 5, 2)).' '.Display::digits(substr($month, 0, 4));
    }

    /** A day of the books ("2026-12-31") as people read it. */
    public static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    // ------------------------------------------------------------- closing

    /**
     * What stands in the way: hard ones must go away first, the others need a yes.
     *
     * @param  array<string, mixed>  $book  MonthBook::of()
     * @return list<array{key: string, hard: bool, text: string, url: ?string}>
     */
    public static function hurdles(Business $business, string $month, array $book): array
    {
        $out = [];
        [$from, $until] = Mess::days($month);
        $add = function (string $key, bool $hard, array $values = [], ?string $url = null) use (&$out) {
            $out[] = ['key' => $key, 'hard' => $hard, 'text' => (string) __('mess_money.hurdles.'.$key, $values), 'url' => $url];
        };
        $nobody = array_values(array_filter($book['costs'], fn (array $c) => $c['nobody']));

        Mess::today() < $until && $add('not_over', true, ['day' => self::day($until)]);
        $book['costs'] === [] && $add('no_costs', true);
        ($lock = self::lockedUntil($business)) !== null && $until <= $lock && $add('locked', true, ['day' => self::day($lock)], route('panel.year_close.index'));
        ($before = self::waiting($business, $month)) !== [] && $add('before', true, ['months' => implode(', ', array_map(self::label(...), $before))], route('panel.mess_months.show', $before[0]));
        // A late cost in a month that had none: the months after it were closed without it, so they go open first.
        ($after = self::rows($business)->where('state', MessMonth::CLOSED)->where('month', '>', $month)->orderByDesc('month')->pluck('month')->map(fn ($m) => trim((string) $m))->all()) !== []
            && $add('after', true, ['months' => implode(', ', array_map(self::label(...), $after))], route('panel.mess_months.show', $after[0]));
        $nobody !== [] && $add('nobody', true, ['heads' => implode(', ', array_map(MonthBook::head(...), $nobody))], route('panel.mess_ways.edit'));

        if ($book['open_days'] !== [] && $book['meal_costs'] !== 0) {
            $add('open_days', false, ['n' => Display::number(count($book['open_days'])), 'days' => implode(', ', array_map(fn (string $d) => Display::number((int) substr($d, 8)), array_slice($book['open_days'], 0, 10)))],
                \Illuminate\Support\Facades\Route::has('panel.mess_meals.index') ? route('panel.mess_meals.index', ['day' => $book['open_days'][0]]) : null);
        }
        if (($bills = self::openBills($business, $from, $until))->isNotEmpty()) {
            $add('bills', false, ['names' => $bills->pluck('name')->unique()->implode(', ')], route('panel.recurring_bills.index'));
        }

        return $out;
    }

    /** Regular bills (M13.13) of a time that nobody has paid or put aside. @return Collection<int, RecurringBillRun> */
    public static function openBills(Business $business, string $from, string $until): Collection
    {
        return RecurringBillRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->open()->whereNull('bill_voucher_id')->whereBetween('bill_date', [$from, $until])->orderBy('bill_date')->get()->toBase();
    }

    /** What somebody saw before he said yes; another cost or meal in between makes another one. @param array<string, mixed> $book */
    public static function seen(array $book): string
    {
        return hash('sha256', json_encode(array_map(fn (array $p) => [$p['party_id'], $p['share']], $book['people'])).'|'.json_encode($book['open_days']));
    }

    /**
     * $seen: what seen() said on the page. $anyway: yes to the hurdles that are not hard.
     *
     * @throws MessException
     */
    public static function close(Business $business, string $month, string $seen, bool $anyway, string $userId): MessMonth
    {
        SystemAccounts::ensure($business, Mess::ACCOUNT);
        SystemAccounts::ensure($business, Mess::SHARED);

        return DB::transaction(function () use ($business, $month, $seen, $anyway, $userId) {
            Mess::lock($business);

            if (($done = self::closed($business, $month)) !== null) {
                return $done; // pressed twice
            }

            // Whoever writes a cost on another page waits here, and is told afterwards that the month is closed (MonthGate, batch 51).
            BooksLock::take((string) $business->getKey());

            $book = MonthBook::of($business, $month);
            $hurdles = self::hurdles($business, $month, $book);

            foreach ($hurdles as $h) {
                if ($h['hard'] || ! $anyway) {
                    throw new MessException($h['hard'] ? 'mess_money.errors.hurdle' : 'mess_money.errors.anyway', 'form', ['text' => $h['text']]);
                }
            }
            if (! hash_equals(self::seen($book), $seen)) {
                throw new MessException('mess_money.errors.moved');
            }

            $account = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', Mess::ACCOUNT)->value('id');
            $parts = array_values(array_filter($book['people'], fn (array $p) => $p['share'] !== 0));
            $ids = [];

            foreach (array_chunk($parts, self::LINES) as $chunk) {
                $ids[] = (string) Vouchers::create($business, 'mess_share', ['voucher_date' => Mess::days($month)[1], 'meta' => ['mess_month' => $month]],
                    array_map(fn (array $p) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'party_id' => $p['party_id'], 'amount_paisa' => abs($p['share']), 'side' => $p['share'] > 0 ? 'debit' : 'credit'], $chunk), $userId)->getKey();
            }

            $row = self::rows($business)->where('month', $month)->first() ?? new MessMonth;
            $row->forceFill(['business_id' => $business->getKey(), 'month' => $month, 'state' => MessMonth::CLOSED, 'figures' => $book, 'voucher_ids' => $ids, 'closed_at' => now(), 'closed_by' => $userId])->save();
            Audit::record('home.mess.month.closed', $row, summary: __('mess_money.audit.closed', ['month' => $month], 'bn'), meta: ['month' => $month, 'members' => count($parts), 'anyway' => array_column($hurdles, 'key')], business: $business);
            DB::afterCommit(fn () => MemberNotices::closed($business, $row));

            return $row;
        });
    }

    /** Only the last closed month goes open again; its parts are taken back. */
    public static function open(Business $business, string $month, string $why, string $userId): void
    {
        DB::transaction(function () use ($business, $month, $why, $userId) {
            Mess::lock($business);
            $row = self::last($business);

            if ($row === null || trim($row->month) !== $month) {
                throw new MessException('mess_money.errors.only_last');
            }
            // In a locked time the books would take the parts back on a later day, and two months would be wrong.
            if (($lock = self::lockedUntil($business)) !== null && Mess::days($month)[1] <= $lock) {
                throw new MessException('mess_money.errors.locked', 'form', ['day' => self::day($lock)]);
            }

            self::$opening = true;

            try {
                foreach (Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $row->voucher_ids)->get() as $voucher) {
                    $voucher->isPosted() && Vouchers::reverse($voucher, (string) __('mess_money.reasons.opened', [], 'bn'), $userId);
                }
            } finally {
                self::$opening = false;
            }

            $row->forceFill(['state' => MessMonth::OPEN, 'opened_at' => now(), 'opened_by' => $userId, 'open_why' => $why])->save();
            Audit::record('home.mess.month.opened', $row, summary: __('mess_money.audit.opened', ['month' => $month], 'bn'), meta: ['month' => $month, 'why' => $why], business: $business);
        });
    }

    /** For the keeper: may the vouchers of a month be taken back just now? */
    public static function isOpening(): bool
    {
        return self::$opening;
    }

    /** Have the costs or meals of a closed month changed since, or was a cost written in an older one that is not closed? */
    public static function changed(Business $business, MessMonth $row): bool
    {
        [$from, $until] = Mess::days(trim($row->month));
        $kept = collect($row->figures['costs'])->mapWithKeys(fn (array $c) => [$c['id'] => (int) $c['paisa']])->sortKeys()->all();
        $now = collect(MessBooks::costs($business, $from, $until))->sortKeys()->all();

        return $kept !== $now || self::waiting($business, trim($row->month)) !== [] || (int) $row->figures['units'] !== MonthBook::meals($business, trim($row->month))['units'];
    }

    /** The last day of a year that is closed (M13.20): nothing is written up to it. */
    private static function lockedUntil(Business $business): ?string
    {
        $lock = DB::table('businesses')->where('id', $business->getKey())->value('lock_date');

        return $lock === null ? null : substr((string) $lock, 0, 10);
    }

    private static function rows(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return MessMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
