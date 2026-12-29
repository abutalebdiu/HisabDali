<?php

namespace App\Modules\DiagBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Models\DiagBillLine;
use App\Modules\DiagBills\Models\DiagBillMoney;
use App\Modules\DiagPatients\Support\BillPatients;
use App\Modules\DiagReferrers\Support\Referrers;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M77.02 Bills of a diagnostic centre. The only writer of diag_bills,
 * diag_bill_lines (but ready_at and handed_at: App\Modules\DiagReady) and
 * diag_bill_money. Money stands in the books on the day it is taken or given
 * back (diag_receipt, diag_refund); what is owed is worked out from the bill,
 * never stored, and is no debt in the books. Vouchers and the change log say
 * "bill 123" and nothing of a name, a test or a sum. Every step locks the
 * centre first (ChamberSettings::lock), then the bill. Added by hand
 * (batch 45).
 */
final class Bills
{
    public const VOUCHERS = ['diag_receipt', 'diag_refund'];

    /** Why money is taken back out of the books: a fixed list, its words go into the books. */
    public const UNDO = ['wrong_sum', 'wrong_bill', 'wrong_day', 'wrong_account', 'other'];

    /**
     * A bill: its tests, less, and money ahead or whole, in one press. A form sent twice (form_key) writes one bill.
     * less and paid in paisa; less_percent counts when there is no less; whole = all of it is paid now; ready_by
     * "Y-m-d H:i" in Dhaka, null = by the hours of the tests.
     *
     * @param  array{tests: list<string>, day?: ?string, less?: ?int, less_percent?: float|int|string|null, less_why?: ?string, whole?: bool, paid?: ?int, account_id?: ?string, ready_by?: ?string, patient_id?: ?string, referrer_id?: ?string, form_key: string}  $data
     * @param  bool  $mayLess  may let go as much as he likes (bill.manage); else only the percent the owner set
     *
     * @throws ChamberException|VoucherException|PostingException no_tests, many_tests, test, no_price, day_later, less_over, less_why, less_much, paid_over, account, patient, referrer
     */
    public static function write(Business $business, array $data, string $userId, bool $mayLess = false): DiagBill
    {
        return DB::transaction(function () use ($business, $data, $userId, $mayLess) {
            ChamberSettings::lock($business);

            if (($before = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $before;
            }

            $day = $data['day'] ?? ChamberSettings::today();
            $day > ChamberSettings::today() && throw self::no('day_later', [], 'day');
            $tests = self::tests($business, array_values(array_unique($data['tests'])));
            $prices = Tests::pricesOn($business, $day);
            $sums = $tests->map(fn (DiagTest $t) => ($prices[(string) $t->getKey()] ?? throw self::no('no_price', ['test' => $t->name], 'tests'))->amount_paisa)->values()->all();
            $gross = array_sum($sums);
            $less = isset($data['less']) ? (int) $data['less'] : self::percent($gross, $data['less_percent'] ?? null);
            $why = self::lessWhy($business, $gross, $less, $data['less_why'] ?? null, $mayLess);
            $net = $gross - $less;
            $paid = ($data['whole'] ?? false) ? $net : (int) ($data['paid'] ?? 0);
            ($paid < 0 || $paid > $net) && throw self::no('paid_over', ['sum' => Money::show($net)], 'paid');

            $bill = (new DiagBill)->forceFill([
                'business_id' => $business->getKey(), 'number' => 1 + (int) self::query($business)->max('number'), 'day' => $day,
                'patient_id' => self::patient($business, $data['patient_id'] ?? null, $day), 'referrer_id' => self::referrer($business, $data['referrer_id'] ?? null),
                'gross_paisa' => $gross, 'less_paisa' => $less, 'less_why' => $why, 'net_paisa' => $net,
                'ready_by' => self::readyBy($day, $data['ready_by'] ?? null, $tests), 'form_key' => $data['form_key'], 'created_by' => $userId,
            ]);
            $bill->save();
            $shares = self::shares($sums, $less);

            foreach ($tests->values() as $i => $test) {
                (new DiagBillLine)->forceFill(['business_id' => $business->getKey(), 'bill_id' => $bill->getKey(), 'test_id' => $test->getKey(), 'sort' => $i, 'name' => $test->name, 'price_paisa' => $sums[$i], 'less_paisa' => $shares[$i]])->save();
            }

            self::log('written', $bill, ['less' => $less > 0]);
            $paid > 0 && self::money($business, $bill, DiagBillMoney::IN, $paid, $day, $data['account_id'] ?? null, $data['form_key'], $userId);

            return $bill;
        });
    }

    /** The rest or a part of it. @param array{paisa?: ?int, account_id?: ?string, day?: ?string, form_key: string} $data paisa: null = all that is owed @throws ChamberException|VoucherException|PostingException cancelled, day_later, day_before, nothing, paid_over, account */
    public static function take(DiagBill $given, array $data, string $userId): DiagBillMoney
    {
        return self::step($given, function (Business $business, DiagBill $bill) use ($data, $userId) {
            if (($done = self::done($business, $data['form_key'])) !== null) {
                return $done;
            }

            $bill->isOpen() || throw self::no('cancelled');
            $owed = self::owed($bill);
            $paisa = $data['paisa'] ?? $owed;
            $owed === 0 && throw self::no('nothing');
            ($paisa < 1 || $paisa > $owed) && throw self::no('paid_over', ['sum' => Money::show($owed)], 'paid');

            return self::money($business, $bill, DiagBillMoney::IN, $paisa, self::moneyDay($bill, $data['day'] ?? null), $data['account_id'] ?? null, $data['form_key'], $userId);
        });
    }

    /**
     * The whole discount of the bill is put right later. More than is still
     * owed: what was paid too much goes back in the same press, when an
     * account is named; else it is refused.
     *
     * @param  array{less: int, why?: ?string, account_id?: ?string, form_key: string}  $data  less: all of it in paisa, not what comes on top
     *
     * @throws ChamberException|VoucherException|PostingException cancelled, less_over, less_why, less_much, less_down, less_paid
     */
    public static function less(DiagBill $given, array $data, string $userId, bool $mayLess = false): DiagBill
    {
        return self::step($given, function (Business $business, DiagBill $bill) use ($data, $userId, $mayLess) {
            if (self::done($business, $data['form_key']) !== null) {
                return $bill;
            }

            $bill->isOpen() || throw self::no('cancelled');
            $less = (int) $data['less'];
            // Less discount than was said: only who may change a bill.
            $less < $bill->less_paisa && ! $mayLess && throw self::no('less_down', [], 'less');
            $why = self::lessWhy($business, $bill->gross_paisa, $less, $data['why'] ?? $bill->less_why, $mayLess);

            if ($less === $bill->less_paisa) {
                return $bill;
            }

            $over = max(0, self::paid($bill) - ($bill->gross_paisa - $less));
            $over > 0 && ! $mayLess && throw self::no('less_paid', ['sum' => Money::show($over)], 'less');
            $over > 0 && blank($data['account_id'] ?? null) && throw self::no('less_paid', ['sum' => Money::show($over)], 'account_id');
            $lines = $bill->live()->get();
            $shares = self::shares($lines->pluck('price_paisa')->all(), $less);
            $lines->values()->each(fn (DiagBillLine $l, int $i) => $l->forceFill(['less_paisa' => $shares[$i]])->save());
            $bill->forceFill(['less_paisa' => $less, 'less_why' => $why, 'net_paisa' => $bill->gross_paisa - $less])->save();
            self::log('less', $bill);
            $over > 0 && self::money($business, $bill, DiagBillMoney::BACK, $over, ChamberSettings::today(), $data['account_id'], $data['form_key'], $userId);

            return $bill;
        });
    }

    /**
     * A test that is not done after all: its price and its share of the
     * discount go. What was paid too much goes back in the same press; what
     * the other tests still cost stays for them.
     *
     * @param  array{account_id?: ?string, form_key: string}  $data
     *
     * @throws ChamberException|VoucherException|PostingException cancelled, dropped, ready, last_line, account
     */
    public static function drop(DiagBillLine $given, array $data, string $userId): DiagBill
    {
        return self::step($given->bill, function (Business $business, DiagBill $bill) use ($given, $data, $userId) {
            if (self::done($business, $data['form_key']) !== null) {
                return $bill;
            }

            $bill->isOpen() || throw self::no('cancelled');
            $line = $bill->lines()->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $line->isOn() || throw self::no('dropped');
            $line->ready_at === null || throw self::no('ready');
            $bill->live()->count() < 2 && throw self::no('last_line');
            $line->forceFill(['state' => DiagBillLine::DROPPED, 'dropped_at' => now()])->save();
            $bill->forceFill(['gross_paisa' => $bill->gross_paisa - $line->price_paisa, 'less_paisa' => $bill->less_paisa - $line->less_paisa, 'net_paisa' => $bill->net_paisa - $line->net()])->save();
            self::log('dropped', $bill);
            self::giveBack($business, $bill, $data, $userId);

            return $bill;
        });
    }

    /** The whole bill is taken back, and all its money goes back in the same press. @param array{why: string, account_id?: ?string, form_key: string} $data @throws ChamberException|VoucherException|PostingException cancelled, ready, account */
    public static function cancel(DiagBill $given, array $data, string $userId): DiagBill
    {
        return self::step($given, function (Business $business, DiagBill $bill) use ($data, $userId) {
            if (self::done($business, $data['form_key']) !== null) {
                return $bill;
            }

            $bill->isOpen() || throw self::no('cancelled');
            $lines = $bill->live()->lockForUpdate()->get();
            $lines->contains(fn (DiagBillLine $l) => $l->ready_at !== null) && throw self::no('ready');
            $lines->each(fn (DiagBillLine $l) => $l->forceFill(['state' => DiagBillLine::DROPPED, 'dropped_at' => now()])->save());
            $bill->forceFill(['state' => DiagBill::CANCELLED, 'cancel_why' => $data['why'], 'cancelled_at' => now(), 'gross_paisa' => 0, 'less_paisa' => 0, 'net_paisa' => 0])->save();
            self::log('cancelled', $bill, ['reason' => (string) __('diag_bills.cancel_why.'.$data['why'], [], 'bn')]);
            self::giveBack($business, $bill, $data, $userId);

            return $bill;
        });
    }

    /** More was paid than the bill is worth (money given back was taken out of the books again): it goes back now. @param array{account_id?: ?string, form_key: string} $data @throws ChamberException|VoucherException|PostingException nothing_back, account */
    public static function back(DiagBill $given, array $data, string $userId): DiagBillMoney
    {
        return self::step($given, fn (Business $business, DiagBill $bill) => self::done($business, $data['form_key']) ?? self::giveBack($business, $bill, $data, $userId) ?? throw self::no('nothing_back'));
    }

    /** Money was written down wrongly. The row goes with its voucher (DiagBillKeeper), from whatever page that is taken back. @throws ChamberException|VoucherException|PostingException undone, money_first */
    public static function undoMoney(DiagBillMoney $given, string $why, string $userId): void
    {
        self::step($given->bill, function (Business $business, DiagBill $bill) use ($given, $why, $userId) {
            $money = $bill->money()->whereKey($given->getKey())->firstOrFail();
            self::assertMayUndo($money);
            Vouchers::reverse(Voucher::query()->withoutGlobalScope('business')->findOrFail($money->voucher_id), (string) __('diag_bills.undo_why.'.$why, [], 'bn'), $userId);
        });
        $given->refresh();
    }

    /** Asked by our page and by the keeper. @throws ChamberException undone, money_first */
    public static function assertMayUndo(DiagBillMoney $money): void
    {
        $money->stands() || throw self::no('undone');
        // More would have been given back than was ever taken.
        self::paid($money->bill) - $money->signed() < 0 && throw self::no('money_first');
    }

    /** Told by the keeper. */
    public static function undone(DiagBillMoney $money): void
    {
        if ($money->stands()) {
            $money->forceFill(['undone_at' => now()])->save();
            Audit::record('health.diagnostic.bill.money_undone', $money->bill, summary: __('diag_bills.audit.money_undone', ['bill' => $money->bill->label('bn'), 'receipt' => $money->receiptLabel('bn')], 'bn'), business: (string) $money->business_id);
        }
    }

    // ---------------------------------------------------------------- reading

    /** @return array{gross: int, less: int, net: int, paid: int, owed: int, over: int} paid = taken - given back; over = to be given back */
    public static function of(DiagBill $bill): array
    {
        $paid = self::paid($bill);

        return ['gross' => $bill->gross_paisa, 'less' => $bill->less_paisa, 'net' => $bill->net_paisa, 'paid' => $paid, 'owed' => max(0, $bill->net_paisa - $paid), 'over' => max(0, $paid - $bill->net_paisa)];
    }

    /** What is still to be paid; no debt in the books. */
    public static function owed(DiagBill $bill): int
    {
        return $bill->isOpen() ? max(0, $bill->net_paisa - self::paid($bill)) : 0;
    }

    public static function paid(DiagBill $bill): int
    {
        return self::paidOf([(string) $bill->getKey()])[(string) $bill->getKey()] ?? 0;
    }

    /** For a list, in one query. @param list<string> $billIds @return array<string, int> by bill */
    public static function paidOf(array $billIds): array
    {
        return $billIds === [] ? [] : DB::table('diag_bill_money')->whereIn('bill_id', $billIds)->whereNull('undone_at')->groupBy('bill_id')->selectRaw("bill_id, sum(case when kind = 'in' then amount_paisa else -amount_paisa end) as n")->pluck('n', 'bill_id')->map(fn ($n) => (int) $n)->all();
    }

    /** @return Builder<DiagBill> */
    public static function query(Business $business): Builder
    {
        return DiagBill::query()->withoutGlobalScope('business')->where('diag_bills.business_id', $business->getKey());
    }

    /** Bills with something owed. @return Builder<DiagBill> */
    public static function withOwed(Business $business): Builder
    {
        return self::query($business)->open()->whereRaw(self::OWED.' > 0');
    }

    /** All that is owed, and by how many bills. @return array{n: int, paisa: int} */
    public static function owedTotal(Business $business): array
    {
        $row = self::withOwed($business)->toBase()->selectRaw('count(*) as n, coalesce(sum('.self::OWED.'), 0) as paisa')->first();

        return ['n' => (int) $row->n, 'paisa' => (int) $row->paisa];
    }

    /** What is owed on a bill, for a query on diag_bills. */
    public const OWED = "(diag_bills.net_paisa - coalesce((select sum(case when m.kind = 'in' then m.amount_paisa else -m.amount_paisa end) from diag_bill_money m where m.bill_id = diag_bills.id and m.undone_at is null), 0))";

    public static function find(Business $business, ?string $id): ?DiagBill
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->with(['lines', 'money.account', 'money.writer', 'writer'])->find($id) : null;
    }

