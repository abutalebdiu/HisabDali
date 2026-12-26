<?php

namespace App\Modules\TailorWages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorWages\Models\TailorWagePayment;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Modules\TailorWages\Requests\TailorWageRequest;
use App\Modules\TailorWages\Support\Pieces;
use App\Modules\TailorWages\Support\Reckon;
use App\Modules\TailorWages\Support\WageBook;
use App\Modules\TailorWages\Support\WagePeople;
use App\Modules\TailorWages\Support\WageReport;
use App\Modules\TailorWages\Support\WageSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M62.04 The tailors and what they earned: who has what in hand, what waits for a reckoning, what is owed, whose piece it was, the report, and a tailor's own page. Added by hand (batch 38). */
class TailorWageController extends Controller
{
    use WagePages;

    public function index(): View
    {
        $business = self::business();
        $plan = Reckon::plan($business, WageBook::today());
        $people = WagePeople::all($business);

        return view('tailor_wages::index', [
            'people' => $people, 'owed' => WageBook::owed((string) $business->getKey()), 'plan' => $plan, 'hand' => Pieces::handCounts($business), 'hr' => WagePeople::paidInHr($business, $people->keys()->all()),
            'manage' => self::mayManage(), 'since' => WagePeople::settings($business)['since'], 'pays' => $this->payments()->limit(10)->get(),
        ]);
    }

    public function person(Party $party): View
    {
        self::own($party);
        $business = self::business();
        $id = (string) $party->getKey();

        return view('tailor_wages::person', $this->of($party) + [
            'manage' => self::mayManage(), 'mayUndo' => self::mayUndo(), 'salary' => WagePeople::withSalary($business, [$id]) !== [], 'here' => in_array($id, WagePeople::settings($business)['here'], true),
        ]);
    }

    /** With a login that is tied to a tailor (list of employees): his pieces, and his own sums only. */
    public function mine(): View
    {
        $party = WagePeople::behind(CurrentBusiness::membership());

        return view('tailor_wages::mine', $party === null ? ['party' => null] : $this->of($party) + ['salary' => WagePeople::paidInHr(self::business(), [(string) $party->getKey()]) !== []]);
    }

    public function add(TailorWageRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $party = WagePeople::add(self::business(), $request->validated());

            return redirect()->route('panel.tailor_wages.person', $party)->with('success', __('tailor_wages.done.added', ['name' => $party->name]));
        });
    }

    /** "এখানেই দিই" although he has a salary, or no longer. */
    public function here(TailorWageRequest $request, Party $party): RedirectResponse
    {
        self::own($party);
        WagePeople::here(self::business(), $party, $request->boolean('on'));

        return redirect()->route('panel.tailor_wages.person', $party)->with('success', __('ui.updated', ['item' => $party->name]));
    }

    public function since(TailorWageRequest $request): RedirectResponse
    {
        WagePeople::since(self::business(), $request->validated('since') ?: null);

        return redirect()->route('panel.tailor_wages.index')->with('success', __('tailor_wages.done.since'));
    }

    /** Pieces with only a name, or with none, get their tailor. */
    public function give(TailorWageRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $name = blank($request->validated('worker')) ? null : (string) $request->validated('worker');
            $n = Pieces::give(self::business(), (string) $request->validated('party_id'), $name, $name === null ? array_values((array) $request->validated('pieces', [])) : null);

            return back()->with('success', __('tailor_wages.done.given', ['n' => Display::number($n)]));
        });
    }

    public function piece(TailorPiece $tailorPiece): View
    {
        self::own($tailorPiece);

        return view('tailor_wages::piece', ['piece' => $tailorPiece->load(['line.garment', 'order']), 'parts' => Pieces::parts($tailorPiece), 'paid' => Pieces::reckoned($tailorPiece), 'people' => WagePeople::options(self::business())]);
    }

    public function divide(TailorWageRequest $request, TailorPiece $tailorPiece): RedirectResponse
    {
        self::own($tailorPiece);

        return $this->doing(function () use ($request, $tailorPiece) {
            Pieces::divide(self::business(), $tailorPiece, (array) $request->validated('people'));

            return redirect()->route('panel.tailor_wages.piece', $tailorPiece)->with('success', __('tailor_wages.done.divided'));
        });
    }

    /** ?by=tailor|garment|day, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), WageReport::BY, true) ? (string) $request->query('by') : WageReport::BY[0];
        $entry = ReportRegistry::find(WageReport::REPORT);
        $report = WageReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return WageReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('tailor_wages::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => WageReport::columns($by), 'rows' => array_map(WageReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : WageReport::cells(['name' => (string) __('reports.total')] + $report['sums']), 'open' => $report['open']]);
    }

    /** @return array<string, mixed> what the page of a tailor and his own page show */
    private function of(Party $party): array
    {
        $business = self::business();
        $id = (string) $party->getKey();
        $today = WageBook::today();
        $plan = Reckon::plan($business, $today, $id)['people'][$id];
        // The week of the shop begins on Saturday.
        $week = CarbonImmutable::parse($today)->startOfWeek(CarbonImmutable::SATURDAY)->toDateString();
        $done = DB::table('tailor_moves as m')->join('tailor_pieces as p', 'p.id', '=', 'm.piece_id')->leftJoin('tailor_wage_parts as w', 'w.piece_id', '=', 'p.id')->where('p.business_id', $business->getKey())->where('m.to_step', 'done')->whereNull('m.undone_at')
            ->whereRaw('(case when w.id is null then p.worker_party_id else w.party_id end) = ?', [$id])->whereRaw("(m.made_at AT TIME ZONE 'Asia/Dhaka')::date >= ?", [$week])->distinct()->count('p.id');

        return [
            'party' => $party, 'owed' => WageBook::owedTo((string) $business->getKey(), $id), 'elsewhere' => WageBook::elsewhere((string) $business->getKey(), $id), 'plan' => $plan, 'hand' => Pieces::inHand($business, $id), 'week' => $done,
            'runs' => TailorWageRun::query()->where('party_id', $id)->orderByDesc('to_on')->orderByDesc('created_at')->limit((int) WageSettings::get('per_page'))->get(),
            'pays' => $this->payments()->where('party_id', $id)->limit((int) WageSettings::get('per_page'))->get(),
        ];
    }

    /** @return Builder<TailorWagePayment> */
    private function payments(): Builder
    {
        return TailorWagePayment::query()->with(['party', 'voucher', 'account'])->orderByDesc('paid_on')->orderByDesc('created_at');
    }
}
