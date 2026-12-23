<?php

namespace App\Modules\LaundryBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\LaundryBills\Models\LaundryBill;
use App\Modules\LaundryBills\Requests\LaundryMoneyRequest;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryClaims\Support\Claims;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Requests\VoucherReverseRequest;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M43.05 Bills of a laundry: the list of a day, the money of an order (bill, advance, what is due), one bill, its receipt, taking it back. Added by hand (batch 27). */
class LaundryBillController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = Bills::today();
        $given = is_string($request->query('day')) ? BanglaInput::digits($request->query('day')) : '';
        $day = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $given, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? min($given, $today) : $today;
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $digits = (string) BanglaInput::digits($words);
        $like = fn (string $s) => '%'.addcslashes(mb_strtolower($s), '\\%_').'%';

        $bills = LaundryBill::query()->with(['voucher', 'party:id,name', 'order'])
            ->when($words === '', fn ($q) => $q->where('day', $day), fn ($q) => $q->where(fn ($w) => $w->whereHas('voucher', fn ($v) => $v->whereRaw('lower(number) like ?', [$like($digits)]))
                ->orWhereHas('order', fn ($o) => $o->when(ctype_digit($digits) && strlen($digits) < 9, fn ($o) => $o->where('serial', (int) $digits), fn ($o) => $o->whereRaw('lower(customer_name) like ?', [$like($words)])))
                ->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like($words)]))))
            ->orderByDesc('day')->orderByDesc('created_at')->paginate((int) LaundrySettings::get('per_page'))->withQueryString();
        $sums = LaundryBill::query()->standing()->where('day', $day)->selectRaw('count(*) as bills, coalesce(sum(total_paisa), 0) as total, coalesce(sum(advance_paisa), 0) as advance')->first();

        return view('laundry_bills::index', ['bills' => $bills, 'day' => $day, 'today' => $today, 'words' => $words, 'sums' => $sums, 'waiting' => Bills::waiting($business)->count(),
            'figures' => Bills::figuresOf($business, $bills->getCollection()->filter->stands()->pluck('order')->filter())]);
    }

    /** The money of one order: ?order=… and &advance=1 for money before the bill. */
    public function create(Request $request): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $order = Str::isUuid($id = $request->query('order')) ? LaundryOrder::query()->with(['party', 'lines.garment', 'lines.work'])->find($id) : null;

        if ($order === null) {
            return redirect()->route('panel.laundry_bills.waiting');
        }

        $figures = Bills::figures($order);

        if ($order->state === LaundryOrder::CANCELLED) {
            return redirect()->route('panel.laundry_bills.advances')->with('error', __('laundry_bills.errors.cancelled'));
        }
        if ($figures['bill_id'] !== null && $figures['due'] === 0) {
            return redirect()->route('panel.laundry_bills.show', $figures['bill_id']);
        }

        $userId = (string) $request->user()->getKey();
        PosOutlets::ensureDefault($business, $userId);
        $outlets = PosOutlets::forUser($business, $userId);
        $outlet = PosOutlets::last($business, $userId) ?? $outlets->first();

        return view('laundry_bills::create', [
            'order' => $order, 'figures' => $figures, 'mode' => $figures['bill_id'] !== null ? 'due' : ($request->boolean('advance') ? 'advance' : 'bill'), 'credit' => $figures['billed'] ? 0 : max(0, Bills::credit($business, $order->party_id)),
            'outlets' => $outlets->mapWithKeys(fn ($o) => [(string) $o->getKey() => $o->name])->all(), 'outletId' => $outlet?->getKey(),
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) ($outlet?->payment_account_id ?? SalesBook::cashAccountId($business)), 'key' => (string) old('form_key', Str::uuid()),
        ]);
    }

    /** Makes the bill, or takes what is due on it. */
    public function store(LaundryMoneyRequest $request, LaundryOrder $order): RedirectResponse
    {
        return $this->trying(function () use ($request, $order) {
            $done = Bills::take($order, $request->payments(), (string) $request->user()->getKey(), $request->details());

            if ($done instanceof LaundryBill) {
                return redirect()->route('panel.laundry_bills.show', $done)->with('success', __('laundry_bills.done.created', ['number' => Display::digits($done->number()), 'total' => Money::show($done->total_paisa)]).self::change($done->change_paisa));
            }

            $to = ($bill = Bills::standing($order)) === null ? redirect()->route('panel.laundry_bills.waiting') : redirect()->route('panel.laundry_bills.show', $bill);

            return $done === null ? $to->with('error', __('laundry_bills.done.nothing')) : $to->with('success', self::paid('paid', $done));
        });
    }

    public function advance(LaundryMoneyRequest $request, LaundryOrder $order): RedirectResponse
    {
        return $this->trying(function () use ($request, $order) {
            // An empty sum is not "all of it" here: how much was paid has to be written.
            $done = Bills::advance($order, $request->payments(), (string) $request->user()->getKey(), ['auto_pay' => false] + $request->details());

            return redirect()->route('panel.laundry_bills.create', ['order' => $order, 'advance' => 1])->with('success', self::paid('advance', $done));
        });
    }

    public function show(LaundryBill $laundryBill): View
    {
        $laundryBill->load(['voucher.lines.account', 'party', 'order', 'creator:id,name', 'lines.orderLine.garment', 'lines.orderLine.work']);

        return view('laundry_bills::show', ['bill' => $laundryBill, 'figures' => self::figuresFor($laundryBill), 'claims' => Claims::ofOrder($laundryBill->order), 'block' => VoucherAccess::reverseBlock($laundryBill->voucher)]);
    }

    /** Small print, with what was paid before. */
    public function receipt(Request $request, LaundryBill $laundryBill): View
    {
        $laundryBill->load(['voucher.lines.account', 'party', 'order', 'outlet', 'creator:id,name', 'lines.orderLine.garment', 'lines.orderLine.work']);
        $paper = in_array($request->query('paper'), PosSettings::papers(), true) ? (string) $request->query('paper') : ($laundryBill->outlet?->receipt_paper ?: (string) PosSettings::get('default_paper'));
        $business = CurrentBusiness::get();
        $layout = PrintLayout::for($business, 'receipt', $laundryBill->outlet?->receipt_template_id, $paper);

        return view('laundry_bills::receipt', [
            'layout' => $layout, 'title' => __('laundry_bills.receipt.title', [], $layout['language']), 'docNumber' => $laundryBill->number(), 'docDate' => PrintLayout::num($layout, $laundryBill->day->format('d-m-Y')),
            'bill' => $laundryBill, 'figures' => self::figuresFor($laundryBill), 'paper' => $paper, 'papers' => PosSettings::papers(), 'terms' => trim((string) LaundrySettings::of($business)['terms']),
        ]);
    }

    public function reverse(VoucherReverseRequest $request, LaundryBill $laundryBill): RedirectResponse
    {
        if (($no = VoucherAccess::reverseBlock($laundryBill->voucher)) !== null) {
            return back()->with('error', $no);
        }

        return $this->trying(function () use ($request, $laundryBill) {
            Bills::reverse($laundryBill, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.laundry_bills.show', $laundryBill)->with('success', __('laundry_bills.done.reversed', ['number' => Display::digits($laundryBill->number())]));
        });
    }

    /** Of a bill that stands: as it is now. Of one that was cancelled: as it was. @return array<string, mixed> */
    private static function figuresFor(LaundryBill $bill): array
    {
        return $bill->stands() ? Bills::figures($bill->order)
            : ['total' => $bill->total_paisa, 'vat' => $bill->vat_paisa, 'advance' => $bill->advance_paisa, 'paid' => (int) $bill->voucher->paid_paisa + $bill->advance_paisa, 'due' => 0, 'billed' => true, 'letoff' => 0, 'bill_id' => (string) $bill->getKey()];
    }

    private static function paid(string $what, Voucher $voucher): string
    {
        return __('laundry_bills.done.'.$what, ['sum' => Money::show((int) $voucher->total_paisa)]).self::change((int) $voucher->metaValue('laundry_change_paisa', 0));
    }

    private static function change(int $paisa): string
    {
        return $paisa > 0 ? ' '.__('laundry_bills.done.change', ['sum' => Money::show($paisa)]) : '';
    }
}
