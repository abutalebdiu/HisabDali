<?php

namespace App\Modules\CoopSavings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Groups;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\CoopSavings\Models\CoopSavingSheet;
use App\Modules\CoopSavings\Requests\SavingRequest;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\CoopSavings\Support\Fines;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M49.02 The sheet of a day, what was written with it, receipts, and taking back. Added by hand (batch 30). */
class SheetController extends Controller
{
    use SavingPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $day = $this->day($request);
        [$group, $words] = $this->filter($request);
        $accounts = MoneyAccounts::options();

        return view('coop_savings::index', $this->page('index') + ['rows' => SheetList::page($business, $day, $group, $words), 'day' => $day, 'group' => $group, 'words' => $words, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts),
            // Who meets on this day of the week, to be found quickly.
            'today' => Groups::active($business)->where('collect_day', (int) date('w', strtotime($day)))->modelKeys(), 'formKey' => (string) Str::uuid(), 'fines' => Fines::rule($business) !== null, 'why' => (bool) CoopSettings::of($business)['fine_reason'],
            'came' => CoopSavingSheet::query()->where('kind', CoopSavingSheet::COLLECT)->where('day', $day)->exists()]);
    }

    /** An empty list for the paper: written by hand while people pay, typed later. */
    public function paper(Request $request): View
    {
        $business = self::business();
        $day = $this->day($request);
        [$group, $words] = $this->filter($request);
        $layout = ['show_signature' => false] + PrintLayout::for($business, 'invoice', paper: 'a4');

        return view('coop_savings::print.sheet', ['layout' => $layout, 'title' => __('coop_savings.paper.title', [], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, $day), 'rows' => SheetList::rows($business, SheetList::query($business, $group, $words)->get(), $day),
            'group' => $group === null || $group === 'none' ? null : (Groups::options($business)[$group] ?? null), 'back' => route('panel.coop_savings.index', array_filter(['day' => $day, 'group' => $group, 'q' => $words]))]);
    }

    /** The whole sheet, or the short form on the page of one member (one = party id). */
    public function store(SavingRequest $request): RedirectResponse
    {
        $v = $request->validated();
        $one = $v['one'] ?? null;
        $back = $one !== null ? route('panel.coop_savings.member', $one) : route('panel.coop_savings.index', array_filter(['day' => $v['day'], 'group' => $v['group'] ?? null, 'q' => $request->query('q'), 'page' => $request->query('page')]));

        return $this->doing(function () use ($request, $v, $one) {
            $business = self::business();
            $sheet = Collect::take($business, $request->rows(), ['account_id' => (string) $v['account_id'], 'day' => $v['day'], 'key' => $request->key(), 'counted' => $request->paisa('counted'), 'counted_yes' => $request->boolean('counted_yes'),
                'group' => Groups::find($business, $v['group'] ?? null)?->name, 'note' => $v['note'] ?? null], (string) $request->user()->getKey());
            $rows = $sheet->rows()->standing()->get();
            $said = __('coop_savings.done.taken', ['n' => Display::number($rows->unique('party_id')->count()), 'sum' => Money::show((int) $rows->sum('saving_paisa') + (int) $rows->sum('fine_paisa'))]);

            return redirect()->to(Access::allows('community.association.saving.view') ? route('panel.coop_savings.sheet', $sheet) : route('panel.coop_savings.index'))->with('success', $said)->with('one', $one);
        }, $back);
    }

    /** What was written, newest first. */
    public function sheets(): View
    {
        $sheets = CoopSavingSheet::query()->with(['account', 'creator'])->withCount(['rows as people' => fn ($q) => $q->standing()])
            ->withSum(['rows as saved' => fn ($q) => $q->standing()], 'saving_paisa')->withSum(['rows as fines' => fn ($q) => $q->standing()], 'fine_paisa')
            ->orderByDesc('day')->orderByDesc('created_at')->paginate((int) CoopSettings::get('per_page'));

        return view('coop_savings::sheets', $this->page('sheets') + ['sheets' => $sheets]);
    }

    public function show(CoopSavingSheet $sheet): View
    {
        $sheet->load(['account', 'creator', 'rows.party', 'rows.voucher']);
        $live = $sheet->rows->filter->stands();

        return view('coop_savings::sheet', $this->page('sheets') + ['sheet' => $sheet, 'vouchers' => $sheet->rows->sortBy(fn (CoopSavingRow $r) => $r->party?->name)->groupBy(fn (CoopSavingRow $r) => (string) $r->voucher_id), 'saved' => (int) $live->sum('saving_paisa'), 'fines' => (int) $live->sum('fine_paisa'), 'mayUndo' => self::mayUndo()]);
    }

    /** The receipt of one member: small slip or A5. */
    public function receipt(Request $request, CoopSavingRow $row): View
    {
        // Shared profit put into the savings has no sheet; its receipt is that of CoopProfit.
        abort_unless($row->way === CoopSavingRow::IN && $row->sheet_id !== null, 404);
        $row->load(['party', 'voucher', 'sheet.account', 'sheet.creator']);
        $paper = $request->query('paper') === 'a5' ? 'a5' : 'thermal80';
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);
        $rows = CoopSavingRow::query()->where('voucher_id', $row->voucher_id)->orderBy('series')->get();

        return view('coop_savings::print.receipt', ['layout' => $layout, 'title' => __('coop_savings.receipt.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $row->voucher->number), 'docDate' => PrintLayout::date($layout, $row->day), 'row' => $row, 'rows' => $rows, 'paper' => $paper,
            'balance' => Savings::balance($row->party), 'names' => array_map(fn (array $s) => $s['name'], Savings::states(self::business(), [(string) $row->party_id], $row->day->toDateString())[(string) $row->party_id] ?? [])]);
    }

    public function undo(SavingRequest $request, CoopSavingRow $row): RedirectResponse
    {
        abort_if($row->sheet_id === null, 404);
        $back = $request->boolean('one') ? route('panel.coop_savings.member', $row->party_id) : route('panel.coop_savings.sheet', $row->sheet_id);

        return $this->doing(function () use ($request, $row, $back) {
            VoucherAccess::assertMayTakeBack();
            Collect::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __('coop_savings.done.undone'));
        }, $back);
    }

    public function undoAll(SavingRequest $request, CoopSavingSheet $sheet): RedirectResponse
    {
        $back = route('panel.coop_savings.sheet', $sheet);

        return $this->doing(function () use ($request, $sheet, $back) {
            VoucherAccess::assertMayTakeBack();
            Collect::undoAll($sheet, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __('coop_savings.done.undone'));
        }, $back);
    }
}
