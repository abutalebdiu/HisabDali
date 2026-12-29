<?php

namespace App\Modules\EduPay\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduPay\Models\EduPayLine;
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
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M74.04 The only writer of edu_pay_slips and edu_pay_lines: what a teacher
 * earned in a month, one voucher a slip.
 *
 *     coaching_pay: Dr 5140 for each batch, with its operation / Cr 2020 the teacher
 *
 * What is added by hand belongs to no batch; what is taken off goes first off
 * that and then off the batches by their share, so that the batches and the
 * rest always add up to the slip. Written once for a form; what the page
 * showed must still be so. Lock: EduSettings::lock of the coaching centre (as
 * the lessons and the rates), then the teacher. Added by hand (batch 44).
 */
final class Slips
{
    /**
     * @param  array<string, array{seen: string, more?: int, more_why?: ?string, less?: int, less_why?: ?string}>  $rows  teacher id => paisa; seen = what the page showed
     * @param  array{until?: ?string, day: string, key: string}  $form
     * @return Collection<int, EduPaySlip>
     *
     * @throws PayException|VoucherException|PostingException month_ahead, month_old, day_month, nobody, teacher, in_hr, changed, why, less_too_much
     */
    public static function write(Business $b, string $month, array $rows, array $form, string $userId): Collection
    {
        return DB::transaction(function () use ($b, $month, $rows, $form, $userId) {
            EduSettings::lock($b, Houses::COACHING);
            $id = (string) $b->getKey();
            $old = EduPaySlip::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $form['key'])->with(['teacher.party', 'voucher'])->get();

            if ($old->isNotEmpty()) {
                return $old;
            }

            $today = CarbonImmutable::parse(Reckon::today());
            $month <= $today->format('Y-m') || throw new PayException('month_ahead', [], 'month');
            $month >= $today->startOfMonth()->subMonths(PaySettings::get('months_back'))->format('Y-m') || throw new PayException('month_old', [], 'month');
            $form['day'] >= $month.'-01' || throw new PayException('day_month', [], 'day');
            $rows === [] && throw new PayException('nobody', [], 'rows');
            $until = Reckon::until($month, $form['until'] ?? null);
            EduTeacher::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', array_keys($rows))->orderBy('id')->lockForUpdate()->get()->count() === count($rows) || throw new PayException('teacher', [], 'rows');
            $found = collect(Reckon::month($b, $month, $until, array_map(strval(...), array_keys($rows))))->keyBy(fn (array $r) => (string) $r['teacher']->getKey());
            [$cost, $owed] = [(string) SystemAccounts::ensure($b, MosquePay::COST)->getKey(), (string) SystemAccounts::ensure($b, MosquePay::OWED)->getKey()];
            $out = collect();

            foreach ($rows as $key => $row) {
                $out->push(self::one($b, $month, $until, $found[$key], $row, $form, $cost, $owed, $userId));
            }

            return $out;
        });
    }

    /** It was a mistake: no longer owed, and its classes and students can be reckoned again. @throws PayException|\App\Modules\Vouchers\Support\VoucherException undone, edu_paid_first */
    public static function undo(EduPaySlip $given, string $reason, string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            EduSettings::lock((string) $given->business_id, Houses::COACHING);
            $slip = EduPaySlip::query()->withoutGlobalScope('business')->with(['teacher.party', 'voucher'])->whereKey($given->getKey())->firstOrFail();
            $slip->stands() || throw new PayException('undone');
            // The rows themselves are marked by PayKeeper, as when the voucher is taken back from its own page.
            Vouchers::reverse($slip->voucher, $reason, $userId);
            Audit::record('education.coaching.pay.slip_undone', $slip, summary: __('edu_pay.audit.slip_undone', ['name' => $slip->teacher->name(), 'month' => Reckon::name($slip->month, 'bn')], 'bn'), meta: ['reason' => $reason], business: (string) $slip->business_id);
        });
    }

    /** "উৎসব ভাতা" */
    public static function why(string $side, ?string $why, ?string $locale = null): string
    {
        return $why === null ? '' : (string) __('edu_pay.'.$side.'.'.$why, [], $locale);
    }

    /** @param array<string, mixed> $found a row of Reckon::month() @param array<string, mixed> $row @param array<string, mixed> $form */
    private static function one(Business $b, string $month, string $until, array $found, array $row, array $form, string $cost, string $owed, string $userId): EduPaySlip
    {
        /** @var EduTeacher $t */
        $t = $found['teacher'];
        [$key, $name] = [(string) $t->getKey(), ['name' => $t->name(), 'month' => Reckon::name($month)]];
        $at = 'rows.'.$key;
        $found['hr'] && throw new PayException('in_hr', $name, $at);
        $found['seen'] === (string) $row['seen'] || throw new PayException('changed', $name, $at);
        [$more, $less] = [max(0, (int) ($row['more'] ?? 0)), max(0, (int) ($row['less'] ?? 0))];
        [$moreWhy, $lessWhy] = [$more > 0 ? ($row['more_why'] ?? null) : null, $less > 0 ? ($row['less_why'] ?? null) : null];
        (($more > 0 && ! in_array($moreWhy, EduPaySlip::MORE, true)) || ($less > 0 && ! in_array($lessWhy, EduPaySlip::LESS, true))) && throw new PayException('why', $name, $at);
        $total = $found['sum'] + $more - $less;
        $total > 0 || throw new PayException($less > 0 ? 'less_too_much' : 'nothing', $name + ['most' => Money::show($found['sum'] + $more)], $at);

        $words = array_filter([Reckon::name($month, 'bn'), self::why('more', $moreWhy, 'bn'), self::why('less', $lessWhy, 'bn')]);
        $lines = [];

        foreach (self::share($found['lines'], $more, $less) as $operation => $sum) {
            $sum > 0 && $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $cost, 'side' => 'debit', 'amount_paisa' => $sum, 'operation_id' => $operation === '' ? null : $operation];
        }

        $voucher = Vouchers::create($b, 'coaching_pay', ['voucher_date' => $form['day'], 'party_id' => (string) $t->party_id, 'notes' => mb_substr(implode(', ', $words), 0, 200), 'meta' => ['edu_teacher_id' => $key, 'month' => $month]],
            [...$lines, ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $owed, 'side' => 'credit', 'amount_paisa' => $total]], $userId);
        $slip = new EduPaySlip;
        $slip->forceFill(['business_id' => $b->getKey(), 'teacher_id' => $key, 'month' => $month, 'until_on' => $until, 'lines_paisa' => $found['sum'], 'more_paisa' => $more, 'more_why' => $moreWhy, 'less_paisa' => $less, 'less_why' => $lessWhy, 'total_paisa' => $total, 'voucher_id' => $voucher->getKey(), 'form_key' => $form['key'], 'created_by' => $userId])->save();

        foreach ($found['lines'] as $l) {
            foreach ($l['sessions'] === [] ? [null] : $l['sessions'] as $session) {
                $n = $session === null ? $l['n'] : 1;
                (new EduPayLine)->forceFill(['business_id' => $b->getKey(), 'slip_id' => $slip->getKey(), 'group_id' => $l['group_id'], 'rate_id' => $l['rate_id'], 'kind' => $l['kind'], 'session_id' => $session, 'n' => $n, 'rate_paisa' => $l['rate_paisa'], 'sum_paisa' => $n * $l['rate_paisa']])->save();
            }
        }

        $slip->setRelation('teacher', $t)->setRelation('voucher', $voucher);
        Audit::record('education.coaching.pay.written', $slip, summary: __('edu_pay.audit.written', ['name' => $t->name(), 'month' => Reckon::name($month, 'bn')], 'bn'), business: $b);

        return $slip;
    }

    /**
     * What each batch bears; '' = what belongs to no batch.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, int> operation => paisa
     */
    private static function share(array $lines, int $more, int $less): array
    {
        $of = [];

        foreach ($lines as $l) {
            $of[(string) $l['operation_id']] = ($of[(string) $l['operation_id']] ?? 0) + $l['sum'];
        }

        $rest = max(0, $less - $more);
        $all = array_sum($of);
        [$gone, $seen] = [0, 0];

        foreach ($of as $operation => $sum) {
            // From running sums, so that the parts are the whole to the paisa.
            $seen += $sum;
            $to = $all === 0 ? 0 : intdiv($rest * $seen, $all);
            $of[$operation] = $sum - ($to - $gone);
            $gone = $to;
        }

        return $of + ['' => max(0, $more - $less)];
    }
}
