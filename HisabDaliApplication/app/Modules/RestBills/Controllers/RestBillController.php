<?php

namespace App\Modules\RestBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestBills\Requests\RestBillRequest;
use App\Modules\RestBills\Requests\RestQuickRequest;
use App\Modules\RestBills\Support\BillException;
use App\Modules\RestBills\Support\BillList;
use App\Modules\RestBills\Support\Bills;
use App\Modules\RestBills\Support\BillLook;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestSettings\Support\RestSettings;
use App\Modules\Sales\Support\MemoData;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Vouchers\Requests\VoucherReverseRequest;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M82.05 Bills of a restaurant: the list of a day, the bill of an order (whole or split), the draft for the table, receipt, taking back. Added by hand (batch 46). */
class RestBillController extends Controller
{
    use SaysNo;

    /** Paper of the draft and the receipt. */
    private const PAPERS = ['thermal80', 'thermal58', 'a5'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $given = is_string($request->query('day')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('day')) === 1 && strtotime($request->query('day')) !== false ? $request->query('day') : $today;
        $day = min($given, $today);
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) BanglaInput::digits($request->query('q')) : ''), 0, 40);
        $bills = BillList::page($business, $day, $words);

        return view('rest_bills::index', ['bills' => $bills, 'day' => $day, 'today' => $today, 'words' => $words, 'sums' => BillList::sums($business, $day), 'back' => BillList::returned($bills->pluck('voucher_id')->all()), 'waiting' => BillList::waiting($business)]);
    }

    public function create(Request $request, string $restOrder): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $order = $this->order($restOrder);

        if (! $order->isOpen()) {
            $bill = Bills::query($business)->where('order_id', $order->getKey())->where('stands', true)->latest('created_at')->first();

            return $bill === null ? redirect()->route('panel.rest_bills.index')->with('error', __('rest_bills.errors.not_open', ['order' => $order->label()])) : redirect()->route('panel.rest_bills.show', $bill);
        }

        $order->load(['lines', 'waiter', 'restTable', 'party']);
        $userId = (string) $request->user()->getKey();
        $split = session()->hasOldInput() ? (bool) old('split') : $request->boolean('split');
        $open = RestSettings::open($business, (string) $order->kind);
        $look = session('rest_look');

        if ($look === null && ! $split && ! $open && $order->owedPaisa() > 0) {
            try {
                $look = Bills::quote($business, $order, [], $userId);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return view('rest_bills::create', [
            'order' => $order, 'split' => $split, 'open' => $open, 'look' => $look, 'key' => (string) old('form_key', Str::uuid()), 'made' => Bills::query($business)->where('order_id', $order->getKey())->where('stands', true)->with('voucher')->orderBy('part')->get(),
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business),
            // A whole mobile number is not needed to pick somebody: its last three digits, as on the order.
            'parties' => array_map(fn (string $n) => (string) preg_replace_callback('/ · [+0-9]*([0-9]{3})$/', fn (array $m) => ' …'.Display::digits($m[1]), $n), SalesForms::partyOptions($order->party_id)),
        ]);
    }

    public function store(RestBillRequest $request, string $restOrder): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $order = $this->order($restOrder);
        $userId = (string) $request->user()->getKey();

        return $this->trying(function () use ($request, $business, $order, $userId) {
            if ($request->boolean('look')) {
                $people = (int) ($request->validated('people') ?? 0);
                $order->isOpen() || throw new BillException('not_open', ['order' => $order->label()]);

                return back()->withInput()->with('rest_look', Bills::quote($business, $order, $request->parts(), $userId) + ['people' => $people]);
            }

            return $this->made(Bills::make($business, $order, $request->details(), $userId));
        });
    }

    /** The form of a new parcel or delivery with "bill" pressed: order, slip and bill at once. */
    public function quick(RestQuickRequest $request): RedirectResponse
    {
        return $this->trying(fn () => $this->made(Bills::make(CurrentBusiness::get(), null, $request->details(), (string) $request->user()->getKey())));
    }

    /** What the table would pay, on paper, and marked as not paid. Nothing is written. */
    public function draft(RestBillRequest $request, string $restOrder): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $order = $this->order($restOrder)->load(['lines', 'waiter', 'restTable']);

        return $this->trying(function () use ($request, $business, $order) {
            $order->isOpen() || throw new BillException('not_open', ['order' => $order->label()]);
            $paper = $this->paper($request->input('paper'));

            return view('rest_bills::draft', ['order' => $order, 'look' => Bills::quote($business, $order, $request->parts(), (string) $request->user()->getKey()), 'paper' => $paper, 'day' => CarbonImmutable::now('Asia/Dhaka')->format('d-m-Y H:i')] + $this->sheet($paper, __('rest_bills.draft.title', [], $this->language($paper))));
        });
    }

    /** The draft is a page of a pressed button: read again, it goes back to the bill. */
    public function draftAgain(string $restOrder): RedirectResponse
    {
        return redirect()->route('panel.rest_bills.create', $restOrder);
    }

    public function show(string $restBill): View
    {
        $bill = $this->bill($restBill)->load(['voucher.party:id,name', 'voucher.lines.account', 'waiter', 'order']);
        $memo = MemoData::for($bill->voucher);

        return view('rest_bills::show', [
            'bill' => $bill, 'memo' => $memo, 'returns' => SalesBook::returnsOf($bill->voucher), 'owed' => $bill->stands ? SalesBook::openOn($bill->voucher) : 0,
            'others' => $bill->order_id === null ? collect() : Bills::query(CurrentBusiness::get())->where('order_id', $bill->order_id)->where('stands', true)->whereKeyNot($bill->getKey())->with('voucher')->orderBy('part')->get(),
            'block' => $bill->stands ? VoucherAccess::reverseBlock($bill->voucher) : null,
        ]);
    }

    public function receipt(Request $request, string $restBill): View
    {
        $bill = $this->bill($restBill)->load(['voucher.creator:id,name', 'order']);
        $paper = $this->paper($request->query('paper'));

        return view('rest_bills::receipt', [
            'bill' => $bill, 'voucher' => $bill->voucher, 'memo' => MemoData::for($bill->voucher), 'look' => BillLook::of($bill->voucher), 'paper' => $paper, 'autoPrint' => $request->boolean('print'),
            'tendered' => (int) data_get($bill->voucher->meta, 'pos.tendered_paisa', 0), 'change' => (int) data_get($bill->voucher->meta, 'pos.change_paisa', 0),
        ] + $this->sheet($paper, __('pos.receipt.title', [], $this->language($paper))));
    }

    public function undo(VoucherReverseRequest $request, string $restBill): RedirectResponse
    {
        $bill = $this->bill($restBill)->load('voucher');

        if ($bill->stands && ($no = VoucherAccess::reverseBlock($bill->voucher)) !== null) {
            return back()->with('error', $no);
        }

        return $this->trying(function () use ($request, $bill) {
            $done = Bills::undo($bill, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.rest_bills.show', $done->getKey())->with('success', __('rest_bills.done.undone', ['number' => Display::digits($done->number())]));
        });
    }

    // ---------------------------------------------------------------- inside

    private function made(RestBill $bill): RedirectResponse
    {
        $change = (int) data_get($bill->voucher->meta, 'pos.change_paisa', 0);
        $words = __('rest_bills.done.made', ['number' => Display::digits($bill->number()), 'total' => Money::show((int) $bill->voucher->total_paisa)]).($change > 0 ? ' '.__('pos.change_line', ['change' => Money::show($change)]) : '');

        // As the counter does: the receipt opens and asks the printer, if the shop has it so.
        return redirect()->route('panel.rest_bills.receipt', [$bill->getKey()] + (PosSettings::forBusiness(CurrentBusiness::get(), 'auto_print') ? ['print' => 1] : []))->with('success', $words);
    }

    private function order(string $id): RestOrder
    {
        return Orders::query(CurrentBusiness::get())->findOrFail($id);
    }

    private function bill(string $id): RestBill
    {
        return Bills::query(CurrentBusiness::get())->findOrFail($id);
    }

    private function paper(mixed $given): string
    {
        return in_array($given, self::PAPERS, true) ? $given : self::PAPERS[0];
    }

    private function language(string $paper): string
    {
        return (string) $this->layout($paper)['language'];
    }

    /** @return array<string, mixed> */
    private function layout(string $paper): array
    {
        return PrintLayout::for(CurrentBusiness::get(), 'receipt', null, $paper);
    }

    /** @return array<string, mixed> */
    private function sheet(string $paper, string $title): array
    {
        return ['layout' => $this->layout($paper), 'title' => $title, 'papers' => self::PAPERS];
    }
}
