<?php

namespace App\Modules\FreeInvoices\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeInvoiceLine;
use App\Modules\FreeInvoices\Requests\InvoiceRequest;
use App\Modules\FreeInvoices\Requests\InvoiceStepRequest;
use App\Modules\FreeInvoices\Support\InvoiceList;
use App\Modules\FreeInvoices\Support\InvoiceReports;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeInvoices\Support\InvoiceWords;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\Clients;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeProjects\Support\ToBill;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M47.02 Invoices: the list, a draft, issuing it, its page and paper, taking it back, what clients owe, the rules. Added by hand (batch 29). */
class FreeInvoiceController extends Controller
{
    use ForClients;

    public function index(Request $request): View
    {
        $business = self::business();
        $show = in_array($request->query('show'), InvoiceList::SHOW, true) ? (string) $request->query('show') : null;
        $client = self::client($request->query('client'));
        $project = self::projectOf($request->query('project'));
        $q = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 80) : '';
        $invoices = InvoiceList::page($business, ['show' => $show, 'party' => $client?->getKey(), 'project' => $project?->getKey(), 'q' => $q]);

        return view('free_invoices::index', ['invoices' => $invoices, 'stand' => Invoices::standing($invoices->getCollection()), 'sums' => InvoiceList::sums($business), 'show' => $show, 'client' => $client, 'project' => $project, 'q' => $q]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $project = self::projectOf($request->query('project'));
        $client = $project?->party ?? self::client($request->query('client'));

        if ($client === null || ($project !== null && ! $project->isOpen())) {
            return view('free_invoices::pick', ['projects' => Projects::options($business), 'clients' => Clients::options($business)]);
        }

        return view('free_invoices::form', $this->form($client, $project, null));
    }

    public function edit(string $invoice): View|RedirectResponse
    {
        $row = self::invoice($invoice);

        return $row->isDraft() ? view('free_invoices::form', $this->form($row->party, $row->project, $row)) : redirect()->route('panel.free_invoices.show', $row);
    }

    /** More rows, with all that was typed; nothing is saved. */
    public function more(Request $request): RedirectResponse
    {
        $rows = array_values(array_filter((array) $request->input('lines'), 'is_array'));

        for ($i = 0; $i < 5 && count($rows) < Invoices::MAX_LINES; $i++) {
            $rows[] = ['words' => ''];
        }

        return back()->withInput(['lines' => $rows] + $request->except(['_token', '_method', 'lines']));
    }

    public function store(InvoiceRequest $request): RedirectResponse
    {
        self::mayUse($request->validated('project_id'));

        return $this->trying(fn () => redirect()->route('panel.free_invoices.show', Invoices::draft(self::business(), $request->details(), (string) $request->user()->getKey()))->with('success', __('free_invoices.done.saved')), ['amount' => 'lines']);
    }

