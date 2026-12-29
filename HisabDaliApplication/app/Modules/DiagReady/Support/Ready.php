<?php

namespace App\Modules\DiagReady\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Models\DiagBillLine;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagBills\Support\DiagBillSettings;
use App\Modules\DiagReagents\Support\Uses;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M77.05 Where the papers of a test are: not ready, ready, handed over. The
 * only writer of ready_at, handed_at and handed_how of diag_bill_lines. Never
 * what is in the papers, and never who took them: "the patient" or "somebody
 * else with the receipt" is all that is asked. The row of the bill is locked
 * first, as in Bills. The change log has the number of the bill and how many
 * papers, never a test. Added by hand (batch 45).
 */
final class Ready
{
    public const HOW = ['self', 'slip'];

    /** What may stand on the badge of a bill (papers()). */
    public const STATES = ['none', 'waiting', 'part', 'ready', 'handed'];

    // ----------------------------------------------------------------- steps

    /** Papers are ready. @param ?list<string> $lines ids; null = all that are left @throws ChamberException gone, nothing */
    public static function mark(Business $b, DiagBill $given, ?array $lines, string $userId): DiagBill
    {
        return self::step($b, $given, 'ready', $lines, fn (DiagBillLine $l) => $l->ready_at === null, function (DiagBillLine $l) {
            $l->forceFill(['ready_at' => now()])->save();
        });
    }

    /** A slip: these are not ready after all. @param list<string> $lines @throws ChamberException gone, handed, nothing */
    public static function unmark(Business $b, DiagBill $given, array $lines, string $userId): DiagBill
    {
        return self::step($b, $given, 'unready', $lines, function (DiagBillLine $l) {
            $l->handed_at === null || throw self::no('handed');

            return $l->ready_at !== null;
        }, function (DiagBillLine $l) {
            $l->forceFill(['ready_at' => null])->save();
        });
    }

    /**
     * Handed over. Something may be owed: then it is asked once more when the centre wants that (Bills), never refused.
     *
     * @param  ?list<string>  $lines  ids; null = all that is ready
     *
     * @throws ChamberException gone, how, not_ready, nothing, owed (asks)
     */
    public static function hand(Business $b, DiagBill $given, ?array $lines, ?string $how, string $userId, bool $sure = false): DiagBill
    {
        in_array($how, self::HOW, true) || throw self::no('how', [], 'how');

        $bill = self::step($b, $given, 'handed', $lines, function (DiagBillLine $l) use ($lines) {
            if ($l->ready_at === null) {
                return $lines === null ? false : throw self::no('not_ready');
            }

            return $l->handed_at === null;
        }, function (DiagBillLine $l) use ($how) {
            $l->forceFill(['handed_at' => now(), 'handed_how' => $how])->save();
        }, function (DiagBill $bill) use ($b, $sure) {
            $sure || ! self::warns($b) || Bills::owed($bill) <= 0 || throw self::no('owed', ['bill' => $bill->label()], 'sure', true);
        });
        self::papers($bill) !== 'waiting' || throw self::no('not_ready');

        return $bill;
    }

    /** Not handed over after all: on the same day only. @param ?list<string> $lines ids; null = all of today @throws ChamberException gone, old, nothing */
    public static function undoHand(Business $b, DiagBill $given, ?array $lines, string $userId): DiagBill
    {
        return self::step($b, $given, 'back', $lines, function (DiagBillLine $l) use ($lines) {
            if ($l->handed_at !== null && ! self::today($l)) {
                return $lines === null ? false : throw self::no('old');
            }

            return $l->handed_at !== null;
        }, function (DiagBillLine $l) {
            $l->forceFill(['handed_at' => null, 'handed_how' => null])->save();
        });
    }

