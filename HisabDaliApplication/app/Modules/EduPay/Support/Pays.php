<?php

namespace App\Modules\EduPay\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduPay\Models\EduPayPayment;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M74.04 The only writer of edu_pay_payments: money given to one teacher or
 * to all at once, all or part of what they are owed, once for a form.
 *
 *     coaching_pay_out: Dr 2020 the teacher / Cr cash, bank or wallet
 *
 * Nobody gets more here than is owed for slips written here, and never more
 * than the books say (2020 of the party): what was paid from another page
 * counts too, a salary of Payroll is given there. While HR is on what is
 * owed can still be given. Added by hand (batch 44).
 */
final class Pays
{
    /**
     * @param  iterable<EduTeacher>|null  $teachers  null: everybody of the centre
     * @return array<string, array{owed: int, earned: int, paid: int, books: int}> by teacher; earned and paid: slips and money that stand here, books: all the ledger owes that person
     */
    public static function balances(Business $b, ?iterable $teachers = null): array
    {
        $teachers = $teachers === null ? Teachers::query($b)->get() : collect($teachers)->values();
        $ids = $teachers->map(fn (EduTeacher $t) => (string) $t->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $earned = EduPaySlip::query()->withoutGlobalScope('business')->whereIn('teacher_id', $ids)->standing()->groupBy('teacher_id')->selectRaw('teacher_id, sum(total_paisa) as n')->toBase()->pluck('n', 'teacher_id');
        $paid = EduPayPayment::query()->withoutGlobalScope('business')->whereIn('teacher_id', $ids)->standing()->groupBy('teacher_id')->selectRaw('teacher_id, sum(amount_paisa) as n')->toBase()->pluck('n', 'teacher_id');
        $books = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->where('a.code', MosquePay::OWED)->whereIn('l.party_id', $teachers->pluck('party_id')->map(strval(...))->all())
            ->groupBy('l.party_id')->selectRaw('l.party_id, coalesce(sum(l.credit), 0) - coalesce(sum(l.debit), 0) as n')->pluck('n', 'party_id');

        return $teachers->mapWithKeys(function (EduTeacher $t) use ($earned, $paid, $books) {
            $id = (string) $t->getKey();
            [$in, $out, $all] = [(int) ($earned[$id] ?? 0), (int) ($paid[$id] ?? 0), (int) ($books[(string) $t->party_id] ?? 0)];

            return [$id => ['owed' => max(0, min($in - $out, $all)), 'earned' => $in, 'paid' => $out, 'books' => $all]];
        })->all();
    }

    public static function owedTo(EduTeacher $t): int
    {
        return self::balances(Business::query()->findOrFail($t->business_id), [$t])[(string) $t->getKey()]['owed'];
    }

    /**
     * @param  array<string, int>  $sums  teacher id => paisa
     * @param  array{account_id: string, day: string, key: string, reference?: ?string}  $form
     * @return Collection<int, EduPayPayment>
     *
     * @throws PayException|VoucherException|PostingException nobody_paid, teacher, more_than_owed
     */
    public static function give(Business $b, array $sums, array $form, string $userId): Collection
    {
        return DB::transaction(function () use ($b, $sums, $form, $userId) {
            EduSettings::lock($b, Houses::COACHING);
            $id = (string) $b->getKey();
            $old = EduPayPayment::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $form['key'])->with(['teacher.party', 'voucher'])->get();

            if ($old->isNotEmpty()) {
                return $old;
            }

            $sums = array_filter($sums, fn (int $v) => $v > 0);
            $sums === [] && throw new PayException('nobody_paid', [], 'pay');
            $teachers = EduTeacher::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', array_keys($sums))->with('party')->orderBy('id')->lockForUpdate()->get();
            $teachers->count() === count($sums) || throw new PayException('teacher', [], 'pay');
            $owed = self::balances($b, $teachers);
            $account = (string) SystemAccounts::ensure($b, MosquePay::OWED)->getKey();
            $out = collect();

            foreach ($teachers as $t) {
                $key = (string) $t->getKey();
                $sums[$key] > $owed[$key]['owed'] && throw new PayException('more_than_owed', ['name' => $t->name(), 'owed' => Money::show($owed[$key]['owed'])], 'pay.'.$key);
                $voucher = Vouchers::create($b, 'coaching_pay_out', ['voucher_date' => $form['day'], 'party_id' => (string) $t->party_id, 'notes' => ($form['reference'] ?? null) ?: null, 'meta' => ['edu_teacher_id' => $key]], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'side' => 'debit', 'amount_paisa' => $sums[$key]],
                    ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $form['account_id'], 'amount_paisa' => $sums[$key]],
                ], $userId);
                $row = new EduPayPayment;
                $row->forceFill(['business_id' => $id, 'teacher_id' => $key, 'paid_on' => $form['day'], 'account_id' => $form['account_id'], 'amount_paisa' => $sums[$key], 'reference' => $form['reference'] ?? null, 'voucher_id' => $voucher->getKey(), 'form_key' => $form['key'], 'created_by' => $userId])->save();
                $row->setRelation('teacher', $t)->setRelation('voucher', $voucher);
                Audit::record('education.coaching.pay.given', $row, summary: __('edu_pay.audit.given', ['name' => $t->name(), 'date' => Display::date($row->paid_on)], 'bn'), business: $b);
                $out->push($row);
            }

            return $out;
        });
    }

    /** It was a mistake: the money is back in the account and owed again. @throws PayException|\App\Modules\Vouchers\Support\VoucherException undone */
    public static function undo(EduPayPayment $given, string $reason, string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            EduSettings::lock((string) $given->business_id, Houses::COACHING);
            $row = EduPayPayment::query()->withoutGlobalScope('business')->with(['teacher.party', 'voucher'])->whereKey($given->getKey())->firstOrFail();
            $row->stands() || throw new PayException('undone');
            Vouchers::reverse($row->voucher, $reason, $userId);
            Audit::record('education.coaching.pay.given_undone', $row, summary: __('edu_pay.audit.given_undone', ['name' => $row->teacher->name()], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }
}
