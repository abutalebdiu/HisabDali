<?php

namespace App\Modules\DiagPatients\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChamberPatients\Controllers\ChamberPages;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Requests\ChamberPatientRequest;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\DiagPatients\Support\BillPatients;
use App\Support\Security\SensitiveData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

/**
 * M77.02 The patient on the form of a bill (partial diag_patients::partials.
 * choose): its two buttons send the whole form here, and it comes back as it
 * was, with who was found or written down. So a name or mobile never stands
 * in an address, and it works without javascript. Added by hand (batch 45).
 */
class BillPatientController extends Controller
{
    use ChamberPages;

    /** Search by mobile, name or number of the patient. */
    public function pick(Request $request): RedirectResponse
    {
        $words = $request->validate(['patient_q' => ['nullable', 'string', 'max:100']])['patient_q'] ?? '';

        return self::again($request)->with(BillPatients::FOUND, Patients::search(self::business(), (string) $words)->map(fn (ChamberPatient $p) => (string) $p->getKey())->values()->all());
    }

    /** Somebody new, with his consent. */
    public function quick(ChamberPatientRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            abort_unless(PatientGate::writes(self::business()), 403);
            $facts = $request->facts();
            // The key belongs to the bill; pressed twice with the same name it is one patient, with another name another one. It stays when the name is
            // taken off, so what was typed goes in as a keyed hash only.
            $facts['form_key'] = $facts['form_key'] === null ? null : (string) Uuid::uuid5($facts['form_key'], (string) SensitiveData::lookupHash('form', $facts['name'].'|'.$facts['mobile']));
            $patient = Patients::add(self::business(), $facts, (string) $request->user()->getKey());

            return self::again($request, ['patient' => (string) $patient->getKey()])->with('success', __('diag_patients.done.added'));
        });
    }

    /** Back to the form, filled in as it was, without what was typed about the patient. @param array<string, string> $more */
    private static function again(Request $request, array $more = []): RedirectResponse
    {
        return redirect()->to(url()->previous(route('panel.diag_bills.create')))->withInput($more + $request->except(['patient_q', 'name', 'mobile', 'how', 'given_by', 'agreed', 'sms', 'again', '_token', '_method']));
    }
}
