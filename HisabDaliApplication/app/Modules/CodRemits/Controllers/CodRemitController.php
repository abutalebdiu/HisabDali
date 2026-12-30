<?php

namespace App\Modules\CodRemits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CodRemits\Models\CodRemit;
use App\Modules\CodRemits\Models\CodRemitLine;
use App\Modules\CodRemits\Requests\RemitNewRequest;
use App\Modules\CodRemits\Requests\RemitReasonRequest;
use App\Modules\CodRemits\Requests\RemitUpdateRequest;
use App\Modules\CodRemits\Support\CarriedMoney;
use App\Modules\CodRemits\Support\CodRemitException;
use App\Modules\CodRemits\Support\CodRemits;
use App\Modules\CodRemits\Support\CodRemitSettings;
use App\Modules\Imports\Support\ImportException;
use App\Modules\Imports\Support\SheetReader;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesException;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** M18.07 "কুরিয়ারের টাকা মেলানো": who still has how much for how long, what was handed over, and the differences. Everything is written by CodRemits. Added by hand (batch 16). */
class CodRemitController extends Controller
{
    public const TABS = ['who', 'remits', 'short'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'who';
        $holders = CarriedMoney::holders($business);

        return view('cod_remits::panel.index', [
            'tab' => $tab, 'holders' => $holders,
            'remits' => $tab !== 'remits' ? null : CodRemit::query()->with(['lines', 'account'])->orderByRaw("state = 'draft' desc")->orderByDesc('remitted_on')->orderByDesc('number')->paginate((int) CodRemitSettings::get('per_page'))->withQueryString(),
            'short' => $tab !== 'short' ? null : self::differences()->paginate((int) CodRemitSettings::get('per_page'))->withQueryString(),
            'drafts' => CodRemit::query()->where('state', CodRemit::DRAFT)->count(),
        ]);
    }

    /** The orders one carrier has money for, to tick, or the courier's file instead. */
    public function create(Request $request): View|RedirectResponse
    {
        $kind = in_array($request->query('kind'), CodRemitSettings::KINDS, true) ? (string) $request->query('kind') : 'courier';
        if ($kind === 'agent') {
            return redirect()->route('panel.agent_money.index');
        }

        $name = mb_substr(is_string($request->query('name')) ? (string) $request->query('name') : '', 0, 100) ?: null;
        $orders = CarriedMoney::orders(CurrentBusiness::get(), $kind, $name);

        if ($orders->isEmpty()) {
            return redirect()->route('panel.cod_remits.index')->with('error', __('cod_remit.errors.no_orders'));
        }

        return view('cod_remits::panel.create', [
            'kind' => $kind, 'name' => $orders[0]->name, 'orders' => $orders, 'accounts' => MoneyAccounts::options(), 'reasons' => CarriedMoney::shortOrders(CurrentBusiness::get()), 'max' => (int) CodRemitSettings::get('max_lines'),
        ]);
    }

