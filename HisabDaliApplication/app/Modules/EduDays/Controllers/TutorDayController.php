<?php

namespace App\Modules\EduDays\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Requests\SessionRequest;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduDays\Support\TutorMonth;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M75.03 The book of days of a private tutor: today with two buttons, an extra day, a month of one place. No attendance of children here. Written by hand (batch 44): the days come out of the timetable. */
class TutorDayController extends Controller
{
    use DayPages;

    /** ?day=2027-01-20 */
    public function index(Request $request): View
    {
        [$b, $today] = [self::business(), Lessons::today()];
        $day = min(self::dayOf($request), $today);
        $first = CarbonImmutable::parse($day)->subDays((CarbonImmutable::parse($day)->dayOfWeek + 1) % 7);
        $week = Sessions::between($b, self::house(), $first->toDateString(), $first->addDays(6)->toDateString());
        $months = Sessions::between($b, self::house(), ...Sessions::span($today));
        $all = collect($months)->flatten(1)->groupBy(fn (object $l) => (string) $l->group->getKey());
        $places = self::batches();

        return view('edu_days::tutor.index', ['day' => $day, 'today' => $today, 'week' => $week, 'lessons' => $week[$day], 'places' => $places, 'counts' => $places->mapWithKeys(fn (EduBatch $p) => [(string) $p->group_id => Sessions::count($all[(string) $p->group_id] ?? collect())])->all(),
            'record' => self::may('lesson.record') && (self::late() || ! Sessions::isOld($day)), 'key' => (string) Str::uuid()]);
    }

    public function store(SessionRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $row = Sessions::write(self::business(), self::house(), ['late' => self::late()] + $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.tutor_days.index', ['day' => $row->day->toDateString()])->with('success', __('edu_days.tutor.done.'.$row->state));
        });
    }

    public function undo(string $session): RedirectResponse
    {
        return $this->doing(function () use ($session) {
            $row = Sessions::find(self::business(), self::house(), $session);
            Sessions::undo($row, self::late());

            return redirect()->route('panel.tutor_days.index', ['day' => $row->day->toDateString()])->with('success', __('edu_days.done.undone'));
        });
    }

    /** ?group=&month=2027-01 */
    public function month(Request $request): View
    {
        return view('edu_days::tutor.month', $this->of($request));
    }

    public function paper(Request $request): View
    {
        $data = $this->of($request);
        abort_if($data['place'] === null, 404);

        return view('edu_days::tutor.month_print', $data + ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for(self::business(), 'invoice', paper: 'a4'),
            'title' => __('edu_days.tutor.month_title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka'))]);
    }

    /** @return array<string, mixed> */
    private function of(Request $request): array
    {
        $month = self::monthOf($request);
        $places = self::batches($month);
        $place = self::chosen($request, $places);

        return ['month' => $month, 'month_words' => Rates::month($month.'-01'), 'places' => $places, 'place' => $place, 'today' => Lessons::today()] + ($place === null ? ['days' => [], 'count' => null, 'text' => ''] : TutorMonth::of(self::business(), $place, $month));
    }
}
