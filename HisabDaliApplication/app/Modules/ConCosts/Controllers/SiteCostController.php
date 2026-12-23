<?php

namespace App\Modules\ConCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Asset;
use App\Models\Voucher;
use App\Modules\ConCosts\Models\ConCostRow;
use App\Modules\ConCosts\Requests\SiteCostRequest;
use App\Modules\ConCosts\Requests\UndoCostRequest;
use App\Modules\ConCosts\Support\CostBook;
use App\Modules\ConCosts\Support\CostException;
use App\Modules\ConCosts\Support\CostReport;
use App\Modules\ConCosts\Support\Costs;
use App\Modules\ConProfit\Support\Profit;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Fields\CustomFields;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M45.02 Costs of the sites: all projects side by side, one project from every side, a new cost, one cost. Added by hand (batch 28). */
class SiteCostController extends Controller
{
    /** Ways to look at the costs of one project. */
    public const VIEWS = ['lines', 'month', 'party', 'heading', 'machine'];

    /** The project somebody wrote on last stays chosen. */
    private const LAST = 'con_costs.project';

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $wanted = $request->query('project');
        $project = is_string($wanted) && Str::isUuid($wanted) ? Projects::seen($business)->with(['party', 'operation'])->findOrFail($wanted) : null;
        $filter = ['from' => ReportPeriod::date($this->text($request, 'from')), 'to' => ReportPeriod::date($this->text($request, 'to'))];
        $format = $this->text($request, 'export');

        if ($project === null) {
            $projects = Projects::seen($business)->with(['party', 'operation'])->orderByRaw("case con_projects.state when 'active' then 0 when 'paused' then 1 when 'planned' then 2 when 'completed' then 3 else 4 end")->orderByDesc('con_projects.starts_on')->orderBy('con_projects.name')->get();
            $sums = CostBook::sums((string) $business->getKey(), $projects->map(fn (ConProject $p) => (string) $p->operation_id)->all(), $filter['from'], $filter['to']);
            $rows = $projects->map(fn (ConProject $p) => ['project' => $p, 'sums' => $sums[(string) $p->operation_id]])->filter(fn (array $r) => $r['project']->isOpen() || array_filter($r['sums']) !== [])->values()->all();
            $kinds = array_values(array_filter(Profit::COSTS, fn (string $k) => in_array($k, ['materials', 'wages', 'hire', 'other'], true) || array_filter(array_column(array_column($rows, 'sums'), $k)) !== []));

            return $format !== null ? CostReport::projects($business, $request->user(), $rows, $kinds, $filter, $format)
                : view('con_costs::index', ['rows' => $rows, 'kinds' => $kinds, 'filter' => $filter, 'formats' => $rows === [] ? [] : $this->formats($request)]);
        }

        $by = in_array($request->query('by'), self::VIEWS, true) ? (string) $request->query('by') : 'lines';
        $filter += ['kind' => in_array($request->query('kind'), Profit::COSTS, true) ? (string) $request->query('kind') : null, 'party' => Str::isUuid($this->text($request, 'party') ?? '') ? $this->text($request, 'party') : null];
        $parties = CostBook::parties($project);

        if ($format !== null) {
            return CostReport::project($business, $request->user(), $project, $by, $filter, $parties, $format, (int) ReportSettings::get('report.export_max_rows') + 1);
        }

        return view('con_costs::project', [
            'project' => $project, 'by' => $by, 'filter' => $filter, 'sums' => CostBook::sums((string) $business->getKey(), [(string) $project->operation_id], $filter['from'], $filter['to'])[(string) $project->operation_id], 'parties' => $parties,
            'lines' => $by === 'lines' ? CostBook::page($project, $filter, (int) ProjectSettings::get('per_page')) : null, 'rows' => in_array($by, ['month', 'party', 'heading'], true) ? CostBook::by($project, $by, $filter) : [],
            'machines' => $by === 'machine' ? CostBook::machines($project, $filter['from'], $filter['to']) : [], 'own' => $by === 'machine' ? $this->ownDays($project) : [], 'manages' => $this->manages(), 'formats' => $by === 'machine' ? [] : $this->formats($request),
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $projects = Projects::options($business);
        $wanted = old('project_id', $request->query('project') ?? $request->session()->get(self::LAST));
        $chosen = is_string($wanted) && isset($projects[$wanted]) ? $wanted : (count($projects) === 1 ? (string) array_key_first($projects) : null);
        $kind = in_array($request->query('kind'), Costs::KINDS, true) ? (string) $request->query('kind') : null;

        return view('con_costs::create', [
            'projects' => $projects, 'chosen' => $chosen, 'kind' => old('kind', $kind), 'headings' => array_diff_key(CategoryVouchers::categoryOptions('expense'), $this->ownHeadings()), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business),
            'parties' => Party::query()->where('status', Party::ACTIVE)->orderBy('name')->limit((int) ProjectSettings::get('items_max') * 4)->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all(),
            'machines' => in_array('M33', CustomFields::modulesOn($business), true) ? Asset::options(IncomeExpenseSettings::codes('machine_types')) : [], 'pers' => (array) ProjectSettings::get('machine_per'), 'today' => ProjectSettings::today(), 'key' => (string) old('form_key', Str::uuid()),
            'latest' => $chosen === null ? collect() : CostBook::page(Projects::seen($business)->findOrFail($chosen), ['from' => null, 'to' => null, 'kind' => null, 'party' => null], 5)->getCollection(),
        ]);
    }

