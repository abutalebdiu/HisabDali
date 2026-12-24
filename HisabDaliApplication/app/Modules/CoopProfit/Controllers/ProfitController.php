<?php

namespace App\Modules\CoopProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\CoopMembers\Controllers\CoopPages;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopProfit\Models\ProfitPart;
use App\Modules\CoopProfit\Models\ProfitShare;
use App\Modules\CoopProfit\Requests\ProfitRequest;
use App\Modules\CoopProfit\Support\Payouts;
use App\Modules\CoopProfit\Support\ProfitPlan;
use App\Modules\CoopProfit\Support\ProfitShares;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\YearClose\Models\YearClose;
use App\Modules\YearClose\Support\Years;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M49.05 The profit of a year (/panel/coop_profit): the years, then for one
 * year step by step what it earned, what is kept back, how the rest is
 * shared, everybody's part, and writing it in the books. Added by hand
 * (batch 31).
 */
class ProfitController extends Controller
{
    use CoopPages;

    /** Columns of the list of parts on paper and in Excel. */
    private const COLUMNS = ['number', 'name', 'shares', 'share_months', 'saving', 'by_shares', 'by_savings', 'paisa', 'why'];

    public function index(): View
    {
        $business = self::business();
        $shares = ProfitShare::query()->where('state', '<>', ProfitShare::UNDONE)->get()->keyBy(fn (ProfitShare $s) => $s->starts_on->toDateString());
        $open = Payouts::open($business);

        return view('coop_profit::index', ['years' => Years::list($business), 'shares' => $shares, 'open' => array_sum($open), 'people' => count($open), 'fund' => Payouts::fund($business), 'may' => self::may()]);
    }

    /** Step 1, or what was written in the books. */
    public function show(string $year): View
    {
        [$business, $y] = $this->year($year);
        $share = ProfitShares::of($business, $year);

        if ($share?->isBooked()) {
            $share->load(['booker', 'parts.party']);

            return view('coop_profit::booked', ['year' => $y, 'share' => $share, 'parts' => $this->frozen($share), 'taken' => Payouts::taken($share), 'mayUndo' => self::mayTakeBack(), 'may' => self::may(), 'vouchers' => $share->vouchers()->get(), 'meeting' => $share->meeting_id === null ? null : (ProfitShares::meetings($business, $share->meeting_id)[$share->meeting_id] ?? null)]);
        }

        $close = $y['close'];

        return view('coop_profit::show', ['year' => $y, 'close' => $close, 'share' => $share, 'losses' => $close !== null && $close->profit_paisa > 0 ? ProfitPlan::losses($business, $close) : 0, 'may' => self::may(), 'mayClose' => Access::allows('core.ledger.year.view'),
            'undone' => ProfitShare::query()->where('starts_on', $year)->where('state', ProfitShare::UNDONE)->orderByDesc('undone_at')->limit(5)->get()]);
    }

    public function keep(string $year): View|RedirectResponse
    {
        return $this->step($year, function (Business $business, array $y, YearClose $close, ?ProfitShare $share) {
            $rule = $share === null ? ProfitPlan::propose($business, $close) : (array) $share->keep;

            return view('coop_profit::keep', ['year' => $y, 'close' => $close, 'share' => $share, 'rule' => $rule, 'least' => ProfitPlan::least($business, $close), 'losses' => ProfitPlan::losses($business, $close), 'kind' => CoopSettings::of($business)['kind'], 'maySet' => Access::allows('community.association.share.manage')]);
        });
    }

