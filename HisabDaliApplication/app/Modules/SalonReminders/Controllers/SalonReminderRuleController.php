<?php

namespace App\Modules\SalonReminders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SalonReminders\Models\SalonReminderRule;
use App\Modules\SalonReminders\Requests\ReminderRuleRequest;
use App\Modules\SalonReminders\Requests\ReminderSmsRequest;
use App\Modules\SalonReminders\Support\ReminderException;
use App\Modules\SalonReminders\Support\ReminderRules;
use App\Modules\SalonReminders\Support\ReminderSettings;
use App\Modules\SalonReminders\Support\ReminderSms;
use App\Modules\SalonServices\Support\Services;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M42.06 When customers are reminded, with which words, and the SMS switch with what a month can cost at most. Added by hand (batch 26). */
class SalonReminderRuleController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();

        return view('salon_reminders::rules.index', [
            'rules' => ReminderRules::of($business), 'set' => ReminderSettings::of($business), 'cost' => ReminderSms::cost($business), 'used' => ReminderSms::used($business),
            'empty' => ReminderSettings::emptySince($business) !== null,
        ]);
    }

    public function sms(ReminderSmsRequest $request): RedirectResponse
    {
        ReminderSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.salon_reminders.rules')->with('success', __('salon_reminders.done.'.($request->values()['sms'] === 1 ? 'sms_on' : 'sms_off')));
    }

    /** One more "after a service". */
    public function create(): View
    {
        return $this->form(ReminderRules::fresh(CurrentBusiness::get(), SalonReminderRule::AFTER_SERVICE));
    }

    public function store(ReminderRuleRequest $request): RedirectResponse
    {
        return $this->save($request, ReminderRules::fresh(CurrentBusiness::get(), SalonReminderRule::AFTER_SERVICE));
    }

    public function edit(string $rule): View
    {
        return $this->form($this->rule($rule));
    }

    public function update(ReminderRuleRequest $request, string $rule): RedirectResponse
    {
        return $this->save($request, $this->rule($rule));
    }

    /** On or off with one press, from the list. */
    public function turn(Request $request, string $rule): RedirectResponse
    {
        $row = $this->rule($rule);
        $on = $request->boolean('on');

        try {
            ReminderRules::turn(CurrentBusiness::get(), $row, $on, (string) $request->user()->getKey());
        } catch (ReminderException $e) {
            // The words got too long since, because the salon has a longer name now.
            return redirect()->route('panel.salon_reminders.rules')->with('error', $e->userMessage());
        }

        return redirect()->route('panel.salon_reminders.rules')->with('success', __('salon_reminders.done.'.($on ? 'rule_on' : 'rule_off'), ['rule' => ReminderRules::label($row)]));
    }

    public function destroy(string $rule): RedirectResponse
    {
        $row = $this->rule($rule);
        abort_unless($row->kind === SalonReminderRule::AFTER_SERVICE, 404);
        ReminderRules::drop(CurrentBusiness::get(), $row);

        return redirect()->route('panel.salon_reminders.rules')->with('success', __('salon_reminders.done.rule_gone'));
    }

    private function rule(string $ref): SalonReminderRule
    {
        return ReminderRules::find(CurrentBusiness::get(), $ref) ?? abort(404);
    }

    private function form(SalonReminderRule $rule): View
    {
        $business = CurrentBusiness::get();

        return view('salon_reminders::rules.form', ['rule' => $rule, 'business' => $business, 'locale' => ReminderSettings::locale($business), 'range' => (array) ReminderSettings::get('n.'.$rule->kind),
            'services' => $rule->kind === SalonReminderRule::AFTER_SERVICE ? Services::active($business) : collect()]);
    }

    private function save(ReminderRuleRequest $request, SalonReminderRule $rule): RedirectResponse
    {
        try {
            ReminderRules::save(CurrentBusiness::get(), $rule, $request->values(), (string) $request->user()->getKey());
        } catch (ReminderException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.salon_reminders.rules')->with('success', __('salon_reminders.done.rule'));
    }
}
