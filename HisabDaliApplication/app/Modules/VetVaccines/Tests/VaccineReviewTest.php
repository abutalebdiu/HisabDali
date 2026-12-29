<?php

namespace App\Modules\VetVaccines\Tests;

use App\Models\Schedule;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVaccines\Models\VetVaccine;
use App\Modules\VetVaccines\Support\Kinds;
use App\Modules\VetVaccines\Support\Sells;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M78.03 Next days and sales of vaccines in an odd order: undone after the next one was given, written long afterwards, another owner, an animal that is dead for a while. Added by hand (batch 45, review). */
class VaccineReviewTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClinic();
    }

    private function reason(callable $do): string
    {
        try {
            DB::transaction($do);
        } catch (VetException $e) {
            return $e->reason;
        }

        return 'done';
    }

    /** @return list<string> days that wait, and as many open schedules */
    private function waits(): array
    {
        $days = Vaccines::due($this->clinic, '2040-01-01')->map(fn (VetVaccine $v) => $v->due_on->toDateString())->all();
        $this->assertCount(count($days), Schedule::query()->withoutGlobalScope('business')->where('business_id', $this->clinic->id)->where('schedule_type', Vaccines::TYPE)->where('status', Schedule::ACTIVE)->get());

        return $days;
    }

    public function test_one_is_undone_after_the_next_was_given_and_then_given_again(): void
    {
        $cow = $this->animal();
        $this->given($cow, ['given_on' => '2027-01-10', 'next_on' => '2027-01-15']);
        $second = $this->given($cow, ['given_on' => '2027-01-15', 'next_on' => '2027-01-18'])->first();
        $this->given($cow, ['given_on' => '2027-01-18', 'next_on' => '2027-02-20']);
        $this->assertSame(['2027-02-20'], $this->waits());
        Vaccines::undo($second->fresh());
        $this->assertSame(['2027-01-15', '2027-02-20'], $this->waits());
        $again = $this->given($cow, ['given_on' => '2027-01-15', 'next_on' => '2027-03-01', 'planned' => (string) $second->id])->first();
        $this->assertTrue($again->is($second));
        $this->assertSame(['2027-02-20', '2027-03-01'], $this->waits());
    }

    /** The owner brings the card of last year: that does not answer the day that came of the one given today. */
    public function test_an_old_one_written_afterwards_leaves_the_next_day_alone(): void
    {
        Kinds::save($this->clinic, null, ['name' => 'এফএমডি', 'species' => 'cow', 'again_n' => 6, 'again_unit' => 'month', 'note' => null]);
        $cow = $this->animal();
        $this->given($cow);
        $this->assertSame(['2027-07-20'], $this->waits());
        $this->given($cow, ['given_on' => '2026-07-10']);
        $this->assertSame(['2027-07-20'], $this->waits());
        $this->assertSame(2, VetVaccine::query()->withoutGlobalScope('business')->where('state', 'given')->count());
    }

    public function test_an_animal_with_a_vaccine_keeps_its_owner(): void
    {
        $good = $this->good();
        $cow = $this->animal();
        $vaccine = $this->given($cow, ['stock' => 'item:'.$good->item_id])->first();
        $other = $this->animal('রহিমা', ['name' => 'কালি'], '01722222222');
        $this->assertSame('owner_kept', $this->reason(fn () => Animals::save($this->clinic, $cow, ['species' => 'cow', 'name' => 'লালি', 'party_id' => (string) $other->party_id], $this->by)));
        $sale = Sells::sale($this->clinic, ['rows' => [(string) $vaccine->id => ['qty' => '1', 'rate' => '120']], 'day' => '2027-01-20', 'pay' => 'due'], $this->by);
        $this->assertSame((string) $cow->party_id, (string) $sale->party_id);
    }

    public function test_dead_for_a_while_and_an_undo_in_between(): void
    {
        $cow = $this->animal();
        $this->given($cow, ['given_on' => '2027-01-10', 'next_on' => '2027-01-15']);
        $second = $this->given($cow, ['given_on' => '2027-01-15', 'next_on' => '2027-02-20'])->first();
        Animals::move($cow, 'dead', '2027-01-20');
        $this->assertSame([], $this->waits());
        Vaccines::undo($second->fresh());
        $this->assertSame([], $this->waits());
        Animals::move($cow->fresh(), 'here');
        $this->assertSame(['2027-01-15'], $this->waits());
    }

    public function test_sold_on_a_bill_or_by_itself_and_free_again_when_that_is_taken_back(): void
    {
        $good = $this->good();
        $cow = $this->animal();
        $visit = Visits::save($this->clinic, null, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-20', 'place' => 'clinic', 'animals' => [(string) $cow->id]], $this->by);
        $vaccine = $this->given($cow, ['stock' => 'item:'.$good->item_id, 'visit_id' => (string) $visit->id])->first();
        $row = ['item_id' => (string) $good->item_id, 'vaccine_id' => (string) $vaccine->id, 'qty' => '1', 'paisa' => 12000];
        $bill = fn (array $goods) => VisitBills::write($visit->fresh(), ['form_key' => (string) Str::uuid(), 'fees' => [], 'goods' => $goods, 'pay' => 'now'], $this->by);
        $alone = fn () => Sells::sale($this->clinic, ['rows' => [(string) $vaccine->id => ['qty' => '1', 'rate' => '120']], 'day' => '2027-01-20', 'pay' => 'now'], $this->by);

        $this->assertSame('form', $this->reason(fn () => $bill([$row, $row])));
        $sale = $alone();
        $this->assertSame('sold', $this->reason(fn () => $bill([$row])));
        $this->assertSame([], VisitBills::proposal($visit->fresh())['goods']);
        Vouchers::reverse($sale, 'ভুল করে লেখা', $this->by);
        $one = $bill([$row]);
        $this->assertSame('sold', $this->reason($alone));
        $this->assertSame('sold', $this->reason(fn () => Vaccines::undo($vaccine->fresh())));
        Vouchers::reverse($one->voucher, 'ভুল করে লেখা', $this->by);
        $this->assertCount(1, Sells::waiting($this->clinic));
        $this->assertSame(10.0, (float) DB::table('stock_balances')->where('item_id', $good->item_id)->sum('qty_base'));
        $alone();
        $this->assertCount(0, Sells::waiting($this->clinic));
        $this->assertSame([12000, 8000], [-$this->onAccount('4010') - $this->onAccount('4020'), $this->onAccount('5010')]);
    }

    public function test_a_day_typed_in_bangla_and_a_sale_in_bangla(): void
    {
        $this->actingAs($this->user);
        $good = $this->good();
        $cow = $this->animal();
        $this->post(route('panel.vet_vaccines.store'), ['form_key' => (string) Str::uuid(), 'animals' => [(string) $cow->id], 'stock' => 'item:'.$good->item_id, 'given_on' => '২০২৭-০১-২০', 'next_on' => '২০২৭-০৭-২০'])->assertSessionHasNoErrors();
        $this->assertSame(['2027-07-20'], $this->waits());
        $v = VetVaccine::query()->withoutGlobalScope('business')->where('state', 'given')->firstOrFail();
        $this->post(route('panel.vet_vaccines.sell.store', $v->id), ['rows' => [(string) $v->id => ['on' => '1', 'qty' => '১', 'rate' => '১২০.৫০']], 'day' => '২০২৭-০১-২০', 'pay' => 'part', 'amount' => '১০০'])->assertSessionHasNoErrors();
        $this->assertSame([10000, 2050], [$this->onAccount('1010'), $this->onAccount('1100')]);
    }

    /** More owed than the clinic allows: the page asks for the reason, and takes it. */
    public function test_over_the_limit_of_an_owner_the_page_takes_a_reason(): void
    {
        $this->actingAs($this->user);
        $good = $this->good();
        $cow = $this->animal();
        $v = $this->given($cow, ['stock' => 'item:'.$good->item_id])->first();
        DB::table('parties')->where('id', $cow->party_id)->update(['credit_limit_paisa' => 5000]);
        $page = route('panel.vet_vaccines.sell', $v->id);
        $data = ['rows' => [(string) $v->id => ['on' => '1', 'qty' => '1', 'rate' => '120']], 'day' => '2027-01-20', 'pay' => 'due'];
        $this->from($page)->post(route('panel.vet_vaccines.sell.store', $v->id), $data)->assertRedirect($page)->assertSessionHasErrors('override_reason');
        $this->followingRedirects()->from($page)->post(route('panel.vet_vaccines.sell.store', $v->id), $data)->assertOk()->assertSee('name="override_reason"', false);
        $this->from($page)->post(route('panel.vet_vaccines.sell.store', $v->id), $data + ['override_reason' => 'পুরোনো মালিক, শুক্রবার দেবেন'])->assertSessionHasNoErrors();
        $this->assertSame(12000, $this->onAccount('1100'));
    }
}
