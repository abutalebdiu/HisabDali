<?php

namespace App\Modules\ServiceCatalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceClosedArea;
use App\Modules\ServiceCatalog\Requests\ServiceClosedAreaRequest;
use App\Support\Audit\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** M81.03 Where booking is shut: a district or an upazila, for all services or one kind; everywhere else it is open. Bookings made before stay. Added by hand (batch 22). */
class ServiceClosedAreaController extends Controller
{
    public function index(): View
    {
        return view('service_catalog::closed_areas.index', [
            'areas' => ServiceClosedArea::query()->with(['category', 'by'])->orderBy('district')->orderByRaw('upazila is not null')->orderBy('upazila')->orderBy('id')->paginate(config('hisabdali.lists.per_page')),
            'kinds' => ServiceCategory::options(),
        ]);
    }

    public function store(ServiceClosedAreaRequest $request): RedirectResponse
    {
        try {
            $area = DB::transaction(fn () => tap((new ServiceClosedArea)->forceFill($request->validated() + ['upazila' => null, 'service_category_id' => null, 'reason' => null, 'created_by' => $request->user('admin')?->getKey()]))->save());
        } catch (UniqueConstraintViolationException) {
            // Two admins shut the same place at once.
            return back()->withInput()->withErrors(['district' => __('service_catalog.areas.already')]);
        }

        $this->note('shut', $area);

        return redirect()->route('admin.service_closed_areas.index')->with('success', __('service_catalog.areas.was_shut', ['place' => $area->placeLabel()]));
    }

    public function destroy(string $area): RedirectResponse
    {
        $row = ServiceClosedArea::query()->findOrFail($area);
        $row->delete();
        $this->note('opened', $row);

        return redirect()->route('admin.service_closed_areas.index')->with('success', __('service_catalog.areas.was_opened', ['place' => $row->placeLabel()]));
    }

    private function note(string $what, ServiceClosedArea $row): void
    {
        Audit::record('platform.service_area.'.$what, $row, summary: __('service_catalog.audit.area_'.$what, ['place' => $row->placeLabel('bn')], 'bn'),
            meta: array_filter(['district' => $row->district, 'upazila' => $row->upazila, 'kind' => $row->category?->slug, 'reason' => $row->reason]), business: false);
    }
}
