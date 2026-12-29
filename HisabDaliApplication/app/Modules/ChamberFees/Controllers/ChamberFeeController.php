<?php

namespace App\Modules\ChamberFees\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\ChamberFees\Models\ChamberFee;
use App\Modules\ChamberFees\Requests\ChamberFeeRequest;
use App\Modules\ChamberFees\Support\FeeRates;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberFees\Support\VisitFeeSettings;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPlaces\Support\Here;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M76.02 Visit fees: the day, taking one, what is not taken yet, receipts. Written by hand: vouchers, no list-and-form page. A patient is the number of his serial here (batch 44). */
class ChamberFeeController extends Controller
{
    use ChamberFeePages;

    /** One day (?day=): who has not paid yet, and what was taken. */
    public function index(Request $request): View
    {
        $today = ChamberSettings::today();
        $day = min(self::dayAsked($request) ?? $today, $today);
        $at = CarbonImmutable::parse($day);
        $here = Here::look($request, self::business());
        $place = $here === null ? null : (string) $here->getKey();
        $fees = VisitFees::query(self::business())->where('day', $day)->when($place, fn ($q) => $q->whereHas('serial', fn ($s) => $s->where('place_id', $place)))->with(['serial', 'account'])->orderByDesc('number')->get();
        $before = CarbonImmutable::parse($today)->subDays(VisitFeeSettings::get('unpaid_days'))->toDateString();

        return view('chamber_fees::index', [
            'day' => $day, 'today' => $today, 'before' => $at->subDay()->toDateString(), 'after' => $day < $today ? $at->addDay()->toDateString() : null, 'fees' => $fees, 'live' => $fees->filter->stands(), 'takings' => VisitFees::takings(self::business(), $day, $place), 'place' => $here,
            'open' => VisitFees::unpaid(self::business(), $day, $day, false, $place)->orderBy('from_time')->orderBy('number')->limit(VisitFeeSettings::get('per_page'))->get(),
            'older' => $day === $today ? VisitFees::unpaid(self::business(), $before, CarbonImmutable::parse($today)->subDay()->toDateString(), true, $place)->count() : 0,
            'listed' => FeeRates::query(self::business())->exists(),
        ]);
    }

    /** Done serials of the last days nothing was taken for. */
    public function unpaid(Request $request): View
    {
        $here = Here::look($request, self::business());
        $today = CarbonImmutable::parse(ChamberSettings::today());

        return view('chamber_fees::unpaid', ['days' => VisitFeeSettings::get('unpaid_days'), 'place' => $here, 'serials' => VisitFees::unpaid(self::business(), $today->subDays(VisitFeeSettings::get('unpaid_days'))->toDateString(), $today->toDateString(), true, $here?->getKey())->orderByDesc('day')->orderBy('from_time')->orderBy('number')->paginate(VisitFeeSettings::get('per_page'))->withQueryString()]);
    }

    /** ?serial=ID; without one the next serial of today is given in the same press. */
    public function create(Request $request): View|RedirectResponse
    {
        $serial = null;

        if ($request->query('serial') !== null) {
            $serial = Serials::find(self::business(), is_string($request->query('serial')) ? $request->query('serial') : '') ?? abort(404);

            if (($fee = VisitFees::of($serial)) !== null) {
                return redirect()->route('panel.chamber_fees.receipt', $fee);
            }
        }

        // Who has no serial yet gets one at the chamber somebody works in (M76.04); a serial has its own.
        $here = $serial === null ? Here::at($request, self::business()) : null;
        $place = $serial === null ? $here?->getKey() : $serial->place_id;
        $accounts = MoneyAccounts::options();
        $manage = Access::allows('health.chamber.fee.manage');
        $proposed = $serial === null ? ['kind' => 'new', 'last' => null] : VisitFees::propose(self::business(), $serial);

        return view('chamber_fees::take', [
            'serial' => $serial, 'rates' => FeeRates::on(self::business(), VisitFees::priceDay($serial), $place), 'place' => $here, 'kind' => $proposed['kind'], 'last' => PatientGate::names(self::business()) ? $proposed['last'] : null, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => ChamberSettings::today(), 'key' => (string) Str::uuid(),
            'manage' => $manage, 'less' => $manage ? 100 : VisitFeeSettings::lessPercent(self::business()), 'sittings' => $serial === null && Access::allows('health.chamber.serial.record') ? Hours::on(self::business(), ChamberSettings::today(), $place) : collect(), 'mayGive' => $serial !== null || Access::allows('health.chamber.serial.record'),
        ]);
    }

