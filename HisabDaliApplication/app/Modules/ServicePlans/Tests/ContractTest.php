<?php

namespace App\Modules\ServicePlans\Tests;

use App\Models\AuditLog;
use App\Modules\Locations\Tests\LocationTree;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Models\ServiceQuoteLine;
use App\Modules\ServicePlans\Models\ContractVisit;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Models\ServicePlan;
use App\Modules\ServicePlans\Support\ContractException;
use App\Modules\ServicePlans\Support\Contracts;
use App\Modules\ServicePlans\Support\ContractVisits;
use App\Modules\ServicePlans\Support\Plans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 Yearly contracts: asking, the yes, visits as bookings without a price, the clock, early ends and another term. Added by hand (batch 48). */
class ContractTest extends TestCase
{
    use ContractTestSetup;
    use LocationTree;
    use RefreshDatabase;

    public function test_asked_for_and_confirmed_with_frozen_terms(): void
    {
        $plan = $this->package();
        $units = ['বসার ঘর', 'শোবার ঘর', 'অফিস'];
        $this->refused('moved', fn () => $this->wanted($plan, ['units' => $units, 'seen' => 600000]));
        $c = $this->wanted($plan, ['units' => $units, 'seen' => 540000, 'wish_month' => '2027-01-15']);
        $this->assertSame([ServiceContract::ASKED, 180000, 540000, 3, 'SC-261227-0001'], [$c->state, $c->unit_paisa, $c->price_paisa, $c->units()->count(), $c->number]);
        $this->assertSame(1, $this->heard($this->cool->business->owner, 'service.for_provider'));

        // The package changes; the contract does not.
        $plan->forceFill(['price_paisa' => 999900, 'visits' => 1])->save();
        $c = Contracts::accept((string) $c->business_id, $c->number, $this->asProvider());
        $c = Contracts::accept((string) $c->business_id, $c->number, $this->asProvider())->refresh();
        $this->assertSame(['2027-01-01', '2027-12-31', 540000, 4], [$c->starts_on->toDateString(), $c->ends_on->toDateString(), $c->price_paisa, (int) $c->term('visits')]);
        // Every third month, a quarter of the price each.
        $this->assertSame(['2027-01-01', '2027-04-01', '2027-07-01', '2027-10-01'], $c->visits->map(fn ($v) => $v->due_month->toDateString())->all());
        $this->assertSame([135000, 135000, 135000, 135000], $c->visits->pluck('worth_paisa')->all());
        $this->assertSame(1, $this->heard($this->buyer, 'service.for_buyer'));
        $this->assertStringNotContainsString('5,400', (string) AuditLog::query()->pluck('summary')->implode(' '));
    }

    public function test_what_is_refused_when_asking(): void
    {
        $plan = $this->package();
        $this->refused('area', fn () => $this->wanted($plan, ['district' => 'sylhet', 'upazila' => 'বিয়ানীবাজার']));
        $this->refused('units', fn () => $this->wanted($plan, ['units' => ['  ']]));
        $this->refused('month', fn () => $this->wanted($plan, ['wish_month' => '2027-06-01']));
        $this->refused('month', fn () => $this->wanted($plan, ['wish_month' => '2026-11-01']));
        $this->refused('own', fn () => Contracts::ask($this->cool->business->owner, $plan, $this->wish()));
        $key = (string) Str::uuid();
        $this->assertTrue($this->wanted($plan, ['form_key' => $key])->is($this->wanted($plan, ['form_key' => $key])));
        Plans::stop((string) $plan->getKey(), 'দাম পরিষ্কার নয়', (string) $this->buyer->getKey());
        $this->refused('plan_gone', fn () => $this->wanted($plan));
        $this->rules(['open' => false]);
        $this->refused('closed', fn () => $this->wanted($plan));
    }

    public function test_a_no_no_answer_and_taken_back(): void
    {
        $plan = $this->package();
        [$a, $b, $c] = [$this->wanted($plan), $this->wanted($plan), $this->wanted($plan)];
        $business = (string) $a->business_id;
        Contracts::refuse($business, $a->number, $this->asProvider(), 'জানুয়ারিতে সময় নেই');
        Contracts::takeBack($this->buyer, $b->number);
        $this->travel(1)->days();
        $this->nobody();
        $this->assertSame(1, Contracts::run()['late']);
        $this->assertSame(['provider', 'buyer', 'system'], [$a->refresh()->closed_by, $b->refresh()->closed_by, $c->refresh()->closed_by]);
        $this->refused('late', fn () => Contracts::accept($business, $c->number, $this->asProvider()));
        $this->refused('taken_back', fn () => Contracts::accept($business, $b->number, $this->asProvider()));
        $this->assertSame(0, ContractVisit::query()->count());
    }

