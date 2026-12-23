<?php

namespace App\Modules\FreeInvoices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeInvoices\Requests\InvoiceStepRequest;
use App\Modules\FreeInvoices\Requests\ReceiptRequest;
use App\Modules\FreeInvoices\Support\InvoiceList;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeInvoices\Support\Receipts;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Support\Clients;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M47.02 The clients' money: writing what came, an advance on an invoice, giving it back, the paper of the bank, taking a step back. Added by hand (batch 29). */
class FreeReceiptController extends Controller
{
    use ForClients;

    /** What a refusal is about => the box of the form. */
    private const BOXES = ['fee_minor' => 'fee', 'transfer_minor' => 'transfer', 'got_paisa' => 'got', 'tax_paisa' => 'tax', 'paid_paisa' => 'paid', 'wallet_id' => 'to', 'account_id' => 'to', 'reason' => 'why', 'amount' => 'minor'];

    public function index(Request $request): View
    {
        $client = self::client($request->query('client'));
        $missing = $request->boolean('missing');

        return view('free_invoices::receipts.index', ['receipts' => InvoiceList::receipts(self::business(), $client?->getKey(), $missing), 'client' => $client, 'missing' => $missing]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $invoice = blank($request->query('invoice')) ? null : self::invoice((string) $request->query('invoice'));
        $project = self::projectOf($request->query('project'));
        $client = $invoice?->party ?? $project?->party ?? self::client($request->query('client'));

        if ($client === null) {
            $dues = InvoiceList::due($business)->groupBy(fn (FreeInvoice $i) => (string) $i->party_id)->map(fn ($of) => $of->groupBy('currency')->map(fn ($c) => (int) $c->sum('due_minor'))->all());

            // Those who owe something first.
            return view('free_invoices::receipts.pick', ['clients' => collect(Clients::options($business))->sortBy(fn (string $name, string $id) => isset($dues[$id]) ? 0 : 1)->all(), 'sums' => $dues->all(), 'refund' => false]);
        }

        $id = (string) $client->getKey();
        $asked = strtoupper((string) (is_string($request->query('currency')) ? $request->query('currency') : ''));
        $all = InvoiceList::due($business, $id);
        $currency = isset(Fx::currencies()[$asked]) ? $asked : ($invoice?->currency ?? $project?->currency ?? $all->first()?->currency ?? FreeClient::of($client)->currency);

        return view('free_invoices::receipts.create', ['client' => $client, 'currency' => $currency, 'open' => $all->where('currency', $currency)->values(), 'picked' => (array) old('invoice_ids', $invoice === null ? [] : [(string) $invoice->getKey()]), 'project' => $project, 'projects' => InvoiceList::projects($business, $id),
            'today' => FreeSettings::today(), 'rate' => self::rate($currency), 'key' => (string) old('form_key', Str::uuid())] + $this->places($currency));
    }

    public function store(ReceiptRequest $request): RedirectResponse
    {
        $business = self::business();
        $client = self::client($request->validated('party_id')) ?? abort(404);
        abort_if($request->validated('project_id') !== null && self::projectOf($request->validated('project_id')) === null, 404);
        $ids = array_values((array) $request->validated('invoice_ids'));
        // Money is written on an invoice only by who may see it.
        abort_if($ids !== [] && Invoices::seen($business)->whereIn('id', $ids)->count() !== count(array_unique($ids)), 404);

        return $this->trying(fn () => redirect()->route('panel.free_invoices.receipts.show', Receipts::pay($business, $client, ['among' => InvoiceList::due($business, (string) $client->getKey())->map(fn (FreeInvoice $i) => (string) $i->getKey())->all()] + $request->details(), (string) $request->user()->getKey()))->with('success', __('free_receipts.done.saved')),
            // The form in taka has no box for the whole sum.
            ($request->validated('currency') === Fx::TAKA ? ['minor' => 'got', 'amount' => 'got', 'fee_minor' => 'fee'] : []) + self::BOXES);
    }

    public function show(string $receipt): View
    {
        return view('free_invoices::receipts.show', ['receipt' => $row = self::receipt($receipt), 'wallet' => $row->wallet_id === null ? null : FreeWallet::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->find($row->wallet_id)]);
    }

    /** The advance of the client pays this invoice. */
    public function use(InvoiceStepRequest $request, string $invoice): RedirectResponse
    {
        $row = self::invoice($invoice);

        return $this->trying(function () use ($request, $row) {
            Receipts::use($row, ['form_key' => $request->validated('form_key'), 'day' => $request->validated('day'), 'minor' => Fx::minor($request->validated('minor')), 'among' => self::ahead($row->party)], (string) $request->user()->getKey());

            return redirect()->route('panel.free_invoices.show', $row)->with('success', __('free_invoices.done.used'));
        });
    }

    public function refundForm(Request $request): View
    {
        $business = self::business();
        $client = self::client($request->query('client'));
        $sums = InvoiceList::lots($business, $client?->getKey())->groupBy(fn ($r) => (string) $r->party_id)->map(fn ($of) => $of->groupBy('currency')->map(fn ($c) => (int) $c->sum('left_minor'))->all())->all();

        if ($client === null || ! isset($sums[(string) $client->getKey()])) {
            return view('free_invoices::receipts.pick', ['clients' => array_intersect_key(Clients::options($business), $sums), 'sums' => $sums, 'refund' => true]);
        }

        $left = $sums[(string) $client->getKey()];
        $asked = is_string($request->query('currency')) ? strtoupper($request->query('currency')) : '';
        $currency = isset($left[$asked]) ? $asked : (string) array_key_first($left);

        return view('free_invoices::receipts.refund', ['client' => $client, 'left' => $left, 'currency' => $currency, 'today' => FreeSettings::today(), 'key' => (string) old('form_key', Str::uuid())] + $this->places($currency));
    }

    public function refund(ReceiptRequest $request): RedirectResponse
    {
        $client = self::client($request->validated('party_id')) ?? abort(404);

        return $this->trying(fn () => redirect()->route('panel.free_invoices.receipts.show', Receipts::refund(self::business(), $client, ['minor' => (int) $request->details()['minor'], 'among' => self::ahead($client)] + $request->details(), (string) $request->user()->getKey()))->with('success', __('free_receipts.done.refunded')), self::BOXES);
    }

    public function paper(InvoiceStepRequest $request, string $receipt): RedirectResponse
    {
        $row = self::receipt($receipt);
        abort_unless($row->stands() && $row->isForeign(), 404);
        Receipts::paper($row, ['certificate_got' => $request->boolean('certificate_got')] + $request->validated(), (string) $request->user()->getKey());

        return redirect()->route('panel.free_invoices.receipts.show', $row)->with('success', __('free_receipts.done.paper'));
    }

    public function reverse(InvoiceStepRequest $request, string $receipt): RedirectResponse
    {
        $row = self::receipt($receipt);

        return $this->trying(function () use ($request, $row) {
            VoucherAccess::assertMayTakeBack();
            Vouchers::reverse($row->voucher, (string) $request->validated('why'), (string) $request->user()->getKey());

            return redirect()->route('panel.free_invoices.receipts.show', $row)->with('success', __('free_receipts.done.reversed'));
        }, self::BOXES);
    }

    /** The advances of the client the member may see: only these are used or given back. @return list<string> */
    private static function ahead(Party $client): array
    {
        return InvoiceList::lots(self::business(), (string) $client->getKey())->map(fn (FreeReceipt $r) => (string) $r->getKey())->all();
    }

    /** Where money can stand: wallets in this currency and the accounts in taka. @return array{wallets: array<string, FreeWallet>, accounts: array<string, string>, cash: ?string} */
    private function places(string $currency): array
    {
        $business = self::business();

        return ['wallets' => FreeWallet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->where('currency', $currency)->orderBy('name')->get()->keyBy('id')->all(), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => $currency === Fx::TAKA ? SalesBook::cashAccountId($business) : null];
    }
}
