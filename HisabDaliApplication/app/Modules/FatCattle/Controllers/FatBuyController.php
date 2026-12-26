<?php

namespace App\Modules\FatCattle\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FatCattle\Models\FatBuy;
use App\Modules\FatCattle\Requests\FatBuyRequest;
use App\Modules\FatCattle\Support\FatBuys;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatList;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\FatWeights\Support\Weights;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M59.01 Buying animals: the form for one or several, the list by day with sums, one purchase, taking it back. Added by hand (batch 36). */
class FatBuyController extends Controller
{
    use RefusesFat;

    public function index(Request $request): View
    {
        $period = $this->period($request);
        $buys = $this->query($period)->paginate((int) config('hisabdali.lists.per_page'))->withQueryString();
        // The sum above the list is of all that stand in these days, not only of this page.
        $ids = $this->query($period)->reorder()->whereNull('undone_at')->pluck('id')->all();
        $sums = FatBuys::sums([...$ids, ...$buys->getCollection()->whereNotNull('undone_at')->map(fn (FatBuy $x) => (string) $x->getKey())->all()]);
        $all = FatList::add(collect($ids)->map(fn (string $id) => (new FatBuy)->forceFill(['id' => $id])), $sums);

        return view('fat_cattle::fat_buys.index', ['buys' => $buys, 'sums' => $sums, 'all' => $all, 'period' => $period, 'mayBuy' => $this->mayBuy()]);
    }

    public function create(Request $request): View
    {
        return view('fat_cattle::fat_buys.create', $this->payments() + ['formKey' => (string) Str::uuid(), 'today' => LivestockSettings::today(), 'lots' => FatCattle::lots(CurrentBusiness::get()), 'lot' => is_string($request->query('lot')) ? $request->query('lot') : null,
            'kinds' => collect((array) FatSettings::get('kinds'))->mapWithKeys(fn (string $k) => [$k => (string) __('livestock.kinds.'.$k)])->all(), 'parties' => $this->parties(), 'mayParty' => Access::allows(TradeRequest::PARTY_KEY), 'rows' => [(int) FatSettings::get('rows'), (int) FatSettings::get('rows_max')]]);
    }

    public function store(FatBuyRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $buy = FatBuys::write(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fat_buys.show', $buy)->with('success', __('fat_buys.done.bought'));
        });
    }

    public function show(string $buy): View
    {
        $b = CurrentBusiness::get();
        $row = FatBuys::find($b, $buy)->load(['party', 'animals.unitRow.asset']);
        $ids = $row->animals->pluck('livestock_unit_id')->all();
        $id = (string) $row->getKey();

        return view('fat_cattle::fat_buys.show', ['buy' => $row, 'sums' => FatBuys::sums([$id])[$id], 'trades' => FatBuys::trades($ids), 'weights' => Weights::many($b, $ids), 'busy' => $row->undone_at === null ? FatBuys::busy($row) : collect(),
            'mayUndo' => $row->undone_at === null && Access::allows('agri.livestock.money.reverse') && Access::allows('agri.livestock.unit.manage')]);
    }

    public function undo(UndoTradeRequest $request, string $buy): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $buy) {
            $row = FatBuys::find(CurrentBusiness::get(), $buy);
            FatBuys::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fat_buys.show', $row)->with('success', __('fat_buys.done.undone'));
        });
    }

    public function paper(Request $request): Response
    {
        return $this->file($request, false);
    }

    public function export(Request $request): Response
    {
        return $this->file($request, true);
    }

    // ------------------------------------------------------------------ steps

    private function file(Request $request, bool $excel): Response
    {
        $period = $this->period($request);
        $buys = $this->query($period)->whereNull('undone_at')->limit(2000)->get();

        return FatList::buys(CurrentBusiness::get(), $request->user(), $period, $buys, FatBuys::sums($buys->map(fn (FatBuy $x) => (string) $x->getKey())->all()), $excel);
    }

    private function query(?ReportPeriod $period): Builder
    {
        return FatBuy::query()->when($period, fn ($q) => $q->whereBetween('done_on', [$period->from->toDateString(), $period->to->toDateString()]))->with('party')->orderByDesc('done_on')->orderByDesc('created_at');
    }

    /** From the start unless days were chosen. */
    private function period(Request $request): ?ReportPeriod
    {
        return $request->has('period') ? ReportPeriod::fromRequest($request, 'this_month') : null;
    }

    private function mayBuy(): bool
    {
        return Access::allows('agri.livestock.money.create') && Access::allows('agri.livestock.unit.manage');
    }
}