    public function store(RemitNewRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $file = $request->file('file');

        try {
            $remit = $file === null ? CodRemits::create($business, $request->remit(), array_values((array) $request->validated('orders')), $request->user()?->getKey())
                : CodRemits::fromFile($business, $request->remit(), SheetReader::raw($file->getRealPath(), (string) $file->getClientOriginalExtension(), (int) CodRemitSettings::get('max_rows')), $request->user()?->getKey());
        } catch (CodRemitException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (ImportException $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('panel.cod_remits.show', $remit)->with('success', __('cod_remit.done.made', ['number' => $remit->number]));
    }

    public function show(CodRemit $codRemit): View
    {
        $business = CurrentBusiness::get();
        $codRemit->load(['lines.order', 'lines.voucher', 'account', 'chargeVoucher', 'extraVoucher', 'confirmer']);

        if (! $codRemit->isDraft() || ! Access::allows('commerce.seller.remit.create')) {
            return view('cod_remits::panel.show', ['remit' => $codRemit, 'sums' => $codRemit->sums(), 'whyNotBack' => $codRemit->state === CodRemit::CONFIRMED ? CodRemits::whyNotBack($codRemit) : null]);
        }

        $have = $codRemit->lines->pluck('seller_order_id')->map(strval(...))->all();

        return view('cod_remits::panel.edit', [
            'remit' => $codRemit, 'sums' => $codRemit->sums(), 'accounts' => MoneyAccounts::options(), 'problems' => CodRemits::problems($business, $codRemit),
            'more' => CarriedMoney::orders($business, $codRemit->carrier_kind, $codRemit->holder_name)->whereNotIn('order_id', $have)->values(),
            'categories' => ['expense' => CategoryVouchers::categoryOptions('expense'), 'income' => CategoryVouchers::categoryOptions('income')],
        ]);
    }

    /** Saves the draft; with the other button it is confirmed as well, with what was just typed. */
    public function update(RemitUpdateRequest $request, CodRemit $codRemit): RedirectResponse
    {
        $confirm = $request->validated('do') === 'confirm';
        abort_if($confirm && ! Access::allows('commerce.seller.remit.confirm'), 403);
        $userId = $request->user()?->getKey();

        return $this->act($codRemit, $confirm ? 'confirmed' : 'saved', function () use ($request, $codRemit, $confirm, $userId) {
            CodRemits::update(CurrentBusiness::get(), $codRemit, $request->fields(), $request->lines(), $request->picked('add'), $request->picked('drop'), $userId);

            if ($confirm) {
                CodRemits::confirm(CurrentBusiness::get(), $codRemit, $userId);
            }
        });
    }

    public function destroy(CodRemit $codRemit): RedirectResponse
    {
        try {
            CodRemits::delete(CurrentBusiness::get(), $codRemit);
        } catch (CodRemitException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.cod_remits.index', ['tab' => 'remits'])->with('success', __('cod_remit.done.deleted', ['number' => $codRemit->number]));
    }

    public function takeBack(RemitReasonRequest $request, CodRemit $codRemit): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->act($codRemit, 'taken_back', fn () => CodRemits::takeBack(CurrentBusiness::get(), $codRemit, (string) $request->validated('why'), $request->user()?->getKey()));
    }

    public function print(CodRemit $codRemit): View
    {
        return view('cod_remits::panel.print', ['remit' => $codRemit->load(['lines.order', 'account', 'confirmer']), 'sums' => $codRemit->sums(), 'business' => CurrentBusiness::get()]);
    }

    /** One remit as a file. */
    public function csv(CodRemit $codRemit): StreamedResponse
    {
        $codRemit->load('lines.order');
        Audit::record('commerce.seller.remit.exported', $codRemit, summary: __('cod_remit.audit.exported', ['number' => $codRemit->number], 'bn'));
        $rows = [[$codRemit->number, $codRemit->holderText(), $codRemit->remitted_on->toDateString(), (string) $codRemit->reference, $codRemit->stateLabel()], array_values((array) __('cod_remit.csv.lines'))];

        foreach ($codRemit->lines as $l) {
            $rows[] = [$l->order?->number, $l->order?->buyer_name, $l->order?->tracking_no, Money::toTaka($l->expected_paisa), Money::toTaka($l->handed_paisa), Money::toTaka($l->charge_paisa), Money::toTaka($l->shortPaisa()), $l->reason ? __('cod_remit.reasons.'.$l->reason) : '', $l->note];
        }

        return self::download($rows, strtolower($codRemit->number).'.csv');
    }

    /** Every order whose money somebody else still has. */
    public function whoCsv(): StreamedResponse
    {
        $business = CurrentBusiness::get();
        $reasons = CarriedMoney::shortOrders($business);
        Audit::record('commerce.seller.remit.exported', null, summary: __('cod_remit.audit.exported_who', [], 'bn'), business: $business);
        $rows = [array_values((array) __('cod_remit.csv.who'))];

        foreach (CarriedMoney::holders($business) as $holder) {
            foreach (CarriedMoney::orders($business, $holder->kind, $holder->name) as $o) {
                $rows[] = [__('cod_remit.kinds.'.$o->kind), $o->name, $o->number, $o->buyer_name, $o->tracking_no, $o->since->timezone('Asia/Dhaka')->toDateString(), $o->days, Money::toTaka($o->left), $o->late ? __('cod_remit.late') : '', isset($reasons[$o->order_id]) ? __('cod_remit.reasons.'.$reasons[$o->order_id]) : ''];
            }
        }

        return self::download($rows, 'who-has-the-money-'.now('Asia/Dhaka')->toDateString().'.csv');
    }

    /** Lines of confirmed remits that were short, the newest first. */
    private static function differences()
    {
        return CodRemitLine::query()->whereHas('remit', fn ($q) => $q->where('state', CodRemit::CONFIRMED))->whereNotNull('reason')->with(['remit', 'order'])->orderByDesc('updated_at')->orderBy('id');
    }

    /** @param list<list<mixed>> $rows */
    private static function download(array $rows, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            foreach ($rows as $row) {
                // A name that begins like a formula must stay a text in a spreadsheet.
                \App\Support\Csv::put($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) && ! is_numeric($v) ? "'".$v : (string) $v, $row), escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function act(CodRemit $remit, string $done, Closure $step): RedirectResponse
    {
        $to = redirect()->route('panel.cod_remits.show', $remit);

        try {
            $step();
        } catch (CodRemitException|SellerOrderException|SalesException $e) {
            return $to->with('error', $e->userMessage());
        } catch (Throwable $e) {
            // A closed month, no money in the account …: the books' own words.
            return $to->with('error', Vouchers::message($e) ?? throw $e);
        }

        return $to->with('success', __('cod_remit.done.'.$done, ['number' => $remit->number]));
    }
}
