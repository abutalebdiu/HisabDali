<?php

namespace App\Modules\VetVaccines\Tests;

use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\Voucher;
use App\Modules\ExpiryWatch\Support\ExpiredSaleException;
use App\Modules\Notifications\Models\Notification;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVaccines\Models\VetVaccine;
use App\Modules\VetVaccines\Support\Kinds;
use App\Modules\VetVaccines\Support\Sells;
use App\Modules\VetVaccines\Support\VaccineNews;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M78.03 A vaccine is given, its next day waits as a schedule, is answered, moved, called off or taken back; one out of the goods is sold once. Added by hand (batch 45). */
class VaccinesTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClinic();
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
        } catch (VetException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('vet_vaccines.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    private function next(VetVaccine $row): ?VetVaccine
    {
        return Vaccines::query($this->clinic)->where('after_id', $row->id)->first();
    }

    public function test_the_next_day_is_typed_or_from_the_own_list_and_never_ours(): void
    {
        $cow = $this->animal();
        $this->assertNull($this->next($this->given($cow, ['name' => 'কিছু একটা'])[0]));
        $this->assertSame('2027-03-01', $this->next($this->given($cow, ['name' => 'আরেকটা', 'next_on' => '2027-03-01'])[0])->due_on->toDateString());

        Kinds::save($this->clinic, null, ['name' => 'এফএমডি', 'species' => null, 'again_n' => 30, 'again_unit' => 'day']);
        Kinds::save($this->clinic, null, ['name' => ' এফএমডি ', 'species' => 'cow', 'again_n' => 4, 'again_unit' => 'month']);
        $this->refused('kind_taken', fn () => Kinds::save($this->clinic, null, ['name' => 'এফএমডি', 'species' => 'cow', 'again_n' => 5, 'again_unit' => 'month']));
        $this->assertSame('2027-05-20', $this->next($this->given($cow)[0])->due_on->toDateString());
        $this->assertSame('2027-02-19', $this->next($this->given($this->animal('রহিমা', ['species' => 'goat'], '01722222222'))[0])->due_on->toDateString());
        $this->assertNull($this->next($this->given($this->animal('সেলিম', [], '01733333333'), ['no_next' => true])[0]));
        $this->refused('next_on', fn () => $this->given($cow, ['next_on' => '2027-01-20']));
    }

    public function test_a_day_is_a_schedule_that_closes_with_it(): void
    {
        $cow = $this->animal();
        $day = $this->next($this->given($cow, ['next_on' => '2027-02-10'])[0]);
        $schedule = Schedule::query()->withoutGlobalScope('business')->findOrFail($day->schedule_id);
        $this->assertSame(['vet_vaccine', Schedule::ACTIVE, '2027-02-10'], [$schedule->schedule_type, $schedule->status, $schedule->starts_on->toDateString()]);
        $this->assertStringNotContainsString('এফএমডি', $schedule->title);
        $this->assertSame(1, DB::table('schedule_occurrences')->where('schedule_id', $schedule->id)->where('due_on', '2027-02-10')->count());

        Vaccines::move($day, '2027-02-12');
        $this->assertSame(['2027-02-12'], DB::table('schedule_occurrences')->where('schedule_id', $schedule->id)->pluck('due_on')->map(fn ($d) => substr($d, 0, 10))->all());
        $this->refused('past', fn () => Vaccines::move($day, '2027-01-19'));

        // The animal is sold: its day rests, and comes back with it.
        $this->assertCount(1, Vaccines::due($this->clinic, '2027-03-01'));
        Animals::move($cow, 'sold');
        $this->assertCount(0, Vaccines::due($this->clinic, '2027-03-01'));
        $this->assertSame(Schedule::CANCELLED, $schedule->fresh()->status);
        $this->refused('gone', fn () => $this->given($cow));
        Animals::move($cow, 'here');
        $this->assertSame(Schedule::ACTIVE, $schedule->fresh()->status);

        // The same name given: the day that waited is answered by it, whichever way it was written.
        $this->clockAt('2027-02-13 10:00');
        $done = $this->given($cow, ['name' => 'এফএমডি ', 'given_on' => '2027-02-13', 'next_on' => '2027-06-13'])[0];
        $this->assertTrue($done->is($day));
        $this->assertSame([Schedule::COMPLETED, ScheduleOccurrence::DONE, '2027-02-13'], [$schedule->fresh()->status, ...array_map(fn ($v) => substr((string) $v, 0, 10), array_values((array) DB::table('schedule_occurrences')->where('schedule_id', $schedule->id)->first(['status', 'done_on'])))]);

        // Taken back: the day waits again and the one after it is gone.
        Vaccines::undo($done);
        $this->assertSame(['planned', null, 1], [$day->fresh()->state, $day->fresh()->given_on, Vaccines::query($this->clinic)->where('state', 'planned')->count()]);
        $this->assertSame(Schedule::ACTIVE, $schedule->fresh()->status);

        Vaccines::drop($day->fresh());
        $this->assertSame([Schedule::CANCELLED, 0], [$schedule->fresh()->status, Vaccines::due($this->clinic, '2027-12-01')->count()]);
        $this->refused('not_open', fn () => Vaccines::move($day->fresh(), '2027-04-01'));
        Vaccines::restore($day->fresh());
        $this->assertSame(1, Vaccines::due($this->clinic, '2027-12-01')->count());
    }

    public function test_several_animals_of_one_owner_and_a_form_sent_twice(): void
    {
        [$cow, $flock, $other] = [$this->animal(), $this->animal(data: ['species' => 'chicken', 'name' => null, 'count' => 200]), $this->animal('রহিমা', [], '01722222222')];
        $key = (string) Str::uuid();
        $rows = $this->given([$cow, $flock], ['form_key' => $key, 'next_on' => '2027-03-01']);
        $again = $this->given([$cow, $flock], ['form_key' => $key, 'next_on' => '2027-03-01']);
        $this->assertSame($rows->pluck('id')->sort()->values()->all(), $again->pluck('id')->sort()->values()->all());
        $this->assertSame(4, Vaccines::query($this->clinic)->count());
        $this->assertSame([1, 200], $rows->pluck('count')->sort()->values()->all());
        $this->refused('one_owner', fn () => $this->given([$cow, $other]));

        // Another clinic: nothing of this one can be named.
        [$user, $clinic] = $this->owner('vet');
        $this->refused('animals', fn () => Vaccines::give($clinic, ['form_key' => (string) Str::uuid(), 'animals' => [(string) $cow->id], 'name' => 'x', 'given_on' => '2027-01-20'], (string) $user->id));
        $this->get('/panel/vet_vaccines/'.$rows[0]->id)->assertNotFound();
        $this->get('/panel/vet_vaccines/card/'.$cow->id)->assertNotFound();
        $this->post('/panel/vet_vaccines/'.$rows[0]->id.'/drop')->assertNotFound();
    }

    public function test_one_out_of_the_stock_is_sold_once_by_a_common_sale(): void
    {
        $good = $this->good();
        $lot = (string) DB::table('lots')->where('item_id', $good->item_id)->value('id');
        $cow = $this->animal();
        $row = $this->given($cow, ['name' => null, 'stock' => 'lot:'.$lot, 'next_on' => '2027-03-01'])[0];
        $this->assertSame(['এফএমডি টিকা', 'L1'], [$row->name, $row->fresh()->lotLabel()]);
        // Giving it moves no goods; it waits to be sold.
        $this->assertSame(80000, $this->onAccount('1200'));
        $this->assertCount(1, Sells::waiting($this->clinic));

        $sell = fn () => Sells::sale($this->clinic, ['rows' => [(string) $row->id => ['qty' => '1', 'rate' => '120']], 'day' => '2027-01-20', 'pay' => 'part', 'amount' => '50'], $this->by);
        $sale = $sell();
        $this->assertSame([72000, 5000, 7000, -12000], [$this->onAccount('1200'), $this->onAccount('1010'), $this->onAccount('1100'), $this->onAccount('4020')]);
        $this->assertSame((string) $cow->party_id, (string) $sale->party_id);
        $this->assertCount(0, Sells::waiting($this->clinic));
        $this->refused('sold', $sell);
        $this->refused('sold', fn () => Vaccines::undo($row->fresh()));

        // The sale is taken back on its own page: it waits again, and can be sold again.
        Vouchers::reverse($sale->fresh(), 'ভুল করে লেখা হয়েছে', $this->by);
        $this->assertCount(1, Sells::waiting($this->clinic));
        $this->assertInstanceOf(Voucher::class, $sell());
    }

    public function test_on_the_bill_of_a_visit_it_is_sold_once_too(): void
    {
        $good = $this->good();
        $lot = (string) DB::table('lots')->where('item_id', $good->item_id)->value('id');
        $cow = $this->animal();
        $visit = Visits::save($this->clinic, null, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-20', 'place' => 'clinic', 'animals' => [(string) $cow->id]], $this->by);
        $row = $this->given($cow, ['name' => null, 'stock' => 'lot:'.$lot, 'visit_id' => (string) $visit->id])[0];
        $proposal = Sells::forBill($visit);
        $this->assertSame([(string) $row->id, 12000, $lot], [$proposal[0]['vaccine_id'], $proposal[0]['paisa'], $proposal[0]['lot_id']]);
        $goods = [['item_id' => (string) $good->item_id, 'qty' => '1', 'paisa' => 12000, 'lot_id' => $lot, 'vaccine_id' => (string) $row->id]];
        $bill = VisitBills::write($visit, ['form_key' => (string) Str::uuid(), 'goods' => $goods, 'pay' => 'now'], $this->by);
        $this->assertSame(72000, $this->onAccount('1200'));
        $this->assertSame([(string) $row->id], array_keys(Sells::sold([(string) $row->id])));
        $this->assertSame([], Sells::forBill($visit));
        $this->refused('sold', fn () => Sells::sale($this->clinic, ['rows' => [(string) $row->id => ['qty' => '1', 'rate' => '120']], 'day' => '2027-01-20', 'pay' => 'now'], $this->by));

        Vouchers::reverse($bill->voucher->fresh(), 'ভুল করে লেখা হয়েছে', $this->by);
        $this->assertCount(1, Sells::waiting($this->clinic));
        $this->refused('stock', fn () => Sells::claim($visit, [(string) $row->id => (string) Str::uuid()]));
    }

    public function test_out_of_date_is_never_given_nor_sold(): void
    {
        $good = $this->good(expires: '2027-01-25');
        $lot = 'lot:'.DB::table('lots')->where('item_id', $good->item_id)->value('id');
        $cow = $this->animal();
        $this->assertArrayHasKey($lot, Vaccines::stockOptions($this->clinic));
        $row = $this->given($cow, ['stock' => $lot])[0];
        $this->clockAt('2027-01-26 10:00');
        $this->assertArrayNotHasKey($lot, Vaccines::stockOptions($this->clinic));
        $this->refused('expired', fn () => $this->given($cow, ['stock' => $lot, 'given_on' => '2027-01-26']));

        try {
            Sells::sale($this->clinic, ['rows' => [(string) $row->id => ['qty' => '1', 'rate' => '120']], 'day' => '2027-01-26', 'pay' => 'now'], $this->by);
            $this->fail('Sold out of date');
        } catch (ExpiredSaleException $e) {
            $this->assertStringContainsString('ক্লিনিকে', $e->userMessage());
        }

        // It was given in time: the sale of that day can still be written.
        $this->assertInstanceOf(Voucher::class, Sells::sale($this->clinic, ['rows' => [(string) $row->id => ['qty' => '1', 'rate' => '120']], 'day' => '2027-01-20', 'pay' => 'now'], $this->by));
    }

    public function test_one_notice_a_day_without_a_name(): void
    {
        $this->given([$this->animal(), $this->animal(data: ['name' => 'কালি'])], ['next_on' => '2027-02-10']);
        $this->clockAt('2027-02-09 08:00');
        $this->assertSame(0, VaccineNews::run());
        $this->clockAt('2027-02-10 08:00');
        $this->assertSame(1, VaccineNews::run());
        VaccineNews::run();
        $note = Notification::query()->where('type', 'vet.vaccine_day')->where('channel', 'in_app')->get();
        $this->assertCount(1, $note);
        $text = json_encode($note[0]->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('আজ ২টি টিকার দিন।', $text);
        foreach (['করিম', 'লালি', 'এফএমডি', '01711111111'] as $never) {
            $this->assertStringNotContainsString($never, $text);
        }
        $this->clockAt('2027-02-11 08:00');
        $this->assertSame(0, VaccineNews::run());
        $this->assertSame(['over' => 2, 'today' => 0, 'week' => 0], Vaccines::counts($this->clinic));
    }
}
