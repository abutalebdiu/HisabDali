<?php

namespace App\Modules\Quotations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Requests\QuotationAdvanceRequest;
use App\Modules\Quotations\Requests\QuotationInvoiceRequest;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Quotations\Support\QuotationInvoicer;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * M12.07 "Make invoice" (one click from the order or the quotation: the
 * form is filled with what is left on each line, the user picks the store
 * and may change the quantities for a part delivery) and the advance on
 * an order. Both go through the sales service (contract 5); see
 * QuotationInvoicer. Written by hand.
 */
class QuotationInvoiceController extends Controller
{
    public function create(Quotation $quotation): View|RedirectResponse
    {
        Quotations::refreshProgress($quotation);

        if (! $quotation->canInvoice()) {
            return redirect()->route('panel.quotations.show', $quotation)->with('error', __('quotations.errors.cannot_invoice', ['status' => __('quotations.options.status.'.$quotation->status)]));
        }

        $business = CurrentBusiness::get();
        $taken = Quotations::invoicedByLine($quotation);
        $items = SalesForms::itemChoices($business);
        $lines = $quotation->lines()->with(['unit', 'item'])->get()->map(function ($line) use ($taken, $items) {
            $left = max(0, $line->qtyMilli() - ($taken[(string) $line->id]['qty'] ?? 0));

            return [
                'line' => $line,
                'left' => $left,
                'stocked' => (bool) ($items[(string) $line->item_id]['stocked'] ?? ($line->item?->track_stock && $line->item?->item_type !== 'service')),
            ];
        });

        return view('quotations::quotations.invoice', [
            'quotation' => $quotation->loadMissing('party'),
            'lines' => $lines,
            'stores' => SalesForms::storeOptions($business),
            'defaultStore' => SalesForms::defaultStore($business),
            'accounts' => SalesBook::paymentAccounts($business),
            'cashAccount' => SalesBook::cashAccountId($business),
            'paymentRows' => (int) SalesSettings::get('max_payment_lines'),
            'advance' => Quotations::advancePaisa($quotation),
            'today' => QuotationSettings::today(),
        ]);
    }

    public function store(QuotationInvoiceRequest $request, Quotation $quotation): RedirectResponse
    {
        try {
            $sale = QuotationInvoicer::invoice(CurrentBusiness::get(), $quotation, $request->serviceData(), (string) Auth::id());
        } catch (QuotationException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }

        return redirect()->route('panel.sales.show', $sale)->with('success', __('quotations.flash.invoiced', [
            'order' => $quotation->displayNumber(),
            'number' => $sale->number,
            'total' => Money::show((int) $sale->total_paisa),
        ]));
    }

    public function advance(QuotationAdvanceRequest $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validated();

        try {
            $voucher = QuotationInvoicer::advance(CurrentBusiness::get(), $quotation, [
                'voucher_date' => $data['voucher_date'],
                'payments' => $data['payments'],
                'notes' => $data['notes'] ?? null,
            ], (string) Auth::id());
        } catch (QuotationException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }

        return redirect()->route('panel.quotations.show', $quotation)->with('success', __('quotations.flash.advance', [
            'number' => $voucher->number,
            'amount' => Money::show((int) $voucher->total_paisa),
        ]));
    }
}
