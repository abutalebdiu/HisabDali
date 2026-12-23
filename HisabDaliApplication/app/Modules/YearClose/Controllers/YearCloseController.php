<?php

namespace App\Modules\YearClose\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\YearClose\Models\YearClose;
use App\Modules\YearClose\Requests\StartMonthRequest;
use App\Modules\YearClose\Requests\YearCloseRequest;
use App\Modules\YearClose\Requests\YearReopenRequest;
use App\Modules\YearClose\Support\FiscalYear;
use App\Modules\YearClose\Support\LateEntries;
use App\Modules\YearClose\Support\YearBooks;
use App\Modules\YearClose\Support\YearChecks;
use App\Modules\YearClose\Support\YearCloseException;
use App\Modules\YearClose\Support\YearCloses;
use App\Modules\YearClose\Support\YearCloseSettings;
use App\Modules\YearClose\Support\Years;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * M13.20 The end of the year (/panel/year_close): the years, one year with
 * its checks and what closing does, closing, opening again, the balances the
 * next year starts with, and entries that came late. A year is named by its
 * first day in the address. Added by hand (batch 21).
 */
class YearCloseController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();

        return view('year_close::year_close.index', [
            'years' => Years::list($business),
            'month' => FiscalYear::month($business),
            'fixed' => Years::lastClosedEnd((string) $business->getKey()) !== null,
            'history' => YearClose::query()->with(['closer:id,name', 'reopener:id,name'])->orderByDesc('closed_at')->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function month(StartMonthRequest $request): RedirectResponse
    {
        try {
            YearCloses::setStartMonth(CurrentBusiness::get(), (int) $request->validated('month'));
        } catch (YearCloseException $e) {
            return redirect()->route('panel.year_close.index')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.year_close.index')->with('success', __('year_close.done.month'));
    }

    public function show(string $year): View
    {
        [$business, $y] = $this->year($year);
        $id = (string) $business->getKey();
        $close = Years::closed($id, $y['starts_on']);
        $over = $y['ends_on'] < YearBooks::today();
        // Of a closed year the reports still have income and expense; the accounts are at zero.
        $sections = ProfitService::sections($id, $y['starts_on'], min($y['ends_on'], YearBooks::today()));
        $balances = YearBooks::balances($id, min($y['ends_on'], YearBooks::today()));
        $result = YearBooks::result($balances);
        // An older year that is not closed itself but lies before a closed one, or a year without a single entry.
        $empty = $close === null && $over && $result['lines'] === [] && Years::nothing($id, $y, Years::lastClosedEnd($id));
        $can = $close === null && $over && Access::allows('core.ledger.year.close');

        return view('year_close::year_close.show', [
            'year' => $y,
            'close' => $close?->load(['closer:id,name', 'entry']),
            'over' => $over,
            'empty' => $empty,
            'income' => $sections['income'],
            'costs' => collect($sections)->except('income')->pluck('lines')->flatten(1)->sortBy('code')->values()->all(),
            'totals' => $close ? ['income' => $close->income_paisa, 'expense' => $close->expense_paisa, 'profit' => $close->profit_paisa]
                : ProfitService::totals($id, $y['starts_on'], min($y['ends_on'], YearBooks::today())),
            'result' => $result,
            'capital' => $this->capital($balances, $close, $result['profit']),
            'carry' => YearBooks::carry($balances, $result['profit']),
            'checks' => $close === null && $over ? YearChecks::run($business, $y, $balances) : null,
            'can' => $can,
            'mayReopen' => $close !== null && Access::allows('core.ledger.year.reopen') && Years::lastClosedEnd($id) === $y['ends_on'],
            'late' => LateEntries::page($id, $y),
            'lateCounts' => LateEntries::counts($id, $y),
            'history' => YearClose::query()->where('starts_on', $y['starts_on'])->where('state', YearClose::REOPENED)->with(['closer:id,name', 'reopener:id,name'])->orderByDesc('closed_at')->get(),
        ]);
    }

    public function close(YearCloseRequest $request, string $year): RedirectResponse
    {
        [$business, $y] = $this->year($year);
        $data = $request->validated();

        try {
            YearCloses::close($business, $y['starts_on'], array_values($data['seen'] ?? []), (int) $data['profit'], $data['note'] ?? null, $request->user()?->getKey());
        } catch (YearCloseException $e) {
            return redirect()->to(route('panel.year_close.show', $y['starts_on']).'#close')->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (PostingException $e) {
            return redirect()->to(route('panel.year_close.show', $y['starts_on']).'#close')->withInput()->withErrors(['year' => $e->message()]);
        }

        return redirect()->route('panel.year_close.show', $y['starts_on'])->with('success', __('year_close.done.closed', ['year' => Display::digits($y['name']), 'date' => Display::date(CarbonImmutable::parse($y['ends_on']))]));
    }

    public function reopen(YearReopenRequest $request, string $year): RedirectResponse
    {
        [$business, $y] = $this->year($year);
        $close = Years::closed((string) $business->getKey(), $y['starts_on']);

        try {
            $close ?? throw new YearCloseException('not_closed');
            YearCloses::reopen($business, $close, $request->validated('reason'), $request->user()?->getKey());
        } catch (YearCloseException $e) {
            return redirect()->to(route('panel.year_close.show', $y['starts_on']).'#reopen')->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (PostingException $e) {
            return redirect()->to(route('panel.year_close.show', $y['starts_on']).'#reopen')->withInput()->withErrors(['year' => $e->message()]);
        }

        return redirect()->route('panel.year_close.show', $y['starts_on'])->with('success', __('year_close.done.reopened', ['year' => Display::digits($y['name'])]));
    }

    /** The balances the next year starts with; ?print=1 is the sheet for paper. */
    public function opening(Request $request, string $year): View|RedirectResponse
    {
        [$business, $y] = $this->year($year);

        if ($y['ends_on'] >= YearBooks::today()) {
            return redirect()->route('panel.year_close.show', $y['starts_on'])->with('error', __('year_close.errors.running'));
        }

        $id = (string) $business->getKey();
        $balances = YearBooks::balances($id, $y['ends_on']);
        $close = Years::closed($id, $y['starts_on']);
        $first = CarbonImmutable::parse($y['ends_on'])->addDay()->toDateString();

        return view($request->boolean('print') ? 'year_close::year_close.opening_print' : 'year_close::year_close.opening', [
            'business' => $business,
            'year' => $y,
            'next' => ['name' => FiscalYear::name($first), 'starts_on' => $first],
            'close' => $close,
            'carry' => YearBooks::carry($balances, YearBooks::result($balances)['profit']),
            'parties' => YearBooks::parties($id, $y['ends_on']),
        ]);
    }

    /** One late entry, or all of the year, was looked at. */
    public function seen(Request $request, string $year): RedirectResponse
    {
        [$business, $y] = $this->year($year);
        $entry = $request->validate(['entry' => ['nullable', 'uuid']])['entry'] ?? null;
        $n = LateEntries::see((string) $business->getKey(), $y, $entry, $request->user()?->getKey());

        return redirect()->to(route('panel.year_close.show', $y['starts_on']).'#late')->with('success', __('year_close.done.seen', ['count' => Display::number($n)]));
    }

    // ------------------------------------------------------------------ inside

    /** @return array{0: Business, 1: array{name: string, starts_on: string, ends_on: string}} */
    private function year(string $startsOn): array
    {
        $business = CurrentBusiness::get();

        return [$business, Years::find($business, $startsOn) ?? abort(404)];
    }

    /** The owner's capital and what the owner took out, before and after the profit goes there. @return array{before: int, after: int, drawings: int} */
    private function capital(Collection $balances, ?YearClose $close, int $profit): array
    {
        $of = fn (string $key) => (int) ($balances->firstWhere('code', (string) YearCloseSettings::get($key))->net ?? 0);
        $now = -$of('capital_account');

        return [
            'before' => $close ? $now - $close->profit_paisa : $now,
            'after' => $close ? $now : $now + $profit,
            'drawings' => $of('drawings_account'),
        ];
    }
}