    /** From the list by test: papers of several bills at once. @param list<string> $lines @return int how many bills @throws ChamberException */
    public static function markMany(Business $b, array $lines, string $userId): int
    {
        $lines = self::ids($lines);
        $bills = $lines === [] ? collect() : DiagBillLine::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', $lines)->get(['id', 'bill_id'])->groupBy('bill_id')->sortKeys();
        $bills->isEmpty() && throw self::no('nothing');

        DB::transaction(function () use ($b, $bills, $userId) {
            foreach ($bills as $id => $rows) {
                self::mark($b, self::bills($b)->findOrFail($id), $rows->pluck('id')->map(strval(...))->all(), $userId);
            }
        });

        return $bills->count();
    }

    // ----------------------------------------------------------------- lists

    /** Bills with papers that are not ready yet, the late ones first. Bills that are taken back and tests that are left out never count. @return Builder<DiagBill> */
    public static function waiting(Business $b): Builder
    {
        return self::bills($b)->open()->whereHas('live', fn ($q) => $q->whereNull('ready_at'))->orderByRaw('diag_bills.ready_by asc nulls last')->orderBy('day')->orderBy('number');
    }

    /** Bills with papers that are ready and not collected, the oldest first. @return Builder<DiagBill> */
    public static function uncollected(Business $b): Builder
    {
        return self::bills($b)->open()->whereHas('live', fn ($q) => $q->whereNotNull('ready_at')->whereNull('handed_at'))->orderBy('day')->orderBy('number');
    }

    /** Bills whose papers were handed over in the last days, the newest first. @return Builder<DiagBill> */
    public static function handed(Business $b): Builder
    {
        $since = now('Asia/Dhaka')->startOfDay()->subDays((int) ReadySettings::get('handed_days') - 1)->utc();

        return self::bills($b)->open()->whereHas('live', fn ($q) => $q->where('handed_at', '>=', $since))->withMax('live', 'handed_at')->orderByDesc('live_max_handed_at')->orderByDesc('number');
    }

    /** For the tabs of the page and the first page of the business. @return array{waiting: int, late: int, ready: int} */
    public static function counts(Business $b): array
    {
        return ['waiting' => self::waiting($b)->reorder()->count(), 'late' => self::waiting($b)->reorder()->where('ready_by', '<', now())->count(), 'ready' => self::uncollected($b)->reorder()->count()];
    }

    /** Papers that are not ready, by test. @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, DiagBillLine>> name of the test => lines, each with its bill */
    public static function byTest(Business $b): \Illuminate\Support\Collection
    {
        return DiagBillLine::query()->withoutGlobalScope('business')->where('diag_bill_lines.business_id', $b->getKey())->on()->whereNull('ready_at')->whereHas('bill', fn ($q) => $q->open())->with('bill')
            ->join('diag_bills as d', 'd.id', '=', 'diag_bill_lines.bill_id')->select('diag_bill_lines.*')->orderByRaw('d.ready_by asc nulls last')->orderBy('d.number')->limit((int) ReadySettings::get('by_test_max'))->get()->groupBy('name');
    }

    // ------------------------------------------------------------------ asks

    public static function find(Business $b, string $id): ?DiagBill
    {
        return Str::isUuid($id) ? self::bills($b)->with('lines')->find($id) : null;
    }

    /** The state of the papers of a bill in one word: none (taken back, or no test left), waiting, part, ready, handed. */
    public static function papers(DiagBill $bill): string
    {
        $on = $bill->isOpen() ? $bill->lines->filter->isOn() : collect();
        $ready = $on->whereNotNull('ready_at')->count();

        return match (true) {
            $on->isEmpty() => 'none',
            $on->whereNull('handed_at')->isEmpty() => 'handed',
            $ready === 0 => 'waiting',
            $ready < $on->count() => 'part',
            default => 'ready',
        };
    }

