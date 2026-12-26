<?php

namespace App\Modules\PoultryEggs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PoultryEggs\Models\PoultryEggMove;
use App\Modules\PoultryEggs\Requests\EggGoneRequest;
use App\Modules\PoultryEggs\Requests\EggSheetRequest;
use App\Modules\PoultryEggs\Support\EggDays;
use App\Modules\PoultryEggs\Support\EggSettings;
use App\Modules\PoultryEggs\Support\EggSheet;
use App\Modules\PoultryEggs\Support\EggStore;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M57.04 Eggs of one day, eggs in hand, and the list by day. Added by hand (batch 35). */
class PoultryEggController extends Controller
{
    use RefusesPoultry;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = EggSettings::today();
        $day = self::day($request->query('day')) ?? $today;
        $rows = EggSheet::rows($business, $day);

        return view('poultry_eggs::index', [
            'day' => $day, 'today' => $today, 'rows' => $rows, 'hand' => EggStore::hand($business),
            'before' => CarbonImmutable::parse($day)->subDay()->toDateString(), 'after' => $day < $today ? CarbonImmutable::parse($day)->addDay()->toDateString() : null,
            'mayWrite' => Access::allows('agri.livestock.record.create') && $day >= EggSheet::firstDay(), 'tooOld' => $day < EggSheet::firstDay(), 'maySell' => Access::allows('agri.livestock.money.create'),
            'moves' => PoultryEggMove::query()->standing()->with('creator:id,name')->orderByDesc('created_at')->limit((int) EggSettings::get('moves_shown'))->get(),
            'gone' => self::gone(), 'waits' => $rows->filter(fn (object $r) => $r->wait !== null)->isNotEmpty(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(EggSheetRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $day = (string) $request->validated('day');
            $n = EggSheet::save(CurrentBusiness::get(), $day, $request->rows(), (string) $request->user()->getKey(), Access::allows('agri.livestock.record.cancel'));

            return redirect()->route('panel.poultry_eggs.index', ['day' => $day])->with('success', $n === 0 ? __('poultry_eggs.nothing_new') : __('poultry_eggs.saved'));
        });
    }

    /** Broken in the store, eaten, given, or counted anew. */
    public function goneStore(EggGoneRequest $request): RedirectResponse
    {
        abort_unless(in_array($request->validated('what'), self::gone(), true), 403);

        return $this->doing(function () use ($request) {
            $row = EggStore::write(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.poultry_eggs.index')->with('success', $row === null ? __('poultry_eggs.count_right') : __('poultry_eggs.saved'));
        });
    }

    public function cancel(PoultryEggMove $move, Request $request): RedirectResponse
    {
        EggStore::cancel($move, (string) $request->user()->getKey());

        return redirect()->route('panel.poultry_eggs.index')->with('success', __('poultry_eggs.taken_back'));
    }

    /** The list by day, on the page, on paper and in Excel. */
    public function days(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $of = is_string($request->query('flock')) && Str::isUuid($request->query('flock')) ? $request->query('flock') : null;
        $rows = EggDays::rows($business, $period->from->toDateString(), $period->to->toDateString(), $of);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return EggDays::export($business, $request->user(), $period, $rows, $format);
        }

        return view('poultry_eggs::days', [
            'rows' => $rows, 'sum' => EggDays::sum($rows), 'period' => $period, 'of' => $of, 'query' => $period->query() + ($of === null ? [] : ['flock' => $of]),
            'flocks' => Flocks::all($business)->filter(fn ($b) => in_array(Flocks::use($b), (array) PoultrySettings::get('layers'), true))->mapWithKeys(fn ($b) => [(string) $b->getKey() => Flocks::name($b)])->all(),
            'formats' => $rows->isEmpty() ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(EggDays::KEY)),
        ]);
    }

    /** What this person may write about eggs in hand. @return list<string> */
    private static function gone(): array
    {
        $record = Access::allows('agri.livestock.record.create');
        $money = Access::allows('agri.livestock.money.create');

        return array_values(array_filter(EggStore::GONE, fn (string $w) => in_array($w, ['home', 'give'], true) ? $money : $record));
    }

    private static function day(mixed $day): ?string
    {
        if (! is_string($day) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1 || ! checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) || $day < '2000-01-01') {
            return null;
        }

        return min($day, EggSettings::today());
    }
}
