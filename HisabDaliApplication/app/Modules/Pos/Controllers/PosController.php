<?php

namespace App\Modules\Pos\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Requests\PosSaleRequest;
use App\Modules\Pos\Support\PosException;
use App\Modules\Pos\Support\PosForms;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosPrices;
use App\Modules\Pos\Support\PosSale;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\MemoData;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M14.01 POS counter, M14.02 receipt, M14.03 retail / wholesale price.
 * Written by hand (batch 9; not a CRUD page). Every route needs module M14
 * on (routes/panel/pos.php).
 *
 *  - /panel/pos opens the outlet the person used last, the only one they
 *    may sell at, or a list to pick from; the business's first outlet is
 *    made here when it has none.
 *  - /panel/pos/{outlet} is the counter: search by name or code, scan a
 *    barcode, quantity, price from the price lists, discounts within the
 *    role's limit, walk-in or a customer, money on one or more accounts,
 *    change shown.
 *  - rate and quote answer the page in JSON; store saves the bill through
 *    PosSale (SalesService::createSale, origin pos) and opens the receipt.
 */
class PosController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $userId = (string) Auth::id();

        PosOutlets::ensureDefault($business, $userId);

        if ($last = PosOutlets::last($business, $userId)) {
            return redirect()->route('panel.pos.screen', $last);
        }

        $outlets = PosOutlets::forUser($business, $userId);

        if ($outlets->count() === 1) {
            return redirect()->route('panel.pos.screen', $outlets->first());
        }

        return view('pos::pos.choose', ['outlets' => $outlets]);
    }

    public function screen(Outlet $outlet): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $userId = (string) Auth::id();

        if (! PosOutlets::maySell($business, $outlet, $userId)) {
            return redirect()->route('panel.pos.index')->with('error', __($outlet->isActive() ? 'pos.errors.not_your_outlet' : 'pos.errors.outlet_closed', ['name' => $outlet->name]));
        }

        PosOutlets::remember($business, $userId, $outlet);

        return view('pos::pos.screen', [
            'outlet' => $outlet,
            'outlets' => PosOutlets::forUser($business, $userId),
            'items' => PosForms::items($business, $outlet),
            'parties' => SalesForms::partyOptions(),
            'accounts' => SalesBook::paymentAccounts($business),
            'kind' => PosOutlets::lastKind($business, $userId) ?? (string) $outlet->price_kind,
            'kinds' => PosSettings::kinds(),
            'limit' => DiscountLimits::limitFor($business, $userId),
            'maxLines' => (int) PosSettings::get('max_lines'),
            'maxPayments' => (int) PosSettings::get('max_payment_lines'),
        ]);
    }

    /** JSON price of one line (M14.03): {"rate": "120.00"|null, "list_name": ?string, "source": "list"|"item"|null}. */
    public function rate(Request $request, Outlet $outlet): JsonResponse
    {
        $uuid = fn (string $key) => is_string($request->query($key)) && Str::isUuid((string) $request->query($key)) ? strtolower((string) $request->query($key)) : null;
        $itemId = $uuid('item_id');
        $none = ['rate' => null, 'list_name' => null, 'source' => null];

        if ($itemId === null || ! PosOutlets::maySell(CurrentBusiness::get(), $outlet, (string) Auth::id())) {
            return response()->json($none);
        }

        $found = PosPrices::rate(CurrentBusiness::get(), $outlet, $itemId, $uuid('unit_id'), $uuid('party_id'), (string) $request->query('kind', ''));

        return response()->json($found === null ? $none : ['rate' => $found['rate'], 'list_name' => $found['list_name'], 'source' => $found['source']]);
    }

    /** JSON figures of the bill as it stands (with VAT when it is on), or the refusal. */
    public function quote(PosSaleRequest $request, Outlet $outlet): JsonResponse
    {
        if (! PosOutlets::maySell(CurrentBusiness::get(), $outlet, (string) Auth::id())) {
            return response()->json(['error' => __('pos.errors.not_your_outlet', ['name' => $outlet->name]), 'field' => 'items'], 403);
        }

        try {
            $t = PosSale::quote(CurrentBusiness::get(), $outlet, $request->serviceData());
        } catch (SalesException $e) {
            return response()->json(['error' => $e->userMessage(), 'field' => $e->field], 422);
        }

        return response()->json([
            'subtotal' => Money::toTaka($t['subtotal']),
            'discount' => Money::toTaka($t['discount']),
            'vat' => Money::toTaka($t['vat']),
            'total' => Money::toTaka($t['total']),
        ]);
    }

    public function store(PosSaleRequest $request, Outlet $outlet): RedirectResponse
    {
        $business = CurrentBusiness::get();

        try {
            $done = PosSale::create($business, $outlet, $request->serviceData(), (string) Auth::id());
        } catch (PosException $e) {
            return back()->withInput()->withErrors([$e->field() => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }

        $voucher = $done['voucher'];
        $message = __('pos.saved', ['number' => $voucher->number, 'total' => Money::show((int) $voucher->total_paisa)]);
        if ($done['change_paisa'] > 0) {
            $message .= ' '.__('pos.change_line', ['change' => Money::show($done['change_paisa'])]);
        }

        return redirect()
            ->route('panel.pos.receipt', ['voucher' => $voucher, 'print' => PosSettings::forBusiness($business, 'auto_print') ? 1 : null])
            ->with('success', $message);
    }

    /** M14.02 the receipt of a sale (a POS bill or any sale), 80 mm by default, A5/A4 on request. */
    public function receipt(Request $request, Voucher $voucher): View
    {
        abort_unless($voucher->voucher_type === 'sale', 404);

        $business = CurrentBusiness::get();
        $outletId = (string) (((array) $voucher->meta)['outlet_id'] ?? '');
        $outlet = $outletId !== '' ? Outlet::query()->find($outletId) : null;

        $paper = Validator::make($request->query(), ['paper' => ['nullable', 'in:'.implode(',', PosSettings::papers())]])->fails()
            ? null : $request->query('paper');
        $paper = $paper ?: ($outlet?->receipt_paper ?: (string) PosSettings::get('default_paper'));

        $layout = PrintLayout::for($business, 'receipt', $outlet?->receipt_template_id, $paper);
        $pos = (array) (((array) $voucher->meta)['pos'] ?? []);

        return view('pos::pos.receipt', [
            'layout' => $layout,
            'title' => __('pos.receipt.title', [], $layout['language']),
            'docNumber' => (string) $voucher->number,
            'docDate' => PrintLayout::num($layout, $voucher->voucher_date?->format('d-m-Y') ?? ''),
            'memo' => MemoData::for($voucher),
            'voucher' => $voucher->load('creator'),
            'outlet' => $outlet,
            'tendered' => (int) ($pos['tendered_paisa'] ?? 0),
            'change' => (int) ($pos['change_paisa'] ?? 0),
            'papers' => PosSettings::papers(),
            'paper' => $paper,
            'autoPrint' => $request->boolean('print'),
            'reversed' => $voucher->status !== Voucher::POSTED,
        ]);
    }
}
