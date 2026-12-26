<?php

namespace App\Modules\DairyMilk\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\DairyCows\Controllers\RefusesDairy;
use App\Modules\DairyMilk\Requests\MilkSheetRequest;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\DairyMilk\Support\Milkings;
use App\Modules\DairyMilk\Support\MilkSheet;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M58.02 The page at the cow shed (one time of a day), the month, papers and Excel. Added by hand (batch 35): a page for the work of many rows, no list with a form of the generator. */
class DairyMilkController extends Controller
{
    use RefusesDairy;

    /** Until this hour the morning opens by itself, then the evening. */
    private const NOON = 14;

    public function index(Request $request): View
    {
        $day = $this->day($request->query('day'));
        $time = in_array($request->query('time'), MilkFigures::TIMES, true) ? $request->query('time') : (CarbonImmutable::now('Asia/Dhaka')->hour < self::NOON ? 'morning' : 'evening');
        $at = CarbonImmutable::parse($day);
        $sheet = MilkSheet::of($this->business(), $day, $time);

        return view('dairy_milk::index', $sheet + ['typed' => $this->typed($sheet), 'before' => $at->subDay()->toDateString(), 'after' => $day < $sheet['today'] ? $at->addDay()->toDateString() : null, 'mayWrite' => $sheet['may'] && Access::allows('agri.livestock.record.create'), 'maySell' => Access::allows('agri.livestock.money.create')]);
    }

    public function save(MilkSheetRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = $this->business();
            [$day, $time] = [(string) $request->validated('day'), (string) $request->validated('time')];
            $went = $request->went('went', 'note');
            $n = Milkings::write($b, $day, $time, $request->litres('milk'), $request->litres('was'), $went, $request->went('went_was', 'note_was'), (string) $request->user()->getKey(), Access::allows('agri.livestock.record.cancel'));
            $sum = array_sum(array_map(fn (array $d) => (float) ($d[$day][$time] ?? 0), MilkFigures::days($b, null, $day, $day)));

            return redirect()->route('panel.dairy_milk.index', ['day' => $day, 'time' => $time])->with('success', $n > 0 ? __('dairy_milk.done.saved', ['time' => __('dairy_milk.times.'.$time), 'n' => Display::number($n), 'sum' => Display::quantity($sum)]) : __('dairy_milk.done.day'));
        });
    }

    public function month(Request $request): View
    {
        $month = $this->monthOf($request);
        $at = CarbonImmutable::parse($month.'-01');

        return view('dairy_milk::month', MilkSheet::month($this->business(), $month) + ['before' => $at->subMonth()->format('Y-m'), 'after' => $month < substr(LivestockSettings::today(), 0, 7) ? $at->addMonth()->format('Y-m') : null]);
    }

    public function paper(Request $request): Response
    {
        return MilkSheet::file($this->business(), $request->user(), $this->monthOf($request), false);
    }

    public function export(Request $request): Response
    {
        abort_unless(Access::allows('core.report.report.export'), 403);

        return MilkSheet::file($this->business(), $request->user(), $this->monthOf($request), true);
    }

    /** An empty sheet of seven days for the wall. */
    public function blank(): View
    {
        $from = CarbonImmutable::parse(LivestockSettings::today());

        return view('dairy_milk::print.blank', ['layout' => MilkSheet::layout($this->business()), 'title' => __('dairy_milk.blank.title'), 'docNumber' => '', 'docDate' => Display::date($from), 'cows' => MilkSheet::blank($this->business()), 'days' => array_map(fn (int $i) => $from->addDays($i), range(0, 6))]);
    }

    // ------------------------------------------------------------------ steps

    /**
     * What stands in the fields. After a refusal: what he typed where he had
     * changed something, else the figure that stands now, so that a cow
     * somebody else wrote in between is not emptied by the second press.
     *
     * @param  array<string, mixed>  $sheet
     * @return array{milk: array<string, ?string>, went: array<string, ?string>, note: ?string}
     */
    private function typed(array $sheet): array
    {
        $plain = fn (?float $v) => $v === null ? null : MilkSheet::plain($v);
        $same = fn (mixed $a, mixed $b) => blank($a) || blank($b) ? blank($a) && blank($b) : (string) BanglaInput::number((string) $a) === (string) BanglaInput::number((string) $b);
        $old = fn (string $key) => is_scalar($v = old($key)) ? (string) $v : null;
        $again = old('day') === $sheet['day'] && old('time') === $sheet['time'];
        $out = ['milk' => [], 'went' => []];

        foreach ($sheet['rows'] as $id => $row) {
            $out['milk'][$id] = $again && ! $same($old("milk.{$id}"), $old("was.{$id}")) ? $old("milk.{$id}") : $plain($row['now']);
        }
        foreach (Milkings::WENT as $k) {
            $now = ($sheet['went'][$k] ?? 0) > 0 ? $plain($sheet['went'][$k]) : null;
            $out['went'][$k] = $again && ! $same($old("went.{$k}"), $old("went_was.{$k}")) ? $old("went.{$k}") : $now;
        }

        $out['note'] = $again ? $old('note') : ($sheet['went']['note'] ?? null);

        return $out;
    }

    private function day(mixed $day): string
    {
        $today = LivestockSettings::today();
        $day = is_string($day) ? (string) BanglaInput::digits($day) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= $today && $day >= '2000-01-01' ? $day : $today;
    }

    private function monthOf(Request $request): string
    {
        $month = $request->query('month');
        $month = is_string($month) ? (string) BanglaInput::digits($month) : '';
        $now = substr(LivestockSettings::today(), 0, 7);

        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= $now ? $month : $now;
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }
}
