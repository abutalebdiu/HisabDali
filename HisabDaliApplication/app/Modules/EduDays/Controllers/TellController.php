<?php

namespace App\Modules\EduDays\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduDays\Support\AbsentSms;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduMessages\Requests\EduPickRequest;
use App\Modules\EduMessages\Support\GuardianSms;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M74.03 "Tell the guardians of those who did not come": first to whom and how many SMS, then the yes. Written by hand (batch 44). */
class TellController extends Controller
{
    use DayPages;

    public function look(string $session): View|RedirectResponse
    {
        $s = Sessions::find(self::business(), self::house(), $session);

        return $this->doing(fn () => view('edu_days::coaching.tell', ['s' => $s, 'plan' => AbsentSms::plan(self::business(), $s), 'rows' => AbsentSms::rows(self::business(), $s), 'names' => self::may('student.view'), 'open' => GuardianSms::open()]));
    }

    public function send(EduPickRequest $request, string $session): RedirectResponse
    {
        $s = Sessions::find(self::business(), self::house(), $session);

        return $this->doing(function () use ($request, $s) {
            $done = AbsentSms::send(self::business(), $s, $request->picked(), (string) $request->user()->getKey());
            $words = __('edu_messages.done.sent', ['sent' => Display::number($done['sent'])]).($done['failed'] > 0 ? ' '.__('edu_messages.done.failed', ['failed' => Display::number($done['failed'])]) : '').($done['empty'] ? ' '.__('edu_messages.errors.balance') : '');

            return redirect()->route('panel.coaching_days.lesson', ['group' => $s->group_id, 'day' => $s->day->toDateString(), 'from' => $s->from_time])->with($done['sent'] > 0 ? 'success' : 'error', $words);
        });
    }
}
