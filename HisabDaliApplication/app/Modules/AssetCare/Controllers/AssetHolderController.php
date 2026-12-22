<?php

namespace App\Modules\AssetCare\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Membership;
use App\Modules\AssetCare\Models\AssetAssignment;
use App\Modules\AssetCare\Requests\HolderRequest;
use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Modules\AssetCare\Support\Holders;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\Hr\Models\Employee;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M33.04 Who has which asset now and had it before; giving, handing over, taking back, the slip for the signatures. Added by hand (batch 21). */
class AssetHolderController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $types = AssetCareSettings::types('holder_types', $business);
        $free = $request->query('tab') === 'free';
        $search = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $type = is_string($request->query('type')) && array_key_exists($request->query('type'), $types) ? $request->query('type') : null;
        $each = (int) AssetCareSettings::get('per_page');
        $nobody = fn () => Asset::query()->active()->whereIn('asset_type', $type ? [$type] : array_keys($types))->whereNotExists(fn ($q) => $q->selectRaw('1')->from('asset_assignments as a')->whereColumn('a.asset_id', 'assets.id')->whereNull('a.to_at'));
        $held = fn () => AssetAssignment::query()->open()->when($type, fn ($q) => $q->whereHas('asset', fn ($a) => $a->where('asset_type', $type)));
        $rows = $free ? null : $held()->when($search !== '', function ($q) use ($search) {
            $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
            $q->where(fn ($w) => $w->whereHas('party', fn ($p) => $p->search($search))->orWhereHas('membership', fn ($m) => $m->whereRaw('lower(name) like ?', [$like]))
                ->orWhereHas('asset', fn ($a) => $a->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(code) like ?', [(string) BanglaInput::digits($like)])));
        })->with(['asset', 'party', 'membership'])->orderByDesc('from_at')->paginate($each)->withQueryString();

        return view('asset_care::holders.index', [
            'free' => $free, 'types' => $types, 'type' => $type, 'search' => $search, 'counts' => ['held' => $held()->count(), 'free' => $nobody()->count()],
            'rows' => $rows, 'gone' => $rows === null ? [] : Holders::gone($rows->items()),
            'assets' => $free ? $nobody()->when($search !== '', fn ($q) => $q->search($search))->orderBy('asset_type')->orderBy('code')->paginate($each)->withQueryString() : null,
        ]);
    }

    /** The form to give, or to hand over when somebody has it. */
    public function create(Request $request): View
    {
        $types = AssetCareSettings::types('holder_types', CurrentBusiness::get());
        $asset = Str::isUuid($request->query('asset')) ? Asset::query()->active()->whereIn('asset_type', array_keys($types))->find($request->query('asset')) : null;
        $kind = $asset === null ? null : Holders::kindOf($asset);

        return view('asset_care::holders.create', [
            'asset' => $asset, 'assets' => $asset === null ? Asset::options(array_keys($types)) : [], 'current' => $asset === null ? null : Holders::current($asset), 'people' => $asset === null ? [] : Holders::people((string) CurrentBusiness::id()),
            'person' => is_string($request->query('person')) ? $request->query('person') : null, 'drivers' => $asset === null ? [] : Holders::drivers($asset), 'kind' => $kind, 'meter' => $kind === null ? null : (Readings::of($asset)[$kind] ?? null),
        ]);
    }

    public function store(HolderRequest $request): RedirectResponse
    {
        $asset = Asset::query()->findOrFail((string) $request->validated('asset_id'));

        return $this->doing(function () use ($request, $asset) {
            $row = Holders::give($asset, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.asset_holders.asset', $asset)->with('success', __('asset_care.done.given', ['asset' => $asset->name, 'name' => $row->personName()]));
        });
    }

    public function backForm(AssetAssignment $assignment): View|RedirectResponse
    {
        if (! $assignment->isOpen()) {
            return redirect()->route('panel.asset_holders.asset', $assignment->asset_id)->with('error', __('asset_care.errors.back_already'));
        }

        $assignment->load(['asset', 'party', 'membership']);
        $kind = Holders::kindOf($assignment->asset);

        return view('asset_care::holders.back', ['row' => $assignment, 'kind' => $kind, 'meter' => $kind === null ? null : (Readings::of($assignment->asset)[$kind] ?? null)]);
    }

    public function back(HolderRequest $request, AssetAssignment $assignment): RedirectResponse
    {
        return $this->doing(function () use ($request, $assignment) {
            Holders::takeBack($assignment->load(['asset', 'party', 'membership']), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.asset_holders.asset', $assignment->asset_id)->with('success', __('asset_care.done.back', ['asset' => $assignment->asset->name]));
        });
    }

    public function asset(Asset $asset): View
    {
        abort_unless(AssetCareSettings::takesHolder($asset), 404);
        $rows = AssetAssignment::query()->where('asset_id', $asset->getKey())->with(['party', 'membership', 'giver', 'taker'])->orderByDesc('from_at')->orderByDesc('created_at')->paginate((int) AssetCareSettings::get('per_page'));
        $current = Holders::current($asset);

        return view('asset_care::holders.asset', ['asset' => $asset, 'current' => $current, 'rows' => $rows, 'gone' => $current === null ? [] : Holders::gone([$current]), 'drivers' => Holders::drivers($asset)]);
    }

    /** What one person has and had: an employee's own login counts as the same person. */
    public function person(string $kind, string $id): View
    {
        $party = $kind === 'party' ? Party::query()->findOrFail($id) : null;
        $member = $kind === 'member' ? Membership::query()->findOrFail($id) : null;
        $employee = Employee::query()->where($party ? 'party_id' : 'membership_id', $id)->with('party')->first();
        $rows = fn () => Holders::ofPerson((string) CurrentBusiness::id(), $party ? $id : $employee?->party_id, $member ? $id : $employee?->membership_id)->with(['asset', 'party', 'membership', 'giver', 'taker'])->orderByDesc('from_at');

        return view('asset_care::holders.person', [
            'name' => (string) ($party?->name ?? $employee?->displayName() ?? $member?->name), 'party' => $party ?? $employee?->party, 'key' => $kind.':'.$id,
            'now' => $rows()->open()->get(), 'past' => $rows()->whereNotNull('to_at')->paginate((int) AssetCareSettings::get('per_page')),
        ]);
    }

    /** The slip to print, with empty lines to sign on: nobody signs in the app. */
    public function paper(AssetAssignment $assignment): View
    {
        return view('asset_care::holders.paper', ['row' => $assignment->load(['asset', 'party', 'membership', 'giver', 'taker']), 'business' => CurrentBusiness::get()]);
    }

    private function doing(\Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (AssetCareException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }
    }
}