    public function update(InvoiceRequest $request, string $invoice): RedirectResponse
    {
        $row = self::invoice($invoice);
        self::mayUse($request->validated('project_id'));

        return $this->trying(function () use ($request, $row) {
            Invoices::change($row, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.free_invoices.show', $row)->with('success', __('free_invoices.done.saved'));
        });
    }

    public function show(string $invoice): View
    {
        $business = self::business();
        $row = self::invoice($invoice);
        $stand = Invoices::standing([$row])[(string) $row->getKey()];
        $money = $row->rows()->whereHas('receipt')->with(['receipt.voucher', 'receipt.account'])->get()->sortBy(fn ($r) => [$r->receipt->day->toDateString(), $r->receipt->created_at?->getTimestamp()])->values();

        return view('free_invoices::show', ['invoice' => $row, 'stand' => $stand, 'status' => Invoices::status($row, $stand), 'money' => $money, 'today' => FreeSettings::today(), 'key' => (string) Str::uuid(),
            'dueDay' => $row->due_on?->toDateString() ?? Invoices::dueDay($business, FreeSettings::today()), 'rate' => $row->isDraft() ? self::rate($row->currency) : null, 'zero' => $row->isDraft() && $row->lines->contains(fn (FreeInvoiceLine $l) => $l->price_minor === 0),
            'ahead' => $row->isIssued() && $stand['due_minor'] > 0 ? (int) InvoiceList::lots($business, (string) $row->party_id, $row->currency)->sum('left_minor') : 0, 'text' => $row->isIssued() ? InvoiceWords::invoice($business, $row, $stand) : null, 'sender' => $row->sent_by === null ? null : User::query()->find($row->sent_by)?->name]);
    }

    /** For the client, in the language of the invoice; the browser prints it or keeps it as a PDF. */
    public function print(string $invoice): View
    {
        $business = self::business();
        $row = self::invoice($invoice);
        $layout = ['language' => $row->language] + PrintLayout::for($business, 'invoice');
        $client = FreeClient::of($row->party);

        return view('free_invoices::print', ['layout' => $layout, 'title' => __('free_invoices.paper.title', [], $row->language), 'docNumber' => PrintLayout::num($layout, (string) $row->number()), 'docDate' => InvoiceWords::date($row->issued_on, $row->language), 'invoice' => $row, 'client' => $client, 'stand' => Invoices::standing([$row])[(string) $row->getKey()],
            'pay' => InvoiceWords::payText($business, $row->language)]);
    }

    public function issue(InvoiceStepRequest $request, string $invoice): RedirectResponse
    {
        $row = self::invoice($invoice);

        return $this->trying(function () use ($request, $row) {
            Invoices::issue($row, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.free_invoices.show', $row)->with('success', __('free_invoices.done.issued'));
        });
    }

    public function drop(string $invoice): RedirectResponse
    {
        $row = self::invoice($invoice);

        return $this->trying(function () use ($row) {
            Invoices::drop($row);

            return redirect()->route('panel.free_invoices.index')->with('success', __('free_invoices.done.dropped'));
        });
    }

    public function copy(InvoiceStepRequest $request, string $invoice): RedirectResponse
    {
        $row = self::invoice($invoice);

        return $this->trying(fn () => redirect()->route('panel.free_invoices.edit', Invoices::copy($row, (string) $request->user()->getKey(), (string) $request->validated('form_key')))->with('success', __('free_invoices.done.copied')));
    }

    public function sent(InvoiceStepRequest $request, string $invoice): RedirectResponse
    {
        $row = self::invoice($invoice);

        return $this->trying(function () use ($request, $row) {
            Invoices::sent($row, $request->boolean('sent'), (string) $request->user()->getKey());

            return redirect()->route('panel.free_invoices.show', $row)->with('success', __('free_invoices.done.sent'));
        });
    }

    public function cancel(InvoiceStepRequest $request, string $invoice): RedirectResponse
    {
        $row = self::invoice($invoice);

        return $this->trying(function () use ($request, $row) {
            VoucherAccess::assertMayTakeBack();
            Invoices::cancel($row, (string) $request->validated('why'), (string) $request->user()->getKey(), $request->boolean('keep_money'));

            return redirect()->route('panel.free_invoices.show', $row)->with('success', __('free_invoices.done.cancelled'));
        }, ['reason' => 'why']);
    }

    /** What clients owe, by client and age. */
    public function dues(Request $request): View|Response
    {
        $business = self::business();
        $late = $request->boolean('late');
        $dues = InvoiceReports::dues($business, $late);

        return InvoiceReports::export($request, InvoiceReports::DUES, fn () => InvoiceReports::dueSheet($dues['clients']))
            ?? view('free_invoices::dues', $dues + ['late' => $late, 'formats' => InvoiceReports::formats($request, InvoiceReports::DUES), 'texts' => collect($dues['clients'])->mapWithKeys(fn (array $c) => [$c['party'] => InvoiceWords::remind($business, $c['rows'])])->all()]);
    }

    /** Invoices of a time. */
    public function report(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_fy');
        $sheet = InvoiceReports::invoices(self::business(), $period->from->toDateString(), $period->to->toDateString());

        return InvoiceReports::export($request, InvoiceReports::LIST, fn () => $sheet, $period) ?? view('free_invoices::report', ['entry' => ReportRegistry::find(InvoiceReports::LIST), 'period' => $period] + $sheet);
    }

    public function settings(): View
    {
        return view('free_invoices::settings', ['set' => FreeSettings::of(self::business())]);
    }

    public function saveSettings(InvoiceStepRequest $request): RedirectResponse
    {
        FreeSettings::save(self::business(), ['invoice_due_days' => (int) $request->validated('due_days'), 'invoice_pay_bn' => $request->validated('pay_bn'), 'invoice_pay_en' => $request->validated('pay_en'), 'invoice_late_notice' => $request->boolean('late_notice')]);

        return redirect()->route('panel.free_invoices.settings')->with('success', __('free_invoices.done.settings'));
    }

    /** @return array<string, mixed> */
    private function form(Party $client, ?FreeProject $project, ?FreeInvoice $invoice): array
    {
        $business = self::business();
        $own = FreeClient::of($client);
        $rows = old('lines');
        $rows = is_array($rows) ? array_values(array_filter($rows, 'is_array')) : ($invoice?->lines->map(fn (FreeInvoiceLine $l) => ['keep' => (string) $l->getKey(), 'words' => $l->words, 'qty' => $l->qtyText(), 'price' => $l->price_minor === 0 ? null : Fx::plain($l->price_minor), 'source' => $l->source])->all() ?? []);
        // A line that came from work of the project says so, also after a refusal.
        $sources = $invoice === null ? [] : $invoice->lines->whereNotNull('source')->pluck('source', 'id')->all();
        $ready = $invoice === null && $project !== null ? ToBill::of($project) : null;

        return ['client' => $client, 'project' => $project, 'invoice' => $invoice, 'rows' => $rows, 'sources' => $sources, 'count' => max(count($rows), $invoice === null && $rows === [] ? 3 : count($rows) + (old('lines') === null ? 1 : 0)), 'projects' => InvoiceList::projects($business, (string) $client->getKey(), true) + ($invoice?->project === null ? [] : [(string) $invoice->project_id => $invoice->project->name]),
            'currency' => $invoice?->currency ?? $project?->currency ?? $own->currency, 'language' => $invoice?->language ?? $own->paperLang(), 'days' => (int) FreeSettings::of($business)['invoice_due_days'], 'key' => (string) old('form_key', Str::uuid()),
            'ready' => $ready !== null && ($ready['milestones']->isNotEmpty() || $ready['time']->isNotEmpty() || $ready['months'] !== [])];
    }

    /** A project is named only by who may see it. */
    private static function mayUse(?string $projectId): void
    {
        abort_if($projectId !== null && self::projectOf($projectId) === null, 404);
    }
}
