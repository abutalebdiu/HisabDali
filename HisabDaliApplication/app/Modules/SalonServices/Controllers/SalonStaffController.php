<?php

namespace App\Modules\SalonServices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Models\SalonStaffOff;
use App\Modules\SalonServices\Requests\SalonStaffOffRequest;
use App\Modules\SalonServices\Requests\SalonStaffRequest;
use App\Modules\SalonServices\Support\SalonException;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M42.01 Staff of a salon: who does what, when, days off, taken over from the list of employees. Added by hand (batch 26). */
class SalonStaffController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();
        $staff = Staff::all($business);

        return view('salon_services::staff.index', [
            'staff' => $staff, 'times' => Staff::timesOf($business, $staff->where('active', true), $this->today()),
            'employees' => Access::allows('service.salon.service.manage') && Access::allows('hr.employee.view') ? Staff::employeesToTake($business) : collect(),
        ]);
    }

    public function create(): View
    {
        return view('salon_services::staff.create', $this->form(new SalonStaff));
    }

    public function store(SalonStaffRequest $request): RedirectResponse
    {
        try {
            $staff = Staff::create(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey(), $request->boolean('same_person'));
        } catch (SalonException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('same_person', $e->reason === 'same_person');
        }

        return redirect()->route('panel.salon_services.staff.index')->with('success', __('salon_services.done.staff_created', ['name' => $staff->name]));
    }

    public function edit(SalonStaff $salonStaff): View
    {
        return view('salon_services::staff.edit', $this->form($salonStaff) + ['offs' => $salonStaff->offs()->where('to_on', '>=', $this->today())->get()]);
    }

    public function update(SalonStaffRequest $request, SalonStaff $salonStaff): RedirectResponse
    {
        try {
            $staff = Staff::change($salonStaff, $request->details());
        } catch (SalonException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.salon_services.staff.index')->with('success', __('salon_services.done.staff_updated', ['name' => $staff->name]));
    }

    public function take(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless(Access::allows('hr.employee.view') && Staff::employeesToTake(CurrentBusiness::get())->contains(fn (Employee $e) => $e->is($employee)), 404);

        try {
            $staff = Staff::takeOver(CurrentBusiness::get(), $employee, (string) $request->user()->getKey());
        } catch (SalonException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.salon_services.staff.edit', $staff)->with('success', __('salon_services.done.staff_taken', ['name' => $staff->name]));
    }

    public function off(SalonStaff $salonStaff): RedirectResponse
    {
        Staff::setActive($salonStaff, false);

        return redirect()->route('panel.salon_services.staff.index')->with('success', __('salon_services.done.staff_off', ['name' => $salonStaff->name]));
    }

    public function on(SalonStaff $salonStaff): RedirectResponse
    {
        Staff::setActive($salonStaff, true);

        return redirect()->route('panel.salon_services.staff.index')->with('success', __('salon_services.done.staff_on', ['name' => $salonStaff->name]));
    }

    public function dayOff(SalonStaffOffRequest $request, SalonStaff $salonStaff): RedirectResponse
    {
        try {
            Staff::dayOff($salonStaff, (string) $request->validated('from_on'), $request->last(), (string) $request->user()->getKey());
        } catch (SalonException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(route('panel.salon_services.staff.edit', $salonStaff).'#days')->with('success', __('salon_services.done.day_off'));
    }

    public function dropDay(SalonStaff $salonStaff, SalonStaffOff $off): RedirectResponse
    {
        abort_unless($off->staff_id === $salonStaff->getKey(), 404);
        Staff::dropOff($off);

        return redirect()->to(route('panel.salon_services.staff.edit', $salonStaff).'#days')->with('success', __('salon_services.done.day_off_gone'));
    }

    /** @return array<string, mixed> */
    private function form(SalonStaff $staff): array
    {
        $business = CurrentBusiness::get();
        $colours = (array) SalonSettings::get('colours');

        return ['staff' => $staff, 'settings' => SalonSettings::of($business), 'colours' => $colours, 'services' => Services::active($business)->groupBy('kind'), 'own' => $staff->exists ? $staff->services->modelKeys() : [],
            'colour' => $staff->colour ?? $colours[SalonStaff::query()->count() % count($colours)],
            'logins' => $staff->employee_id === null ? Staff::freeLogins($business, $staff->membership_id) : []];
    }

    private function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