    public function storeKeep(ProfitRequest $request, string $year): RedirectResponse
    {
        [$business] = $this->year($year);

        return $this->trying(function () use ($request, $business, $year) {
            ProfitShares::keep($business, $year, $request->rule(), $request->validated('other_name'), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_profit.way', $year);
        }, route('panel.coop_profit.keep', $year));
    }

    public function way(string $year): View|RedirectResponse
    {
        return $this->step($year, function (Business $business, array $y, YearClose $close, ?ProfitShare $share) use ($year) {
            if ($share === null) {
                return redirect()->route('panel.coop_profit.keep', $year);
            }

            return view('coop_profit::way', ['year' => $y, 'share' => $share, 'sums' => ProfitShares::sums($business, $share, $close)]);
        });
    }

    public function storeWay(ProfitRequest $request, string $year): RedirectResponse
    {
        [$business] = $this->year($year);

        return $this->trying(function () use ($request, $business, $year) {
            $v = $request->validated();
            ProfitShares::way($business, $year, ['way' => $v['way'], 'shares_by' => $v['shares_by'] ?? null, 'shares_bp' => blank($v['shares_percent'] ?? null) ? null : Money::toPaisa((string) $v['shares_percent'])], (string) $request->user()->getKey());

            return redirect()->route('panel.coop_profit.parts', $year);
        }, route('panel.coop_profit.way', $year));
    }

    /** Step 3: everybody's part; ?member=… opens the box that changes one. */
    public function parts(Request $request, string $year): View|RedirectResponse
    {
        return $this->step($year, function (Business $business, array $y, YearClose $close, ?ProfitShare $share) use ($request, $year) {
            if ($share === null) {
                return redirect()->route('panel.coop_profit.show', $year);
            }

            $sums = ProfitShares::sums($business, $share, $close);
            $problem = null;

            try {
                $parts = ProfitPlan::parts($business, $share, $sums['members']);
            } catch (CoopException $e) {
                [$parts, $problem] = [collect(), $e->userMessage()];
            }

            $member = self::may() && is_string($request->query('member', old('party_id'))) ? Members::find($business, $request->query('member', old('party_id'))) : null;

            return view('coop_profit::parts', ['year' => $y, 'share' => $share, 'sums' => $sums, 'parts' => $parts, 'problem' => $problem, 'member' => $member, 'part' => $member === null ? null : $parts->firstWhere('id', (string) $member->getKey()), 'may' => self::may(),
                // Whoever was changed by hand can be put back even when the list cannot be worked out.
                'changed' => $problem === null ? collect() : $share->parts()->whereNotNull('set_paisa')->with('party')->get()]);
        });
    }

    public function change(ProfitRequest $request, string $year): RedirectResponse
    {
        [$business] = $this->year($year);
        $v = $request->validated();

        return $this->trying(function () use ($request, $business, $year, $v) {
            $paisa = ['sum' => fn () => Money::toPaisa((string) $v['sum']), 'out' => fn () => 0, 'back' => fn () => null][$v['do']]();
            ProfitShares::change($business, $year, $v['party_id'], $paisa, $v['why'] ?? null, (string) $request->user()->getKey());

            return redirect()->route('panel.coop_profit.parts', $year)->with('success', __('coop_profit.done.'.($v['do'] === 'back' ? 'part_back' : 'part_changed')));
        }, route('panel.coop_profit.parts', $v['do'] === 'back' ? [$year] : [$year, 'member' => $v['party_id']]));
    }

    /** Step 4: who agreed, and when. */
    public function agree(string $year): View|RedirectResponse
    {
        return $this->step($year, function (Business $business, array $y, YearClose $close, ?ProfitShare $share) use ($year) {
            if ($share === null) {
                return redirect()->route('panel.coop_profit.keep', $year);
            }

            $sums = ProfitShares::sums($business, $share, $close);
            $parts = ProfitPlan::parts($business, $share, $sums['members']);

            return view('coop_profit::agree', ['year' => $y, 'share' => $share, 'sums' => $sums, 'people' => $parts->where('paisa', '>', 0)->count(), 'seal' => ProfitPlan::seal($sums, $parts), 'meetings' => ProfitShares::meetings($business), 'today' => CoopSettings::today()]);
        }, route('panel.coop_profit.parts', $year));
    }

    public function book(ProfitRequest $request, string $year): RedirectResponse
    {
        [$business] = $this->year($year);

        return $this->trying(function () use ($request, $business, $year) {
            $v = $request->validated();
            ProfitShares::book($business, $year, ['day' => $v['day'], 'seal' => $v['seal'], 'meeting_id' => $v['meeting_id'] ?? null, 'words' => $v['words'] ?? null], (string) $request->user()->getKey());

            return redirect()->route('panel.coop_profit.show', $year)->with('success', __('coop_profit.done.booked'));
        }, route('panel.coop_profit.agree', $year));
    }

    public function undo(ProfitRequest $request, string $year): RedirectResponse
    {
        [$business] = $this->year($year);

        return $this->trying(function () use ($request, $business, $year) {
            VoucherAccess::assertMayTakeBack();
            ProfitShares::undo(ProfitShares::of($business, $year) ?? throw ProfitPlan::no('not_booked'), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_profit.show', $year)->with('success', __('coop_profit.done.undone'));
        }, route('panel.coop_profit.show', $year));
    }

    /** The list for the meeting (A4). */
    public function paper(string $year): View|RedirectResponse
    {
        return $this->listed($year, function (Business $business, array $y, ProfitShare $share, array $sums, Collection $parts) use ($year) {
            $layout = PrintLayout::for($business, 'invoice', null, 'a4');

            return view('coop_profit::print.list', ['layout' => $layout, 'title' => __('coop_profit.paper.title', ['year' => Display::digits($y['name'])], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, $share->decided_on ?? CoopSettings::today()), 'year' => $y, 'share' => $share, 'sums' => $sums, 'parts' => $parts, 'back' => route('panel.coop_profit.'.($share->isBooked() ? 'show' : 'parts'), $year)]);
        });
    }

    public function excel(Request $request, string $year): Response|RedirectResponse
    {
        return $this->listed($year, function (Business $business, array $y, ProfitShare $share, array $sums, Collection $parts) use ($request, $year) {
            abort_unless(Access::allows('core.report.report.export'), 403);
            $line = fn (object $p) => ['number' => Display::number($p->number), 'name' => $p->name, 'shares' => Display::number($p->shares), 'share_months' => Display::number($p->share_months), 'why' => (string) $p->why] + array_map(fn (string $k) => Money::show($p->{$k}), array_combine($m = ['saving', 'by_shares', 'by_savings', 'paisa'], $m));
            Audit::record('community.association.profit.exported', $share, summary: __('coop_profit.audit.exported', ['year' => $y['name'], 'n' => Display::number($parts->count())], 'bn'), meta: ['people' => $parts->count()], business: $business);

            return ReportExport::excel(['business' => $business, 'user' => $request->user(), 'title' => (string) __('coop_profit.paper.title', ['year' => Display::digits($y['name'])]), 'period' => ReportPeriod::make('custom', $y['starts_on'], $y['ends_on']),
                'columns' => array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('coop_profit.columns.'.$k), 'numeric' => ! in_array($k, ['name', 'why'], true)], self::COLUMNS), 'rows' => $parts->map($line)->all(), 'totals' => ['name' => (string) __('reports.total'), 'paisa' => Money::show((int) $parts->sum('paisa'))] + array_fill_keys(self::COLUMNS, ''), 'filters' => []], 'profit-'.$year.'.xlsx');
        });
    }

