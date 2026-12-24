<?php

namespace App\Modules\MosquePay\Support;

use App\Models\Business;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Models\MosqueWage;

/** M48.03 Pay written, given and owed by person or by month; what was taken back is not in it. Added by hand (batch 30). */
final class PayReport
{
    public const BY = ['person', 'month'];

    /**
     * Months written that lie in this time, and money given in it; owed: as it is now.
     *
     * @return list<array{key: string, label: string, pay: int, add: int, less: int, total: int, paid: int, owed: int}>
     */
    public static function rows(Business $business, string $from, string $to, string $by, ?string $staffId = null): array
    {
        $id = (string) $business->getKey();
        $people = MosquePay::staff($id)->with('party')->when($staffId !== null, fn ($q) => $q->whereKey($staffId))->get()->keyBy(fn (MosqueStaff $s) => (string) $s->getKey());
        $key = $by === 'person' ? 'staff_id::text' : 'month';
        $wages = MosqueWage::query()->withoutGlobalScope('business')->whereIn('staff_id', $people->keys())->standing()->whereBetween('month', [substr($from, 0, 7), substr($to, 0, 7)])->toBase()->groupByRaw($key)
            ->selectRaw("{$key} as key, sum(pay_paisa) as pay, sum(add_paisa) as add, sum(less_paisa) as less, sum(total_paisa) as total")->get()->keyBy('key');
        $day = $by === 'person' ? 'mosque_payments.staff_id::text' : "to_char(r.paid_on, 'YYYY-MM')";
        $paid = MosquePayment::query()->withoutGlobalScope('business')->whereIn('mosque_payments.staff_id', $people->keys())->standing()->join('mosque_pay_runs as r', 'r.id', '=', 'mosque_payments.run_id')->whereBetween('r.paid_on', [$from, $to])->toBase()
            ->groupByRaw($day)->selectRaw("{$day} as key, sum(mosque_payments.amount_paisa) as n")->pluck('n', 'key');
        $owed = $by === 'person' ? MosquePay::balances($id, $people->values()) : [];
        $keys = $wages->keys()->merge($paid->keys())->merge(array_keys(array_filter($owed, fn (array $b) => $b['owed'] > 0)))->unique();

        return $keys->map(function ($k) use ($wages, $paid, $owed, $people, $by) {
            $k = (string) $k;
            $w = $wages[$k] ?? null;
            $label = $by === 'month' ? MosquePay::month($k) : ($people[$k]?->name() ?? '').' ('.($people[$k]?->postLabel() ?? '').')';

            return ['key' => $k, 'label' => $label, 'pay' => (int) ($w->pay ?? 0), 'add' => (int) ($w->add ?? 0), 'less' => (int) ($w->less ?? 0), 'total' => (int) ($w->total ?? 0), 'paid' => (int) ($paid[$k] ?? 0), 'owed' => $owed[$k]['owed'] ?? 0];
        })->sortBy(fn (array $r) => $by === 'month' ? $r['key'] : $r['label'])->values()->all();
    }
}
