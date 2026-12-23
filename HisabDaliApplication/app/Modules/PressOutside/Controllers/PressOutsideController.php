<?php

namespace App\Modules\PressOutside\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressOutside\Models\PressOutsideRow;
use App\Modules\PressOutside\Models\PressOutsideWork;
use App\Modules\PressOutside\Requests\BackRequest;
use App\Modules\PressOutside\Requests\PriceRequest;
use App\Modules\PressOutside\Requests\ReasonRequest;
use App\Modules\PressOutside\Requests\WorkRequest;
use App\Modules\PressOutside\Support\Outside;
use App\Modules\PressOutside\Support\OutsideList;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Purchases\Support\Suppliers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M46.05 Work given outside: the list (late first), giving it, what came back, the slip. Prices only for who has service.press.outside.bill. Added by hand (batch 29). */
class PressOutsideController extends Controller
{
    use RefusesOutside;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $money = Outside::seesMoney();
        $tabs = $money ? OutsideList::TABS : array_values(array_diff(OutsideList::TABS, ['to_bill']));
        $tab = in_array($request->query('tab'), $tabs, true) ? (string) $request->query('tab') : 'out';
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $party = Str::isUuid($request->query('party')) ? (string) $request->query('party') : null;

        return view('press_outside::index', [
            'works' => OutsideList::of($business, $words !== '' || $party !== null ? 'all' : $tab, $words, $party)->paginate((int) PressSettings::get('per_page'))->withQueryString(),
            'tab' => $words !== '' || $party !== null ? null : $tab, 'tabs' => $tabs, 'words' => $words, 'party' => $party, 'suppliers' => OutsideList::suppliers($business), 'any' => Outside::query($business)->exists(), 'late' => OutsideList::late($business), 'money' => $money,
        ]);
    }

    /** ?job=… puts the job into the first row. */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $wanted = $request->query('job');
        $jobs = Jobs::query($business)->whereIn('state', [PressJob::PLANNED, PressJob::ACTIVE, PressJob::READY])->orderByDesc('serial')->limit(200)->get();
        $job = Str::isUuid($wanted) ? PressJob::query()->where('state', '<>', PressJob::CANCELLED)->find($wanted) : null;
        $job !== null && ! $jobs->contains($job) && $jobs->prepend($job);
        $options = Suppliers::options();

        return view('press_outside::create', [
            'job' => $job, 'jobs' => $jobs->mapWithKeys(fn (PressJob $j) => [(string) $j->getKey() => $j->number().', '.$j->name.' ('.$j->customer_name.')'])->all(), 'kinds' => Outside::kinds($business), 'suppliers' => $options['suppliers'], 'others' => $options['others'],
            'today' => PressSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'rows' => (int) PressSettings::get('outside_rows'), 'money' => Outside::seesMoney(),
        ]);
    }

    public function store(WorkRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $work = Outside::give(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.press_outside.show', $work)->with('success', __('press_outside.done.given', ['work' => $work->number()]));
        });
    }

    public function show(PressOutsideWork $work): View
    {
        $work->load(['party', 'creator:id,name', 'rows.job', 'rows.backs', 'rows.billRow.bill.voucher', 'backs.row']);

        return view('press_outside::show', ['work' => $work, 'money' => Outside::seesMoney(), 'today' => PressSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'bills' => $work->rows->map(fn (PressOutsideRow $r) => $r->billRow?->bill)->filter()->unique('id')->values()]);
    }

    /** What goes with the goods: no price. */
    public function print(Request $request, PressOutsideWork $work): View
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'challan', paper: $request->query('paper') === 'a5' ? 'a5' : null);

        return view('press_outside::print', ['layout' => $layout, 'title' => __('press_outside.print.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $work->no), 'docDate' => PrintLayout::num($layout, $work->day->format('d-m-Y')), 'work' => $work->load(['party', 'rows.job'])]);
    }

    public function back(BackRequest $request, PressOutsideWork $work): RedirectResponse
    {
        return $this->step($work, 'back', fn (string $user) => Outside::back($work, $request->details(), $user));
    }

    public function undoBack(Request $request, PressOutsideWork $work): RedirectResponse
    {
        return $this->step($work, 'back_undone', fn (string $user) => Outside::undoBack($work, Str::isUuid($request->input('key')) ? (string) $request->input('key') : (string) Str::uuid(), $user));
    }

    public function close(ReasonRequest $request, PressOutsideWork $work): RedirectResponse
    {
        return $this->step($work, 'closed', fn (string $user) => Outside::close($work, (string) $request->validated('reason'), $user));
    }

    public function cancel(ReasonRequest $request, PressOutsideWork $work): RedirectResponse
    {
        return $this->step($work, 'cancelled', fn (string $user) => Outside::cancel($work, (string) $request->validated('reason'), $user));
    }

    public function price(PriceRequest $request, PressOutsideRow $row): RedirectResponse
    {
        return $this->step($row->work, 'priced', fn () => Outside::agree($row, $request->validated('basis'), filled($request->validated('price')) ? Money::toPaisa((string) $request->validated('price')) : null));
    }

    /** @param Closure(string): mixed $do */
    private function step(PressOutsideWork $work, string $done, Closure $do): RedirectResponse
    {
        return $this->trying(function () use ($work, $done, $do) {
            $do((string) request()->user()->getKey());

            return redirect()->route('panel.press_outside.show', $work)->with('success', __('press_outside.done.'.$done, ['work' => $work->number()]));
        });
    }
}
