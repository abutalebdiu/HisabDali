<?php

namespace App\Modules\Purchases\Controllers;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Purchases\Requests\PurchaseReturnRequest;
use App\Modules\Purchases\Requests\ReverseVoucherRequest;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Purchases\Support\PurchaseForm;
use App\Modules\Purchases\Support\PurchaseMath;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Purchases\Support\PurchaseText;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M11.03 Purchase return: from a purchase, give back part or all of what
 * was bought (never more than bought minus returned, BR-M11.03-01). The
 * value comes off what is owed to the supplier, the rest comes back as
 * money. One return page, and reverse. Written by hand (batch 4).
 */
class PurchaseReturnController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $returns = Voucher::query()->ofType('purchase_return')->search($q)->with(['party', 'ref'])
            ->orderByDesc('voucher_date')->orderByDesc('created_at')
            ->paginate(config('hisabdali.lists.per_page'))->withQueryString();

        return view('purchases::purchase_returns.index', ['returns' => $returns, 'search' => $q]);
    }

    public function create(Request $request, Voucher $purchase): View|RedirectResponse
    {
        abort_unless($purchase->voucher_type === 'purchase', 404);

        if (! $purchase->isPosted()) {
            return redirect()->route('panel.purchases.show', $purchase)
                ->with('error', __('purchase_returns.messages.original_reversed', ['number' => $purchase->number]));
        }

        $business = CurrentBusiness::get();
        $purchase->load(['party', 'lines' => fn ($q) => $q->orderBy('line_no'), 'lines.item.baseUnit', 'lines.unit', 'lines.store']);
        $returnable = PurchaseDues::returnable($purchase);

        $rows = $purchase->lines->filter(fn (VoucherLine $l) => isset($returnable[$l->id]))->map(function (VoucherLine $l) use ($returnable) {
            $factor = Num::parse((string) ($l->factor ?? '1'), Num::FACTOR) ?: 1000000;
            $left = $returnable[$l->id]['left'];

            return [
                'line' => $l,
                'bought' => $returnable[$l->id]['bought'],
                'returned' => $returnable[$l->id]['returned'],
                'left' => $left,
                // What is left in the unit it was bought in (the box takes that unit).
                'left_in_unit' => PurchaseText::plain(Num::format(Num::mulDiv($left, 1000000, $factor), 3)),
                'unit_value' => Num::parse((string) $l->qty_base, Num::QTY) > 0
                    ? PurchaseMath::returnValue($l->netPaisa(), Num::toBase(1000, $factor), Num::parse((string) $l->qty_base, Num::QTY)) : 0,
            ];
        })->values();

        if ($rows->every(fn ($r) => $r['left'] <= 0)) {
            return redirect()->route('panel.purchases.show', $purchase)->with('error', __('purchase_returns.messages.nothing_left'));
        }

        // Batch 37 (M60.04): opened from the list of lots that go out of date, that lot goes back and no other.
        $lotId = old('lines') === null ? $request->query('lot') : collect((array) old('lines'))->pluck('lot_id')->filter()->first();

        $lot = is_string($lotId) && Str::isUuid($lotId) ? \App\Modules\Lots\Models\Lot::query()->where('source_ref_id', $purchase->getKey())->where('qty_balance', '>', 0)->find($lotId) : null;
        $same = $lot === null ? collect() : $rows->pluck('line')->filter(fn (VoucherLine $l) => (string) $l->item_id === (string) $lot->item_id);
        $lotLine = $same->count() < 2 ? $same->first() : $same->first(fn (VoucherLine $l) => data_get($l->meta, 'expiry_date') === $lot->expires_on?->toDateString());

        $unseen = $purchase->party_id && Suppliers::owedUnseen($business, (string) $purchase->party_id); // batch 42

        return view('purchases::purchase_returns.create', [
            'lot' => $lotLine === null ? null : $lot,
            'lotLine' => (string) $lotLine?->id,
            'purchase' => $purchase,
            'rows' => $rows,
            'stores' => PurchaseForm::stores($business, $rows->map(fn ($r) => $r['line']->stock_location_id)->all()),
            'paymentAccounts' => PurchaseForm::paymentAccounts($business),
            'cashAccount' => Suppliers::accountId($business, PurchaseSettings::account('cash')),
            'owed' => $purchase->party_id && ! $unseen ? Suppliers::owed($business, $purchase->party_id) : 0,
            'owedUnseen' => $unseen,
        ]);
    }

    public function store(PurchaseReturnRequest $request, Voucher $purchase): RedirectResponse
    {
        abort_unless($purchase->voucher_type === 'purchase', 404);

        try {
            \App\Modules\Serials\Support\PageSale::checkSentBack($purchase, (array) $request->validated('lines')); // batch 38 (M63.01)
            $return = PurchaseBook::purchaseReturn(CurrentBusiness::get(), $purchase, $request->validated(), $request->user()?->id);
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;
            $field = $e instanceof VoucherException ? ($e->field() ?? 'form') : 'form';

            return back()->withInput()->withErrors([$field => $message])->with('error', $message);
        }

        return redirect()->route('panel.purchases.return_show', $return)
            ->with('success', __('purchase_returns.messages.saved', ['number' => $return->number, 'amount' => PurchaseText::money($return->total_paisa)]));
    }

    public function show(Voucher $purchaseReturn): View
    {
        abort_unless($purchaseReturn->voucher_type === 'purchase_return', 404);

        $purchaseReturn->load(['party', 'ref', 'creator', 'reverser', 'lines' => fn ($q) => $q->orderBy('line_no'), 'lines.item.baseUnit', 'lines.unit', 'lines.store', 'lines.account']);
        $journal = $purchaseReturn->journal_entry_id ? JournalEntry::query()->with('lines.account')->find($purchaseReturn->journal_entry_id) : null;
        $movements = $purchaseReturn->movements()->with(['item.baseUnit', 'store'])->get();

        return view('purchases::purchase_returns.show', ['voucher' => $purchaseReturn, 'journal' => $journal, 'movements' => $movements]);
    }

    public function reverse(ReverseVoucherRequest $request, Voucher $purchaseReturn): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        abort_unless($purchaseReturn->voucher_type === 'purchase_return', 404);

        try {
            PurchaseBook::reverse($purchaseReturn, $request->validated('reason'), $request->user()?->id);
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->withErrors(['reason' => $message])->with('error', $message);
        }

        return redirect()->route('panel.purchases.return_show', $purchaseReturn)
            ->with('success', __('purchases.messages.reversed', ['number' => $purchaseReturn->number]));
    }
}
