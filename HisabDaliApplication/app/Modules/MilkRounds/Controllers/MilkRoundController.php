<?php

namespace App\Modules\MilkRounds\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\DairyMilk\Support\MilkSheet;
use App\Modules\Ledger\Support\Money;
use App\Modules\MilkCustomers\Controllers\RefusesMilk;
use App\Modules\MilkCustomers\Support\MilkSettings;
use App\Modules\MilkRounds\Requests\RoundRequest;
use App\Modules\MilkRounds\Support\Deliveries;
use App\Modules\MilkRounds\Support\RoundSheet;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M58.05 One page for who carries the milk: one time of a day, a field for each customer. Added by hand (batch 36): a page for the work of many rows, no list with a form of the generator. */
class MilkRoundController extends Controller
{
    use RefusesMilk;

    /** Until this hour the morning opens by itself, then the evening. */
    private const NOON = 14;

    public function index(Request $request): View
    {
        $day = $this->day($request->query('day'));
        $time = in_array($request->query('time'), MilkFigures::TIMES, true) ? $request->query('time') : (CarbonImmutable::now('Asia/Dhaka')->hour < self::NOON ? 'morning' : 'evening');
        $sees = Access::allows('agri.livestock.milk.view');
        $sheet = RoundSheet::of($this->business(), $day, $time, $sees);
        $at = CarbonImmutable::parse($day);

        return view('milk_rounds::index', $sheet + ['typed' => $this->typed($sheet), 'before' => $at->subDay()->toDateString(), 'after' => $day < $sheet['today'] ? $at->addDay()->toDateString() : null, 'sees' => $sees, 'manages' => $sees && Access::allows('agri.livestock.milk.manage'), 'maySell' => Access::allows('agri.livestock.money.create')]);
    }

    public function save(RoundRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = $this->business();
            [$day, $time] = [(string) $request->validated('day'), (string) $request->validated('time')];
            $n = Deliveries::write($b, $day, $time, $request->litres('milk'), $request->litres('was'), $request->prices(), $request->prices('_was') ?? [], ['answer' => $request->validated('wait'), 'reason' => $request->validated('wait_reason')], (string) $request->user()->getKey());
            $sum = RoundSheet::of($b, $day, $time, false)['given'][$time];

            return redirect()->route('panel.milk_rounds.index', ['day' => $day, 'time' => $time])->with('success', __($n > 0 ? 'milk_rounds.done.saved' : 'milk_rounds.done.same', ['time' => __('dairy_milk.times.'.$time), 'n' => Display::number($n), 'sum' => Display::quantity($sum)]));
        });
    }

    // ------------------------------------------------------------------ steps

    /**
     * What stands in the fields: after a refusal what he typed where he had
     * changed something, else what stands now.
     *
     * @param  array<string, mixed>  $sheet
     * @return array{milk: array<string, string>, price: array<string, ?string>, note: array<string, ?string>, wait: ?string, reason: ?string}
     */
    private function typed(array $sheet): array
    {
        $same = fn (mixed $a, mixed $b) => blank($a) || blank($b) ? blank($a) && blank($b) : (string) BanglaInput::number((string) $a) === (string) BanglaInput::number((string) $b);
        $old = fn (string $key) => is_scalar($v = old($key)) ? (string) $v : null;
        $again = old('day') === $sheet['day'] && old('time') === $sheet['time'];
        $out = ['milk' => [], 'price' => [], 'note' => [], 'wait' => $again ? $old('wait') : $sheet['round']?->wait, 'reason' => $again ? $old('wait_reason') : $sheet['round']?->wait_reason];

        foreach ($sheet['rows'] as $id => $row) {
            // Nothing stood there yet and still nothing does: what he typed. Else only a field he changed.
            $mine = $again && $old("milk.{$id}") !== null && ($row['now'] === null || ! $same($old("milk.{$id}"), $old("was.{$id}")));
            $out['milk'][$id] = $mine ? (string) $old("milk.{$id}") : MilkSheet::plain($row['now'] ?? $row['start']);
            $now = $row['typed'] === null ? null : Money::toTaka($row['typed']);
            $out['price'][$id] = $again && ! $same($old("price.{$id}"), $old("price_was.{$id}")) ? $old("price.{$id}") : $now;
            $out['note'][$id] = $again && $old("price_note.{$id}") !== $old("price_note_was.{$id}") ? $old("price_note.{$id}") : $row['note'];
        }

        return $out;
    }

    private function day(mixed $day): string
    {
        $today = MilkSettings::today();
        $day = is_string($day) ? (string) BanglaInput::digits($day) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= $today && $day >= '2000-01-01' ? $day : $today;
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }
}