    /** For the page of a bill. @return array{papers: string, lines: \Illuminate\Support\Collection<int, DiagBillLine>, left: bool, can_hand: bool, today: bool} left: something is not ready; today: something was handed over today */
    public static function ofBill(DiagBill $bill): array
    {
        $on = $bill->isOpen() ? $bill->lines->filter->isOn()->values() : collect();

        return [
            'papers' => self::papers($bill), 'lines' => $on, 'left' => $on->whereNull('ready_at')->isNotEmpty(), 'can_hand' => $on->contains(fn (DiagBillLine $l) => $l->ready_at !== null && $l->handed_at === null),
            'today' => $on->contains(fn (DiagBillLine $l) => $l->handed_at !== null && self::today($l)),
        ];
    }

    /** Is it promised for a time that is over, with papers that are not ready? */
    public static function late(DiagBill $bill): bool
    {
        return $bill->ready_by !== null && $bill->ready_by->isPast() && in_array(self::papers($bill), ['waiting', 'part'], true);
    }

    /** Does the centre want to be asked before papers go while something is owed? The setting is of the bills. */
    public static function warns(Business $b): bool
    {
        return DiagBillSettings::warnsOwed($b);
    }

    // ---------------------------------------------------------------- inside

    /** @return Builder<DiagBill> */
    private static function bills(Business $b): Builder
    {
        return DiagBill::query()->withoutGlobalScope('business')->where('diag_bills.business_id', $b->getKey());
    }

    /**
     * One step on the lines of one bill, with the bill locked.
     *
     * @param  ?list<string>  $lines
     * @param  \Closure(DiagBillLine): bool  $fits  false: it stands so already
     * @param  \Closure(DiagBillLine): void  $do
     * @param  ?\Closure(DiagBill): void  $first  asked once something is to be done
     */
    private static function step(Business $b, DiagBill $given, string $what, ?array $lines, \Closure $fits, \Closure $do, ?\Closure $first = null): DiagBill
    {
        return DB::transaction(function () use ($b, $given, $what, $lines, $fits, $do, $first) {
            $bill = self::bills($b)->whereKey($given->getKey())->lockForUpdate()->first() ?? throw self::no('gone');
            $bill->isOpen() || throw self::no('gone');
            $all = $bill->live()->get()->keyBy(fn (DiagBillLine $l) => (string) $l->getKey());
            $ids = $lines === null ? $all->keys()->all() : self::ids($lines);
            $ids === [] && throw self::no('nothing');
            array_diff($ids, $all->keys()->all()) === [] || throw self::no('gone');
            $todo = $all->only($ids)->filter($fits);

            // Pressed twice, or by two people: it stands already.
            if ($todo->isEmpty()) {
                return $bill->load('lines');
            }

            $first === null || $first($bill);
            $todo->each($do);
            Audit::record('health.diagnostic.papers.'.$what, $bill, summary: __('diag_ready.audit.'.$what, ['bill' => $bill->label('bn'), 'n' => ChamberSettings::num($todo->count(), 'bn')], 'bn'), meta: ['papers' => $todo->count()], business: $b);
            in_array($what, ['ready', 'unready'], true) && self::reagents((string) $bill->getKey());

            return $bill->load('lines');
        });
    }

    /** M77.04 What the tests used leaves the stock, or comes back; whatever goes wrong there never stops the papers. */
    private static function reagents(string $billId): void
    {
        DB::afterCommit(function () use ($billId) {
            try {
                class_exists(Uses::class) && Uses::ready(DiagBill::query()->withoutGlobalScope('business')->findOrFail($billId));
            } catch (Throwable $e) {
                Log::warning('diag_ready.reagents failed', ['bill' => $billId, 'error' => $e::class]);
            }
        });
    }

    private static function today(DiagBillLine $line): bool
    {
        return $line->handed_at->copy()->timezone('Asia/Dhaka')->toDateString() === ChamberSettings::today();
    }

    /** @param array<mixed> $lines @return list<string> */
    private static function ids(array $lines): array
    {
        return array_values(array_unique(array_filter($lines, fn ($id) => is_string($id) && Str::isUuid($id))));
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values = [], string $field = 'papers', bool $asks = false): ChamberException
    {
        return new ChamberException($reason, $values, $field, 'diag_ready', $asks);
    }
}