    public static function byNumber(Business $business, int $number): ?DiagBill
    {
        return $number > 0 && $number < 2147483648 ? self::query($business)->where('number', $number)->first() : null;
    }

    public static function ofVoucher(Voucher $voucher): ?DiagBillMoney
    {
        return in_array($voucher->voucher_type, self::VOUCHERS, true) ? DiagBillMoney::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    /** M01.05: the owner's account is deleted and the business closed with it: who had which test goes; vouchers and ledger stay, without a name. */
    public static function forget(string $userId): void
    {
        DB::table('diag_bills')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->delete();
    }

    /** The discount shared out by the prices, to the paisa. @param list<int> $prices @return list<int> */
    public static function shares(array $prices, int $less): array
    {
        $gross = array_sum($prices);

        if ($less === 0 || $gross === 0) {
            return array_fill(0, count($prices), 0);
        }

        $shares = array_map(fn (int $p) => intdiv($less * $p, $gross), $prices);
        $rest = array_map(fn (int $p) => ($less * $p) % $gross, $prices);
        arsort($rest);

        foreach (array_slice(array_keys($rest), 0, $less - array_sum($shares)) as $i) {
            $shares[$i]++;
        }

        return $shares;
    }

    // ---------------------------------------------------------------- steps

    /** The centre, then the bill are locked. @template T @param \Closure(Business, DiagBill): T $do @return T */
    private static function step(DiagBill $given, \Closure $do): mixed
    {
        return DB::transaction(function () use ($given, $do) {
            ChamberSettings::lock((string) $given->business_id);
            $bill = DiagBill::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $out = $do(Business::query()->findOrFail($bill->business_id), $bill);
            $given->setRawAttributes($bill->getAttributes(), true);
            $given->setRelations([]);

            return $out;
        });
    }

    private static function done(Business $business, string $key): ?DiagBillMoney
    {
        return DiagBillMoney::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first();
    }

    /** @param array{account_id?: ?string, form_key: string} $data */
    private static function giveBack(Business $business, DiagBill $bill, array $data, string $userId): ?DiagBillMoney
    {
        $over = self::paid($bill) - $bill->net_paisa;

        return $over > 0 ? self::money($business, $bill, DiagBillMoney::BACK, $over, ChamberSettings::today(), $data['account_id'] ?? null, $data['form_key'], $userId) : null;
    }

    private static function money(Business $business, DiagBill $bill, string $kind, int $paisa, string $day, ?string $account, string $key, string $userId): DiagBillMoney
    {
        blank($account) && throw self::no($kind === DiagBillMoney::IN ? 'account' : 'account_back', ['sum' => Money::show($paisa)], 'account_id');
        [$in, $out] = $kind === DiagBillMoney::IN ? ['debit', 'credit'] : ['credit', 'debit'];
        $id = (string) Str::uuid();
        $voucher = Vouchers::create($business, $kind === DiagBillMoney::IN ? 'diag_receipt' : 'diag_refund', ['voucher_date' => $day, 'meta' => ['diag_money_id' => $id]], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'side' => $in, 'amount_paisa' => $paisa],
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, DiagReceiptType::INCOME)->getKey(), 'side' => $out, 'amount_paisa' => $paisa],
        ], $userId);
        $money = (new DiagBillMoney)->forceFill([
            'id' => $id, 'business_id' => $business->getKey(), 'bill_id' => $bill->getKey(), 'kind' => $kind, 'number' => 1 + (int) DiagBillMoney::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->max('number'),
            'day' => $day, 'amount_paisa' => $paisa, 'account_id' => $account, 'voucher_id' => $voucher->getKey(), 'form_key' => $key, 'created_by' => $userId,
        ]);
        $money->save();
        self::log($kind === DiagBillMoney::IN ? 'money_in' : 'money_back', $bill, ['receipt' => $money->receiptLabel('bn'), 'day' => $day]);

        return $money;
    }

    private static function moneyDay(DiagBill $bill, ?string $day): string
    {
        $day ??= ChamberSettings::today();
        $day > ChamberSettings::today() && throw self::no('day_later', [], 'day');
        $day < $bill->day->toDateString() && throw self::no('day_before', [], 'day');

        return $day;
    }

    /** @param list<string> $ids @return Collection<int, DiagTest> in the order of the lists */
    private static function tests(Business $business, array $ids): Collection
    {
        $ids === [] && throw self::no('no_tests', [], 'tests');
        count($ids) > DiagBillSettings::get('tests_max') && throw self::no('many_tests', ['n' => Display::number(DiagBillSettings::get('tests_max'))], 'tests');
        $tests = Tests::ordered(Tests::query($business)->where('active', true)->whereIn('id', array_filter($ids, Str::isUuid(...))))->get()->toBase();

        return $tests->count() === count($ids) ? $tests : throw self::no('test', [], 'tests');
    }

    private static function percent(int $gross, float|int|string|null $percent): int
    {
        return blank($percent) ? 0 : (int) floor($gross * (float) $percent / 100 + 0.000001);
    }

    private static function lessWhy(Business $business, int $gross, int $less, ?string $why, bool $mayLess): ?string
    {
        ($less < 0 || $less > $gross) && throw self::no('less_over', ['sum' => Money::show($gross)], 'less');

        if ($less === 0) {
            return null;
        }

        ! $mayLess && $less * 100 > $gross * DiagBillSettings::lessPercent($business) && throw self::no('less_much', [], 'less');

        return in_array($why, DiagBill::LESS_WHY, true) ? $why : throw self::no('less_why', [], 'less_why');
    }

    private static function readyBy(string $day, ?string $typed, Collection $tests): ?CarbonImmutable
    {
        if (filled($typed)) {
            $at = CarbonImmutable::parse($typed, 'Asia/Dhaka');
            ($at->toDateString() < $day || $at->toDateString() > CarbonImmutable::parse($day)->addDays(DiagBillSettings::get('ready_days'))->toDateString()) && throw self::no('ready_by', [], 'ready_day');

            return $at->utc();
        }

        $hours = (int) $tests->max('hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        return $hours === 0 ? null : ($day === $now->toDateString() ? $now->startOfMinute() : CarbonImmutable::parse($day.' '.$now->format('H:i'), 'Asia/Dhaka'))->addHours($hours)->utc();
    }

    /** A name stands beside a bill only while the gate is open and with the consent of the patient; the months of keeping it count from the day of the bill (BillPatients). */
    private static function patient(Business $business, ?string $id, string $day): ?string
    {
        return BillPatients::forBill($business, $id, $day)?->getKey();
    }

    /** A doctor of the list of this centre who is in use (DiagReferrers, M77.03). */
    private static function referrer(Business $business, ?string $id): ?string
    {
        if (blank($id)) {
            return null;
        }

        return isset(Referrers::options($business)[$id]) ? $id : throw self::no('referrer', [], 'referrer');
    }

    /** @param array<string, mixed> $meta never a sum, a name or a test */
    private static function log(string $what, DiagBill $bill, array $meta = []): void
    {
        Audit::record('health.diagnostic.bill.'.$what, $bill, summary: __('diag_bills.audit.'.$what, ['bill' => $bill->label('bn')], 'bn'), meta: array_filter($meta), business: (string) $bill->business_id);
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): ChamberException
    {
        return new ChamberException($reason, $values, $field, 'diag_bills');
    }
}
