<?php

namespace App\Modules\StaffLeaving\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\StaffLeaving\Models\StaffCertificate;
use App\Modules\StaffLeaving\Requests\CertificateRequest;
use App\Modules\StaffLeaving\Support\Certificates;
use App\Modules\StaffLeaving\Support\LeavingException;
use App\Modules\StaffLeaving\Support\LeavingSettings;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M79.11 Papers for employees: experience, still working, nothing owed. Added by hand (batch 26). */
class StaffCertificateController extends Controller
{
    public function index(): View
    {
        return view('staff_leaving::certificates.index', ['rows' => StaffCertificate::query()->orderByDesc('created_at')->orderByDesc('number')->paginate((int) LeavingSettings::get('per_page'))]);
    }

    public function create(Request $request): View
    {
        $id = $request->query('employee');
        $employee = is_string($id) && Str::isUuid($id) ? Employee::query()->with(['party', 'post'])->findOrFail($id) : null;
        $kinds = $employee === null ? [] : ($employee->isLeft() ? [StaffCertificate::EXPERIENCE, StaffCertificate::NO_DUES] : [StaffCertificate::WORKING]);
        $kind = in_array($request->query('kind'), $kinds, true) ? (string) $request->query('kind') : ($kinds[0] ?? null);

        return view('staff_leaving::certificates.create', [
            'employee' => $employee, 'kinds' => $kinds, 'kind' => $kind, 'values' => $employee === null ? [] : Certificates::start($employee, (string) $kind), 'open' => $kind === StaffCertificate::NO_DUES ? Certificates::open($employee) : null,
            'employees' => $employee !== null ? [] : Employee::query()->with('party')->get()->sortBy(fn (Employee $e) => $e->displayName())->mapWithKeys(fn (Employee $e) => [(string) $e->getKey() => $e->displayName().' ('.Display::digits($e->number).') · '.$e->stateLabel()])->all(),
        ]);
    }

    public function store(CertificateRequest $request): RedirectResponse
    {
        $employee = Employee::query()->findOrFail((string) $request->validated('employee_id'));

        return $this->doing(fn () => $this->to(Certificates::create($employee, (string) $request->validated('kind'), $request->details(), (string) $request->user()->getKey()), 'made'));
    }

    public function show(StaffCertificate $certificate): View
    {
        $certificate->load(['employee.party', 'maker', 'giver', 'canceller']);

        return view('staff_leaving::certificates.show', ['certificate' => $certificate, 'texts' => Certificates::texts($certificate), 'today' => Employees::today(), 'open' => $certificate->isDraft() && $certificate->kind === StaffCertificate::NO_DUES ? Certificates::open($certificate->employee) : null]);
    }

    public function edit(StaffCertificate $certificate): View|RedirectResponse
    {
        if (! $certificate->isDraft()) {
            return redirect()->route('panel.staff_certificates.show', $certificate)->with('error', __('staff_leaving.errors.certificate_state'));
        }

        return view('staff_leaving::certificates.edit', ['certificate' => $certificate->load('employee.party')]);
    }

    public function update(CertificateRequest $request, StaffCertificate $certificate): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Certificates::change($certificate, $request->details(), (string) $request->user()->getKey()), 'changed'));
    }

    public function give(CertificateRequest $request, StaffCertificate $certificate): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Certificates::give($certificate, (string) $request->validated('given_on'), (string) $request->user()->getKey()), 'given'));
    }

    public function cancel(CertificateRequest $request, StaffCertificate $certificate): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Certificates::cancel($certificate, (string) $request->validated('reason'), (string) $request->user()->getKey()), 'cancelled'));
    }

    public function paper(StaffCertificate $certificate): View
    {
        return view('staff_leaving::certificates.print', ['certificate' => $certificate->load('employee'), 'texts' => Certificates::texts($certificate), 'layout' => Certificates::layout($certificate)]);
    }

    private function to(StaffCertificate $certificate, string $done): RedirectResponse
    {
        return redirect()->route('panel.staff_certificates.show', $certificate)->with('success', __('staff_certificates.done.'.$done));
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (LeavingException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }
    }
}