    public function store(SiteCostRequest $request): RedirectResponse
    {
        $project = ConProject::query()->findOrFail($request->validated('project_id'));
        abort_unless(Projects::mayUse($project), 404);

        return $this->trying(function () use ($request, $project) {
            $user = (string) $request->user()->getKey();
            $words = $request->isOwnMachine()
                ? __('con_costs.done.machine', ['machine' => Costs::ownMachine($project, $request->details(), $user)->machineLabel()])
                : __('con_costs.done.saved', ['number' => Costs::create($project, $request->details(), $user)->number]);
            $request->session()->put(self::LAST, (string) $project->getKey());

            // Back to the form: a receipt seldom comes alone.
            return redirect()->route('panel.con_costs.create', ['project' => $project->getKey()])->with('success', $words);
        });
    }

    public function show(Voucher $voucher): View
    {
        $project = $this->projectOf($voucher);
        $voucher->load(['lines.account', 'party:id,name', 'creator:id,name', 'reverser:id,name']);

        return view('con_costs::show', [
            'voucher' => $voucher, 'project' => $project, 'row' => ConCostRow::query()->with('asset')->where('voucher_id', $voucher->getKey())->first(), 'whole' => $whole = Costs::isWhole($voucher),
            'manages' => $whole && $voucher->isPosted() && $this->manages(), 'opens' => VoucherAccess::canView($voucher->voucher_type),
        ]);
    }

    public function undo(UndoCostRequest $request, Voucher $voucher): RedirectResponse
    {
        $project = $this->projectOf($voucher);

        return $this->trying(function () use ($request, $voucher, $project) {
            VoucherAccess::assertMayTakeBack();
            Costs::reverse($voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.con_costs.index', ['project' => $project->getKey()])->with('success', __('con_costs.done.undone', ['number' => $voucher->number]));
        });
    }

    public function undoMachine(UndoCostRequest $request, ConCostRow $row): RedirectResponse
    {
        abort_unless($row->voucher_id === null && Projects::mayUse($row->project), 404);
        Costs::undoMachine($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

        return redirect()->route('panel.con_costs.index', ['project' => $row->project_id, 'by' => 'machine'])->with('success', __('con_costs.done.machine_undone'));
    }

    // ------------------------------------------------------------------ steps

    private function projectOf(Voucher $voucher): ConProject
    {
        abort_unless($voucher->voucher_type === 'expense', 404);
        // Whose wages they were is for who may see the labour of the sites.
        abort_if(! CostBook::seesPeople() && $voucher->lines()->whereHas('account', fn ($q) => $q->withoutGlobalScope('business')->where('code', CostBook::WAGES))->exists(), 404);

        return CostBook::projectOf($voucher, Projects::seen(CurrentBusiness::get())) ?? abort(404);
    }

    /** Days of own machines that cost nothing, the latest first. */
    private function ownDays(ConProject $project): Collection
    {
        return ConCostRow::query()->where('project_id', $project->getKey())->whereNull('voucher_id')->whereNull('undone_at')->with('asset')->orderByDesc('day')->orderByDesc('created_at')->limit((int) ProjectSettings::get('per_page'))->get();
    }

    private function manages(): bool
    {
        return Access::allows('service.contractor.cost.manage') && (! VoucherAccess::ownerOnlyReverse() || VoucherAccess::isOwner());
    }

    /** The headings behind the three big buttons are not offered a second time. @return array<string, int> */
    private function ownHeadings(): array
    {
        return array_flip(Account::query()->whereIn('code', array_values(Costs::ACCOUNTS))->pluck('id')->map(fn ($id) => (string) $id)->all());
    }

    private function text(Request $request, string $key): ?string
    {
        return is_string($request->query($key)) && $request->query($key) !== '' ? (string) $request->query($key) : null;
    }

    /** @return list<string> */
    private function formats(Request $request): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find(CostReport::KEY));
    }

    /** @param Closure(): RedirectResponse $do */
    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (CostException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }
}
