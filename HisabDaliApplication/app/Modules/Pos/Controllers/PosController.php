<?php

namespace App\Modules\Pos\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Support\CreditLimit;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Requests\PosSaleRequest;
use App\Modules\Pos\Support\PosCatalogue;
use App\Modules\Pos\Support\PosException;
use App\Modules\Pos\Support\PosOfflineBill;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosPrices;
use App\Modules\Pos\Support\PosSale;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\Pos\Support\PosShifts;
use App\Modules\Pos\Support\StockConflicts;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\MemoData;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
 *    Added by hand (batch 10): the page's script gets the receipt's address
 *    or the refusal as JSON; a form post without JavaScript is answered as
 *    before.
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
            'items' => PosCatalogue::items($business, $outlet),
            'parties' => SalesForms::partyOptions(),
            'accounts' => SalesBook::paymentAccounts($business),
            'kind' => PosOutlets::lastKind($business, $userId) ?? (string) $outlet->price_kind,
            'kinds' => PosSettings::kinds(),
            'limit' => DiscountLimits::limitFor($business, $userId),
            'maxLines' => (int) PosSettings::get('max_lines'),
            'maxPayments' => (int) PosSettings::get('max_payment_lines'),
            // Added by hand (batch 10): M10.06 reason box, M14.05 shift, M14.06 offline selling.
            'mayOverrideCredit' => CreditLimit::mayApprove($business, $userId),
            'shift' => PosShifts::openAt($outlet),
            'shiftRequired' => PosShifts::required($business),
            'openConflicts' => Access::allows('commerce.pos.stock_conflict.view') ? StockConflicts::openCount($business) : 0,
            'offline' => [
                'enabled' => (bool) PosSettings::forBusiness($business, 'offline_enabled'),
                'business' => (string) $business->getKey(),
                'business_name' => (string) $business->name,
                'outlet' => (string) $outlet->getKey(),
                'outlet_name' => (string) $outlet->name,
                'user' => $userId,
                'vat_inclusive' => VatBook::enabled($business) && VatBook::inclusive($business),
                'auto_print' => (bool) PosSettings::forBusiness($business, 'auto_print'),
                'catalogue_url' => route('panel.pos.catalogue', $outlet),
                'push_url' => route('panel.api_sync_push'),
                'worker_url' => route('panel.pos.worker'),
                'worker_scope' => route('panel.pos.index', absolute: false),
                'batch' => (int) PosSettings::get('offline.batch'),
                'retry_seconds' => (int) PosSettings::get('offline.retry_seconds'),
                'catalogue_minutes' => (int) PosSettings::get('offline.catalogue_minutes'),
                'timeout_seconds' => (int) PosSettings::get('offline.timeout_seconds'),
                'queue_max' => (int) PosSettings::get('offline.queue_max'),
            ],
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

    public function store(PosSaleRequest $request, Outlet $outlet): RedirectResponse|JsonResponse
    {
        $business = CurrentBusiness::get();

        try {
            \App\Modules\UsedPhones\Support\NeirAsk::check($business, (array) $request->input('items', [])); // batch 38 (M63.04): a used phone, asked once more
            $done = PosSale::create($business, $outlet, $request->serviceData(), (string) Auth::id());
        } catch (PosException $e) {
            return $request->expectsJson() ? self::refusal($e->userMessage(), $e->field())
                : back()->withInput()->withErrors([$e->field() => $e->userMessage()])->with('error', $e->userMessage());
        } catch (SalesException $e) {
            return $request->expectsJson() ? self::refusal($e->userMessage(), $e->field) : SalesForms::refused($e);
        } catch (\Throwable $e) {
            if ($request->expectsJson() && ($message = Vouchers::message($e)) !== null) {
                return self::refusal($message, 'items');
            }

            return SalesForms::refused($e);
        }

        $voucher = $done['voucher'];
        $message = __('pos.saved', ['number' => $voucher->number, 'total' => Money::show((int) $voucher->total_paisa)]);
        if ($done['change_paisa'] > 0) {
            $message .= ' '.__('pos.change_line', ['change' => Money::show($done['change_paisa'])]);
        }

        $receipt = route('panel.pos.receipt', ['voucher' => $voucher, 'print' => PosSettings::forBusiness($business, 'auto_print') ? 1 : null]);

        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['url' => $receipt, 'number' => $voucher->number, 'message' => $message]);
        }

        return redirect($receipt)->with('success', $message);
    }

    /** M14.06 What the counter (and the phone app) needs to go on selling without internet (Added by hand, batch 10). */
    public function catalogue(Outlet $outlet): JsonResponse
    {
        $business = CurrentBusiness::get();

        if (! PosOutlets::maySell($business, $outlet, (string) Auth::id())) {
            return self::refusal(__($outlet->isActive() ? 'pos.errors.not_your_outlet' : 'pos.errors.outlet_closed', ['name' => $outlet->name]), 'outlet_id', 403);
        }

        return response()->json(PosCatalogue::for($business, $outlet, (string) Auth::id()))->header('Cache-Control', 'no-store, private');
    }

    /** M14.06 The service worker that opens the counter page without internet (Added by hand, batch 10). */
    public function worker(): Response
    {
        return response(view('pos::pos.sw', ['hours' => (int) PosSettings::get('offline.cache_hours'), 'index' => route('panel.pos.index', absolute: false)])->render(), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            // The worker also covers /panel/pos itself, not only the addresses below it.
            'Service-Worker-Allowed' => route('panel.pos.index', absolute: false),
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /** M14.06 Bills that were made without internet, with what is marked on them (Added by hand, batch 10). */
    public function offline(Request $request): View
    {
        $business = CurrentBusiness::get();
        $userId = (string) Auth::id();
        $outlets = Outlet::query()->orderBy('name')->get()->filter(fn (Outlet $o) => PosOutlets::mayWorkAt($business, $o, $userId));
        $outletId = (string) $request->query('outlet', '');
        $flag = in_array($request->query('flag'), PosOfflineBill::FLAGS, true) ? (string) $request->query('flag') : '';
        $ids = $outlets->map(fn (Outlet $o) => (string) $o->getKey())->values()->all();

        $bills = Voucher::query()->with(['party', 'creator'])->where('voucher_type', 'sale')->where('origin', 'pos')
            ->where('meta->pos->offline', true)
            ->whereIn('meta->outlet_id', in_array($outletId, $ids, true) ? [$outletId] : $ids)
            ->when($flag !== '', fn ($q) => $q->whereJsonContains('flags', $flag))
            ->latest()->paginate((int) PosSettings::get('offline.per_page'))->withQueryString();

        return view('pos::pos.offline', ['bills' => $bills, 'outlets' => $outlets->mapWithKeys(fn (Outlet $o) => [(string) $o->getKey() => $o->name])->all(), 'outletId' => $outletId, 'flag' => $flag]);
    }

    /** A refusal the page's script shows, in the shape of a validation answer. */
    private static function refusal(string $message, string $field, int $status = 422): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => [$field => [$message]]], $status);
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
            // M14.06 (batch 10): a bill made without internet shows the slip number the customer has.
            'slipNo' => (string) ($pos['slip_no'] ?? ''),
        ]);
    }
}
