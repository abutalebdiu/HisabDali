<?php

namespace App\Modules\TravelCosts\Tests;

use App\Models\Voucher;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelCosts\Database\Seeders\TravelCostDemo;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Support\BanglaInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M44.05 The pages: writing a cost, the account of a group, cancelling step by step, the report; who may do and see what. Added by hand (batch 28). */
class TravelCostPagesTest extends TestCase
{
    use CostSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function boxes(array $more = []): array
    {
        return $more + ['group_id' => (string) $this->group->getKey(), 'kind' => 'stay', 'what' => 'মদিনার হোটেল', 'supplier_name' => 'নতুন হোটেল', 'supplier_mobile' => '০১৮১১২২৩৩৪৪', 'people' => '৪', 'each' => '২৫,০০০', 'paid' => '৪০০০০', 'account_id' => $this->cash(), 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()];
    }

    private function plain(TestResponse $page): string
    {
        return (string) BanglaInput::digits(html_entity_decode(strip_tags($page->getContent())));
    }

    public function test_a_cost_typed_in_bangla_and_its_pages(): void
    {
        $this->get(route('panel.travel_costs.create', ['group' => $this->group->getKey()]))->assertOk()->assertSee('প্যাকেজের দামের ভেতরের টিকিট');
        $boxes = $this->boxes();
        $this->post(route('panel.travel_costs.store'), $boxes)->assertSessionHasNoErrors()->assertRedirect(route('panel.travel_costs.show', $this->group));
        $this->post(route('panel.travel_costs.store'), $boxes)->assertSessionHasNoErrors();
        $cost = TravelCost::query()->sole();
        $this->assertSame([4, 2500000, 10000000, '+8801811223344'], [$cost->people, $cost->each_paisa, $cost->total_paisa, $cost->party->mobile]);
        $this->assertCosts([100000, 0, 0, 0, 0, -60000]);

        // The same name again is the same supplier.
        $this->post(route('panel.travel_costs.store'), $this->boxes(['what' => 'নাস্তা']))->assertSessionHasNoErrors();
        $this->assertSame(1, TravelCost::query()->distinct()->count('party_id'));

        $this->put(route('panel.travel_costs.plan', $this->group), ['plan' => ['stay' => ['each' => '৩০০০০', 'fixed' => '৫০০০']]])->assertSessionHasNoErrors();
        $this->book();
        $page = $this->plain($this->get(route('panel.travel_costs.show', $this->group))->assertOk()->assertSee('মদিনার হোটেল')->assertSee('নতুন হোটেল'));
        $this->assertStringContainsString('2,00,000', $page);
        $this->assertStringContainsString('65,000', $page, 'planned for two');
        $this->assertStringContainsString('1,35,000', $page, 'over the plan');
        $this->assertStringContainsString('90,000', $page, 'profit');

        $this->get(route('panel.travel_costs.cost', $cost))->assertOk()->assertDontSee('01811223344')->assertDontSee('8801811223344');
        $this->get(route('panel.vouchers.show', $cost->voucher))->assertOk()->assertSee(route('panel.travel_costs.cost', $cost), false);
        $this->get(route('panel.travel_costs.create', ['again' => $cost->getKey()]))->assertOk()->assertSee('মদিনার হোটেল');
        $this->get(route('panel.travel_costs.index', ['q' => 'ওমরাহ']))->assertOk()->assertSee('ওমরাহ মার্চ');
        $this->get(route('panel.travel_costs.suppliers'))->assertOk()->assertSee('নতুন হোটেল')->assertSee(route('panel.supplier_payments.create', ['party' => $cost->party_id]), false);
        $this->get(route('panel.travel_packages.groups.show', $this->group))->assertOk()->assertSee(route('panel.travel_costs.show', $this->group), false);
    }

    public function test_the_form_says_what_is_missing(): void
    {
        $this->post(route('panel.travel_costs.store'), $this->boxes(['people' => null, 'each' => null]))->assertSessionHasErrors('total');
        $this->post(route('panel.travel_costs.store'), $this->boxes(['total' => '৫']))->assertSessionHasErrors('total');
        $this->post(route('panel.travel_costs.store'), $this->boxes(['supplier_name' => null, 'supplier_mobile' => null]))->assertSessionHasErrors('party_id');
        $this->post(route('panel.travel_costs.store'), $this->boxes(['day' => '2026-12-24']))->assertSessionHasErrors('day');
        $this->post(route('panel.travel_costs.store'), $this->boxes(['kind' => 'x']))->assertSessionHasErrors('kind');
        $this->assertSame(0, TravelCost::query()->count());
        $this->post(route('panel.travel_costs.store'), $this->boxes(['supplier_name' => null, 'supplier_mobile' => null, 'paid' => null, 'pay_all' => '1']))->assertSessionHasNoErrors();
        $this->assertCosts([100000, 0, 0, 0, 0, 0]);
    }

