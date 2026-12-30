<?php

namespace App\Modules\Hatchery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hatchery\Models\HatchLot;
use App\Modules\Hatchery\Models\HatchSaleLine;
use App\Modules\Hatchery\Requests\HatchSaleRequest;
use App\Modules\Hatchery\Support\HatchFigures;
use App\Modules\Hatchery\Support\HatchSales;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Hatchery\Support\HatchWords;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.05 Sales of spawn and fry: the list, the form with several rows, one sale, its receipt, taking it back. Added by hand (batch 47). */
class HatchSaleController extends Controller
{
    use HatchPages;

    public function index(Request $request): View
    {
        $period = $this->period($request);
        $query = HatchSales::query($this->business())->standing()->whereBetween('day', [$period->from->toDateString(), $period->to->toDateString()]);
        $sums = (clone $query)->toBase()->selectRaw('count(*) as n, coalesce(sum(total_paisa), 0)::bigint as paisa')->first();

        return view('hatchery::sales.index', ['sales' => $query->with(['lines.lot', 'party', 'voucher'])->orderByDesc('day')->orderByDesc('created_at')->paginate((int) HatchSettings::get('per_page'))->withQueryString(), 'sums' => $sums, 'period' => $period, 'debtors' => HatchFigures::debtors($this->business())]);
    }

    public function create(Request $request): View
    {
        $lots = Lots::here($this->business())->filter(fn (HatchLot $l) => $l->getAttribute('left') > 0)->values();
        $rows = is_array($old = old('lines')) ? $old : [];

        return view('hatchery::sales.create', [
            'lots' => $lots, 'options' => $lots->mapWithKeys(fn (HatchLot $l) => [(string) $l->getKey() => HatchWords::option($l, (int) $l->getAttribute('left'))])->all(), 'stages' => $lots->mapWithKeys(fn (HatchLot $l) => [(string) $l->getKey() => $l->stage])->all(),
            'first' => is_string($id = $request->query('lot')) ? $id : ($lots->count() === 1 ? (string) $lots[0]->getKey() : null), 'party' => is_string($p = $request->query('party')) ? $p : null, 'units' => HatchSaleLine::UNITS,
            'n' => min((int) HatchSettings::get('sale_rows_max'), max((int) HatchSettings::get('sale_rows'), count($rows))), 'most' => (int) HatchSettings::get('sale_rows_max'), 'formKey' => (string) Str::uuid(),
        ] + $this->pays());
    }

    public function store(HatchSaleRequest $request): RedirectResponse
    {
        return $this->doing(fn () => redirect()->route('panel.hatchery.sales.show', HatchSales::write($this->business(), $request->details(), (string) $request->user()->getKey()))->with('success', __('hatchery.done.sale')));
    }

    public function show(string $sale): View
    {
        $b = $this->business();
        $row = HatchSales::find($b, $sale);

        return view('hatchery::sales.show', ['sale' => $row, 'due' => $row->party_id === null ? 0 : PartyBalances::receivable((string) $b->getKey(), (string) $row->party_id), 'message' => HatchWords::message($b->name, $row), 'mayUndo' => ! $row->isUndone() && Access::allows('agri.fishery.hatchery.manage')]);
    }

    /** The small paper for the buyer. */
    public function receipt(Request $request, string $sale): View
    {
        $row = HatchSales::find($this->business(), $sale);
        $paper = in_array($request->query('paper'), PosSettings::papers(), true) ? (string) $request->query('paper') : (string) PosSettings::get('default_paper');
        $layout = PrintLayout::for($this->business(), 'receipt', null, $paper);

        return view('hatchery::print.receipt', ['layout' => $layout, 'title' => __('hatchery.receipt.title', [], $layout['language']), 'docNumber' => (string) $row->voucher?->number, 'docDate' => PrintLayout::num($layout, $row->day->format('d-m-Y')), 'sale' => $row, 'paper' => $paper, 'papers' => PosSettings::papers()]);
    }

    public function undo(UndoTradeRequest $request, string $sale): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $sale) {
            HatchSales::undo($row = HatchSales::find($this->business(), $sale), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.hatchery.sales.show', $row)->with('success', __('hatchery.done.undone'));
        });
    }
}
