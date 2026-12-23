<?php

namespace App\Modules\CropAlerts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropAlerts\Support\AlertException;
use App\Modules\CropAlerts\Support\Alerts;
use App\Modules\CropAlerts\Support\AlertSettings;
use App\Modules\CropAlerts\Support\Sky;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M28.02 The alerts of the last 30 days with "seen", "done" and "later".
 * Who may not see the crop calendar sees the dangers only. "Done" for a
 * piece of work leads on to writing it down. Added by hand (batch 25).
 */
class AlertController extends Controller
{
    /** One of these is enough to press a mark; who only looks presses nothing. */
    public const MARK_KEYS = ['agri.crop_cycle.activity.create', 'agri.crop_cycle.schedule.update', 'agri.weather.alert.manage'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = AlertSettings::today();
        $open = $request->query('show') === 'open';
        $alerts = CropAlert::query()->ofKinds($this->kinds())->where('day', '>=', AlertSettings::now()->subDays((int) AlertSettings::get('list_days'))->toDateString())
            ->when($open, fn ($q) => $q->whereIn('state', [CropAlert::NEW, CropAlert::LATER]))
            ->forReading()->orderByDesc('day')->orderByDesc('severity')->orderBy('for_day')->orderBy('id')->limit(200)->get();
        $alerts = $open ? $alerts->reject(fn (CropAlert $a) => $a->isOver($today))->values() : $alerts;

        return view('crop_alerts::alerts.index', [
            'days' => $alerts->groupBy(fn (CropAlert $a) => $a->day->toDateString()),
            'today' => $today,
            'open' => $open,
            'set' => AlertSettings::of($business),
            'weather' => (new Sky($business))->over(null) !== null,
            'crops' => Alerts::isOpen($business),
            'canMark' => Access::allowsAny(self::MARK_KEYS),
        ]);
    }

    public function mark(Request $request, string $alert): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::MARK_KEYS), 403);
        $row = CropAlert::query()->ofKinds($this->kinds())->forReading()->findOrFail($alert);
        $state = (string) $request->input('state');

        try {
            Alerts::mark($row, $state, $request->user());
        } catch (AlertException $e) {
            return back()->with('error', $e->userMessage());
        }

        // The work itself is written on its own page, so the history of the crop has it.
        if ($state === CropAlert::DONE && $row->schedule_occurrence_id !== null && ! $row->isOver(AlertSettings::today()) && Access::allows('agri.crop_cycle.activity.create')) {
            return redirect()->route('panel.activities.create', ['operation_id' => $row->operation_id, 'activity_type' => $row->occurrence->schedule?->activity_type, 'occurrence' => $row->schedule_occurrence_id])
                ->with('success', __('crop_alerts.done.write'));
        }

        return back()->with('success', __('crop_alerts.done.'.$state));
    }

    /** @return list<string> */
    private function kinds(): array
    {
        return Access::allows(Alerts::CALENDAR_KEY) ? CropAlert::KINDS : [CropAlert::DANGER];
    }
}