    public function test_given_back_undone_and_taken_back_on_the_page(): void
    {
        $cost = $this->cost();
        $form = ['back' => '২০০০০', 'lost' => '৫০০০', 'account_id' => '', 'day' => '2026-12-23', 'reason' => 'একটা রুম', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.travel_costs.back', $cost), $form)->assertSessionHasNoErrors();
        $this->assertCosts([75000, 0, 0, 0, 5000, -80000]);
        $this->post(route('panel.travel_costs.back', $cost), ['back' => '80000', 'lost' => null, 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('back');
        $this->post(route('panel.travel_costs.reverse', $cost), ['why' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasErrors('why');
        $this->get(route('panel.travel_costs.cost', $cost))->assertOk()->assertSee('একটা রুম');
        $this->post(route('panel.travel_costs.undo', $cost->backs()->sole()), ['why' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->post(route('panel.travel_costs.reverse', $cost), ['why' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertCosts([0, 0, 0, 0, 0, 0]);
        $this->get(route('panel.travel_costs.cost', $cost))->assertOk()->assertSee('তুলে নেওয়া হয়েছে');
    }

    public function test_a_group_is_cancelled_on_its_page(): void
    {
        $booking = $this->book();
        $this->pay($booking, 100000);
        $cost = $this->cost(['paid_paisa' => 10000000]);
        $page = route('panel.travel_costs.cancel', $this->group);
        $this->get($page)->assertOk()->assertSee('tel:+8801711223344', false)->assertSee('আগে ১ আর ৩ নম্বর ধাপ শেষ করুন');
        $this->get(route('panel.travel_packages.groups.show', $this->group))->assertOk()->assertSee($page, false);
        $this->post(route('panel.travel_costs.cancel.group', $this->group), ['why' => 'যাত্রী কম হয়েছে তাই'])->assertSessionHasErrors('step_group');
        $this->post(route('panel.travel_costs.cancel.bookings', $this->group), ['why' => 'কম'])->assertSessionHasErrors('why');
        $this->post(route('panel.travel_costs.cancel.bookings', $this->group), ['why' => 'যাত্রী কম হয়েছে তাই'])->assertSessionHasNoErrors()->assertRedirect($page);
        $this->assertSame(TravelBooking::CANCELLED, $booking->fresh()->state);

        $this->get($page)->assertOk()->assertSee('name="held['.$booking->getKey().']" value="10000000"', false);
        $money = ['give' => [(string) $booking->getKey()], 'held' => [(string) $booking->getKey() => 10000000], 'account_id' => $this->cash(), 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.travel_costs.cancel.money', $this->group), ['give' => []] + $money)->assertSessionHasErrors('give');
        $this->post(route('panel.travel_costs.cancel.money', $this->group), $money)->assertSessionHasNoErrors();
        $this->post(route('panel.travel_costs.cancel.money', $this->group), $money)->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->ledger('2160'));

        $this->post(route('panel.travel_costs.back', $cost), ['from' => 'cancel', 'rest_lost' => '1', 'back' => '৩০,০০০', 'account_id' => $this->cash(), 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect($page.'#costs');
        $this->assertCosts([0, 0, 0, 0, 70000, 0]);
        $this->post(route('panel.travel_costs.cancel.group', $this->group), ['why' => 'যাত্রী কম হয়েছে তাই'])->assertSessionHasNoErrors();
        $this->assertSame(TravelGroup::CANCELLED, $this->group->fresh()->state);
        $this->get($page)->assertOk()->assertSee('গ্রুপটা বাতিল হয়েছে');
    }

    public function test_the_report_and_the_files_equal_the_books(): void
    {
        $this->pay($this->book(), 100000);
        $this->cost();
        $this->leave();
        $ahead = $this->travelGroup($this->umrah, 'সামনের গ্রুপ', '2027-06-01', '2027-06-14');
        $this->cost(['total_paisa' => 1100000], $ahead);
        $one = $this->plain($this->get(route('panel.travel_costs.report'))->assertOk()->assertSee('ওমরাহ মার্চ')->assertDontSee('সামনের গ্রুপ'));
        $this->assertStringContainsString('1,90,000', $one);
        $all = $this->plain($this->get(route('panel.travel_costs.report', ['by' => 'package', 'ahead' => '1']))->assertOk()->assertSee('ওমরাহ ১৪ দিন'));
        $this->assertStringContainsString('1,79,000', $all);
        $this->get(route('panel.travel_costs.report', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.travel_costs.report', ['export' => 'pdf']))->assertOk();
        $this->get(route('panel.travel_costs.show', [$this->group, 'export' => 'pdf']))->assertOk();
        $this->get(route('panel.travel_costs.show', [$this->group, 'export' => 'xlsx']))->assertOk();
    }

    public function test_many_groups_take_no_more_queries(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('panel.travel_costs.index'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->book();
        $this->cost();
        $count();
        $few = $count();

        foreach (range(1, 4) as $i) {
            $group = $this->travelGroup($this->umrah, 'গ্রুপ '.$i, '2027-04-0'.$i, '2027-04-20');
            $this->book(['group_id' => (string) $group->getKey(), 'counts' => [(string) $group->prices->first()->getKey() => 1]]);
            $this->cost([], $group);
        }

        $this->assertLessThanOrEqual($few + 3, $count());
    }

    public function test_who_may_do_and_see_what(): void
    {
        $cost = $this->cost();
        $this->asAgencyStaff('viewer');
        foreach ([route('panel.travel_costs.index'), route('panel.travel_costs.show', $this->group), route('panel.travel_costs.cost', $cost), route('panel.travel_costs.report')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get(route('panel.travel_packages.groups.show', $this->group))->assertOk()->assertDontSee(route('panel.travel_costs.show', $this->group), false);

        $this->asAgencyStaff('data_entry');
        $this->get(route('panel.travel_costs.cancel', $this->group))->assertForbidden();
        $this->post(route('panel.travel_costs.reverse', $cost), ['why' => 'ভুল করে লেখা হয়েছিল'])->assertForbidden();
        $this->post(route('panel.travel_costs.back', $cost), [])->assertForbidden();
        $this->assertTrue($cost->fresh()->stands());

        // Another agency finds nothing.
        $this->signInOwner('travel');
        foreach ([route('panel.travel_costs.show', $this->group), route('panel.travel_costs.cost', $cost), route('panel.travel_costs.cancel', $this->group)] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post(route('panel.travel_costs.store'), $this->boxes(['supplier_name' => null, 'supplier_mobile' => null]))->assertNotFound();

        $this->signInOwner('shop');
        $this->get(route('panel.travel_costs.index'))->assertRedirect();
    }

    public function test_every_page_in_english_without_missing_words(): void
    {
        $this->pay($this->book(), 1000);
        $cost = $this->cost();
        $this->costBack($cost, 10, 10);
        Costs::plan($this->group, ['stay' => ['each_paisa' => 100, 'fixed_paisa' => 0]]);
        $gone = $this->travelGroup($this->umrah, 'Other', '2027-05-01', '2027-05-10');
        $urls = [route('panel.travel_costs.index'), route('panel.travel_costs.index', ['show' => 'all']), route('panel.travel_costs.show', $this->group), route('panel.travel_costs.show', $gone), route('panel.travel_costs.create'), route('panel.travel_costs.create', ['group' => $this->group->getKey()]), route('panel.travel_costs.cost', $cost), route('panel.travel_costs.cancel', $this->group),
            route('panel.travel_costs.report'), route('panel.travel_costs.report', ['by' => 'package', 'ahead' => 1]), route('panel.travel_costs.suppliers'), route('panel.travel_packages.groups.show', $this->group), route('panel.travel_bookings.settings'), route('panel.vouchers.show', $cost->voucher)];

        foreach (['en', 'bn'] as $locale) {
            app()->setLocale($locale);
            $this->withSession(['locale' => $locale]);
            foreach ($urls as $url) {
                $html = $this->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/travel_(costs|packages|bookings)\.[a-z]+[a-z_.]*(?![\w\/])(?=[<"\s])/', strip_tags($html), $url);
            }
        }

        $flat = fn (string $l) => array_keys(Arr::dot(require __DIR__.'/../lang/'.$l.'/travel_costs.php'));
        $this->assertSame($flat('bn'), $flat('en'));
    }

    public function test_the_demo_runs_twice(): void
    {
        $this->book(['counts' => [(string) $this->adult->getKey() => 4]]);
        TravelCostDemo::fill($this->agency);
        TravelCostDemo::fill($this->agency);
        $this->assertSame(3, TravelCost::query()->count());
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'travel_cost_back')->count());
        $this->get(route('panel.travel_costs.show', $this->group))->assertOk();
    }
}
