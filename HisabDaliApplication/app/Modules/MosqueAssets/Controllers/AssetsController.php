<?php

namespace App\Modules\MosqueAssets\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Document;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Documents\Support\DocumentOwners;
use App\Modules\Farm\Support\PaperChecklist;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueAssets\Models\MosqueAsset;
use App\Modules\MosqueAssets\Requests\AssetsRequest;
use App\Modules\MosqueAssets\Support\AssetsBook;
use App\Modules\MosqueAssets\Support\AssetsSettings;
use App\Modules\MosqueAssets\Support\Register;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M48.07 The land, buildings and things of a mosque: list, one of them, adding, changing, its rent. Added by hand (batch 30). */
class AssetsController extends Controller
{
    use AssetsPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $group = $request->query('group') === 'things' ? 'things' : 'places';
        $gone = $request->query('gone') === '1';
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $query = AssetsBook::search(AssetsBook::query($business, $group)->when($gone, fn ($q) => $q->where('status', '!=', Asset::ACTIVE), fn ($q) => $q->active()), $search);
        $assets = $query->orderBy('asset_type')->orderBy('name')->paginate((int) AssetsSettings::get('per_page'))->withQueryString();
        $rows = AssetsBook::rows($assets->getCollection());
        $places = $group === 'places';
        $year = now('Asia/Dhaka')->format('Y');
        $papers = $places && Access::allows('core.document.document.view');

