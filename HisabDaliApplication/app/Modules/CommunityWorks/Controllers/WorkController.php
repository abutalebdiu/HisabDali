<?php

namespace App\Modules\CommunityWorks\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\CommunityWorks\Requests\WorkCostRequest;
use App\Modules\CommunityWorks\Requests\WorkRequest;
use App\Modules\CommunityWorks\Support\WorkCosts;
use App\Modules\CommunityWorks\Support\WorkReport;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Funds\Controllers\SaysNo;
use App\Modules\FlatCosts\Support\FlatAsks;
use App\Modules\Funds\Support\Funds;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueCosts\Support\Costs;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M50.04 Big repairs of a building and M51.03 projects and events of a club:
 * the same pages, told apart by the route name (building_works or
 * club_programs). Made from the pages of the building work of a mosque
 * (M48.04). Added by hand (batch 31).
 */
class WorkController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = self::business();
        $words = trim(is_string($request->query('q')) ? $request->query('q') : '');
        $rows = Works::query($business, self::type())->with(['operation', 'fund'])->search($words)
            ->join('operations', 'operations.id', '=', 'community_works.operation_id')->select('community_works.*')
            ->orderByRaw("case operations.status when 'active' then 0 when 'planned' then 1 when 'paused' then 2 when 'completed' then 3 else 4 end")->orderByDesc('community_works.starts_on')->paginate(20)->withQueryString();

        return self::page('index', ['works' => $rows, 'q' => $words, 'figures' => Works::manyFigures((string) $business->getKey(), $rows->map(fn ($p) => (string) $p->getKey())->all()), 'may' => self::may('manage')]);
    }

    public function report(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $entry = ReportRegistry::find(WorkReport::REPORTS[self::type()]);
        $sheet = WorkReport::sheet(WorkReport::table(self::business(), self::type(), $period->from->toDateString(), $period->to->toDateString()), self::type());
        $format = $request->query('export');

        return is_string($format) && $format !== '' && $period->error === null
            ? ReportExport::respond(self::business(), $request->user(), $entry, $period, $sheet['columns'], $sheet['rows'], $sheet['totals'], $format, true)
            : self::page('report', ['entry' => $entry, 'period' => $period] + $sheet);
    }

    public function show(CommunityWork $work): View
    {
        self::own($work);

        return self::page('show', self::data($work) + [
            'costs' => WorkCosts::list($work)->orderByDesc('voucher_date')->orderByDesc('created_at')->paginate(50), 'steps' => Works::steps($work), 'today' => CommunitySettings::today(),
            'may' => self::may('record'), 'manage' => self::may('manage'), 'canOpen' => Access::allows('core.ledger.expense.view'),
        ]);
    }

    /** For the committee, on paper. */
    public function paper(CommunityWork $work): View
    {
        self::own($work);
        $layout = PrintLayout::for(self::business(), 'invoice', paper: 'a4');

        return self::page('print', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + $layout, 'title' => $work->name, 'docNumber' => $work->load('operation')->number(), 'docDate' => Display::date(now('Asia/Dhaka')),
            'costs' => WorkCosts::list($work)->where('status', Voucher::POSTED)->orderBy('voucher_date')->orderBy('created_at')->limit(500)->get()] + self::data($work));
    }

    public function create(): View
    {
        $business = self::business();
        // A big repair is usually paid out of the reserve fund.
        $reserve = self::type() === Works::BUILDING ? Funds::active($business)->firstWhere('kind', 'reserve')?->getKey() : null;

        return self::page('form', ['work' => (new CommunityWork)->forceFill(['fund_id' => $reserve]), 'funds' => Funds::options($business), 'today' => CommunitySettings::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function store(WorkRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $work = Works::save(self::business(), self::type(), null, $request->values(), (string) $request->user()->getKey());

            return redirect()->to(self::to('show', $work))->with('success', __('ui.saved', ['item' => $work->name]));
        });
    }

    public function edit(CommunityWork $work): View|RedirectResponse
    {
        self::own($work);

        if (! $work->load('operation')->isOpen()) {
            return redirect()->to(self::to('show', $work))->with('error', __('community_works.errors.over', ['state' => $work->stateLabel()]));
        }

        return self::page('form', ['work' => $work, 'funds' => Funds::options(self::business(), $work->fund_id), 'today' => CommunitySettings::today(), 'key' => null]);
    }

    public function update(WorkRequest $request, CommunityWork $work): RedirectResponse
    {
        self::own($work);

        return $this->trying(function () use ($request, $work) {
            $row = Works::save(self::business(), self::type(), $work, $request->values(), (string) $request->user()->getKey());

            return redirect()->to(self::to('show', $row))->with('success', __('ui.updated', ['item' => $row->name]));
        });
    }

    public function move(Request $request, CommunityWork $work): RedirectResponse
    {
        self::own($work);
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $data = $request->validate(['to' => ['required', ...FieldRules::oneOf(CommunityWork::STATES)], 'on' => ['nullable', ...FieldRules::businessDate()], 'reason' => ['nullable', ...FieldRules::shortText(200)], 'sure' => ['nullable', 'boolean']], attributes: (array) __('community_works.fields'));

        return $this->trying(function () use ($work, $data, $request) {
            $row = Works::move($work, $data['to'], ['sure' => $request->boolean('sure')] + $data);

            return redirect()->to(self::to('show', $row))->with('success', __('community_works.done.moved', ['name' => $row->name, 'state' => $row->stateLabel()]));
        });
    }

    public function cost(CommunityWork $work): View|RedirectResponse
    {
        self::own($work);
        $business = self::business();

        if (! Works::takes($business, self::type(), (string) $work->getKey())) {
            return redirect()->to(self::to('show', $work))->with('error', __('community_works.errors.project'));
        }

        $accounts = MoneyAccounts::options();

        return self::page('cost', ['work' => $work, 'headings' => WorkCosts::headings($business, self::type()), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'suppliers' => Costs::suppliers($business), 'today' => CommunitySettings::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function storeCost(WorkCostRequest $request, CommunityWork $work): RedirectResponse
    {
        self::own($work);

        return $this->trying(function () use ($request, $work) {
            $voucher = WorkCosts::record(self::business(), $work, $request->details(), (string) $request->user()->getKey());

            return redirect()->to(self::to('show', $work))->with('success', __('community_works.done.written', ['sum' => Money::show((int) $voucher->total_paisa), 'number' => $voucher->number]));
        }, ['voucher_date' => 'day'], 'account_id');
    }

    public function undo(Request $request, CommunityWork $work, Voucher $voucher): RedirectResponse
    {
        self::own($work);
        $request->merge(['why' => BanglaInput::text($request->input('why'))]);

        return $this->trying(function () use ($request, $work, $voucher) {
            WorkCosts::undo($work, $voucher, (string) $request->input('why'), (string) $request->user()->getKey());

            return back()->with('success', __('community_works.done.undone', ['number' => $voucher->number]));
        }, ['reason' => 'why'], 'why');
    }

    // ------------------------------------------------------------------ steps

    /** Which of the two this address is about. */
    private static function type(): string
    {
        foreach (Works::TYPES as $type => [, , $name]) {
            if (request()->routeIs('panel.'.$name.'.*')) {
                return $type;
            }
        }

        abort(404);
    }

    /** A repair is not to be opened through the pages of a project, nor the other way round. */
    private static function own(CommunityWork $work): void
    {
        abort_unless($work->type === self::type(), 404);
    }

    private static function may(string $what): bool
    {
        return Access::allows(Works::TYPES[self::type()][1].'.'.$what);
    }

    private static function to(string $page, ?CommunityWork $work = null): string
    {
        return route('panel.'.Works::TYPES[self::type()][2].'.'.$page, $work === null ? [] : [$work]);
    }

    /** @param array<string, mixed> $data */
    private static function page(string $view, array $data): View
    {
        $type = self::type();

        // $to: a page of this kind by name; $t: words that differ between a repair and a project.
        return view('community_works::'.$view, $data + ['type' => $type, 'to' => fn (string $page, mixed $with = []) => route('panel.'.Works::TYPES[$type][2].'.'.$page, $with), 't' => fn (string $key, array $values = []) => (string) __('community_works.types.'.$type.'.'.$key, $values)]);
    }

    /** @return array<string, mixed> */
    private static function data(CommunityWork $work): array
    {
        $work->load(['operation', 'fund']);
        $funds = Funds::on(self::business());

        return ['work' => $work, 'heads' => Works::spentByHead($work), 'fundHas' => $funds ? Funds::money((string) $work->business_id, $work->fund_id) : null, 'fundName' => $funds ? Funds::name($work->fund_id) : '',
            // Batch 32: what the flats paid when they were asked for it. It stands beside "given": an income of flats is not written on a work.
            'flats' => $work->type === Works::BUILDING ? (int) FlatAsks::ofWork($work)->sum('came') : 0] + Works::figures($work);
    }
}
