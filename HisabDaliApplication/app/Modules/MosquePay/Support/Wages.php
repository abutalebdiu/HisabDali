<?php

namespace App\Modules\MosquePay\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Hr\Models\Employee;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M48.03 The only writer of mosque_wages: the pay of a month, one voucher a
 * person.
 *
 *     mosque_wage, school_wage: Dr 5140 the person / Cr 2020 the person
 *
 * Pay = the pay of the month that is in force; for part of a month (somebody
 * came, left, or the pay changed) by the days of the calendar, to the nearest
 * taka. Then what is added and taken off, each with words. A month is there
 * once for a person (unique index); put right by taking it back and writing
 * it again. Added by hand (batch 30).
 */
final class Wages
{
    /**
     * Everybody who was there in a month: what the pay comes to, and what was written already.
     *
     * @return list<array{staff: MosqueStaff, days: int, of: int, pay: ?int, wage: ?MosqueWage, hr: bool}>  pay null: no pay is set for all of the days
     */
    public static function sheet(Business $business, string $month): array
    {
        $id = (string) $business->getKey();
        $people = MosquePay::staff($id)->with(['party', 'rates'])->get();
        $wages = MosqueWage::query()->withoutGlobalScope('business')->whereIn('staff_id', $people->modelKeys())->where('month', $month)->standing()->with('voucher')->get()->keyBy(fn (MosqueWage $w) => (string) $w->staff_id);
        $hr = self::paidInHr($id, $month, $people->pluck('party_id')->map(strval(...))->all());

        return $people->map(function (MosqueStaff $s) use ($month, $wages, $hr) {
            ['days' => $days, 'of' => $of, 'pay' => $pay] = self::reckon($s, $month);

            return ['staff' => $s, 'days' => $days, 'of' => $of, 'pay' => $pay, 'wage' => $wages[(string) $s->getKey()] ?? null, 'hr' => isset($hr[(string) $s->party_id])];
        })->filter(fn (array $r) => $r['days'] > 0 || $r['wage'] !== null)
            ->sortBy(fn (array $r) => [PayHouses::place($r['staff']->post), $r['staff']->name()])->values()->all();
    }

    /** Days there and pay for a month. @return array{days: int, of: int, pay: ?int} */
    public static function reckon(MosqueStaff $staff, string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');
        $of = $first->daysInMonth;
        [$days, $sum, $open, $seen] = [0, 0, false, []];

        for ($n = 0; $n < $of; $n++) {
            $day = $first->addDays($n)->toDateString();
            $there = array_filter($staff->times(), fn (array $t) => $t[0] <= $day && ($t[1] === null || $t[1] >= $day)) !== [];

            if (! $there) {
                continue;
            }

            $days++;
            $rate = $staff->rates->last(fn ($r) => $r->from_on->toDateString() <= $day)?->monthly_paisa;
            $rate === null ? $open = true : $seen[$rate] = true;
            $sum += (int) $rate;
        }

        $pay = match (true) {
            $open, $days === 0 => null,
            $days === $of && count($seen) === 1 => (int) array_key_first($seen),
            // To the nearest taka, half up.
            default => intdiv(2 * $sum + $of * 100, 2 * $of * 100) * 100,
        };

        return ['days' => $days, 'of' => $of, 'pay' => $pay];
    }

