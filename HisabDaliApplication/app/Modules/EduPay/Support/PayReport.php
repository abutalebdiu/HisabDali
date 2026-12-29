<?php

namespace App\Modules\EduPay\Support;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduPay\Models\EduPayPayment;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** M74.04 Pay by teacher, by batch or by month: slips by the month they are for, money by the day it was given; what was taken back is not in it. Added by hand (batch 44). */
final class PayReport
{
    public const BY = ['teacher', 'batch', 'month'];

    /**
     * by the batch: what the vouchers of the slips put on it (after what was taken off), and what belongs to no batch.
     *
     * @return list<array{label: string, lessons: int, students: int, total: int, paid: int, owed: int}> paid and owed only by the teacher, paid also by the month
     */
    public static function rows(Business $b, string $from, string $to, string $by, ?string $teacherId = null): array
    {
        $months = [substr($from, 0, 7), substr($to, 0, 7)];
        $teachers = Teachers::query($b)->when($teacherId !== null, fn ($q) => $q->whereKey($teacherId))->get()->keyBy(fn (EduTeacher $t) => (string) $t->getKey());
        $slips = fn (): Builder => DB::table('edu_pay_slips as s')->where('s.business_id', $b->getKey())->whereNull('s.undone_at')->whereBetween('s.month', $months)->when($teacherId !== null, fn ($q) => $q->where('s.teacher_id', $teacherId));
        $key = ['teacher' => 's.teacher_id::text', 'batch' => 'l.group_id::text', 'month' => 's.month::text'][$by];
        $counts = $slips()->join('edu_pay_lines as l', 'l.slip_id', '=', 's.id')->groupByRaw($key)->selectRaw("{$key} as k, sum(case when l.kind = 'lesson' then l.n else 0 end) as lessons, sum(case when l.kind = 'student' then l.n else 0 end) as students")->get()->keyBy('k');
        $paid = $owed = [];

        if ($by === 'batch') {
            $sums = $slips()->join('voucher_lines as v', fn ($j) => $j->on('v.voucher_id', '=', 's.voucher_id')->where('v.side', 'debit'))->leftJoin('edu_batches as eb', 'eb.operation_id', '=', 'v.operation_id')->groupBy('eb.group_id')->selectRaw("coalesce(eb.group_id::text, '') as k, sum(v.amount_paisa) as n")->pluck('n', 'k')->all();
            $names = DB::table('edu_batches as eb')->join('operations as o', 'o.id', '=', 'eb.operation_id')->where('eb.business_id', $b->getKey())->pluck('o.title', 'eb.group_id')->all() + ['' => (string) __('edu_pay.report.no_batch')];
        } else {
            $sums = $slips()->groupByRaw($key)->selectRaw("{$key} as k, sum(s.total_paisa) as n")->pluck('n', 'k')->all();
            $day = $by === 'teacher' ? 'edu_pay_payments.teacher_id::text' : "to_char(edu_pay_payments.paid_on, 'YYYY-MM')";
            $paid = EduPayPayment::query()->withoutGlobalScope('business')->whereIn('edu_pay_payments.teacher_id', $teachers->keys())->standing()->whereBetween('paid_on', [$from, $to])->groupByRaw($day)->selectRaw("{$day} as k, sum(amount_paisa) as n")->toBase()->pluck('n', 'k')->all();
            $owed = $by === 'teacher' ? array_filter(array_map(fn (array $x) => $x['owed'], Pays::balances($b, $teachers->values()))) : [];
            $names = $by === 'teacher' ? $teachers->map(fn (EduTeacher $t) => $t->name())->all() : [];
        }

        $keys = array_map(strval(...), array_keys($sums + $paid + $owed));
        $rows = array_map(fn (string $k) => ['key' => $k, 'label' => $by === 'month' ? Reckon::name($k) : (string) ($names[$k] ?? ''), 'lessons' => (int) ($counts[$k]->lessons ?? 0), 'students' => (int) ($counts[$k]->students ?? 0), 'total' => (int) ($sums[$k] ?? 0), 'paid' => (int) ($paid[$k] ?? 0), 'owed' => (int) ($owed[$k] ?? 0)], $keys);
        usort($rows, fn (array $x, array $y) => $by === 'month' ? $x['key'] <=> $y['key'] : [$x['key'] === '', mb_strtolower($x['label'])] <=> [$y['key'] === '', mb_strtolower($y['label'])]);

        return array_map(fn (array $r) => array_diff_key($r, ['key' => 1]), $rows);
    }
}
