<?php

namespace App\Modules\MessMeals\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\MessMeals\Requests\MealSettingsRequest;
use App\Modules\MessMeals\Requests\SheetRequest;
use App\Modules\MessMeals\Requests\WeekRequest;
use App\Modules\MessMeals\Support\Counts;
use App\Modules\MessMeals\Support\Meals;
use App\Modules\MessMeals\Support\MealSheet;
use App\Modules\MessMeals\Support\MealWords;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M54.02 Meals of everybody (/panel/mess_meals): the sheet of a day, a week in
 * one sheet, a month by member and day, the days nobody has checked, what a
 * meal counts, print and Excel. By hand and not from hisab:crud: a day is one
 * sheet for all, there is no list with a form of its own. Added by hand (batch 33).
 */
class MealController extends Controller
{
    use MealPages;

    /** Boxes that one form may hold; the server cuts off longer ones (max_input_vars). */
    private const BOXES = 900;

    public function index(Request $request): View
    {
        $day = self::dayOf($request);
        [$from] = Mess::days(Mess::thisMonth());

        return view('mess_meals::index', MealSheet::day(self::mess(), $day) + ['dots' => MealSheet::dots(self::mess(), $day), 'open' => count(Meals::openDays(self::mess(), max(Meals::firstDay(), CarbonImmutable::parse($from)->subMonth()->toDateString()), Mess::today())),
            'before' => CarbonImmutable::parse($day)->subDay()->toDateString(), 'after' => $day < Mess::today() ? CarbonImmutable::parse($day)->addDay()->toDateString() : null, 'today' => Mess::today(), 'any' => Mess::here(self::mess(), '2000-01-01', '2999-12-31')->isNotEmpty()]);
    }

    public function save(SheetRequest $request): RedirectResponse
    {
        [$day, $said, $was] = $request->values();

        return $this->trying(function () use ($request, $day, $said, $was) {
            Meals::check(self::mess(), $day, $said, $was, (string) $request->user()->getKey());

            return redirect()->route('panel.mess_meals.index', ['day' => $day])->with('success', __('mess_meals.done.checked', ['day' => MealWords::day($day)]));
        });
    }

    public function month(Request $request): View
    {
        $month = self::monthOf($request);

        return view('mess_meals::month', MealSheet::grid(self::mess(), ...Mess::days($month)) + ['month' => $month, 'closed' => Meals::closed(self::mess(), $month), 'counts' => Counts::of(self::mess(), $month), 'today' => Mess::today()] + self::around($month));
    }

    /** Seven days that end with the day of the address. */
    public function week(Request $request): View
    {
        $until = self::dayOf($request, 'until');
        $from = max(CarbonImmutable::parse($until)->subDays(6)->toDateString(), Meals::firstDay());
        $until = max($until, $from);
        $grid = MealSheet::grid(self::mess(), $from, $until);
        $was = [];

        foreach ($grid['rows'] as $id => $row) {
            foreach ($row['cells'] as $day => $cell) {
                $cell === null || $was[$day][$id] = ['own' => $cell['own'], 'guest' => $cell['guest']];
            }
        }

        $closed = array_fill_keys(array_filter(array_unique(array_map(fn ($d) => substr((string) $d, 0, 7), array_keys($grid['days']))), fn (string $m) => Meals::closed(self::mess(), $m)), true);
        $kinds = [];

        foreach (array_keys($grid['days']) as $day) {
            $kinds[$day] = Counts::kinds(self::mess(), substr((string) $day, 0, 7));
        }

        return view('mess_meals::week', $grid + ['was' => json_encode($was), 'closed' => $closed, 'dayKinds' => $kinds, 'from' => $from, 'until' => $until, 'fits' => count($grid['rows']) * count($grid['days']) * max(1, count($grid['kinds'])) <= self::BOXES,
            'before' => CarbonImmutable::parse($until)->subDays(7)->toDateString(), 'after' => $until < Mess::today() ? min(CarbonImmutable::parse($until)->addDays(7)->toDateString(), Mess::today()) : null]);
    }

    public function saveWeek(WeekRequest $request): RedirectResponse
    {
        [$days, $was] = $request->values();

        return $this->trying(function () use ($request, $days, $was) {
            $made = Meals::checkMany(self::mess(), $days, $was, (string) $request->user()->getKey());

            return redirect()->route('panel.mess_meals.week', array_filter(['until' => $request->input('until')]))->with($made === [] ? 'error' : 'success', $made === [] ? __('mess_meals.errors.no_day') : __('mess_meals.done.days', ['n' => Display::number(count($made))]));
        });
    }

    /** Days nobody has checked, of the time that may still be written. */
    public function open(): View
    {
        return view('mess_meals::open', ['days' => MealSheet::open(self::mess(), Meals::firstDay(), Mess::today()), 'kinds' => Counts::kinds(self::mess(), Mess::thisMonth())]);
    }

    public function saveOpen(Request $request): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'array', 'max:100'], 'days.*' => \App\Support\FieldRules::businessDate()], ['days.required' => __('mess_meals.errors.no_day')], ['days.*' => __('mess_meals.fields.day')]);

        return $this->trying(function () use ($request, $data) {
            $made = DB::transaction(function () use ($request, $data) {
                Mess::lock(self::mess());
                // Somebody else may have checked one of them a moment ago: that one stays as it is.
                $open = array_intersect(Meals::openDays(self::mess(), Meals::firstDay(), Mess::today()), $data['days']);

                return Meals::checkMany(self::mess(), array_fill_keys($open, []), [], (string) $request->user()->getKey());
            });

            return redirect()->route('panel.mess_meals.open')->with('success', __('mess_meals.done.days', ['n' => Display::number(count($made))]));
        });
    }

    public function settings(): View
    {
        $next = Counts::nextChange(self::mess());

        return view('mess_meals::settings', ['set' => MessSettings::of(self::mess()), 'counts' => Counts::of(self::mess(), $next), 'now' => Counts::of(self::mess(), Mess::thisMonth()), 'next' => $next, 'kinds' => Mess::MEALS]);
    }

    public function saveSettings(MealSettingsRequest $request): RedirectResponse
    {
        $data = $request->values();

        return $this->trying(function () use ($request, $data) {
            $from = DB::transaction(function () use ($request, $data) {
                MessSettings::save(self::mess(), ['own_meals' => $data['own_meals'], 'own_until' => $data['own_until']]);

                return Counts::set(self::mess(), $data['counts'], (string) $request->user()->getKey());
            });

            return redirect()->route('panel.mess_meals.settings')->with('success', __('mess_meals.done.settings', ['month' => MealWords::month($from)]));
        });
    }

    public function paper(Request $request): Response
    {
        return MealSheet::file(self::mess(), $request->user(), self::monthOf($request), 'pdf');
    }

    public function export(Request $request): Response
    {
        return MealSheet::file(self::mess(), $request->user(), self::monthOf($request), 'xlsx');
    }
}
