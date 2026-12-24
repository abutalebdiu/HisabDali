<?php

namespace App\Modules\Meetings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Models\MeetingDecision;
use App\Modules\Meetings\Requests\DecisionRequest;
use App\Modules\Meetings\Support\Decisions;
use App\Modules\Meetings\Support\MeetingSettings;
use App\Modules\Meetings\Support\Quorum;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M49.06 Decisions: the list of all of them, one written in its meeting, done or dropped. Added by hand (batch 31). */
class DecisionController extends Controller
{
    use MeetingPages;

    private const SHOW = ['all', 'open', 'late', 'done'];

    public function index(Request $request): View
    {
        $show = in_array($request->query('show'), self::SHOW, true) ? (string) $request->query('show') : 'all';
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);

        return view('meetings::decisions', ['decisions' => Decisions::list(self::business(), $show, $words)->with(['meeting', 'party'])->paginate((int) MeetingSettings::get('per_page'))->withQueryString(),
            'show' => $show, 'shows' => self::SHOW, 'words' => $words, 'today' => MeetingSettings::today(), 'may' => CommunityAccess::allows('meeting.manage')]);
    }

    public function create(Meeting $meeting): View|RedirectResponse
    {
        if ($meeting->state !== Meeting::HELD) {
            return redirect()->route('panel.meetings.show', $meeting)->with('error', __('meetings.errors.'.($meeting->state === Meeting::APPROVED ? 'frozen' : 'not_held')));
        }

        return $this->page($meeting, null);
    }

    public function store(DecisionRequest $request, Meeting $meeting): RedirectResponse
    {
        return $this->trying(function () use ($request, $meeting) {
            $decision = Decisions::save($meeting, null, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route($request->has('next') ? 'panel.meetings.decisions.create' : 'panel.meetings.show', $meeting)->with('success', __('meetings.done.decision', ['number' => $decision->numberLabel()]));
        });
    }

    public function edit(MeetingDecision $decision): View|RedirectResponse
    {
        if ($decision->meeting->state !== Meeting::HELD) {
            return redirect()->route('panel.meetings.show', $decision->meeting)->with('error', __('meetings.errors.frozen'));
        }

        return $this->page($decision->meeting, $decision);
    }

    public function update(DecisionRequest $request, MeetingDecision $decision): RedirectResponse
    {
        return $this->trying(function () use ($request, $decision) {
            Decisions::save($decision->meeting, $decision, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.meetings.show', $decision->meeting_id)->with('success', __('meetings.done.decision', ['number' => $decision->numberLabel()]));
        });
    }

    public function destroy(MeetingDecision $decision): RedirectResponse
    {
        return $this->trying(function () use ($decision) {
            Decisions::delete($decision);

            return redirect()->route('panel.meetings.show', $decision->meeting_id)->with('success', __('ui.deleted', ['item' => $decision->numberLabel()]));
        });
    }

    public function state(Request $request, MeetingDecision $decision): RedirectResponse
    {
        $data = $request->validate(['state' => ['required', ...FieldRules::oneOf(MeetingDecision::STATES)], 'state_words' => ['nullable', ...FieldRules::shortText(300)]], attributes: (array) __('meetings.fields'));

        return $this->trying(function () use ($decision, $data) {
            Decisions::state($decision, $data['state'], $data['state_words'] ?? null);

            return back()->with('success', __('meetings.done.state.'.$data['state'], ['number' => $decision->numberLabel()]));
        });
    }

    private function page(Meeting $meeting, ?MeetingDecision $decision): View
    {
        return view('meetings::decision', ['meeting' => $meeting, 'decision' => $decision, 'people' => $this->pickable($meeting, [$decision?->party_id]), 'law' => Quorum::byLaw(self::business(), $meeting), 'key' => $decision === null ? (string) old('form_key', Str::uuid()) : null]);
    }
}
