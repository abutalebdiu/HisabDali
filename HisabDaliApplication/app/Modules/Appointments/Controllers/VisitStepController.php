<?php

namespace App\Modules\Appointments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Requests\StepRequest;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Appointments\Support\VisitWords;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;

/** M42.02 One press: came, in the chair, done, did not come, called off, one step back, no bill needed. Added by hand (batch 26). */
class VisitStepController extends Controller
{
    use Refuses;

    public function __invoke(StepRequest $request, Appointment $appointment, string $step): RedirectResponse
    {
        $show = $request->validated('to') === 'show';
        $back = $show ? route('panel.appointments.show', $appointment) : route('panel.appointments.index', $appointment->dayText() === VisitWords::today() ? [] : ['day' => $appointment->dayText()]).'#v-'.$appointment->getKey();

        return $this->doing(function () use ($request, $appointment, $step, $back) {
            $visit = match ($step) {
                'came' => Visits::came($appointment),
                'start' => Visits::start($appointment, array_filter((array) $request->validated('staff'))),
                'done' => Visits::done($appointment),
                'no_show' => Visits::noShow($appointment),
                'cancel' => Visits::cancel($appointment, (string) $request->validated('by')),
                'back' => Visits::back($appointment),
                'no_bill' => Visits::noBill($appointment, $request->validated('why')),
            };
            $key = $step === 'no_bill' && $visit->no_bill === null ? 'bill_after_all' : $step;
            $to = redirect()->to($back)->with('success', __('appointments.done.'.$key, ['name' => $visit->name(), 'n' => Display::number((int) $visit->serial), 'state' => VisitWords::state($visit->state)]));

            return $step === 'start' && ($other = $this->also($visit)) !== null ? $to->with('error', $other) : $to;
        }, $back);
    }

    /** Somebody else sits with the same person already: said, not refused. */
    private function also(Appointment $visit): ?string
    {
        $first = $visit->lines()->with('staff')->first();
        $other = $first?->staff_id === null ? null : Appointment::query()->where('day', $visit->dayText())->where('state', Appointment::ACTIVE)->whereKeyNot($visit->getKey())->whereHas('lines', fn ($q) => $q->withoutGlobalScope('business')->where('staff_id', $first->staff_id)->where('starts_at', '<=', now())->where('ends_at', '>', now()))->first();

        return $other === null ? null : (string) __('appointments.done.also', ['staff' => $first->staff->name, 'name' => $other->name()]);
    }
}
