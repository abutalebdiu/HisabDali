<?php

namespace App\Modules\Meetings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Support\CallSms;
use App\Modules\Meetings\Support\CallText;
use App\Modules\Meetings\Support\Invited;
use App\Modules\Meetings\Support\MeetingSettings;
use App\Modules\Meetings\Support\SmsConsents;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M49.06 The call to a meeting: words to copy, a paper for the board, who is called, an SMS on wish. Added by hand (batch 31). */
class CallController extends Controller
{
    use MeetingPages;

    public function show(Meeting $meeting): View|RedirectResponse
    {
        if ($meeting->state !== Meeting::PLANNED) {
            return redirect()->route('panel.meetings.show', $meeting);
        }

        $business = self::business();
        $sms = CallSms::on($business) && SmsConsents::kept($business);
        $total = Invited::total($meeting);

        return view('meetings::call', ['meeting' => $meeting, 'text' => CallText::notice($business, $meeting), 'total' => $total, 'names' => self::names($meeting), 'most' => (int) MeetingSettings::get('list_max'), 'rows' => $sms ? CallSms::rows($business, $meeting) : Invited::rows($meeting),
            'sms' => $sms, 'open' => CallSms::open($meeting), 'may' => CommunityAccess::allows('meeting.manage'), 'consents' => SmsConsents::kept($business)]);
    }

    public function paper(Meeting $meeting): View|RedirectResponse
    {
        if ($meeting->state !== Meeting::PLANNED) {
            return redirect()->route('panel.meetings.show', $meeting);
        }

        return view('meetings::print.notice', ['layout' => $this->sheet(), 'title' => __('meetings.notice.title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')), 'meeting' => $meeting->load('points'), 'day' => CallText::day($meeting)]);
    }

    /** First what it takes, then, with a yes, sent. */
    public function sms(Request $request, Meeting $meeting): View|RedirectResponse
    {
        $business = self::business();

        if (CallSms::on($business) && CallSms::open($meeting) && ($pick = CallSms::pick(CallSms::rows($business, $meeting)))->isNotEmpty()) {
            $cost = CallSms::cost($business, $meeting, $pick);

            // The yes was one to what stood on the page; when it takes more by now, it is shown again.
            if (! $request->boolean('yes') || ($request->filled('parts') && $cost['segments'] > $request->integer('parts'))) {
                return view('meetings::sms', ['meeting' => $meeting, 'pick' => $pick, 'cost' => $cost, 'text' => CallText::sms($business, $meeting)]);
            }
        }

        return $this->trying(function () use ($business, $meeting, $request) {
            $done = CallSms::send($business, $meeting, (string) $request->user()->getKey());

            return redirect()->route('panel.meetings.call', $meeting)->with('success', __('meetings.done.sms', ['n' => Display::number($done['sent'])]).($done['failed'] > 0 ? ' '.__('meetings.done.sms_failed', ['n' => Display::number($done['failed'])]) : ''));
        });
    }
}
