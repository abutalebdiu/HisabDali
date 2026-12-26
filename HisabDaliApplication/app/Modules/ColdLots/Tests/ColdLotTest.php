<?php

namespace App\Modules\ColdLots\Tests;

use App\Models\Voucher;
use App\Modules\ColdLots\Database\Seeders\ColdStorageDemo;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdLots\Support\LotDesk;
use App\Modules\ColdLots\Support\SeasonNews;
use App\Modules\ColdOuts\Support\OutDesk;
use App\Modules\ColdRents\Support\RentBook;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\ColdRooms\Support\Seasons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/** M61.02 Sacks of farmers: numbers, rooms, counts, and never in the books or the stock. Added by hand (batch 37). */
class ColdLotTest extends TestCase
{
    use ColdSetup;
    use RefreshDatabase;

    private function move(ColdLot $lot, int $n, array $more = []): void
    {
        LotDesk::move($this->business, $lot, $more + ['from_room_id' => (string) $this->one->id, 'to_room_id' => (string) $this->two->id, 'sacks' => $n, 'moved_on' => '2026-12-10', 'place' => 'Rack B'], (string) $this->user->id);
    }

    private function counted(ColdLot $lot, string $kind, int $n): void
    {
        LotDesk::count($this->business, $lot, ['kind' => $kind, 'room_id' => (string) $this->one->id, 'sacks' => $n, 'word' => 'Counted today', 'counted_on' => '2026-12-20'], (string) $this->user->id);
    }

    public function test_numbers_run_within_the_season_and_nothing_goes_to_stock_or_books(): void
    {
        $key = ['form_key' => (string) Str::uuid()];
        $a = $this->lot('Malek', 100, $key);
        $this->assertTrue($a->is($this->lot('Malek', 100, $key)));
        $b = $this->lot((string) $a->party_id, 20, ['kilos' => '990.5', 'sack_kilos' => null]);
        $this->assertSame([1, 2, 1, 2, '5000.000', '990.500'], [$a->slip_no, $b->slip_no, $a->lot_no, $b->lot_no, $a->kilos, $b->refresh()->kilos]);
        $next = Seasons::save($this->business, null, ['name' => 'Season 2027', 'starts_on' => '2027-02-01', 'ends_on' => '2027-11-30'], null);
        $this->refused('day', fn () => $this->lot('Zarina', 5, ['season_id' => (string) $next->id]));
        $this->clockAt('2027-02-03 10:00');
        $this->assertSame(1, $this->lot('Zarina', 5, ['season_id' => (string) $next->id, 'in_on' => '2027-02-02'])->slip_no);
        $this->assertSame([0, 0, 0], [Voucher::query()->count(), DB::table('ledger_lines')->count(), DB::table('stock_movements')->count()]);
        $this->assertSame([120, 5], [ColdLots::stored($this->business, '2026-12-01', '2026-12-31'), ColdLots::stored($this->business, '2027-01-01', '2027-02-28')]);
        $this->assertSame([100, 20], ColdLots::ofFarmer($this->business, (string) $a->party_id)->pluck('left')->all());
        // Two farmers of one name are not mixed up.
        $this->refused('party_same', fn () => $this->lot('malek', 1));
        $this->refused('party', fn () => $this->lot('', 1));
    }

    public function test_more_than_fits_is_refused_unless_somebody_says_so(): void
    {
        $this->lot('Malek', 150);
        $this->refused('full', fn () => $this->lot('Zarina', 51));
        $this->assertSame(250, 150 + $this->lot('Zarina', 100, ['over' => true])->sacks);
        [$one, $two] = ColdLots::rooms($this->business)->all();
        $this->assertSame([250, 0, 0, 100], [$one->inside, $one->free, $two->inside, $two->free]);
        // Nobody said how many fit: nothing is refused.
        $open = $this->room('Yard', null);
        $this->assertSame(5000, $this->lot('Subol', 5000, ['room_id' => (string) $open->id])->sacks);
    }

    public function test_sacks_are_carried_counted_and_go_out_of_both_rooms(): void
    {
        $lot = $this->lot('Malek', 100);
        $this->refused('too_many_room', fn () => $this->move($lot, 101));
        $this->refused('same_room', fn () => $this->move($lot, 1, ['to_room_id' => (string) $this->one->id]));
        $this->move($lot, 30);
        $this->counted($lot, 'less', 5);
        $this->counted($lot, 'found', 2);
        $this->refused('found_over', fn () => $this->counted($lot, 'found', 4));
        $this->assertSame([97, 3, 'Room 1; Room 2, Rack B'], [$this->left($lot), LotDesk::writtenOff($lot), ColdLots::where(ColdLots::find($this->business, (string) $lot->id))]);
        $this->refused('too_many', fn () => $this->letGo($lot, 98));
        $out = $this->letGo($lot, 80);
        $this->assertSame([(string) $this->one->id => 67, (string) $this->two->id => 13], $out->lines()->first()->took_from);
        $this->assertSame([(string) $this->two->id => 17], array_filter(ColdLots::inRooms($this->business)));
        $this->refused('lot_moved', fn () => LotDesk::undo($this->business, $lot, 'Wrong', (string) $this->user->id));
        OutDesk::undo($this->business, $out, 'Wrong lot', (string) $this->user->id);
        $this->assertSame([67, 30], [ColdLots::inRooms($this->business)[(string) $this->one->id], ColdLots::inRooms($this->business)[(string) $this->two->id]]);
        // Out before it came.
        $this->refused('day_out', fn () => $this->letGo($lot, 1, ['out_on' => '2026-11-30']));
    }

