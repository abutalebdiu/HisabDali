<?php

namespace App\Modules\Meetings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Committees\Support\Posts;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Models\MeetingPerson;
use App\Modules\Meetings\Requests\CameRequest;
use App\Modules\Meetings\Requests\MinutesRequest;
use App\Modules\Meetings\Support\Invited;
use App\Modules\Meetings\Support\Meetings;
use App\Modules\Meetings\Support\MeetingSettings;
use App\Modules\Meetings\Support\Quorum;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M49.06 The meeting took place: who came, and what was said on each point. Added by hand (batch 31). */
class HoldController extends Controller
{
    use MeetingPages;

    public function came(Meeting $meeting): View|RedirectResponse
    {
        if ($no = $this->shut($meeting)) {
            return $no;
        }

        // id, name, post and whether that person came; of the list of the day, or of now before it was written.
        $written = $meeting->wasHeld();
        $rows = $written
            ? $meeting->people()->with('party')->get()->filter(fn (MeetingPerson $p) => $p->party_id !== null)->map(fn (MeetingPerson $p) => ['id' => (string) $p->party_id, 'name' => $p->name(), 'post' => $p->postLabel(), 'came' => $p->came])
            : Invited::rows($meeting)->map(fn (object $r) => ['id' => (string) $r->party->getKey(), 'name' => (string) $r->party->name, 'post' => $r->post === null ? '' : Posts::label($r->post), 'came' => false]);
        $long = ! $written && $rows->count() > (int) MeetingSettings::get('list_max');
        $called = $long ? Invited::total($meeting) : ($rows->isEmpty() ? $meeting->called_count : $rows->count());

        return view('meetings::came', ['meeting' => $meeting, 'rows' => $long ? collect() : $rows->values(), 'long' => $long, 'called' => $called, 'least' => Quorum::least(self::business(), $meeting, $called),
            'law' => Quorum::byLaw(self::business(), $meeting), 'people' => $this->pickable($meeting), 'today' => MeetingSettings::today()]);
    }

    public function saveCame(CameRequest $request, Meeting $meeting): RedirectResponse
    {
        return $this->trying(function () use ($request, $meeting) {
            $first = ! $meeting->wasHeld();
            $meeting = Meetings::hold($meeting, $request->validated());

            return redirect()->route($first ? 'panel.meetings.minutes' : 'panel.meetings.show', $meeting)->with('success', __('meetings.done.came'));
        });
    }

    public function minutes(Meeting $meeting): View|RedirectResponse
    {
        if ($no = $this->shut($meeting, true)) {
            return $no;
        }

        return view('meetings::minutes', ['meeting' => $meeting->load('points')]);
    }

    public function saveMinutes(MinutesRequest $request, Meeting $meeting): RedirectResponse
    {
        return $this->trying(function () use ($request, $meeting) {
            Meetings::minutes($meeting, (array) $request->validated('points'), $request->more());

            return redirect()->route($request->has('next') ? 'panel.meetings.decisions.create' : 'panel.meetings.show', $meeting)->with('success', __('meetings.done.minutes'));
        });
    }

    /** Back to the meeting when nothing can be written any more, or not yet. */
    private function shut(Meeting $meeting, bool $held = false): ?RedirectResponse
    {
        $why = match (true) {
            $meeting->state === Meeting::APPROVED => 'frozen',
            $meeting->state === Meeting::CANCELLED => 'cancelled',
            $held && $meeting->state === Meeting::PLANNED => 'not_held',
            default => null,
        };

        return $why === null ? null : redirect()->route('panel.meetings.show', $meeting)->with('error', __('meetings.errors.'.$why));
    }
}
