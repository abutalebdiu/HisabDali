<?php

namespace App\Modules\EduPay\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\EduPay\Requests\PayRequest;
use App\Modules\EduPay\Support\PayText;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\EduPay\Support\Slips;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M74.04 A month reckoned: looked at first, then written, for one teacher or for all; the slip on paper. By hand (batch 44): it is a process, no list with a form. */
class EduPaySlipController extends Controller
{
    use PayPages;

    /** ?month=2027-01&until=2027-01-15&teacher=… */
    public function month(Request $request): View
    {
        $b = self::business();
        $now = substr(Reckon::today(), 0, 7);
        $month = self::askedMonth($request) ?? self::waiting($now);
        $typed = $request->query('until');
        $typed = is_string($typed) ? trim((string) BanglaInput::digits($typed)) : '';
        $until = Reckon::until($month, preg_match('/^20\d\d-\d\d-\d\d$/', $typed) && str_starts_with($typed, $month) ? $typed : null);
        $one = is_string($request->query('teacher')) && Str::isUuid($request->query('teacher')) ? strtolower($request->query('teacher')) : null;
        $rows = Reckon::month($b, $month, $until, $one === null ? null : [$one]);
        $first = CarbonImmutable::parse($month.'-01');

        return view('edu_pay::month', [
            'month' => $month, 'until' => $until, 'last' => Reckon::until($month), 'one' => $one, 'rows' => $rows, 'nobody' => $one === null ? Reckon::nobody($b, $month, $until) : [],
            'slips' => EduPaySlip::query()->standing()->where('month', $month)->when($one !== null, fn ($q) => $q->where('teacher_id', $one))->with(['teacher.party', 'lines.group', 'voucher'])->orderBy('created_at')->get()->sortBy(fn (EduPaySlip $s) => mb_strtolower($s->teacher->name()))->values(),
            'before' => $first->subMonth()->format('Y-m'), 'after' => $month < $now ? $first->addMonth()->format('Y-m') : null, 'manage' => self::mayManage(), 'mayUndo' => self::mayUndo(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(PayRequest $request): RedirectResponse
    {
        $v = $request->validated();
        $back = route('panel.coaching_pay.month', array_filter(['month' => $v['month'], 'until' => $v['until'] ?? null, 'teacher' => $v['teacher'] ?? null]));

        return $this->doing(function () use ($request, $v) {
            $done = Slips::write(self::business(), $v['month'], $request->rows(), ['until' => $v['until'] ?? null, 'day' => $v['day'], 'key' => $request->key()], (string) $request->user()->getKey());
            $words = __('edu_pay.done.written', ['month' => Reckon::name($v['month']), 'n' => Display::number($done->count()), 'sum' => Money::show((int) $done->sum('total_paisa'))]);

            return redirect()->to(isset($v['teacher']) ? route('panel.coaching_pay.teacher', $v['teacher']) : route('panel.coaching_pay.month', ['month' => $v['month']]))->with('success', $words);
        }, $back);
    }

    /** The slip of a month, to print or to copy as text. */
    public function show(string $slip): View
    {
        $row = self::find($slip);
        $layout = PrintLayout::for(self::business(), 'receipt', null, 'a5');

        return view('edu_pay::print.slip', ['layout' => $layout, 'title' => __('edu_pay.slip.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $row->voucher->number), 'docDate' => PrintLayout::date($layout, $row->voucher->voucher_date),
            'slip' => $row, 'lines' => PayText::lines($row, $layout['language']), 'text' => PayText::slip($row, self::business())]);
    }

    public function undo(PayRequest $request, string $slip): RedirectResponse
    {
        $row = self::find($slip);
        $back = route('panel.coaching_pay.teacher', $row->teacher_id);

        return $this->doing(function () use ($request, $row, $back) {
            VoucherAccess::assertMayTakeBack();
            Slips::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __('edu_pay.done.slip_undone'));
        }, $back);
    }

    private static function find(string $id): EduPaySlip
    {
        return EduPaySlip::query()->with(['teacher.party', 'voucher', 'lines.group'])->findOrFail($id);
    }

    /** The month before while something waits there, else this one. */
    private static function waiting(string $month): string
    {
        $last = CarbonImmutable::parse($month.'-01')->subMonth()->format('Y-m');

        return collect(Reckon::month(self::business(), $last))->contains(fn (array $r) => $r['sum'] > 0) ? $last : $month;
    }
}
