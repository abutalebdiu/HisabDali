<?php

namespace App\Modules\ChamberPlaces\Tests;

use App\Models\AuditLog;
use App\Models\Operation;
use App\Modules\ChamberFees\Support\FeeRates;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPlaces\Models\ChamberPlace;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\ChamberSerials\Support\SerialSms;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M76.04 The chambers themselves, and hours, serials and fees of each. Added by hand (batch 45). */
class PlacesTest extends TestCase
{
    use PlaceSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    private function refused(string $reason, Closure $do): ChamberException
    {
        try {
            $do();
        } catch (ChamberException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** @param array<string, mixed> $more */
    private function give(string $day, array $more = []): ChamberSerial
    {
        return Serials::give($this->chamber, $more + ['day' => $day, 'kind' => 'new', 'sure' => true, 'form_key' => (string) Str::uuid()], $this->by());
    }

    public function test_the_second_chamber_takes_over_what_is_there(): void
    {
        $sitting = $this->sits(null, ['tue'], '17:00', '21:00');
        $this->assertArrayNotHasKey('place', Hours::more($sitting));
        $this->rate();
        $serial = $this->serial();
        $fee = $this->took($serial);
        $this->assertNull(DB::table('voucher_lines')->where('voucher_id', $fee->voucher_id)->where('side', 'credit')->value('operation_id'));
        $lines = DB::table('ledger_lines')->orderBy('id')->get()->toArray();

        $this->refused('now', fn () => Places::add($this->chamber, ['name' => 'রোড'], $this->by()));
        $this->refused('name_twice', fn () => Places::add($this->chamber, ['now' => 'রোড ', 'name' => 'রোড'], $this->by()));
        $this->assertFalse(Places::on($this->chamber));
        $this->assertSame(0, ChamberPlace::query()->count());

        $this->split();
        $this->assertSame(['বাজার', 'রোড'], Places::all($this->chamber)->pluck('name')->all());
        $id = (string) $this->bazar->getKey();
        $this->assertSame([$id, $id, $id], [$serial->refresh()->place_id, Hours::place($sitting->refresh()), FeeRates::query($this->chamber)->value('place_id')]);
        // Nothing of the books is written anew.
        $this->assertEquals($lines, DB::table('ledger_lines')->orderBy('id')->get()->toArray());
        $op = Operation::query()->findOrFail($this->road->operation_id);
        $this->assertSame(['chamber_place', 'active', 'রোড'], [$op->operation_type, $op->status, $op->title]);
        $this->assertStringStartsWith('HB', $op->code);

        // The same form twice is one chamber; no more than ten.
        $data = ['name' => 'তৃতীয়', 'form_key' => (string) Str::uuid()];
        $this->assertTrue(Places::add($this->chamber, $data, $this->by())->is(Places::add($this->chamber, $data, $this->by())));
        config(['hisabdali.chamber.places_max' => 3]);
        $this->refused('many', fn () => Places::add($this->chamber, ['name' => 'চতুর্থ'], $this->by()));
        $this->refused('name_twice', fn () => Places::change($this->road, ['name' => 'বাজার']));
        Places::change($this->road, ['name' => 'হাসপাতাল রোড', 'sms_name' => 'রোড চেম্বার', 'sort' => 1]);
        $this->assertSame('হাসপাতাল রোড', $op->refresh()->title);
        $this->assertTrue(AuditLog::query()->where('event', 'health.chamber.place.changed')->exists());
    }

    public function test_hours_never_meet_and_the_message_says_at_which_chamber(): void
    {
        $this->split();
        $this->refused('which', fn () => $this->sits(null, ['tue'], '17:00', '21:00'));
        $this->sits($this->bazar, ['tue'], '17:00', '21:00');
        $e = $this->refused('overlap_at', fn () => $this->sits($this->road, ['tue', 'wed'], '20:00', '22:00'));
        $this->assertStringContainsString('বাজার', $e->userMessage());
        $road = $this->sits($this->road, ['tue'], '10:00', '13:00');
        $this->assertCount(1, Hours::on($this->chamber, '2027-01-12', (string) $this->road->getKey()));
        $this->assertCount(2, Hours::on($this->chamber, '2027-01-12'));
        // For one day too.
        $this->refused('overlap_at', fn () => Hours::off($road, '2027-01-19', null, ['from' => '16:00', 'until' => '18:00']));
        // Another time from a day on stays at its chamber, whatever is sent.
        $new = Hours::change($road, ['weekdays' => ['tue'], 'from' => '11:00', 'until' => '13:00', 'starts_on' => '2027-01-13', 'place' => (string) $this->bazar->getKey()], $this->by());
        $this->assertSame((string) $this->road->getKey(), Hours::place($new));
        // Off at one chamber, then nowhere.
        $this->assertSame(1, Hours::closed($this->chamber, '2027-01-19', '2027-01-19', 'ছুটি', false, (string) $this->road->getKey()));
        $this->assertSame([true, false], Hours::on($this->chamber, '2027-01-19')->pluck('off')->all());
        Hours::closed($this->chamber, '2027-01-26', '2027-01-26', 'ছুটি');
        $this->assertSame([true, true], Hours::on($this->chamber, '2027-01-26')->pluck('off')->all());
    }

    public function test_numbers_run_by_day_sitting_and_chamber(): void
    {
        $this->split();
        [$b, $r] = [(string) $this->bazar->getKey(), (string) $this->road->getKey()];
        // A day without hours: both chambers have their own numbers, and somebody has to say which one.
        $this->refused('which', fn () => $this->give('2027-01-14'));
        $one = $this->give('2027-01-14', ['place' => $b]);
        $two = $this->give('2027-01-14', ['place' => $b]);
        $three = $this->give('2027-01-14', ['place' => $r]);
        $this->assertSame([1, 2, 1], [$one->number, $two->number, $three->number]);
        $this->assertSame('সিরিয়াল ১, রোড, ১৪-০১-২০২৭', $three->plain('bn'));
        $this->assertCount(2, Serials::day($this->chamber, '2027-01-14'));
        $this->assertSame([2], Serials::day($this->chamber, '2027-01-14', $b)->pluck('taken')->all());
        $this->assertSame(['2027-01-14 ' => 1], Serials::taken($this->chamber, '2027-01-14', '2027-01-14', $r));
        // The very same number cannot be there twice at one chamber.
        $this->assertSame(1, DB::table('pg_indexes')->where('indexname', 'chamber_serials_number_unique')->where('indexdef', 'like', '%place_id%')->count());

        // A sitting that is named decides over the chamber; without one the chamber that was chosen.
        $evening = $this->sits($this->bazar, ['tue'], '17:00', '21:00');
        $morning = $this->sits($this->road, ['tue'], '10:00', '13:00');
        $serial = $this->give('2027-01-19', ['sitting' => (string) $morning->getKey(), 'place' => $b]);
        $this->assertSame([$r, '10:00'], [$serial->place_id, $serial->from_time]);
        $this->assertSame('17:00', $this->give('2027-01-19', ['place' => $b])->from_time);
        $this->refused('sitting', fn () => $this->give('2027-01-19'));

        // To the other chamber on the same day, and back to a day of the same chamber by itself.
        $moved = Serials::move($serial, '2027-01-19', ['place' => $b, 'sure' => true], $this->by());
        $this->assertSame([$b, 2], [$moved->place_id, $moved->number]);
        $this->assertSame($b, Serials::move($moved, '2027-01-26', ['sure' => true], $this->by())->place_id);
        $this->assertSame((string) $evening->getKey(), $moved->schedule_id);
    }

    public function test_the_next_one_is_called_at_his_own_chamber(): void
    {
        $this->split();
        [$b, $r] = [(string) $this->bazar->getKey(), (string) $this->road->getKey()];

        foreach ([$b, $b, $r, $r] as $place) {
            $this->give('2027-01-12', ['place' => $place]);
        }

        $in = Serials::next($this->chamber, '2027-01-12', '', $this->by(), '', $r);
        $this->assertSame([$r, 1], [$in->place_id, $in->number]);
        Serials::next($this->chamber, '2027-01-12', '', $this->by(), '', $b);
        Serials::next($this->chamber, '2027-01-12', '', $this->by(), (string) $in->getKey(), $r);
        $states = fn (string $p) => Serials::query($this->chamber)->where('place_id', $p)->orderBy('number')->pluck('state')->all();
        $this->assertSame([['in', 'waiting'], ['done', 'in']], [$states($b), $states($r)]);
        // Who comes again comes to the same chamber.
        $again = Serials::give($this->chamber, ['day' => '2027-01-20', 'kind' => 'old', 'follows' => (string) $in->getKey()], $this->by());
        $this->assertSame($r, $again->place_id);
    }

    public function test_a_fee_of_the_chamber_counts_before_the_one_for_all(): void
    {
        $this->split();
        [$b, $r] = [(string) $this->bazar->getKey(), (string) $this->road->getKey()];
        $save = fn (int $taka, string $from, ?string $place) => FeeRates::save($this->chamber, null, ['kind' => 'new', 'amount_paisa' => $taka * 100, 'starts_on' => $from, 'place' => $place], $this->by());
        $save(500, '2027-01-01', null);
        $save(800, '2027-01-01', $b);
        $save(600, '2027-01-05', null);
        $this->refused('rate_twice', fn () => $save(900, '2027-01-01', $b));
        $sum = fn (?string $place) => FeeRates::on($this->chamber, '2027-01-12', $place)['new']?->amount_paisa;
        $this->assertSame([80000, 60000, 60000], [$sum($b), $sum($r), $sum(null)]);

        $at = $this->give('2027-01-12', ['place' => $b]);
        $this->refused('changed', fn () => $this->took($at, 600));
        $fee = $this->took($at, 800);
        // The books know the chamber by the operation on the line of the fee, not on that of the money.
        $this->assertSame([(string) $this->bazar->operation_id], DB::table('ledger_lines')->whereNotNull('operation_id')->pluck('operation_id')->all());
        VisitFees::undo($fee, 'wrong_sum', $this->by());
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('operation_id', $this->bazar->operation_id)->sum(DB::raw('debit - credit')));
    }

    public function test_closing_waits_for_serials_and_hours_and_keeps_what_was(): void
    {
        $this->split();
        $r = (string) $this->road->getKey();
        $sitting = $this->sits($this->road, ['tue'], '10:00', '13:00');
        $serial = $this->give('2027-01-19', ['place' => $r]);
        $this->refused('serials', fn () => Places::close($this->road));
        Serials::cancel($serial, 'other', $this->by());
        $this->refused('hours', fn () => Places::close($this->road));
        Hours::stop($sitting, '2027-01-11');
        Places::close($this->road);
        $this->assertSame('completed', Operation::query()->findOrFail($this->road->operation_id)->status);
        $this->refused('last', fn () => Places::close($this->bazar));
        $this->refused('shut', fn () => $this->give('2027-01-14', ['place' => $r]));
        $this->refused('shut', fn () => $this->sits($this->road, ['fri'], '10:00', '13:00'));
        $this->assertSame(['বাজার'], array_values(Places::options($this->chamber)));
        $this->assertSame(['বাজার'], array_values(Places::operationOptions()));
        Places::reopen($this->road);
        $this->assertSame(1, $this->give('2027-01-14', ['place' => $r])->number);
    }

    public function test_the_name_in_an_sms_can_be_that_of_the_chamber(): void
    {
        ChamberSettings::save($this->chamber, ['sms_name' => 'করিম চেম্বার']);
        $this->split();
        $serial = $this->give('2027-01-14', ['place' => (string) $this->road->getKey()]);
        $this->assertStringStartsWith('করিম চেম্বার: ', SerialSms::text($this->chamber, $serial, 'given'));
        Places::change($this->road, ['name' => 'রোড', 'sms_name' => 'রোডের চেম্বার']);
        $this->assertStringStartsWith('রোডের চেম্বার: ', SerialSms::text($this->chamber, $serial, 'given'));
    }

    public function test_the_steps_back_do_not_fail_with_two_chambers_in_the_tables(): void
    {
        $this->split();
        $save = fn (?string $place) => FeeRates::save($this->chamber, null, ['kind' => 'new', 'amount_paisa' => 50000, 'starts_on' => '2027-01-01', 'place' => $place], $this->by());
        $save(null);
        $save((string) $this->road->getKey());
        $this->sits($this->road, ['tue'], '10:00', '13:00');
        $this->give('2027-01-14', ['place' => (string) $this->bazar->getKey()]);
        $this->give('2027-01-14', ['place' => (string) $this->road->getKey()]);
        $file = glob(base_path('app/Modules/ChamberPlaces/Database/Migrations/*_add_places_*.php'))[0];
        $migration = require $file;
        $migration->down();
        $this->assertSame([1, 100001], DB::table('chamber_serials')->orderBy('number')->pluck('number')->all());
        $this->assertSame(1, DB::table('chamber_fee_rates')->count());
        $migration->up();
        $this->assertSame(2, DB::table('chamber_serials')->whereNull('place_id')->count());
    }
}
