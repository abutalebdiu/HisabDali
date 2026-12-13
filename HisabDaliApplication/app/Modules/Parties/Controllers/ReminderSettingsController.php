<?php

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Requests\ReminderSettingsRequest;
use App\Modules\Parties\Support\PartiesSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * M10.05 Owner's dues-reminder settings (SRS R1 Part 7 §7.1, PG-A60
 * settings; core.party.reminder.update): businesses.settings
 * "dues_reminder" and "monthly_statement". Written by hand (a settings
 * page, no CRUD table).
 */
class ReminderSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('parties::reminders.settings', [
            'reminder' => PartiesSettings::reminder($business),
            'statement' => PartiesSettings::statement($business),
        ]);
    }

    public function update(ReminderSettingsRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validated();
        $before = (array) $business->settings;
        $old = PartiesSettings::reminder($business);

        $reminder = [
            'enabled' => (bool) $data['enabled'],
            'mode' => $data['mode'] ?? $old['mode'],
            'day_of_month' => (int) ($data['day_of_month'] ?? $old['day_of_month']),
            'min_age_days' => (int) ($data['min_age_days'] ?? $old['min_age_days']),
            'min_amount' => round((float) ($data['min_amount'] ?? $old['min_amount']), 2),
            'repeat_days' => (int) ($data['repeat_days'] ?? $old['repeat_days']),
        ];
        $statement = [
            'enabled' => (bool) $data['statement_enabled'],
            'channel' => $data['statement_channel'] ?? PartiesSettings::statement($business)['channel'],
        ];

        $after = [...$before, 'dues_reminder' => $reminder, 'monthly_statement' => $statement];
        $business->forceFill(['settings' => $after])->save();

        $changes = [];
        foreach (['dues_reminder', 'monthly_statement'] as $key) {
            if (($before[$key] ?? null) !== $after[$key]) {
                $changes[$key] = ['old' => $before[$key] ?? null, 'new' => $after[$key]];
            }
        }
        Audit::record('core.party.reminder.settings_updated', $business, summary: __('parties.reminder_settings.audit', [], 'bn'), changes: $changes, business: $business);

        return redirect()->route('panel.parties.reminder_settings')->with('success', __('parties.reminder_settings.saved'));
    }
}
