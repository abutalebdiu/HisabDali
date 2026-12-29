<?php

namespace App\Modules\EduFees\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Models\EduReceiptLine;
use App\Modules\EduFees\Support\Types\EduFeeType;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\FlatCharges\Support\Rates as Months;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M73.02, M74.02 Money of a guardian for one or more children: one receipt,
 * one voucher (school_fee, coaching_fee) with a line of income for each kind
 * of fee and batch. The only writer of edu_receipts and edu_receipt_lines.
 * What is paid is read from the receipts whose voucher stands, so taking a
 * voucher back from any page makes its rows owed again. Added by hand (batch 43).
 */
final class Receipts
{
    /** Why a receipt is taken back on our own page: a fixed list, its words go into the books. */
    public const UNDO = ['wrong_sum', 'wrong_student', 'wrong_day', 'given_back', 'other'];

    /**
     * @param  array<string, int>  $sums  paisa by the id of a charge, or by a key of ahead() for a month that is not asked yet; 0 is left out
     * @param  array{account_id: string, day: string, key: string}  $form
     *
     * @throws EduException|VoucherException|PostingException nothing, day_later, party, not_row, more, lines_max
     */
    public static function take(Business $business, string $house, Party $guardian, array $sums, array $form, string $userId): EduReceipt
    {
        return DB::transaction(function () use ($business, $house, $guardian, $sums, $form, $userId) {
            Charges::lock($business, $house);

            if (($before = self::query($business, $house)->where('form_key', $form['key'])->first()) !== null) {
                return $before;
            }

            $sums = array_filter($sums, fn (int $p) => $p !== 0);
            $sums === [] && throw Charges::no('nothing', [], 'sums');
            count($sums) > (int) FeeSettings::get('lines_max') && throw Charges::no('lines_max', [], 'sums');
            $form['day'] > Charges::today() && throw Charges::no('day_later', [], 'day');
            (string) $guardian->business_id === (string) $business->getKey() || throw Charges::no('party');
            $sums = self::real($business, $house, $guardian, $sums, $userId);
            $rows = Charges::query($business, $house)->whereIn('edu_charges.id', array_keys($sums))
                ->whereIn('student_id', fn ($q) => $q->select('id')->from('edu_students')->where('business_id', $business->getKey())->where('party_id', $guardian->getKey()))->orderBy('id')->lockForUpdate()->get()->keyBy(fn (EduCharge $c) => (string) $c->getKey());
            $rows->count() === count($sums) || throw Charges::no('not_row', [], 'sums');
            $paid = Charges::paid($business, $house)->whereIn('l.charge_id', array_keys($sums))->pluck('paisa', 'charge_id');

            foreach ($rows as $id => $row) {
                $left = $row->net() - (int) ($paid[$id] ?? 0);
                ($sums[$id] < 0 || $sums[$id] > $left) && throw Charges::no('more', ['fee' => $row->label(), 'sum' => SheetList::sum(max(0, $left))], 'sums');
            }

            $id = (string) Str::uuid();
            $total = array_sum($sums);
            $voucher = Vouchers::create($business, Houses::get($house)['fee'], ['voucher_date' => $form['day'], 'party_id' => (string) $guardian->getKey(), 'meta' => ['edu_receipt_id' => $id]],
                [['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $form['account_id'], 'side' => 'debit', 'amount_paisa' => $total], ...self::income($business, $rows, $sums)], $userId);
            $receipt = (new EduReceipt)->forceFill(['id' => $id, 'business_id' => $business->getKey(), 'house' => $house, 'party_id' => $guardian->getKey(), 'voucher_id' => $voucher->getKey(), 'account_id' => $form['account_id'], 'amount_paisa' => $total, 'day' => $form['day'], 'form_key' => $form['key'], 'created_by' => $userId]);
            $receipt->save();
            EduReceiptLine::query()->insert(collect($sums)->map(fn (int $p, string $c) => ['id' => (string) Str::uuid(), 'business_id' => $business->getKey(), 'receipt_id' => $id, 'charge_id' => $c, 'amount_paisa' => $p, 'created_at' => now(), 'updated_at' => now()])->values()->all());
            Audit::record(Houses::key($house, 'fee.taken'), $receipt->setRelation('voucher', $voucher), summary: __('edu_fees.audit.taken', ['number' => $voucher->number, 'n' => Display::number(count($sums))], 'bn'), meta: ['day' => $form['day'], 'rows' => count($sums)], business: $business);

            return $receipt;
        });
    }

    /** All of it was wrong: the rows are owed again. Giving money back is only this, and writing it anew. @throws EduException|VoucherException|PostingException undone */
    public static function undo(EduReceipt $receipt, string $reason, string $userId): void
    {
        DB::transaction(function () use ($receipt, $reason, $userId) {
            Charges::lock((string) $receipt->business_id, (string) $receipt->house);
            $voucher = Voucher::query()->withoutGlobalScope('business')->findOrFail($receipt->voucher_id);
            $voucher->isPosted() || throw Charges::no('undone');
            Vouchers::reverse($voucher, $reason, $userId);
            $receipt->unsetRelation('voucher');
        });
    }

    /** Its voucher was taken back, from whatever page (FeeKeeper): months ahead that only this receipt asked for are not asked any more, nor months of somebody who left. */
    public static function freed(EduReceipt $receipt): void
    {
        $business = Business::query()->findOrFail($receipt->business_id);
        $house = (string) $receipt->house;
        Charges::voidUnpaid(Charges::table($business, $house)->whereIn('c.id', $receipt->lines()->pluck('charge_id'))->where('c.month', '>', Charges::thisMonth())
            ->whereNotIn('c.month', fn ($q) => $q->select('month')->from('edu_fee_months')->where('business_id', $business->getKey())->where('house', $house)), EduCharge::AHEAD);
        // Somebody who has left since: his months were kept only for the money on them.
        EduStudent::query()->withoutGlobalScope('business')->whereIn('id', EduCharge::query()->withoutGlobalScope('business')->whereIn('id', $receipt->lines()->pluck('charge_id'))->select('student_id'))->orderBy('id')->get()->each(fn (EduStudent $s) => Charges::settle($s));
    }

    /**
     * Months that are not asked yet and may be paid ahead, by the rates of
     * today: rows like those of Charges::state, with a key instead of an id.
     *
     * @param  list<string>  $studentIds
     * @return array<string, list<array<string, mixed>>> student id => rows
     */
    public static function ahead(Business $business, string $house, array $studentIds, int $months): array
    {
        $out = [];
        $first = CarbonImmutable::parse(Charges::thisMonth());

        for ($i = 1; $i <= min($months, (int) FeeSettings::get('ahead_max')); $i++) {
            foreach (Plan::month($business, $house, $first->addMonths($i)->toDateString(), $studentIds) as $r) {
                $net = $r['gross_paisa'] - $r['discount_paisa'];
                $net > 0 && $out[$r['student_id']][] = ['id' => self::aheadKey($r), 'label' => EduCharge::words($r['title'], $r['month']), 'month' => $r['month'], 'due_on' => $r['due_on'], 'group_id' => $r['group_id'], 'asked' => $r['gross_paisa'], 'discount' => $r['discount_paisa'], 'let_off' => 0, 'paid' => 0, 'owed' => $net, 'late' => false];
            }
        }

        return $out;
    }

    /**
     * One sum for all children goes to the oldest first (what was owed before HisabDali, then by month), then to the months ahead that were chosen.
     *
     * @return array<string, int> as take() needs it
     *
     * @throws EduException nothing, more_total
     */
    public static function spread(Business $business, string $house, Party $guardian, int $paisa, int $months = 0): array
    {
        $paisa < 1 && throw Charges::no('nothing', [], 'total');
        $states = Charges::ofGuardian($guardian, $house);
        $rows = collect($states)->flatMap(fn (array $s) => array_filter($s['rows'], fn (array $r) => $r['owed'] > 0));
        $here = DB::table('edu_students')->whereIn('id', array_keys($states))->whereNull('left_on')->orderBy('number')->pluck('id')->all();
        $months > 0 && $rows = $rows->concat(collect(self::ahead($business, $house, $here, $months))->flatten(1));
        $left = $paisa;
        $sums = [];

        foreach ($rows->values()->sortBy(fn (array $r, int $i) => [array_key_exists('head_id', $r) && $r['head_id'] === null ? '' : $r['month'] ?? $r['due_on'], $i]) as $r) {
            if ($left > 0) {
                $sums[$r['id']] = min($left, $r['owed']);
                $left -= $sums[$r['id']];
            }
        }

        $left > 0 && throw Charges::no('more_total', ['sum' => SheetList::sum($paisa - $left)], 'total');

        return $sums;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<EduReceipt> */
    public static function query(Business $business, string $house): \Illuminate\Database\Eloquent\Builder
    {
        return EduReceipt::query()->withoutGlobalScope('business')->where('edu_receipts.business_id', $business->getKey())->where('edu_receipts.house', $house);
    }

    public static function find(Business $business, string $house, ?string $id): ?EduReceipt
    {
        return $id !== null && Str::isUuid($id) ? self::query($business, $house)->with(['party', 'account', 'voucher', 'writer', 'lines.charge.student.current.group', 'lines.charge.group'])->find($id) : null;
    }

    /** Of which receipt is this voucher? */
    public static function ofVoucher(Voucher $voucher): ?EduReceipt
    {
        return Houses::ofVoucher((string) $voucher->voucher_type) === null ? null : EduReceipt::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
    }

    /** What was taken by whom and into which money box on a day. @return list<array{name: string, account: string, n: int, paisa: int}> */
    public static function takings(Business $business, string $house, string $day): array
    {
        return self::query($business, $house)->standing()->where('day', $day)->with(['writer', 'account'])->get()->toBase()->groupBy(fn (EduReceipt $r) => $r->created_by.'|'.$r->account_id)
            ->map(fn (Collection $c) => ['name' => (string) $c->first()->writer?->name, 'account' => (string) $c->first()->account?->optionLabel(), 'n' => $c->count(), 'paisa' => (int) $c->sum('amount_paisa')])->sortByDesc('paisa')->values()->all();
    }

    /** Taken in a time, by kind of fee. @return array<string, int> kind => paisa */
    public static function byKind(Business $business, string $house, string $from, string $until): array
    {
        $found = DB::table('edu_receipt_lines as l')->join('edu_receipts as r', 'r.id', '=', 'l.receipt_id')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')->join('edu_charges as c', 'c.id', '=', 'l.charge_id')
            ->where('r.business_id', $business->getKey())->where('r.house', $house)->where('v.status', Voucher::POSTED)->whereBetween('r.day', [$from, $until])->groupBy('c.kind')->selectRaw('c.kind, sum(l.amount_paisa) as paisa')->pluck('paisa', 'kind');

        return array_map(intval(...), array_replace(array_fill_keys(array_keys(EduFeeType::ACCOUNTS), 0), $found->all()));
    }

    /** M01.05: the owner's account is deleted and the business closed with it: who was asked what goes; vouchers and ledger stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');

        foreach (['edu_receipt_lines', 'edu_receipts', 'edu_charges', 'edu_fee_terms'] as $table) {
            DB::table($table)->whereIn('business_id', clone $closed)->delete();
        }
    }

    /** For the lists of an export: "education.school", or "education.coaching" where only that house is there. */
    public static function area(Business $business): string
    {
        return Houses::get(Houses::on($business)[0] ?? Houses::SCHOOL)['area'];
    }

    // ---------------------------------------------------------------- steps

    /** Months paid ahead get their rows now. @param array<string, int> $sums @return array<string, int> by the ids of charges */
    private static function real(Business $business, string $house, Party $guardian, array $sums, string $userId): array
    {
        $wanted = array_filter($sums, fn (string $k) => str_starts_with($k, 'new:'), ARRAY_FILTER_USE_KEY);

        if ($wanted === []) {
            return $sums;
        }

        $students = DB::table('edu_students')->where('business_id', $business->getKey())->where('house', $house)->where('party_id', $guardian->getKey())->pluck('id')->all();
        $first = CarbonImmutable::parse(Charges::thisMonth());
        $plan = [];

        for ($i = 1; $i <= (int) FeeSettings::get('ahead_max'); $i++) {
            $month = $first->addMonths($i)->toDateString();

            if (array_filter(array_keys($wanted), fn (string $k) => str_ends_with($k, ':'.substr($month, 0, 7))) !== []) {
                foreach (Plan::month($business, $house, $month, $students) as $r) {
                    $plan[self::aheadKey($r)] = $r;
                }
            }
        }

        foreach ($wanted as $key => $paisa) {
            $row = $plan[$key] ?? throw Charges::no('not_row', [], 'sums');
            $id = (string) Str::uuid();
            Charges::write($business, $house, [['id' => $id] + $row], $userId);
            unset($sums[$key]);
            $sums[$id] = $paisa;
        }

        return $sums;
    }

    /** @param array<string, mixed> $row of Plan::month */
    private static function aheadKey(array $row): string
    {
        return implode(':', ['new', $row['student_id'], $row['head_id'], $row['group_id'], substr((string) $row['month'], 0, 7)]);
    }

    /**
     * One line of income for each kind of fee and batch; the words are the
     * kind and the months, never who and never what the office called a fee.
     *
     * @param  Collection<string, EduCharge>  $rows
     * @param  array<string, int>  $sums
     * @return list<array<string, mixed>>
     */
    private static function income(Business $business, Collection $rows, array $sums): array
    {
        return $rows->groupBy(fn (EduCharge $c) => $c->kind.'|'.$c->operation_id)->map(function (Collection $same) use ($business, $sums) {
            $months = $same->map(fn (EduCharge $c) => $c->month?->toDateString())->filter()->unique()->sort()->values();

            return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, EduFeeType::ACCOUNTS[$same->first()->kind])->getKey(), 'side' => 'credit', 'amount_paisa' => (int) $same->sum(fn (EduCharge $c) => $sums[(string) $c->getKey()]), 'operation_id' => $same->first()->operation_id,
                'description' => Houses::say((string) $same->first()->house, 'edu_fees.kinds.'.$same->first()->kind, [], 'bn').($months->isEmpty() ? '' : ', '.Months::month($months->first(), 'bn').($months->count() > 1 ? ' - '.Months::month($months->last(), 'bn') : ''))];
        })->values()->all();
    }
}