    public function store(ChamberFeeRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            [$business, $by, $manage] = [self::business(), (string) $request->user()->getKey(), Access::allows('health.chamber.fee.manage')];
            $serial = blank($v['serial'] ?? null) ? null : (Serials::find($business, (string) $v['serial']) ?? abort(404));
            // A serial is given by who may give one.
            abort_if($serial === null && ! Access::allows('health.chamber.serial.record'), 403);
            // A sitting that is named decides over the chamber.
            $place = $serial !== null ? $serial->place_id : (Hours::on($business, ChamberSettings::today())->first(fn (object $s) => (string) $s->schedule->getKey() === strtolower((string) ($v['sitting'] ?? '')))->place ?? Places::find($business, $v['place'] ?? null)?->getKey());
            $rate = FeeRates::on($business, VisitFees::priceDay($serial), $place)[$v['kind']];
            [$taken, $whole] = [$request->taken(), $rate?->amount_paisa];
            $data = ['kind' => $v['kind'], 'paisa' => $whole ?? (int) $taken, 'less' => $whole === null || $taken === null ? 0 : $whole - $taken, 'why' => $v['why'] ?? null, 'day' => $v['day'] ?? ChamberSettings::today(), 'account_id' => $v['account_id'] ?? null, 'form_key' => strtolower((string) $v['form_key'])];
            $fee = $serial === null
                ? VisitFees::walkIn($business, $data + ['place' => $place, 'sitting' => $v['sitting'] ?? null, 'sure' => $request->boolean('sure')], $by, $manage)
                : VisitFees::take($business, $serial, $data, $by, $manage);

            return redirect()->route('panel.chamber_fees.receipt', $fee)->with('success', __('chamber_fees.done.'.($fee->paid_paisa > 0 ? 'taken' : 'free'), ['serial' => $fee->serial->label(), 'sum' => Money::show($fee->paid_paisa)]));
        });
    }

    public function show(string $fee): View
    {
        $fee = self::own($fee);

        return view('chamber_fees::receipt', ['fee' => $fee, 'text' => (string) __('chamber_fees.receipt.text'.($fee->paid_paisa > 0 ? '' : '_free'), ['business' => self::business()->name, 'receipt' => $fee->receiptLabel(), 'date' => Display::date($fee->day), 'serial' => $fee->serial->label(), 'sum' => Money::show($fee->paid_paisa)]),
            'mayUndo' => Access::allows('health.chamber.fee.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse())]);
    }

    /** Two on a page: one for the patient, one that stays (Ordinance of 1982, section 6(2)); ?paper=thermal80 one small slip. */
    public function paper(Request $request, string $fee): View
    {
        $fee = self::own($fee);
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a4';
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);

        return view('chamber_fees::print.receipt', ['layout' => $layout, 'title' => __('chamber_fees.receipt.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $fee->number), 'docDate' => PrintLayout::date($layout, $fee->day), 'fee' => $fee, 'paper' => $paper, 'name' => self::name($fee->serial)]);
    }

    public function undo(ChamberFeeRequest $request, string $fee): RedirectResponse
    {
        $fee = self::own($fee);

        return $this->doing(function () use ($request, $fee) {
            VoucherAccess::assertMayTakeBack();
            VisitFees::undo($fee, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.chamber_fees.receipt', $fee)->with('success', __('chamber_fees.done.undone'));
        });
    }

    private static function own(string $id): ChamberFee
    {
        return VisitFees::find(self::business(), $id) ?? abort(404);
    }

    /** The name of the patient, only for his own paper: while names may be kept, and only for who may see them. */
    private static function name(ChamberSerial $serial): ?string
    {
        return $serial->patient_id !== null && PatientGate::names(self::business()) ? $serial->patient?->name() : null;
    }
}
