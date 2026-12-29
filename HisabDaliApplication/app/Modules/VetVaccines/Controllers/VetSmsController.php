<?php

namespace App\Modules\VetVaccines\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVaccines\Requests\VetSmsRequest;
use App\Modules\VetVaccines\Support\Consents;
use App\Modules\VetVaccines\Support\SmsRules;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Modules\VetVaccines\Support\VaccineSms;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M78.03 SMS before a vaccine day: the switch with what it costs at most, one by hand, "told", and what an owner said about SMS. Added by hand (batch 45). */
class VetSmsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('vet_vaccines::sms', ['set' => SmsRules::of($business), 'cost' => VaccineSms::cost($business), 'used' => VaccineSms::used($business), 'empty' => SmsRules::emptySince($business) !== null, 'sample' => VaccineSms::text($business, CareWords::after(Vaccines::today(), SmsRules::of($business)['before'], 'day'), 2)]);
    }

    public function update(VetSmsRequest $request): RedirectResponse
    {
        SmsRules::save(CurrentBusiness::get(), ['sms' => (int) $request->boolean('sms')] + $request->validated());

        return redirect()->route('panel.vet_sms.settings')->with('success', __('vet_sms.done.'.($request->boolean('sms') ? 'on' : 'off')));
    }

    public function send(Request $request, string $party): RedirectResponse
    {
        return $this->doing(fn () => VaccineSms::sendTo(CurrentBusiness::get(), $party, $this->day($request), (string) $request->user()->getKey()), 'sent');
    }

    public function told(Request $request, string $party): RedirectResponse
    {
        return $this->doing(fn () => VaccineSms::told(CurrentBusiness::get(), $party, $this->day($request), (string) $request->user()->getKey()), 'told');
    }

    public function untold(Request $request, string $party): RedirectResponse
    {
        return $this->doing(fn () => VaccineSms::untold(CurrentBusiness::get(), $party, $this->day($request)), 'untold');
    }

    public function consent(Request $request, string $party): RedirectResponse
    {
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $who = Consents::set(CurrentBusiness::get(), $party, $yes, (string) $request->user()->getKey());

        return back()->with('success', __('vet_sms.done.'.($yes ? 'yes' : 'no'), ['name' => $who->name]));
    }

    private function day(Request $request): string
    {
        return $request->validate(['day' => ['required', 'date_format:Y-m-d']])['day'];
    }

    private function doing(Closure $do, string $done): RedirectResponse
    {
        try {
            $do();
        } catch (VetException $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('success', __('vet_sms.done.'.$done));
    }
}