    public function test_a_visit_is_a_booking_without_a_price_and_extra_work_is_billed(): void
    {
        $this->rules(['buyer_fee_on' => true, 'buyer_fee_paisa' => 2000, 'commission_on' => true, 'commission_percent' => '10', 'cancel_fee_on' => true, 'cancel_paisa' => 10000]);
        $c = $this->running();
        $booking = $this->visitOf($c)->refresh();
        $this->assertSame([ServiceBooking::REQUESTED, 0, null, 'visit_quote', (string) $c->getKey()], [$booking->state, $booking->visit_paisa, $booking->unit_paisa, $booking->price_type, (string) $booking->service_contract_id]);
        $this->assertSame([0, 0], [$booking->term('buyer_fee_paisa'), $booking->term('cancel_paisa')]);
        $this->assertStringContainsString('বসার ঘর', (string) $booking->problem);
        $this->assertSame(0, Bookings::openOf((string) $this->buyer->getKey())->count());
        $this->refused('visit_state', fn () => ContractVisits::book($this->buyer, $c->number, (string) $c->visits()->first()->getKey(), ['day' => '2026-12-29', 'slot' => '11-13', 'form_key' => (string) Str::uuid()]));

        $done = $this->doneVisit($booking);
        $this->assertSame([ContractVisit::DONE, 1], [$c->visits()->first()->state, $c->visits()->where('state', 'done')->count()]);
        $bill = Bills::make($done);
        $this->assertSame([0, 0, 0], [$bill->total_paisa, $bill->commission_paisa, $bill->service_fee_paisa]);

        // A free call-out with extra work the buyer said yes to: only that work is paid, with commission as for any work.
        $call = ContractVisits::book($this->buyer, $c->number, null, ['day' => '2026-12-29', 'slot' => '14-16', 'form_key' => (string) Str::uuid()]);
        $quote = (new ServiceQuote)->forceFill(['service_booking_id' => $call->getKey(), 'form_key' => (string) Str::uuid(), 'no' => 1, 'state' => ServiceQuote::APPROVED, 'labour_paisa' => 90000, 'parts_paisa' => 0, 'total_paisa' => 90000, 'sent_at' => now(), 'answered_at' => now()]);
        $quote->save();
        (new ServiceQuoteLine)->forceFill(['service_quote_id' => $quote->getKey(), 'kind' => 'labour', 'name' => 'গ্যাস ভরা', 'qty' => '1', 'unit_paisa' => 90000, 'amount_paisa' => 90000, 'position' => 0])->save();
        $bill = Bills::make($this->doneVisit($call));
        $this->assertSame([81000, 8100, 0], [$bill->total_paisa, $bill->commission_paisa, $bill->service_fee_paisa]);
        $this->assertSame(0, $c->refresh()->calloutsLeft());
        $this->refused('no_callouts', fn () => ContractVisits::book($this->buyer, $c->number, null, ['day' => '2026-12-30', 'slot' => '14-16', 'form_key' => (string) Str::uuid()]));
        $this->assertSame(2, ServiceBill::query()->count());
        // Only the visit brought a share of the price.
        $this->assertSame(50000, $c->refresh()->worked());
    }

    public function test_a_visit_that_falls_through_is_due_again(): void
    {
        $c = $this->running();
        $business = (string) $c->business_id;
        $no = $this->visitOf($c);
        Bookings::decline($business, $no->number, $this->asProvider(), 'busy');
        $this->assertSame([ServiceBooking::CANCELLED, 'contract'], [$no->refresh()->state, $no->close_reason]);
        $this->assertSame([ContractVisit::DUE, null], [$c->visits()->first()->state, $c->visits()->first()->booking_id]);

        $mine = $this->visitOf($c, '2026-12-29');
        Contracts::accept($business, $c->number, $this->asProvider());
        $this->refused('visit_waits', fn () => Contracts::end((string) $c->getKey(), 'buyer', 'বাসা বদলাচ্ছি', $this->buyer));
        Bookings::cancel($this->buyer, $mine->number);
        $this->assertSame(ContractVisit::DUE, $c->visits()->first()->state);

        // A call-out that did not happen is not used up.
        $call = ContractVisits::book($this->buyer, $c->number, null, ['day' => '2026-12-29', 'slot' => '14-16', 'form_key' => (string) Str::uuid()]);
        $this->assertSame(0, $c->refresh()->calloutsLeft());
        Bookings::cancel($this->buyer, $call->number);
        $this->assertSame(1, $c->refresh()->calloutsLeft());
    }