    /**
     * @param  array<string, array{seen: int, add?: int, add_words?: ?string, less?: int, less_words?: ?string}>  $rows  staff id => paisa; seen = the pay the page showed
     * @param  array{day: string, key: string}  $form
     * @return Collection<int, MosqueWage>
     *
     * @throws PayException|\App\Modules\Ledger\Support\PostingException hr_on, month_ahead, month_old, day_month, nobody, person, written, in_hr, rate_missing, changed, words_missing, less_too_much
     */
    public static function write(Business $business, string $month, array $rows, array $form, string $userId): Collection
    {
        return DB::transaction(function () use ($business, $month, $rows, $form, $userId) {
            $id = (string) $business->getKey();
            // One month of one mosque at a time; the same form at the same moment finds what the first one did.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['mosque_pay.month.'.$id.'.'.$month]);
            $old = MosqueWage::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $form['key'])->get();

            if ($old->isNotEmpty()) {
                return $old;
            }

            MosquePay::mustBeOwn($business);
            $today = CarbonImmutable::parse(MosquePay::today());
            $month <= $today->format('Y-m') || throw new PayException('month_ahead', [], 'month');
            $month >= $today->subMonths((int) PaySettings::get('months_back'))->format('Y-m') || throw new PayException('month_old', [], 'month');
            $form['day'] >= $month.'-01' || throw new PayException('day_month', [], 'day');
            $rows === [] && throw new PayException('nobody', [], 'rows');
            MosquePay::staff($id)->whereIn('id', array_keys($rows))->orderBy('id')->lockForUpdate()->get()->count() === count($rows) || throw new PayException('person', [], 'rows');
            $sheet = collect(self::sheet($business, $month))->keyBy(fn (array $r) => (string) $r['staff']->getKey());
            [$cost, $owed] = [(string) SystemAccounts::ensure($business, MosquePay::COST)->getKey(), (string) SystemAccounts::ensure($business, MosquePay::OWED)->getKey()];
            $out = collect();

            foreach ($rows as $key => $row) {
                $found = $sheet[$key] ?? throw new PayException('person', [], 'rows');
                $staff = $found['staff'];
                $name = ['name' => $staff->name(), 'month' => MosquePay::month($month)];
                $at = 'rows.'.$key;
                $found['wage'] === null || throw new PayException('written', $name, $at);
                $found['hr'] && throw new PayException('in_hr', $name, $at);
                $pay = $found['pay'] ?? throw new PayException('rate_missing', $name, $at);
                $pay === (int) $row['seen'] || throw new PayException('changed', $name, $at);
                [$add, $less] = [(int) ($row['add'] ?? 0), (int) ($row['less'] ?? 0)];
                (($add > 0 && blank($row['add_words'] ?? null)) || ($less > 0 && blank($row['less_words'] ?? null))) && throw new PayException('words_missing', $name, $at);
                $total = $pay + $add - $less;
                $total > 0 || throw new PayException('less_too_much', $name, $at);

                $words = array_filter([MosquePay::month($month, 'bn'), $staff->postLabel('bn'), $add > 0 ? $row['add_words'] : null, $less > 0 ? $row['less_words'] : null]);
                $voucher = Vouchers::create($business, PayHouses::get(PayHouses::of($business))['wage'], ['voucher_date' => $form['day'], 'party_id' => (string) $staff->party_id, 'fund_id' => null, 'notes' => mb_substr(implode(', ', $words), 0, 200), 'meta' => ['mosque_staff_id' => $key, 'month' => $month]], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $cost, 'side' => 'debit', 'amount_paisa' => $total, 'operation_id' => PayHouses::operation($staff)],
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $owed, 'side' => 'credit', 'amount_paisa' => $total],
                ], $userId);
                $wage = new MosqueWage;
                $wage->forceFill(['business_id' => $id, 'staff_id' => $key, 'month' => $month, 'days' => $found['days'], 'of_days' => $found['of'], 'pay_paisa' => $pay, 'add_paisa' => $add, 'add_words' => $add > 0 ? $row['add_words'] : null,
                    'less_paisa' => $less, 'less_words' => $less > 0 ? $row['less_words'] : null, 'total_paisa' => $total, 'voucher_id' => $voucher->getKey(), 'form_key' => $form['key'], 'created_by' => $userId])->save();
                $wage->setRelation('voucher', $voucher)->setRelation('staff', $staff);
                Audit::record(PayHouses::key($business, 'written'), $wage, summary: PayHouses::say('audit.written', ['name' => $staff->name(), 'month' => MosquePay::month($month, 'bn')], 'bn'), business: $business);
                $out->push($wage);
            }

            return $out;
        });
    }

    /** It was a mistake: no longer owed, and the month can be written again. @throws PayException|\App\Modules\Vouchers\Support\VoucherException undone, mosque_paid_first */
    public static function undo(MosqueWage $wage, string $reason, string $userId): void
    {
        DB::transaction(function () use ($wage, $reason, $userId) {
            $staff = Staff::lock($wage->staff);
            $wage->refresh()->load('voucher');
            $wage->stands() || throw new PayException('undone');
            // The row itself is marked by PayKeeper, as when the voucher is taken back from its own page.
            Vouchers::reverse($wage->voucher, $reason, $userId);
            Audit::record(PayHouses::key(Business::query()->findOrFail($wage->business_id), 'wage_undone'), $wage, summary: PayHouses::say('audit.wage_undone', ['name' => $staff->name(), 'month' => MosquePay::month($wage->month, 'bn')], 'bn'), meta: ['reason' => $reason], business: (string) $wage->business_id);
        });
    }

    /**
     * Who got a salary of M79 for that month already, when M79 was on for a while (EduPay\Support\Salaried asks too).
     *
     * @param  list<string>  $partyIds
     * @return array<string, true> party id
     */
    public static function paidInHr(string $businessId, string $month, array $partyIds): array
    {
        return $partyIds === [] ? [] : DB::table('pay_lines as l')->join('pay_runs as r', 'r.id', '=', 'l.pay_run_id')->join((new Employee)->getTable().' as e', 'e.id', '=', 'l.employee_id')
            ->where('r.business_id', $businessId)->where('r.month', $month)->where('r.kind', 'salary')->where('r.state', PayRun::APPROVED)->whereIn('e.party_id', $partyIds)->pluck('e.party_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }
}