        return view('mosque_assets::index', [
            'business' => $business, 'assets' => $assets, 'rows' => $rows, 'group' => $group, 'gone' => $gone, 'search' => $search, 'counts' => ['places' => AssetsBook::query($business, 'places')->active()->count(), 'things' => AssetsBook::query($business, 'things')->active()->count()],
            'missing' => $papers ? PaperChecklist::missingCounts($assets->getCollection()->filter(fn (Asset $a) => $a->isLand())) : [], 'income' => $places ? AssetsBook::income($business, $year.'-01-01', $year.'-12-31', $assets->getCollection()->map(fn (Asset $a) => (string) $a->getKey())->all()) : [],
            'notLooked' => $places ? 0 : AssetsBook::notLooked($assets->getCollection(), $rows), 'manage' => Access::allows('community.mosque.asset.manage'),
        ]);
    }

    /** First what it is, then its form (?type=land). */
    public function create(Request $request): View
    {
        $type = old('type', $request->query('type'));
        $type = in_array($type, MosqueAsset::TYPES, true) ? $type : null;

        if ($type === null) {
            return view('mosque_assets::pick');
        }

        $asset = new Asset(['ownership' => 'own']);
        $asset->asset_type = $type;

        return view('mosque_assets::form', $this->formData($asset, new MosqueAsset) + ['formKey' => (string) Str::uuid()]);
    }

    public function store(AssetsRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $asset = Register::save(self::business(), null, $request->type(), $request->core(), $request->own(), (string) $request->user()->getKey(), strtolower((string) $request->validated('form_key')));

            return redirect()->route('panel.mosque_assets.show', $asset)->with('success', __('mosque_assets.done.added', ['name' => $asset->name]));
        }, route('panel.mosque_assets.create', ['type' => $request->type()]));
    }

    public function show(Asset $asset): View
    {
        self::ofMosque($asset);
        $business = self::business();
        $row = AssetsBook::row($asset);
        $place = MosqueAsset::isPlace((string) $asset->asset_type);
        $year = (int) now('Asia/Dhaka')->format('Y');
        $sum = fn (int $y) => AssetsBook::income($business, $y.'-01-01', $y.'-12-31', [(string) $asset->getKey()])[(string) $asset->getKey()] ?? 0;
        $accounts = MoneyAccounts::options();

        return view('mosque_assets::show', [
            'business' => $business, 'asset' => $asset, 'row' => $row, 'place' => $place, 'manage' => Access::allows('community.mosque.asset.manage'), 'uses' => $asset->isActive() ? AssetRegister::uses($asset) : [],
            'papers' => $asset->isLand() && DocumentOwners::canView($asset) ? PaperChecklist::rows($asset) : [], 'mayPaper' => Access::allows('core.document.document.create'), 'owner' => 'asset:'.$asset->getKey(),
            'year' => $year, 'thisYear' => $sum($year), 'lastYear' => $sum($year - 1), 'agreed' => AssetsBook::agreed($row), 'incomes' => AssetsBook::incomes($asset, (int) AssetsSettings::get('incomes_on_page')), 'vouchers' => Access::allows('core.ledger.income.view'),
            'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'formKey' => (string) Str::uuid(), 'today' => now('Asia/Dhaka')->toDateString(),
            'more' => ! $place && Route::has('panel.assets.show') && Access::allows('core.asset.asset.view') ? route('panel.assets.show', $asset) : null,
        ]);
    }

    public function edit(Asset $asset): View
    {
        abort_unless(self::ofMosque($asset)->isActive(), 404);

        return view('mosque_assets::form', $this->formData($asset, AssetsBook::row($asset)) + ['formKey' => null]);
    }

    public function update(AssetsRequest $request, Asset $asset): RedirectResponse
    {
        self::ofMosque($asset);

        return $this->doing(function () use ($request, $asset) {
            Register::save(self::business(), $asset, (string) $asset->asset_type, $request->core(), $request->own(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_assets.show', $asset)->with('success', __('mosque_assets.done.saved'));
        }, route('panel.mosque_assets.edit', $asset));
    }

    /** Off the list with a reason, or back on it. */
    public function away(AssetsRequest $request, Asset $asset): RedirectResponse
    {
        self::ofMosque($asset);
        $page = route('panel.mosque_assets.show', $asset);

        return $this->doing(function () use ($request, $asset, $page) {
            Register::away($asset, $request->validated('reason'));

            return redirect()->to($page)->with('success', __('mosque_assets.done.saved'));
        }, $page);
    }

    public function destroy(Asset $asset): RedirectResponse
    {
        self::ofMosque($asset);

        return $this->doing(function () use ($asset) {
            Register::delete($asset);

            return redirect()->route('panel.mosque_assets.index')->with('success', __('mosque_assets.done.deleted', ['name' => $asset->name]));
        }, route('panel.mosque_assets.show', $asset));
    }

    /** "We do not have this paper", or take the mark away (M05.04, for the land of a mosque). */
    public function paper(AssetsRequest $request, Asset $asset): RedirectResponse
    {
        abort_unless($asset->isLand(), 404);
        PaperChecklist::setAbsent($asset, (string) $request->validated('kind'), $request->boolean('absent'));

        return redirect()->to(route('panel.mosque_assets.show', $asset).'#papers')->with('success', __('mosque_assets.done.paper', ['paper' => Document::kindLabel((string) $request->validated('kind'))]));
    }

    public function income(AssetsRequest $request, Asset $asset): RedirectResponse
    {
        self::ofMosque($asset);
        $page = route('panel.mosque_assets.show', $asset).'#income';

        return $this->doing(function () use ($request, $asset, $page) {
            $voucher = Register::income(self::business(), $asset, ['day' => (string) $request->validated('day'), 'paisa' => (int) $request->paisa('amount'), 'account_id' => (string) $request->validated('account_id'), 'words' => $request->validated('words'), 'key' => strtolower((string) $request->validated('form_key'))], (string) $request->user()->getKey());

            return redirect()->to($page)->with('success', __('mosque_assets.done.income', ['sum' => Money::show((int) $voucher->total_paisa)]));
        }, $page);
    }

    /** @return array<string, mixed> */
    private function formData(Asset $asset, MosqueAsset $row): array
    {
        return ['asset' => $asset, 'row' => $row, 'place' => MosqueAsset::isPlace((string) $asset->asset_type), 'units' => array_map(fn (array $u) => $u['label'], array_filter(AreaUnits::options(self::business()), fn (array $u) => $u['enabled'])), 'unit' => $asset->area_unit ?? AreaUnits::displayUnit(self::business())];
    }
}
