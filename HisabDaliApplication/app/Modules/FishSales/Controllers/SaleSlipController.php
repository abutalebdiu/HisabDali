<?php

namespace App\Modules\FishSales\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FishArots\Support\Arots;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Requests\SaleSlipRequest;
use App\Modules\FishSales\Support\FishSaleSettings;
use App\Modules\FishSales\Support\Slips;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.04 The slip of an arotdar: the form, and taking one back. Added by hand (batch 47). */
class SaleSlipController extends Controller
{
    use RefusesFishSale;

    public function create(FishSale $sale): View|RedirectResponse
    {
        abort_unless($sale->isArot(), 404);

        if ($sale->isUndone() || $sale->state !== FishSale::SENT) {
            return redirect()->route('panel.fish_sales.show', $sale);
        }

        $sale->load(['rows.batch.unit.asset', 'party']);
        [$pays, $cash] = $this->pays();

        return view('fish_sales::slip', [
            'sale' => $sale, 'left' => Slips::left($sale), 'pct' => $sale->party_id === null ? null : Arots::of(CurrentBusiness::get(), (string) $sale->party_id)?->commission_pct,
            'payments' => $pays, 'payment' => $cash, 'today' => FishSaleSettings::today(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(SaleSlipRequest $request, FishSale $sale): RedirectResponse
    {
        return $this->doing(function () use ($request, $sale) {
            Slips::write($sale, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_sales.show', $sale)->with('success', __('fish_sales.done.slip'));
        });
    }

    public function undo(UndoTradeRequest $request, FishSale $sale, string $slip): RedirectResponse
    {
        $row = $sale->slips()->findOrFail($slip);

        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $sale, $row) {
            Slips::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_sales.show', $sale)->with('success', __('fish_sales.done.slip_undone'));
        });
    }
}