    public function test_the_clock_reminds_and_a_missed_visit_can_be_made_later(): void
    {
        $c = $this->running();
        $this->nobody();
        $this->assertSame(0, Contracts::run()['visits']);
        $this->refused('too_early', fn () => $this->skipFirst($c));
        // January: the visit of December did not happen.
        $this->travelTo('2027-01-02 04:00:00');
        $this->assertSame(1, Contracts::run()['visits']);
        $this->assertSame(0, Contracts::run()['visits']);
        $this->assertSame(ContractVisit::MISSED, $c->visits()->first()->state);
        $told = fn () => $this->heard($this->buyer, 'service.for_buyer');
        $before = $told();
        $this->doneVisit($this->visitOf($c, '2027-01-04'));
        $this->assertSame(ContractVisit::DONE, $c->visits()->first()->state);
        // March: the second one is due, once.
        $this->nobody();
        $this->travelTo('2027-03-01 04:00:00');
        $this->assertSame(1, Contracts::run()['visits']);
        $this->assertSame(0, Contracts::run()['visits']);
        $this->assertGreaterThan($before, $told());
        // The last thirty days, once.
        $this->travelTo('2027-12-01 04:00:00');
        $this->assertSame([1, 0], [Contracts::run()['ending'], Contracts::run()['ending']]);
        $this->travelTo('2027-12-28 04:00:00');
        $this->assertSame(1, Contracts::run()['ended']);
        $this->assertSame(3, $c->refresh()->visits()->where('state', ContractVisit::MISSED)->count());
    }

    public function test_another_term_shows_what_changed(): void
    {
        $plan = $this->package();
        $c = $this->running($plan);
        $this->refused('renewed', fn () => Contracts::renew($this->buyer, $c->number, 200000, (string) Str::uuid()));
        $this->travelTo('2027-12-10 04:00:00');
        $plan->forceFill(['price_paisa' => 220000, 'visits' => 3])->save();
        $this->assertSame(['price' => [200000, 220000], 'visits' => [4, 3]], Contracts::difference($c, $plan->refresh()));
        $this->refused('moved', fn () => Contracts::renew($this->buyer, $c->number, 200000, (string) Str::uuid()));
        $new = Contracts::renew($this->buyer, $c->number, 220000, (string) Str::uuid());
        $this->refused('renewed', fn () => Contracts::renew($this->buyer, $c->number, 220000, (string) Str::uuid()));
        $new = Contracts::accept((string) $c->business_id, $new->number, $this->asProvider())->refresh();
        // The old one ends on 26 December; the new one follows it without a gap.
        $this->assertSame(['2027-12-26', '2027-12-27', '2028-12-26', 3], [$c->ends_on->toDateString(), $new->starts_on->toDateString(), $new->ends_on->toDateString(), $new->visits()->count()]);
        $this->assertSame(['বসার ঘর, দেড় টন'], $new->units->pluck('name')->all());
    }

    public function test_an_account_that_goes_leaves_no_name(): void
    {
        $c = $this->running(null, ['words' => 'কুকুর আছে']);
        $asked = $this->wanted(ServicePlan::query()->withoutGlobalScope('business')->first());
        Contracts::forget((string) $this->buyer->getKey(), 'মুছে ফেলা');
        $c->refresh();
        $this->assertSame([ServiceContract::CANCELLED, 'মুছে ফেলা', '', null, 'মুছে ফেলা', ServiceContract::CANCELLED], [$c->state, $c->buyer_name, $c->address, $c->words, $c->units->first()->name, $asked->refresh()->state]);
    }

    private function skipFirst(ServiceContract $c): void
    {
        ContractVisits::book($this->buyer, $c->number, (string) $c->visits()->where('no', 2)->value('id'), ['day' => '2026-12-29', 'slot' => '11-13', 'form_key' => (string) Str::uuid()]);
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (ContractException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('service_contracts.', $e->userMessage());
        }
    }

    /** Batch 50: the provider wrote the area under a former name of the upazila. */
    public function test_an_area_under_a_former_name_still_counts(): void
    {
        $tree = $this->locationTree();
        $plan = $this->package();
        $tree['savar']->update(['name_bn' => 'সাভার মহানগর']);
        $this->assertSame('সাভার মহানগর', $this->wanted($plan, ['upazila' => 'সাভার মহানগর'])->upazila);
    }
}
