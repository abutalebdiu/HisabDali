<?php

namespace App\Modules\FreeTime\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Modules\FreeProjects\Controllers\SaysNo;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTime\Models\FreeTime;
use App\Modules\FreeTime\Requests\FreeTimeRequest;
use App\Modules\FreeTime\Support\Clocks;
use App\Modules\FreeTime\Support\Minutes;
use App\Modules\FreeTime\Support\Time;
use App\Modules\FreeTime\Support\Week;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M47.01 My clock and my week; with service.freelance.time.manage the week
 * of everybody, and approving it. Somebody else's hours are never shown
 * without that permission. Added by hand (batch 29).
 */
class FreeTimeController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $member = self::member();
        $week = Week::of($request->query('week'));
        $times = FreeTime::query()->where('membership_id', $member->getKey())->whereBetween('on_day', [$week->from, $week->until])->with('project.party')->orderByDesc('on_day')->orderByDesc('created_at')->orderBy('id')->get();
        $last = FreeTime::query()->where('membership_id', $member->getKey())->latest('created_at')->value('project_id');
        $options = Projects::options($business);
        $wanted = is_string($request->query('project')) ? $request->query('project') : (string) $last;

        return view('free_time::index', ['clock' => Clocks::of($member), 'week' => $week, 'times' => $times, 'projects' => $options, 'picked' => isset($options[$wanted]) ? $wanted : null, 'today' => FreeSettings::today(), 'formKey' => old('form_key', (string) Str::uuid())]);
    }

    public function store(FreeTimeRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $data = $request->details();
            $person = (string) $request->validated('person');
            $manage = Access::allows(Time::MANAGE);

            if ($person !== '') {
                abort_unless($manage, 403);
                $data[$person[0] === 'm' ? 'membership_id' : 'party_id'] = substr($person, 2);
            } else {
                $data['membership_id'] = (string) self::member()->getKey();
            }

            self::notTooOld($data['on_day'], $manage);
            $time = Time::add(self::project((string) $request->validated('project_id')), $data, (string) $request->user()->getKey());
            $day = ['week' => $time->on_day->toDateString()];

            return redirect()->to($person !== '' ? route('panel.free_time.all', $day) : route('panel.free_time.index', $day))->with('success', __('free_time.done.written', ['time' => $time->long()]));
        });
    }

    public function edit(FreeTime $freeTime): View|RedirectResponse
    {
        self::mayChange($freeTime);

        if (! $freeTime->isFree()) {
            return redirect()->route('panel.free_time.index', ['week' => $freeTime->on_day->toDateString()])->with('error', __('free_time.errors.time_fixed'));
        }

        return view('free_time::edit', ['time' => $freeTime->load('project.party'), 'projects' => Projects::options(CurrentBusiness::get(), (string) $freeTime->project_id), 'today' => FreeSettings::today()]);
    }

    public function update(FreeTimeRequest $request, FreeTime $freeTime): RedirectResponse
    {
        self::mayChange($freeTime);

        return $this->trying(function () use ($request, $freeTime) {
            $data = $request->details();
            self::notTooOld($data['on_day'], Access::allows(Time::MANAGE));
            $time = Time::change($freeTime, ['project' => self::project((string) $request->validated('project_id'))] + $data);

            return $this->back($time, 'changed');
        });
    }

    public function destroy(FreeTime $freeTime): RedirectResponse
    {
        self::mayChange($freeTime);

        return $this->trying(function () use ($freeTime) {
            Time::remove($freeTime);

            return $this->back($freeTime, 'removed');
        });
    }

    public function start(Request $request): RedirectResponse
    {
        $request->merge(['clock_words' => BanglaInput::text($request->input('clock_words'))]);
        $data = $request->validate(['clock_project' => ['required', 'uuid'], 'clock_words' => ['nullable', 'string', 'max:300'], 'clock_billable' => ['nullable', 'boolean']], attributes: ['clock_project' => __('free_time.fields.project_id'), 'clock_words' => __('free_time.fields.words')]);

        return $this->trying(function () use ($request, $data) {
            Clocks::start(self::project($data['clock_project']), self::member(), $data['clock_words'] ?? null, $request->boolean('clock_billable'), (string) $request->user()->getKey());

            return redirect()->route('panel.free_time.index')->with('success', __('free_time.done.started'));
        });
    }

    /** Stopping writes the time; one that was forgotten needs the hours typed. */
    public function stop(Request $request): RedirectResponse
    {
        $request->merge(['clock_words' => BanglaInput::text($request->input('clock_words')), 'clock_hours' => BanglaInput::text($request->input('clock_hours'))]);
        $data = $request->validate(['clock_hours' => ['nullable', 'string', 'max:40', function (string $key, mixed $value, \Closure $fail) {
            filled($value) && Minutes::parse($value) === null && $fail(__('free_time.errors.hours_read'));
        }], 'clock_words' => ['nullable', 'string', 'max:300']], attributes: ['clock_hours' => __('free_time.fields.hours')]);

        return $this->trying(function () use ($request, $data) {
            $clock = Clocks::of(self::member());
            $time = $clock === null ? null : Clocks::stop($clock, array_filter(['minutes' => filled($data['clock_hours'] ?? null) ? Minutes::parse($data['clock_hours']) : null, 'words' => $data['clock_words'] ?? null], fn ($v) => $v !== null), (string) $request->user()->getKey());

            return redirect()->route('panel.free_time.index')->with('success', $time === null ? __('free_time.done.nothing') : __('free_time.done.written', ['time' => $time->long()]));
        });
    }

    public function drop(): RedirectResponse
    {
        ($clock = Clocks::of(self::member())) !== null && Clocks::drop($clock);

        return redirect()->route('panel.free_time.index')->with('success', __('free_time.done.dropped'));
    }

    /** The week of everybody (time.manage). */
    public function all(Request $request): View
    {
        $business = CurrentBusiness::get();
        $week = Week::of($request->query('week'));
        $times = FreeTime::query()->whereBetween('on_day', [$week->from, $week->until])->whereIn('project_id', Projects::seen($business)->select('free_projects.id'))->with('project.party')->orderBy('on_day')->orderBy('created_at')->orderBy('id')->get();
        $people = [];

        foreach (Projects::members($business) as $id => $name) {
            $people['m:'.$id] = $name;
        }

        foreach (Projects::teamPeople($business) as $id => $name) {
            $people['p:'.$id] = $name;
        }

        return view('free_time::all', ['week' => $week, 'groups' => $times->groupBy(fn (FreeTime $t) => Week::who($t))->sortBy(fn ($g) => $g->first()->person_name), 'projects' => Projects::options($business), 'people' => $people, 'today' => FreeSettings::today(), 'formKey' => old('form_key', (string) Str::uuid())]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $data = $request->validate(['who' => ['required', 'string', 'max:60'], 'week' => ['required', 'date_format:Y-m-d'], 'approve' => ['required', 'boolean']]);
        $week = Week::of($data['week']);

        return $this->trying(function () use ($request, $data, $week) {
            $times = FreeTime::query()->whereBetween('on_day', [$week->from, $week->until])->whereIn('project_id', Projects::seen(CurrentBusiness::get())->select('free_projects.id'))->get()->filter(fn (FreeTime $t) => Week::who($t) === $data['who']);
            $yes = (bool) $data['approve'];
            $count = Time::approve($times, $yes, (string) $request->user()->getKey());

            return redirect()->route('panel.free_time.all', ['week' => $week->from])->with('success', $count === 0 ? __('free_time.done.nothing') : __('free_time.done.'.($yes ? 'approved' : 'unapproved'), ['n' => Display::number($count)]));
        });
    }

    private static function member(): Membership
    {
        return CurrentBusiness::membership() ?? abort(403);
    }

    /** One the signed in member may see. @throws FreeException */
    private static function project(string $id): FreeProject
    {
        return Projects::seen(CurrentBusiness::get())->find($id) ?? throw new FreeException('project', [], 'project_id');
    }

    /** The own hours, or those of anybody with time.manage. */
    private static function mayChange(FreeTime $time): void
    {
        abort_unless(Time::mine($time, CurrentBusiness::membership()) || Access::allows(Time::MANAGE), 404);
    }

    /** Hours of long ago are written by whoever approves them. @throws FreeException */
    private static function notTooOld(string $day, bool $manage): void
    {
        $days = (int) FreeSettings::get('time_back_days');

        if (! $manage && $day < CarbonImmutable::parse(FreeSettings::today())->subDays($days)->toDateString()) {
            throw new FreeException('day_early', ['n' => Display::number($days)], 'on_day', 'free_time');
        }
    }

    private function back(FreeTime $time, string $message): RedirectResponse
    {
        $day = ['week' => $time->on_day->toDateString()];

        return redirect()->to(Time::mine($time, CurrentBusiness::membership()) ? route('panel.free_time.index', $day) : route('panel.free_time.all', $day))->with('success', __('free_time.done.'.$message));
    }
}