    // ------------------------------------------------------------------ steps

    /** @return array{0: Business, 1: array{name: string, starts_on: string, ends_on: string, state: string, close: ?YearClose, profit: int}} */
    private function year(string $startsOn): array
    {
        $business = self::business();

        return [$business, Years::list($business)->firstWhere('starts_on', $startsOn) ?? abort(404)];
    }

    /** A page of a step: only for a closed year with a profit that is not written yet. @param \Closure(Business, array<string, mixed>, YearClose, ?ProfitShare): (View|RedirectResponse) $do */
    private function step(string $year, \Closure $do, ?string $back = null): View|RedirectResponse
    {
        [$business, $y] = $this->year($year);
        $share = ProfitShares::of($business, $year);

        if ($share?->isBooked()) {
            return redirect()->route('panel.coop_profit.show', $year);
        }

        try {
            return $do($business, $y, ProfitPlan::close($business, $year), $share);
        } catch (CoopException $e) {
            // What was kept back does not fit any more (the year was opened and closed again, or the kind of society changed): begin there.
            return redirect()->to($back ?? route('panel.coop_profit.'.($y['close'] === null || $y['close']->profit_paisa <= 0 || ! self::may() ? 'show' : 'keep'), $year))->with('error', $e->userMessage());
        }
    }

    /** The list as it stands in the books, or as the draft gives it now. @param \Closure(Business, array<string, mixed>, ProfitShare, array<string, int>, Collection<int, object>): mixed $do */
    private function listed(string $year, \Closure $do): mixed
    {
        [$business, $y] = $this->year($year);
        $share = ProfitShares::of($business, $year) ?? abort(404);

        if ($share->isBooked()) {
            return $do($business, $y, $share, $this->sumsOf($share), $this->frozen($share->load('parts.party')));
        }

        try {
            $sums = ProfitShares::sums($business, $share, ProfitPlan::close($business, $year));

            return $do($business, $y, $share, $sums, ProfitPlan::parts($business, $share, $sums['members']));
        } catch (CoopException $e) {
            return redirect()->route('panel.coop_profit.show', $year)->with('error', $e->userMessage());
        }
    }

    /** @return array<string, int> */
    private function sumsOf(ProfitShare $share): array
    {
        return collect(['profit', 'reserve', 'bad', 'dev', 'other', 'losses', 'members'])->mapWithKeys(fn (string $k) => [$k => (int) $share->{$k.'_paisa'}])->all();
    }

    /** The parts that were written, in the shape of ProfitPlan::parts(). @return Collection<int, object> */
    private function frozen(ProfitShare $share): Collection
    {
        $numbers = DB::table('community_people')->where('business_id', $share->business_id)->whereIn('party_id', $share->parts->pluck('party_id'))->pluck('number', 'party_id');

        return $share->parts->map(fn (ProfitPart $p) => (object) ['id' => (string) $p->party_id, 'name' => (string) $p->party?->name, 'number' => isset($numbers[$p->party_id]) ? (int) $numbers[$p->party_id] : null, 'former' => false, 'shares' => $p->shares, 'share_months' => $p->share_months, 'saving' => $p->saving_paisa,
            'by_shares' => $p->by_shares_paisa, 'by_savings' => $p->by_savings_paisa, 'ruled' => null, 'paisa' => $p->paisa, 'changed' => $p->set_paisa !== null, 'why' => $p->why])->sortBy([fn (object $a, object $b) => ($a->number ?? PHP_INT_MAX) <=> ($b->number ?? PHP_INT_MAX), fn (object $a, object $b) => $a->name <=> $b->name])->values();
    }

    private static function may(): bool
    {
        return Access::allows('community.association.profit.manage');
    }

    private static function mayTakeBack(): bool
    {
        return self::may() && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }
}
