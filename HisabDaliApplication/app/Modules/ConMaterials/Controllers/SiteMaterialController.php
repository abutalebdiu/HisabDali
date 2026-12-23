<?php

namespace App\Modules\ConMaterials\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConMaterials\Models\ConMaterialPaper;
use App\Modules\ConMaterials\Requests\CountMaterialRequest;
use App\Modules\ConMaterials\Requests\UseMaterialRequest;
use App\Modules\ConMaterials\Support\MaterialForms;
use App\Modules\ConMaterials\Support\MaterialReport;
use App\Modules\ConMaterials\Support\Materials;
use App\Modules\ConMaterials\Support\SiteStock;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\Fields\CustomFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M45.04 What is on the sites; one site with "used today"; counting; the register of an item. Added by hand (batch 28). */
class SiteMaterialController extends Controller
{
    use RefusesMaterials;

    public function index(): View
    {
        $business = CurrentBusiness::get();
        $sites = SiteStock::sites($business);

        return view('con_materials::sites.index', [
            'sites' => $sites, 'stock' => SiteStock::of($business, $sites), 'figures' => SiteStock::seesValue() ? SiteStock::figures((string) $business->getKey(), $sites) : null,
            'writes' => Access::allows('service.contractor.material.record'),
        ]);
    }

    /** All sites side by side, by item. */
    public function items(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $sites = SiteStock::sites($business);
        $rows = MaterialReport::byItem(SiteStock::of($business, $sites), $sites);
        $sees = SiteStock::seesValue();

        if (is_string($format = $request->query('export')) && $format !== '') {
            return MaterialReport::items($business, $request->user(), $rows, $sees, $format);
        }

        return view('con_materials::sites.items', ['rows' => $rows, 'sees' => $sees, 'formats' => $rows === [] ? [] : $this->formats($request)]);
    }

    public function site(Request $request, ConProject $project): View|Response
    {
        $business = CurrentBusiness::get();
        $this->mine($project);
        $rows = SiteStock::of($business, [$project])[(string) $project->getKey()];
        $sees = SiteStock::seesValue();

        if (is_string($format = $request->query('export')) && $format !== '') {
            return MaterialReport::site($business, $request->user(), $project, $rows, $sees, $format);
        }

        $there = array_values(array_filter($rows, fn (array $r) => $r['now'] > 0));

        return view('con_materials::sites.show', [
            'project' => $project, 'rows' => $rows, 'there' => $there, 'units' => MaterialForms::units($business, array_column($there, 'item')), 'sees' => $sees, 'figures' => $sees ? Materials::figures($project) : null,
            'papers' => ConMaterialPaper::query()->where(fn ($q) => $q->where('project_id', $project->getKey())->orWhere('to_project_id', $project->getKey()))->with(['lines.item.baseUnit', 'lines.item.packUnit', 'project', 'toProject', 'fromStore', 'toStore'])->orderByDesc('no')->limit(6)->get(),
            'writes' => $writes = Access::allows('service.contractor.material.record'), 'buys' => $writes && $project->isOpen() && Access::allows('core.purchase.purchase.create') && in_array('M11', CustomFields::modulesOn($business), true), 'today' => ProjectSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'formats' => $rows === [] ? [] : $this->formats($request),
        ]);
    }

    public function use(UseMaterialRequest $request, ConProject $project): RedirectResponse
    {
        $this->mine($project);

        return $this->trying(function () use ($request, $project) {
            $paper = Materials::use($project, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.con_materials.site', $project)->with('success', __('con_materials.done.use', ['n' => Display::number($paper->lines()->count())]));
        });
    }

    /** Bought straight for the site: its store has to be there to be chosen. */
    public function buy(ConProject $project): RedirectResponse
    {
        $this->mine($project);
        abort_unless($project->isOpen(), 404);

        return redirect()->route('panel.purchases.create', ['store' => Projects::store($project)->getKey()]);
    }

    public function counting(ConProject $project): View
    {
        $business = CurrentBusiness::get();
        $this->mine($project);
        $rows = array_values(array_filter(SiteStock::of($business, [$project])[(string) $project->getKey()], fn (array $r) => $r['now'] > 0));

        return view('con_materials::sites.count', [
            'project' => $project, 'rows' => $rows, 'units' => MaterialForms::units($business, array_column($rows, 'item')), 'today' => ProjectSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'manages' => Access::allows('service.contractor.material.manage'),
        ]);
    }

    public function count(CountMaterialRequest $request, ConProject $project): RedirectResponse
    {
        $this->mine($project);

        // Writing goods off is for who may settle shortages; whoever records may say they were used.
        abort_if($request->saysLost() && ! Access::allows('service.contractor.material.manage'), 403);

        return $this->trying(function () use ($request, $project) {
            $paper = Materials::count($project, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.con_materials.papers.show', $paper)->with('success', __('con_materials.done.count'));
        });
    }

    public function register(ConProject $project, Item $item): View
    {
        $this->mine($project);
        $moves = $project->store_id === null ? null : SiteStock::register($project, $item->load(['baseUnit', 'packUnit']), (int) ProjectSettings::get('per_page'));

        return view('con_materials::sites.register', [
            'project' => $project, 'item' => $item, 'moves' => $moves, 'papers' => $moves === null ? [] : SiteStock::papersOf($moves->getCollection()), 'sees' => SiteStock::seesValue(),
            'row' => collect(SiteStock::of(CurrentBusiness::get(), [$project])[(string) $project->getKey()])->first(fn (array $r) => $r['item']->is($item)),
        ]);
    }

    /** @return list<string> */
    private function formats(Request $request): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find(MaterialReport::KEY));
    }
}
