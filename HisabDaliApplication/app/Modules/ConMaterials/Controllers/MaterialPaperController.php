<?php

namespace App\Modules\ConMaterials\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConMaterials\Models\ConMaterialPaper;
use App\Modules\ConMaterials\Requests\CarryMaterialRequest;
use App\Modules\ConMaterials\Requests\UndoMaterialRequest;
use App\Modules\ConMaterials\Support\MaterialForms;
use App\Modules\ConMaterials\Support\Materials;
use App\Modules\ConMaterials\Support\SiteStock;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M45.04 The papers of materials: send, bring back, move from site to site; the list, one of them, its slip on paper, crossing it out. Added by hand (batch 28). */
class MaterialPaperController extends Controller
{
    use RefusesMaterials;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kind = in_array($request->query('kind'), ConMaterialPaper::KINDS, true) ? (string) $request->query('kind') : null;
        $options = Projects::seen($business)->with('party')->orderBy('name')->get()->mapWithKeys(fn (ConProject $p) => [(string) $p->getKey() => $p->label()])->all();
        $project = is_string($request->query('project')) && isset($options[$request->query('project')]) ? (string) $request->query('project') : null;

        return view('con_materials::papers.index', [
            'papers' => $this->seen()->when($kind, fn ($q) => $q->where('kind', $kind))->when($project, fn ($q) => $q->where(fn ($w) => $w->where('project_id', $project)->orWhere('to_project_id', $project)))
                ->with(['lines.item.baseUnit', 'lines.item.packUnit', 'project', 'toProject', 'fromStore', 'toStore'])->orderByDesc('no')->paginate((int) ProjectSettings::get('per_page'))->withQueryString(),
            'kind' => $kind, 'project' => $project, 'options' => $options,
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kind = in_array($request->query('kind'), ConMaterialPaper::CARRIED, true) ? (string) $request->query('kind') : ConMaterialPaper::SEND;
        $send = $kind === ConMaterialPaper::SEND;
        // Bringing back is possible from a site that is over and still holds goods.
        $sites = $send ? Projects::options($business) : SiteStock::sites($business)->mapWithKeys(fn (ConProject $p) => [(string) $p->getKey() => $p->label()])->all();
        $wanted = old('project_id', $request->query('project'));
        $chosen = is_string($wanted) && isset($sites[$wanted]) ? $wanted : (count($sites) === 1 ? (string) array_key_first($sites) : null);
        $project = $chosen === null ? null : Projects::seen($business)->with(['party', 'operation'])->find($chosen);
        $stores = MaterialForms::stores($business);
        $items = $send ? MaterialForms::inStores($business, array_keys($stores)) : ($project === null ? [] : MaterialForms::onSite($business, $project));

        return view('con_materials::papers.create', [
            'kind' => $kind, 'project' => $project, 'sites' => $sites, 'others' => $kind === ConMaterialPaper::MOVE ? array_diff_key(Projects::options($business), [$chosen => 1]) : [], 'stores' => $stores, 'items' => $items, 'units' => MaterialForms::units($business, array_column($items, 'item')),
            'today' => ProjectSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'usedAtOnce' => (bool) ProjectSettings::of($business)['materials_used_at_once'], 'rowsMax' => (int) ProjectSettings::get('material_rows_max'), 'rows' => (int) ProjectSettings::get('material_rows'),
        ]);
    }

    public function store(CarryMaterialRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $kind = (string) $request->validated('kind');
        $project = $this->mine(ConProject::query()->findOrFail($request->validated('project_id')));
        $to = $kind === ConMaterialPaper::MOVE ? $this->mine(ConProject::query()->findOrFail($request->validated('to_project_id'))) : null;

        return $this->trying(function () use ($request, $kind, $project, $to) {
            $user = (string) $request->user()->getKey();
            $paper = match ($kind) {
                ConMaterialPaper::SEND => Materials::send($project, $request->details(), $user),
                ConMaterialPaper::BACK => Materials::back($project, $request->details(), $user),
                default => Materials::move($project, $to, $request->details(), $user),
            };

            return redirect()->route('panel.con_materials.papers.show', $paper)->with('success', __('con_materials.done.'.$kind, ['paper' => $paper->number()]));
        });
    }

    public function show(ConMaterialPaper $paper): View
    {
        $this->seenPaper($paper);
        $paper->load(['project.operation', 'toProject', 'fromStore', 'toStore', 'voucher', 'parent', 'usedAtOnce', 'creator:id,name', 'undoer:id,name', 'lines.item.baseUnit', 'lines.item.packUnit', 'lines.unit']);

        return view('con_materials::papers.show', [
            'paper' => $paper, 'sees' => SiteStock::seesValue(), 'manages' => Access::allows('service.contractor.material.manage') && (! VoucherAccess::ownerOnlyReverse() || VoucherAccess::isOwner()),
        ]);
    }

    /** The slip that goes with the goods. */
    public function print(ConMaterialPaper $paper): View
    {
        $this->seenPaper($paper);
        abort_unless($paper->isCarried(), 404);
        $layout = PrintLayout::for(CurrentBusiness::get(), 'challan');

        return view('con_materials::papers.print', [
            'layout' => $layout, 'title' => __('con_materials.print.title', [], $layout['language']), 'docNumber' => (string) $paper->no, 'docDate' => PrintLayout::num($layout, $paper->day->format('d-m-Y')),
            'paper' => $paper->load(['project.operation', 'toProject', 'fromStore', 'toStore', 'lines.item.baseUnit', 'lines.item.packUnit', 'lines.unit']),
        ]);
    }

    public function undo(UndoMaterialRequest $request, ConMaterialPaper $paper): RedirectResponse
    {
        $this->seenPaper($paper);

        return $this->trying(function () use ($request, $paper) {
            VoucherAccess::assertMayTakeBack();
            Materials::reverse($paper, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.con_materials.papers.show', $paper)->with('success', __('con_materials.done.undone', ['paper' => $paper->number()]));
        });
    }

    /** @return Builder<ConMaterialPaper> papers of sites the member may see */
    private function seen(): Builder
    {
        $ids = Projects::seen(CurrentBusiness::get())->select('con_projects.id');

        return ConMaterialPaper::query()->where(fn ($q) => $q->whereIn('project_id', $ids)->orWhereIn('to_project_id', clone $ids));
    }

    private function seenPaper(ConMaterialPaper $paper): void
    {
        abort_unless($this->seen()->whereKey($paper->getKey())->exists(), 404);
    }
}
