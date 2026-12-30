<?php

namespace App\Modules\Ledger\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\Ledger\Requests\ManualJournalRequest;
use App\Modules\Ledger\Requests\ReverseEntryRequest;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\LedgerSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M13.01 / M13.11 Journal: the list of posted entries, one entry with its
 * lines, and the owner's manual entry and its reversal.
 *
 * Every write goes through App\Modules\Ledger\Support\Posting; this page
 * never inserts ledger rows itself (BR-POST-01). Entries are never edited
 * or deleted; a correction is a reversing entry (BR-M13.01-07).
 *
 * The manual entry is a stand-in: SRS FR-M13.01-11 keeps manual journals
 * out of R1, the batch-2 brief asks for an owner-only form. It is behind
 * config hisabdali.ledger.manual_journal and the owner check below.
 */
class JournalController extends Controller
{
    public function index(Request $request): View
    {
        $filter = in_array($request->query('show'), ['manual', 'reversal'], true) ? $request->query('show') : 'all';
        $search = trim((string) $request->query('q', ''));
        $today = LedgerReport::today();
        $to = LedgerReport::pickDate($request->query('to'), $today);
        $from = LedgerReport::pickDate($request->query('from'), LedgerReport::fiscalYearStart($to));

        if ($from > $to) {
            $from = LedgerReport::fiscalYearStart($to);
        }

        $entries = JournalEntry::query()
            ->whereBetween('entry_date', [$from, $to])
            ->when($filter === 'manual', fn ($q) => $q->where('source_type', JournalEntry::MANUAL))
            ->when($filter === 'reversal', fn ($q) => $q->where('entry_kind', JournalEntry::REVERSAL))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('description', 'ilike', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('reason', 'ilike', '%'.addcslashes($search, '%_\\').'%')))
            // Batch 30: words about a person that are kept back are not found either.
            ->when($search !== '' && ($kept = array_diff(\App\Modules\Payroll\Support\SalaryVeil::rules(), \App\Modules\Payroll\Support\SalaryVeil::RULES)) !== [], fn ($q) => $q->where(fn ($w) => $w->whereNull('posting_rule')->orWhereNotIn('posting_rule', $kept)))
            ->with(['reversal:id,reverses_entry_id', 'poster:id,name'])
            ->withCount('lines')
            ->orderByDesc('entry_date')->orderByDesc('posted_at')
            ->paginate((int) LedgerSettings::get('journal_per_page'))
            ->withQueryString();
        $entries->getCollection()->each(\App\Modules\Payroll\Support\SalaryVeil::entry(...))->each(self::othersWork(...));

