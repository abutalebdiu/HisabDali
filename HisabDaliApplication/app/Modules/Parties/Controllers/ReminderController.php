<?php

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use App\Modules\Parties\Requests\ReminderSendRequest;
use App\Modules\Parties\Support\DuesAge;
use App\Modules\Parties\Support\DuesReminder;
use App\Modules\Parties\Support\ManualReminder;
use App\Modules\Parties\Support\PartySms;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * M10.05 Dues reminders by SMS (SRS R1 Part 7 §7.1): the in-app list of
 * parties who were not reminded (BR-M10.05-01) with the SMS tried
 * lately, and "send now": pick parties → cost preview (MSG-M10.05-03) →
 * send; if the cost changed in between, the new preview is shown instead
 * (MSG-M10.05-04). Written by hand.
 */
class ReminderController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();

        return view('parties::reminders.index', [
            'missed' => DuesReminder::missed($business),
            'recent' => PartyReminderLog::query()->with('party')->latest()->limit(50)->get(),
            'smsReady' => PartySms::available(),
        ]);
    }

    /** Pick parties: customers who owe, oldest due first; ?party= ticks one. */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $list = DuesAge::list((string) $business->getKey(), now('Asia/Dhaka')->toDateString());
        $picked = array_values(array_filter((array) $request->query('party', []), fn ($id) => is_string($id) && \Illuminate\Support\Str::isUuid($id)));
        $extra = $picked === [] ? collect() : Party::query()->whereIn('id', $picked)
            ->whereNotIn('id', array_column($list['rows'], 'party_id'))->get(['id', 'name']);

        return view('parties::reminders.create', [
            'rows' => $list['rows'],
            'extra' => $extra,
            'picked' => $picked,
            'parties' => Party::query()->whereIn('id', array_column($list['rows'], 'party_id'))->get()->keyBy(fn ($p) => (string) $p->id),
        ]);
    }

    public function preview(ReminderSendRequest $request): View
    {
        $data = $request->validated();

        return $this->previewView($data['party_ids'], $data['template_key'], false);
    }

    public function send(ReminderSendRequest $request): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validated();
        $prepared = ManualReminder::prepare($business, $data['party_ids'], $data['template_key']);

        // MSG-M10.05-04: the server's count differs from what the person saw.
        if ($prepared['preview']['segments'] !== (int) $data['cost_seen']) {
            return $this->previewView($data['party_ids'], $data['template_key'], true);
        }

        if ($prepared['ready'] === []) {
            return redirect()->route('panel.parties.reminders')->with('error', __('parties.reminder.nobody'));
        }

        $done = ManualReminder::send($business, $prepared['ready'], $data['template_key'], (string) Auth::id());
        $message = __('parties.reminder.done', ['sent' => \App\Support\Display::number($done['sent']), 'not_sent' => \App\Support\Display::number($done['not_sent'])]);

        return redirect()->route('panel.parties.reminders')->with($done['not_sent'] > 0 ? 'error' : 'success', $message);
    }

    private function previewView(array $partyIds, string $template, bool $changed): View
    {
        return view('parties::reminders.preview', [
            'prepared' => ManualReminder::prepare(CurrentBusiness::get(), $partyIds, $template),
            'partyIds' => $partyIds,
            'template' => $template,
            'changed' => $changed,
        ]);
    }
}
