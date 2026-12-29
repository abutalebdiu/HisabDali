<?php

namespace App\Modules\EduPay\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduPay\Models\EduPayPayment;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\EduPay\Support\Pays;
use App\Modules\EduPay\Support\PaySettings;
use App\Modules\EduPay\Support\Rates;
use App\Modules\EduPay\Support\Reckon;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/** M74.04 The teachers with what this month comes to so far and what they are owed, and the page of one. By hand (batch 44): no table of its own stands behind them. */
class EduPayController extends Controller
{
    use PayPages;

    public function index(): View
    {
        $b = self::business();
        $month = substr(Reckon::today(), 0, 7);
        $last = CarbonImmutable::parse($month.'-01')->subMonth()->format('Y-m');
        $teachers = Teachers::all($b);
        $balances = Pays::balances($b, $teachers);
        $now = collect(Reckon::month($b, $month))->keyBy(fn (array $r) => (string) $r['teacher']->getKey());
        $before = collect(Reckon::month($b, $last));
        $written = EduPaySlip::query()->standing()->where('month', $month)->groupBy('teacher_id')->selectRaw('teacher_id, sum(total_paisa) as n')->toBase()->pluck('n', 'teacher_id');

        return view('edu_pay::index', [
            // Who has left stays while something is owed.
            'teachers' => $teachers->filter(fn (EduTeacher $t) => $t->isActive() || $balances[(string) $t->getKey()]['owed'] > 0 || isset($now[(string) $t->getKey()]))->values(),
            'balances' => $balances, 'now' => $now, 'written' => $written, 'month' => $month, 'last' => $before->contains(fn (array $r) => $r['sum'] > 0 || $r['open'] !== []) ? $last : null,
            'rated' => Rates::query($b)->exists(), 'total' => (int) array_sum(array_column($balances, 'owed')), 'manage' => self::mayManage(),
        ]);
    }

    public function teacher(string $teacher): View
    {
        $b = self::business();
        $t = Teachers::find($b, $teacher);
        $id = (string) $t->getKey();
        $rates = Rates::of($b, $id);
        $month = substr(Reckon::today(), 0, 7);

        return view('edu_pay::teacher', [
            'teacher' => $t, 'balance' => Pays::balances($b, [$t])[$id], 'rates' => $rates, 'states' => Rates::states($rates), 'now' => Reckon::of($b, $t, $month), 'month' => $month,
            'slips' => EduPaySlip::query()->where('teacher_id', $id)->with(['voucher', 'lines.group'])->orderByDesc('month')->orderByDesc('created_at')->limit(PaySettings::get('rows_on_page'))->get(),
            'payments' => EduPayPayment::query()->where('teacher_id', $id)->with(['voucher', 'account'])->orderByDesc('paid_on')->orderByDesc('created_at')->limit(PaySettings::get('rows_on_page'))->get(),
            'manage' => self::mayManage(), 'mayUndo' => self::mayUndo(),
        ]);
    }
}