        return view('ledger::journal.index', [
            'entries' => $entries,
            'filter' => $filter,
            'search' => $search,
            'from' => $from,
            'to' => $to,
            'canManual' => $this->manualAllowed(),
        ]);
    }

    /** Batch 51: the name of a project of somebody else does not stand in the words either. */
    private static function othersWork(JournalEntry $entry): void
    {
        $entry->setAttribute('description', \App\Modules\Operations\Support\OthersWork::clean($entry->description));
    }

    public function show(JournalEntry $entry): View
    {
        $entry->load(['lines.account', 'lines.party', 'reverses', 'reversal', 'poster:id,name']);
        // Batch 19 (M79.05): whose salary it is only for who may see salaries.
        $entry->lines->each(fn ($line) => \App\Modules\Payroll\Support\SalaryVeil::line($line, $entry->posting_rule));
        \App\Modules\Payroll\Support\SalaryVeil::entry($entry);
        self::othersWork($entry);
        $entry->lines->each(fn ($line) => $line->setAttribute('description', \App\Modules\Operations\Support\OthersWork::clean($line->description)));
        // Batch 28 (M44.04): what an airline takes only for who may see it.
        $all = $entry->lines;
        $entry->setRelation('lines', \App\Modules\AirTickets\Support\TicketVeil::lines($all, $entry->posting_rule));

        return view('ledger::journal.show', [
            'entry' => $entry,
            'hidden' => \App\Modules\AirTickets\Support\TicketVeil::hides($entry->posting_rule),
            'canReverse' => $this->manualAllowed() && $entry->isManual() && $entry->isOriginal() && ! $entry->reversal,
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if ($refusal = $this->manualRefusal()) {
            return redirect()->route('panel.journal.index')->with('error', $refusal);
        }

        return view('ledger::journal.create', [
            // Accounts that need a party (receivable, payable, loans) and money from abroad (batch 31) are posted by their own forms.
            'accounts' => Account::query()->pickable()->where('requires_party', false)->where('code', '!=', ClubGift::FOREIGN_ACCOUNT)->orderBy('code')->get()
                ->mapWithKeys(fn (Account $a) => [$a->id => $a->optionLabel()])->all(),
            'rows' => max(2, min(6, (int) LedgerSettings::get('manual_lines_max'))),
            'maxRows' => (int) LedgerSettings::get('manual_lines_max'),
            'token' => (string) Str::uuid(),
            'today' => LedgerReport::today(),
        ]);
    }

    public function store(ManualJournalRequest $request): RedirectResponse
    {
        if ($refusal = $this->manualRefusal()) {
            return redirect()->route('panel.journal.index')->with('error', $refusal);
        }

        $data = $request->validated();

        try {
            // The form's one-time token is the source id: pressing Save twice posts once (FR-M13.11-04).
            $entry = Posting::post(
                business: CurrentBusiness::get(),
                date: $data['entry_date'],
                lines: $request->postingLines(),
                source: ['type' => JournalEntry::MANUAL, 'id' => $data['token']],
                memo: $data['memo'],
                rule: 'manual.v1',
                userId: $request->user()->getKey(),
            );
        } catch (PostingException $e) {
            return back()->withInput()->with('error', $e->message())->with('error_link', \App\Modules\MessMoney\Support\MonthGate::link($e));
        }

        if ($entry === null) {
            return back()->withInput()->withErrors(['lines' => __('ledger.manual.too_few')]);
        }

        if ($entry->wasRecentlyCreated) {
            Audit::record('core.ledger.journal.posted', $entry,
                summary: __('ledger.audit.manual_posted', ['memo' => Str::limit($entry->description, 120)], 'bn'),
                meta: ['total' => $entry->total, 'lines' => $entry->lines->count(), 'entry_date' => $entry->entry_date->toDateString()]);
        }

        $message = __('ledger.manual.posted', ['amount' => Money::show($entry->total)]);

        if ($entry->posted_late) {
            $message .= ' '.__('ledger.posting.posted_late', ['date' => $data['entry_date'], 'posted_date' => $entry->entry_date->toDateString()]);
        }

        return redirect()->route('panel.journal.show', $entry)->with('success', $message);
    }

    /** Reverse a manual entry with an opposite entry (FR-M13.11-13). */
    public function reverse(ReverseEntryRequest $request, JournalEntry $entry): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        if ($refusal = $this->manualRefusal()) {
            return back()->with('error', $refusal);
        }

        if (! $entry->isManual()) {
            return back()->with('error', __('ledger.journal.reverse_only_manual'));
        }

        try {
            $reversal = Posting::reverse($entry, $request->validated('reason'), userId: $request->user()->getKey());
        } catch (PostingException $e) {
            return back()->withInput()->with('error', $e->message())->with('error_link', \App\Modules\MessMoney\Support\MonthGate::link($e));
        }

        Audit::record('core.ledger.journal.reversed', $entry,
            summary: __('ledger.audit.reversed', ['reason' => Str::limit($reversal->reason, 120)], 'bn'),
            meta: ['reversal_id' => $reversal->getKey(), 'total' => $entry->total]);

        return redirect()->route('panel.journal.show', $reversal)->with('success', __('ledger.journal.reversed_ok'));
    }

    private function manualAllowed(): bool
    {
        return $this->manualRefusal() === null;
    }

    /** Owner only, and only while the switch is on. */
    private function manualRefusal(): ?string
    {
        if (! LedgerSettings::get('manual_journal')) {
            return __('ledger.manual.off');
        }

        if (! (CurrentBusiness::membership()?->isOwner() ?? false)) {
            return __('ledger.manual.owner_only');
        }

        return null;
    }
}
