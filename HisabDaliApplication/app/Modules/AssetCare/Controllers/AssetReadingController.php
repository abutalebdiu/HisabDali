<?php

namespace App\Modules\AssetCare\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Requests\AssetReadingRequest;
use App\Modules\AssetCare\Requests\CareReasonRequest;
use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Modules\AssetCare\Support\Readings;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M33.03 Kilometres and hours of assets: the quick form and what was written. Added by hand (batch 21). */
class AssetReadingController extends Controller
{
    public function index(Request $request): View
    {
        $assets = Asset::options(array_keys(AssetCareSettings::types('service_types', CurrentBusiness::get())));
        $id = is_string($request->query('asset')) && array_key_exists($request->query('asset'), $assets) ? $request->query('asset') : null;
        $asset = $id === null ? null : Asset::query()->find($id);
        $meters = $asset === null ? [] : Readings::of($asset);

        return view('asset_care::services.readings', [
            'assets' => $assets, 'asset' => $asset, 'meters' => $meters, 'kind' => $asset === null ? AssetReading::KM : (AssetCareSettings::meterOf($asset) ?? array_key_first($meters) ?? AssetReading::HOUR),
            'readings' => AssetReading::query()->when($id, fn ($q) => $q->where('asset_id', $id))->with(['asset', 'creator'])->orderByDesc('read_on')->orderByDesc('total')->paginate((int) AssetCareSettings::get('per_page'))->withQueryString(),
        ]);
    }

    public function store(AssetReadingRequest $request): RedirectResponse
    {
        $asset = Asset::query()->active()->findOrFail((string) $request->validated('asset_id'));
        abort_unless(AssetCareSettings::takesService($asset), 404);

        try {
            $row = Readings::write($asset, (string) $request->validated('kind'), (string) $request->validated('read_on'), (float) $request->validated('value'), (string) $request->user()->getKey(),
                newMeter: $request->boolean('new_meter'), reason: $request->validated('reason'));
        } catch (AssetCareException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $this->back($request, $asset)->with('success', __('asset_care.done.reading', ['asset' => $asset->name, 'value' => Display::quantity($row->value), 'unit' => __('asset_care.kinds.'.$row->kind)]));
    }

    public function cancel(CareReasonRequest $request, AssetReading $reading): RedirectResponse
    {
        try {
            Readings::cancel($reading->load('asset'), (string) $request->validated('reason'), (string) $request->user()->getKey());
        } catch (AssetCareException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.asset_services.readings', ['asset' => $reading->asset_id])->with('success', __('asset_care.done.reading_cancelled'));
    }

    /** The small form stands on the page of an asset too; people stay where they were. */
    private function back(Request $request, Asset $asset): RedirectResponse
    {
        return match ($request->input('from')) {
            'asset' => redirect()->route('panel.asset_services.asset', $asset),
            'service' => Str::isUuid($request->input('service')) ? redirect()->route('panel.asset_services.show', $request->input('service')) : redirect()->route('panel.asset_services.index'),
            default => redirect()->route('panel.asset_services.readings', ['asset' => $asset->getKey()]),
        };
    }
}