    public function test_a_slip_is_taken_back_and_its_number_not_given_again(): void
    {
        $lot = $this->lot('Malek', 10);
        LotDesk::undo($this->business, $lot, 'Typed twice', (string) $this->user->id);
        $this->assertSame([0, 0], [$this->left($lot), ColdLots::rows($this->business)->count()]);
        $this->refused('undone', fn () => $this->letGo2($lot));
        $this->assertSame(2, $this->lot('Zarina', 1)->slip_no);
        $this->expectException(NotFoundHttpException::class);
        ColdLots::find($this->business, (string) $lot->id);
    }

    private function letGo2(ColdLot $lot): void
    {
        LotDesk::copy($this->business, $lot);
    }

    public function test_the_rent_of_a_farmer_of_a_size_and_of_any_size(): void
    {
        $lot = $this->lot('Malek', 1);
        $party = (string) $lot->party_id;
        Seasons::rate($this->business, $this->season, ['goods' => 'Potatoes', 'rent_paisa' => 30000], null);
        Seasons::rate($this->business, $this->season, ['goods' => 'POTATOES', 'sack_kilos' => 50, 'party_id' => $party, 'rent_paisa' => 25000], null);
        $rent = fn (?float $kilos, ?string $who, string $goods = 'potatoes') => Seasons::rateOf($this->season->rates()->get(), $goods, $kilos, $who);
        $this->assertSame([25000, 28000, 30000, 30000, null], [$rent(50, $party), $rent(50, null), $rent(80, $party), $rent(null, null), $rent(50, null, 'Onions')]);
        // A second one for the same takes the place of the first; the slip keeps its rent.
        Seasons::rate($this->business, $this->season, ['goods' => 'Potatoes', 'sack_kilos' => 50, 'rent_paisa' => 29000], null);
        $this->assertSame([3, 29000, 28000], [$this->season->rates()->count(), $rent(50, null), $lot->refresh()->rent_paisa]);
        $this->assertSame(28000, RentBook::rents([$lot])[(string) $lot->id]);
        $this->refused('season_used', fn () => Seasons::remove($this->business, $this->season));
    }

    public function test_the_highest_rent_is_told_only_for_potatoes_and_only_until_its_last_day(): void
    {
        app()->setLocale('en');
        $line = Seasons::ceiling('Potatoes', 35000, 50.0);
        $this->assertStringContainsString('Prothom Alo, 12 September 2026', $line);
        $this->assertStringContainsString('7', $line);
        $this->assertNull(Seasons::ceiling('Potatoes', 30000, 50.0));
        $this->assertNull(Seasons::ceiling('Carrots', 35000, 50.0));
        $this->assertNull(Seasons::ceiling('Potatoes', 35000, null));
        $this->assertNotNull(Seasons::ceiling('আলু', 35000, 50.0, '2026-12-31'));
        $this->assertNull(Seasons::ceiling('আলু', 35000, 50.0, '2027-01-01'));
    }

    public function test_one_notice_before_the_last_day_and_one_after_it(): void
    {
        $this->lot('Malek', 10);
        $told = fn () => DB::table('notifications')->where('type', 'cold.season')->where('channel', 'in_app')->count();
        $this->clockAt('2027-01-04 09:00');
        SeasonNews::run();
        $this->assertSame(0, $told());
        $this->clockAt('2027-01-05 09:00');
        SeasonNews::run();
        SeasonNews::run();
        $this->assertSame(1, $told());
        $this->assertStringNotContainsString('Malek', (string) json_encode(DB::table('notifications')->get()));
        $this->clockAt('2027-01-21 09:00');
        SeasonNews::run();
        $this->assertSame(2, $told());
        $this->clockAt('2027-01-22 09:00');
        SeasonNews::run();
        $this->assertSame(2, $told());
    }

    public function test_the_notice_can_be_switched_off(): void
    {
        $this->lot('Malek', 10);
        ColdSettings::save($this->business, ['notice' => 0]);
        $this->clockAt('2027-01-05 09:00');
        $this->assertSame(0, SeasonNews::run());
    }

    public function test_the_demo_fills_once(): void
    {
        [, $other] = $this->owner('ricemill');
        $this->storageOn($other);
        ColdStorageDemo::fill($other, (string) $other->owner_id);
        ColdStorageDemo::fill($other, (string) $other->owner_id);
        $this->assertSame([5, 445, 3, 1], [ColdLots::rows($other)->count(), array_sum(ColdLots::inRooms($other)), count(RentBook::farmers($other, Seasons::current($other))), DB::table('cold_outs')->where('business_id', $other->id)->count()]);
    }
}
