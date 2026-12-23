<?php

namespace App\Modules\ServiceWarranty\Tests;

use App\Models\User;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ServiceComplaints;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBoard\Support\BoardActs;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceJobs\Support\Quotes;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceWarranty\Models\WarrantyClaim;
use App\Modules\ServiceWarranty\Models\WarrantyPhoto;
use App\Modules\ServiceWarranty\Support\Claims;
use App\Modules\ServiceWarranty\Support\Visits;
use App\Modules\ServiceWarranty\Support\Warranty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.13 "আবার আসুন": until when, the free visit, a no, no answer, not coming, and what goes to HisabDali. Added by hand (batch 24). */
class ClaimsTest extends TestCase
{
    use RefreshDatabase, WarrantyTestSetup;

    private function refused(string $word, callable $do): void
    {
        try {
            $do();
            $this->fail($word.' was expected');
        } catch (BookingException $e) {
            $this->assertSame('service_warranty.errors.'.$word, $e->reason);
            $this->assertNotSame($e->reason, $e->userMessage());
        }
    }

    public function test_the_warranty_runs_from_the_end_of_the_work(): void
    {
        $this->assertNull(Warranty::until($this->booking(['day' => '2026-12-30'])));
        $b = $this->job('done');
        $this->assertSame('2027-01-04 12:00', Warranty::until($b)->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'));
        $this->assertFalse(Visits::isFree($b));
        $b->forceFill(['result' => 'visit_only'])->save();
        $this->assertNull(Warranty::until($b));
        $b->forceFill(['result' => 'work', 'warranty_days' => 0])->save();
        $this->assertNull(Warranty::until($b));
        $this->refused('none', fn () => $this->claim($b));
    }

    public function test_a_free_visit_is_a_job_of_its_own_that_costs_nobody_anything(): void
    {
        $this->rules(['commission_on' => 1, 'commission_percent' => 10, 'buyer_fee_on' => 1, 'buyer_fee_paisa' => 2000, 'job_fee_on' => 1, 'job_fee_paisa' => 3000]);
        $b = $this->job('done');
        $ledger = SellerLedgerEntry::query()->count();
        $this->assertGreaterThan(0, $ledger);
        $this->at('2026-12-29 10:00');
        $claim = $this->claim($b, files: [$this->picture()]);
        $this->assertSame([WarrantyClaim::ASKED, 1, '2026-12-30 10:00'], [$claim->state, $claim->no, $claim->answer_by->setTimezone('Asia/Dhaka')->format('Y-m-d H:i')]);
        $this->assertSame(1, $this->title($this->cool->business->owner_id, __('service_warranty.notice.provider.asked.title', [], 'bn')));

        $visit = $this->accept($claim);
        $this->assertTrue(Visits::isFree($visit));
        $this->assertSame([ServiceBooking::CONFIRMED, (string) $b->getKey(), 0, 0, 0, 0], [$visit->state, (string) $visit->parent_id, $visit->visit_paisa, $visit->term('commission_bp'), $visit->term('buyer_fee_paisa'), $visit->term('job_fee_paisa')]);
        $this->assertNotSame($b->number, $visit->number);
        // Twice the same button: one visit.
        $this->assertSame($visit->number, $this->accept($claim)->number);
        $this->assertSame(1, $this->title($this->buyer->id, __('service_warranty.notice.buyer.visit.title', [], 'bn')));
        // It counts neither for the bookings a buyer may have ahead, nor for the jobs of the provider.
        $this->assertSame(0, Bookings::openOf((string) $this->buyer->id)->count());
        $jobs = $this->cool->refresh()->jobs_done;

        $visit = $this->visited($visit);
        $this->assertSame([ServiceBooking::DONE, 'work', $jobs], [$visit->state, $visit->result, $this->cool->refresh()->jobs_done]);
        $bill = ServiceBill::query()->where('service_booking_id', $visit->getKey())->sole();
        $this->assertSame([0, ServiceBill::PAID, 0, 0, 0, 0], [$bill->total_paisa, $bill->state, $bill->commission_paisa, $bill->vat_paisa, $bill->service_fee_paisa, $bill->job_fee_paisa]);
        $this->assertSame($ledger, SellerLedgerEntry::query()->count());
        $this->assertSame('visit_done', $claim->refresh()->visit->state === 'done' ? 'visit_done' : 'no');
    }

    public function test_after_the_repair_the_longer_of_what_was_left_and_seven_days_counts(): void
    {
        $b = $this->job('done');
        $this->at('2027-01-03 12:00');
        $visit = $this->visited($this->accept($this->claim($b), '2027-01-05'));
        $end = fn (ServiceBooking $x) => Warranty::until($x)->setTimezone('Asia/Dhaka')->format('Y-m-d H:i');
        // One day was left: seven from the end of the visit. The visit and the first work have one warranty.
        $this->assertSame(['2027-01-12 10:00', '2027-01-12 10:00'], [$end($b->refresh()), $end($visit)]);
        $this->assertSame('2027-01-12 10:00', ServiceComplaints::until($b)->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'));

        $this->at('2026-12-27 08:00');
        $long = $this->job('done');
        $long->forceFill(['warranty_days' => 30])->save();
        $this->at('2026-12-30 12:00');
        $visit = $this->visited($this->accept($this->claim($long), '2027-01-01'));
        // 28 days were left on the day it was asked: they are not lost by waiting.
        $this->assertSame([28, '2027-01-29 10:00'], [$visit->warranty_days, $end($long->refresh())]);
    }

    public function test_only_what_the_buyer_agrees_to_is_on_the_bill_of_a_free_visit(): void
    {
        $this->rules(['commission_on' => 1, 'commission_percent' => 10]);
        $visit = $this->accept($this->claim($this->job('done')));
        [$id, $by] = [(string) $this->cool->business_id, $this->cool->business->owner];
        $this->at('2026-12-30 08:30');
        Jobs::depart($id, $visit->number, $by);
        $this->at('2026-12-30 09:10');
        Jobs::start($id, $visit->number, $by, ['why' => 'no_code']);
        $quote = Quotes::send($id, $visit->number, $by, [['kind' => 'part', 'name' => 'নতুন মোটর', 'qty' => '1', 'unit_paisa' => 150000]], null, (string) Str::uuid());
        Quotes::approve($this->buyer, $visit->number, (string) $quote->getKey());
        Jobs::finish($id, $visit->number, $by, ['why' => 'no_code']);
        $bill = ServiceBill::query()->where('service_booking_id', $visit->getKey())->sole();
        $this->assertSame([150000, 150000, 0, ServiceBill::DUE], [$bill->total_paisa, $bill->parts_paisa, $bill->commission_paisa, $bill->state]);
    }

    public function test_one_question_at_a_time_and_three_for_a_job(): void
    {
        $b = $this->job('done');
        $key = (string) Str::uuid();
        $first = Claims::ask($this->buyer, $b->number, 'আবার পানি পড়ছে', [], $key);
        $this->assertSame((string) $first->id, (string) Claims::ask($this->buyer, $b->number, 'আবার পানি পড়ছে', [], $key)->id);
        $this->refused('waits', fn () => $this->claim($b));
        // Taken back does not count.
        Claims::takeBack($this->buyer, (string) $first->id);
        Claims::takeBack($this->buyer, (string) $first->id);
        $this->assertSame(WarrantyClaim::TAKEN_BACK, $first->refresh()->state);

        foreach (['2026-12-30', '2026-12-31', '2027-01-01'] as $day) {
            $visit = $this->accept($this->claim($b), $day);
            $this->refused('visit_waits', fn () => $this->claim($b));
            $this->visited($visit);
        }

        $this->refused('many', fn () => $this->claim($b));
        $this->at('2027-02-01 10:00');
        $this->refused('over', fn () => $this->claim($b));
    }

    public function test_a_no_becomes_a_complaint_that_waits_on_hisabdali_with_the_pictures(): void
    {
        $b = $this->job('done');
        $claim = $this->claim($b, files: [$this->picture(), $this->picture()]);
        Claims::refuse((string) $this->cool->business_id, (string) $claim->id, $this->cool->business->owner, 'other_problem', 'এটা অন্য পাইপ');
        $claim->refresh();
        $c = $claim->complaint;
        $this->assertSame([WarrantyClaim::REFUSED, 'other_problem'], [$claim->state, $claim->reason]);
        $this->assertSame([Complaint::WARRANTY, Complaint::SUPPORT, Complaint::BUYER, 48], [$c->kind, $c->waits_on, $c->by_side, (int) round($c->opened_at->diffInHours($c->due_by))]);
        $message = $c->messages()->with('photos')->sole();
        $this->assertStringContainsString('আবার পানি পড়ছে', $message->body);
        $this->assertStringContainsString('এটা অন্য পাইপ', $message->body);
        $this->assertCount(2, $message->photos);
        $this->assertEmpty(array_intersect($message->photos->pluck('path')->all(), WarrantyPhoto::query()->pluck('file_path')->all()));
        $message->photos->each(fn ($p) => $this->assertTrue(BookingPhotos::disk()->exists($p->path)));
        $this->refused('with_us', fn () => $this->claim($b));
        $this->assertSame(1, $this->title($this->buyer->id, __('service_warranty.notice.buyer.refused.title', [], 'bn')));

        // The provider thinks again while it is open: the visit is made and the complaint says so.
        $visit = $this->accept($claim);
        $this->assertSame([WarrantyClaim::VISIT, 2], [$claim->refresh()->state, $c->messages()->count()]);
        $this->assertTrue($c->refresh()->isOpen());
        $this->assertTrue(Visits::isFree($visit));
    }

    public function test_without_an_answer_in_a_day_hisabdali_looks_at_it(): void
    {
        $b = $this->job('done');
        $claim = $this->claim($b);
        $this->at('2026-12-29 11:59');
        $this->assertSame(0, Claims::run()['late']);
        $this->at('2026-12-29 12:00');
        $this->assertSame(1, Claims::run()['late']);
        $this->assertSame(0, Claims::run()['late']);
        $this->assertSame([WarrantyClaim::LATE, Complaint::SUPPORT], [$claim->refresh()->state, $claim->complaint->waits_on]);
        $this->refused('state', fn () => Claims::refuse((string) $this->cool->business_id, (string) $claim->id, $this->cool->business->owner, 'other', 'পরে লিখলাম'));
        // Past its two days it is marked late.
        $this->at('2026-12-31 12:01');
        Complaints::run();
        $this->assertTrue($claim->complaint->refresh()->isLate());
        $this->assertNotNull($claim->complaint->late_at);
        // Decided: no day can be given any more, but the buyer can ask once more while the warranty lasts.
        Complaints::decide($claim->complaint, 'provider_fault', 'সেবাদাতা উত্তর দেননি', (string) User::factory()->create()->id);
        $this->refused('state', fn () => $this->accept($claim->refresh(), '2027-01-02'));
        $this->assertNull(Claims::whyNot($b->refresh()));
    }

    public function test_whoever_promised_and_does_not_come_is_looked_at_and_nobody_else_is_picked(): void
    {
        $b = $this->job('done');
        $claim = $this->claim($b);
        $visit = $this->accept($claim);
        Bookings::callOff((string) $this->cool->business_id, $visit->number, $this->cool->business->owner, 'ill');
        $visit->refresh();
        $this->assertSame([ServiceBooking::CANCELLED, 'warranty', BookingAsk::CALLED_OFF], [$visit->state, $visit->close_reason, $visit->asks()->sole()->result]);
        $this->assertSame([WarrantyClaim::CALLED_OFF, 1], [$claim->refresh()->state, Complaint::query()->count()]);

        $this->assertStringContainsString(__('service_booking.reasons.ill', [], 'bn'), $claim->complaint->messages()->sole()->body);

        // A second promise, and nobody comes: it goes into the same complaint.
        $again = $this->accept($claim, '2026-12-30', '11-13');
        $this->at('2026-12-30 12:30');
        Jobs::noShow($this->buyer, $again->number);
        $this->assertSame([ServiceBooking::CANCELLED, BookingAsk::NO_SHOW], [$again->refresh()->state, $again->asks()->sole()->result]);
        $this->assertSame([WarrantyClaim::CALLED_OFF, 1, 3], [$claim->refresh()->state, Complaint::query()->count(), $claim->complaint->messages()->count()]);
        $this->assertFalse(BoardActs::mayOpen($this->accept($claim, '2026-12-31')));
    }

    public function test_the_buyer_cancels_a_visit_or_is_not_at_home_and_can_ask_again(): void
    {
        $b = $this->job('done');
        $this->rules(['cancel_fee_on' => 1, 'cancel_paisa' => 10000, 'cancel_free_hours' => 24]);
        $visit = $this->accept($this->claim($b), '2026-12-29');
        $this->at('2026-12-29 08:30');
        // Never a charge.
        Bookings::cancel($this->buyer, $visit->number, 'plans', 0);
        $this->assertSame([ServiceBooking::CANCELLED, 0], [$visit->refresh()->state, ServiceBill::query()->where('kind', ServiceBill::CANCEL)->count()]);
        $this->assertNull(Claims::whyNot($b));
        $visit = $this->accept($this->claim($b), '2026-12-29', '14-16');
        $this->at('2026-12-29 14:10');
        [$id, $by] = [(string) $this->cool->business_id, $this->cool->business->owner];
        Jobs::depart($id, $visit->number, $by);
        Jobs::absent($id, $visit->number, $by, 'nobody_home');
        $this->assertNull(Claims::whyNot($b));
        $this->assertSame(0, Complaint::query()->count());
    }

    public function test_the_day_has_to_fit(): void
    {
        $b = $this->job('done');
        $claim = $this->claim($b);
        $this->refused('time', fn () => $this->accept($claim, '2026-12-30', '03-04'));
        $this->refused('time', fn () => $this->accept($claim, '2026-12-27'));
        $this->refused('too_soon', fn () => $this->accept($claim, '2026-12-28', '11-13'));
        $this->refused('too_far', fn () => $this->accept($claim, '2027-01-05'));
        $other = $this->booking(['day' => '2026-12-30', 'slot' => '09-11']);
        $this->refused('full', fn () => $this->accept($claim));
        $this->assertSame(ServiceBooking::REQUESTED, $other->state);
        // The visit takes its place in the slot like any job.
        $visit = $this->accept($claim, '2026-12-30', '11-13');
        $this->assertSame('11-13', $visit->slot);
        $this->assertFalse(Availability::isFree($this->cool, '2026-12-30', '11-13'));
    }

    public function test_a_provider_that_is_gone_goes_to_hisabdali_at_once(): void
    {
        $b = $this->job('done');
        $this->cool->business->forceFill(['status' => 'suspended'])->save();
        $claim = $this->claim($b);
        $this->assertSame([WarrantyClaim::GONE, Complaint::SUPPORT], [$claim->state, $claim->complaint->waits_on]);
    }

    public function test_an_open_complaint_of_the_buyer_takes_it_in(): void
    {
        $b = $this->job('done');
        $claim = $this->claim($b);
        $own = Complaints::openForService($b, 'bad_work', 'কাজ ভালো হয়নি', [], (string) $this->buyer->id);
        Claims::refuse((string) $this->cool->business_id, (string) $claim->id, $this->cool->business->owner, 'all_right', 'ফোনে জেনেছি ঠিক আছে');
        $this->assertSame([(string) $own->id, 1], [(string) $claim->refresh()->complaint_id, Complaint::query()->count()]);
        $this->assertSame(Complaint::SUPPORT, $own->refresh()->waits_on);
    }
}
