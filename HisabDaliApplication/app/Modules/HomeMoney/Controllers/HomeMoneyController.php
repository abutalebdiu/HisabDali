<?php

namespace App\Modules\HomeMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Budgets\Support\ExpenseHints;
use App\Modules\Budgets\Support\Months;
use App\Modules\HomeMoney\Requests\EntryRequest;
use App\Modules\HomeMoney\Requests\UndoRequest;
use App\Modules\HomeMoney\Support\BudgetWords;
use App\Modules\HomeMoney\Support\Entries;
use App\Modules\HomeMoney\Support\EntryList;
use App\Modules\HomeMoney\Support\HomeBook;
use App\Modules\HomeMoney\Support\HomeMoneySettings;
use App\Modules\HomeMoney\Support\HomePaper;
use App\Modules\HomeMoney\Support\Places;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\HomeMoney\Support\SoonList;
use App\Modules\HomeMoney\Support\Tiles;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * M52.01 The own book of a person or a family: the first page, writing an
 * expense or income, the months, one entry, putting it right and taking it
 * away. Written by hand (batch 32): these pages are a process, not a table;
 * every write goes through HomeMoney\Support\Entries.
 */
class HomeMoneyController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();
        $accounts = HomeBook::accounts($business);
        $sums = array_column($accounts, 'balance') ?: [0];
        $rows = EntryList::recent($business);

        return view('home_money::index', [
            'total' => array_sum($sums), 'month' => HomeBook::month($business, Months::now()), 'monthLabel' => Months::label(Months::now()),
            'days' => EntryList::byDay($rows), 'soon' => SoonList::of($business), 'budget' => BudgetWords::month($business),
            // Nobody wrote yet what there was at the start: nothing anywhere, or more went than was there.
            'start' => (array_filter($sums) === [] || min($sums) < 0) && Places::unopened($business) !== [],
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kind = $request->query('kind') === Entries::INCOME ? Entries::INCOME : Entries::EXPENSE;
        $copy = $this->maybe($request->query('copy'));
        $copy = $copy !== null && $copy->voucher_type === $kind && Entries::simple($copy) ? $copy : null;
        $day = in_array($request->query('day'), ['yesterday', 'other'], true) ? (string) $request->query('day') : 'today';
        $account = is_string($request->query('account')) ? (string) $request->query('account') : null;

        return $this->form($kind, $this->start($copy) + [
            'account_id' => $account ?? Entries::lastAccount($business, (string) $request->user()->getKey()), 'day' => $day,
            'other_day' => $day === 'other' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('on')) === 1 ? (string) $request->query('on') : null,
        ], null);
    }

    public function store(EntryRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();

        try {
            [$voucher, $new] = Entries::record($business, $request->kind(), $request->wanted(), (string) $request->user()->getKey(), $request->photo());
        } catch (Throwable $e) {
            return $this->refused($e);
        }

        $new && $request->kind() === Entries::EXPENSE && \App\Modules\FamilyRemits\Support\RemitUses::fromForm($request, $voucher);
        $day = $voucher->voucher_date->format('Y-m-d');
        $back = array_filter(['kind' => $request->kind(), 'account' => $request->validated('account_id')] + ($request->validated('day') === 'today' ? [] : ['day' => $request->validated('day'), 'on' => $day]));

        return redirect()->route('panel.home_money.create', $back)
            ->with('success', __($new ? 'home_money.done.'.$request->kind() : 'home_money.done.twice', ['amount' => Money::show((int) $voucher->total_paisa), 'day' => EntryList::dayLabel($day)]))
            ->with('home_written', ['id' => (string) $voucher->getKey(), 'budget' => [...BudgetWords::after($business, $voucher), ...self::yearBudget($voucher)], 'below' => $this->below((string) $request->validated('account_id'))]);
    }

    public function incomes(Request $request): View|Response
    {
        return $this->list($request, Entries::INCOME);
    }

    public function expenses(Request $request): View|Response
    {
        return $this->list($request, Entries::EXPENSE);
    }

    public function show(string $entry): View
    {
        $voucher = $this->entry($entry);
        $business = CurrentBusiness::get();

        return view('home_money::show', [
            'voucher' => $voucher, 'row' => EntryList::rows([$voucher])[0], 'accounts' => Account::query()->whereIn('id', $voucher->lines->pluck('account_id')->filter()->all())->get()->keyBy(fn ($a) => (string) $a->getKey()),
            'may' => Entries::mayChange($voucher), 'simple' => Entries::simple($voucher), 'photo' => Receipts::has($voucher), 'budget' => $voucher->isPosted() ? BudgetWords::after($business, $voucher) : [],
            'next' => $voucher->isReversed() ? $voucher->referencedBy()->posted()->where('voucher_type', $voucher->voucher_type)->first() : null, 'general' => VoucherAccess::canSee($voucher),
        ]);
    }

    public function edit(string $entry): View|RedirectResponse
    {
        $voucher = $this->entry($entry);

        if (! Entries::mayChange($voucher) || ! Entries::simple($voucher)) {
            return redirect()->route('panel.home_money.show', $voucher)->with('error', __('home_money.errors.not_yours'));
        }

        $day = $voucher->voucher_date->format('Y-m-d');

        return $this->form((string) $voucher->voucher_type, $this->start($voucher) + ['account_id' => (string) $voucher->lines->firstWhere('line_kind', VoucherLine::PAYMENT)?->account_id,
            'day' => $day === now('Asia/Dhaka')->toDateString() ? 'today' : 'other', 'other_day' => $day], $voucher);
    }

    public function update(EntryRequest $request, string $entry): RedirectResponse
    {
        $voucher = $this->entry($entry);
        abort_unless($voucher->voucher_type === $request->kind(), 404);

        try {
            $new = Entries::change($voucher, $request->wanted(), (string) $request->user()->getKey(), $request->photo());
        } catch (Throwable $e) {
            return $this->refused($e);
        }

        $request->kind() === Entries::EXPENSE && \App\Modules\FamilyRemits\Support\RemitUses::fromForm($request, $new);

        return redirect()->route('panel.home_money.show', $new)->with('success', __('home_money.done.changed'));
    }

    public function undo(UndoRequest $request, string $entry): RedirectResponse
    {
        $voucher = $this->entry($entry);

        try {
            Entries::undo($voucher, (string) $request->validated('why'), $request->validated('why_words'), (string) $request->user()->getKey());
        } catch (Throwable $e) {
            return $this->refused($e);
        }

        return redirect()->route('panel.home_money.show', $voucher)->with('success', __('home_money.done.undone'));
    }

    public function photo(string $entry): Response
    {
        return Receipts::show($this->entry($entry));
    }

    // ------------------------------------------------------------------ inside

    /** Batch 33 (M53.03): what the entry did to the year's budget of a family. @return list<array{text: string, bad: bool}> */
    private static function yearBudget(Voucher $voucher): array
    {
        return array_map(fn (string $text) => ['text' => $text, 'bad' => true], \App\Modules\FamilyYear\Support\YearSheet::after(CurrentBusiness::get(), $voucher));
    }

    private function form(string $kind, array $was, ?Voucher $voucher): View
    {
        $business = CurrentBusiness::get();
        $accounts = HomeBook::accounts($business);

        return view('home_money::form', [
            'kind' => $kind, 'was' => $was, 'voucher' => $voucher, 'accounts' => $accounts, 'tiles' => Tiles::of($business, $kind, old('heading', $was['heading'] ?? null)),
            'maxMore' => (int) HomeMoneySettings::get('more_lines'), 'near' => $kind === Entries::EXPENSE && $voucher === null ? ExpenseHints::of($business)['full'] : [],
        ]);
    }

    /** What the form begins with, from an entry that is copied or put right. */
    private function start(?Voucher $voucher): array
    {
        if ($voucher === null) {
            return [];
        }

        $lines = $voucher->lines->where('line_kind', VoucherLine::ACCOUNT)->values();
        $row = fn (VoucherLine $l) => ['amount' => preg_replace('/\.00$/', '', Money::toTaka((int) $l->amount_paisa)), 'heading' => (string) $l->account_id, 'words' => $l->description];

        return ['member' => Entries::memberOf($voucher), 'words' => $voucher->notes, 'more' => $lines->slice(1)->map($row)->values()->all()] + $row($lines[0]);
    }

    private function list(Request $request, string $kind): View|Response
    {
        $business = CurrentBusiness::get();
        $month = Months::parse($request->query('month')) ?? Months::now();
        $month = min($month, Months::now());
        $uuid = fn (string $key) => is_string($request->query($key)) && Str::isUuid($request->query($key)) ? $request->query($key) : null;
        $filters = array_filter(['account_id' => $uuid('heading'), 'payment_account_id' => $uuid('account'), 'q' => is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 50) : null]);
        $query = EntryList::month($kind, $month, $filters);
        $totals = CategoryVouchers::totals($query);
        $ordered = (clone $query)->orderByDesc('voucher_date')->orderByDesc('created_at');
        $title = __('home_money.titles.'.$kind).': '.Months::label($month);
        $headings = Tiles::headings($business, $kind)->map(fn (Account $a) => $a->label())->all();
        $places = collect(HomeBook::accounts($business))->mapWithKeys(fn (array $a) => [(string) $a['account']->getKey() => $a['account']->label()])->all();

        if (is_string($request->query('export'))) {
            $said = array_filter([__('home_money.fields.heading') => $headings[$filters['account_id'] ?? ''] ?? null, __('home_money.fields.account_id') => $places[$filters['payment_account_id'] ?? ''] ?? null, __('home_money.fields.words') => $filters['q'] ?? null]);

            return HomePaper::respond($business, $request->user(), $title, Months::first($month), Months::last($month), EntryList::table($ordered->limit((int) HomeMoneySettings::get('export_max') + 1)->get()),
                ['day' => __('home_money.all'), 'heading' => '', 'words' => '', 'account' => '', 'amount' => Money::show($totals['total'])], $said, $request->query('export'), $kind.'-'.$month);
        }

        $page = $ordered->paginate((int) HomeMoneySettings::get('per_page'))->withQueryString();
        // What other pages wrote (a charge for moving money, the difference of a count, interest): it is in the month too, but no entry of this list.
        $besides = $filters === [] ? HomeBook::month($business, $month)[$kind === Entries::INCOME ? 'in' : 'out'] - $totals['total'] : 0;

        return view('home_money::list', [
            'kind' => $kind, 'month' => $month, 'filters' => $filters, 'totals' => $totals, 'page' => $page, 'days' => EntryList::byDay(EntryList::rows($page->items())), 'besides' => $besides,
            'headings' => $headings, 'places' => $places, 'title' => $title,
            'query' => array_filter(['month' => $month, 'heading' => $filters['account_id'] ?? null, 'account' => $filters['payment_account_id'] ?? null, 'q' => $filters['q'] ?? null]),
        ]);
    }

    /** An entry of the open home of a kind these pages know; anything else is not found. */
    private function entry(string $id): Voucher
    {
        return $this->maybe($id) ?? abort(404);
    }

    private function maybe(mixed $id): ?Voucher
    {
        return is_string($id) && Str::isUuid($id) ? Voucher::query()->with('lines')->whereIn('voucher_type', Entries::TYPES)->find($id) : null;
    }

    /** After writing: the book says less than nothing is there, so something is still missing in it. */
    private function below(string $accountId): ?string
    {
        $account = Account::query()->find($accountId);
        $balance = (int) $account?->balance();

        return $balance < 0 ? __(Access::allows('home.personal.money.manage') ? 'home_money.below' : 'home_money.below_short', ['name' => $account->label(), 'amount' => Money::show(abs($balance))]) : null;
    }

    private function refused(Throwable $e): RedirectResponse
    {
        [$message, $field] = Entries::told($e) ?? throw $e;

        return back()->withInput()->withErrors([$field => $message])->with('error', $message);
    }
}
