<?php

namespace App\Modules\ChamberPatients\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Models\ChamberPatientGate;
use App\Modules\ChamberPatients\Requests\PatientGateRequest;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPatients\Support\PatientGates;
use App\Modules\ChamberPatients\Support\PatientHouses;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** M76.01 /admin/chamber_patients: the lawyer's opinion without which no chamber, and no diagnostic centre (batch 45: a block and an opinion of its own), keeps the name of a patient. How many are kept, never whose and never where. The way of HotelGuests\Controllers\HotelPaperGateController. Added by hand (batch 44). */
class PatientGateController extends Controller
{
    public function index(): View
    {
        return view('chamber_patients::admin.index', [
            'blocks' => array_combine(PatientHouses::keys(), array_map(fn (string $house) => [
                'gate' => PatientGate::row($house), 'past' => ChamberPatientGate::query()->where('house', $house)->whereNotNull('shut_at')->with(['opener:id,name', 'shutter:id,name'])->latest()->limit(20)->get(),
                'kept' => ChamberPatient::query()->withoutGlobalScope('business')->where('house', $house)->whereNull('wiped_at')->count(),
            ], PatientHouses::keys())), 'today' => ChamberSettings::today(), 'may' => Access::allows('admin.chamber_patient.update'),
        ]);
    }

    public function open(PatientGateRequest $request): RedirectResponse
    {
        return $this->trying(fn () => PatientGates::open($request->validated(), self::admin(), $request->validated('house') ?? PatientHouses::CHAMBER), 'opened');
    }

    public function shut(Request $request, string $gate): RedirectResponse
    {
        $row = ChamberPatientGate::query()->findOrFail($gate);
        $reason = $request->validate(['reason' => ['required', ...FieldRules::shortText(500), 'min:5']], attributes: ['reason' => __('chamber_gates.fields.reason')])['reason'];

        return $this->trying(fn () => PatientGates::shut($row, $reason, self::admin()), 'shut');
    }

    private static function admin(): User
    {
        $user = Auth::guard('admin')->user();
        assert($user instanceof User);

        return $user;
    }

    /** @param Closure(): ChamberPatientGate $do */
    private function trying(Closure $do, string $done): RedirectResponse
    {
        $to = redirect()->route('admin.chamber_patients.index');

        try {
            $do();
        } catch (ChamberException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return $to->with('success', __('chamber_gates.done.'.$done));
    }
}
