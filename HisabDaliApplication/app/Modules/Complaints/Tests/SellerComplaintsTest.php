<?php

namespace App\Modules\Complaints\Tests;

use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Models\ComplaintPhoto;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ComplaintSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M20.01 The seller answers complaints about their own orders, and the job that keeps the times. Added by hand (batch 15). */
class SellerComplaintsTest extends TestCase
{
    use ComplaintTestSetup, RefreshDatabase;

    public function test_the_seller_reads_and_answers(): void
    {
        $row = $this->complaint();
        $this->asSeller();
        $this->get(route('panel.complaints.index'))->assertOk()->assertSee($row->number)->assertSee('ভুল পণ্য দিয়েছে');
        $this->get(route('panel.complaints.index', ['q' => 'নেই এমন নম্বর']))->assertOk()->assertSee('খোঁজার সাথে কিছু মেলেনি।');
        $this->get(route('panel.seller_orders.show', $row->seller_order_id))->assertOk()->assertSee('এই অর্ডারে অভিযোগ আছে')->assertSee($row->number);
        $this->get(route('panel.complaints.show', $row->number))->assertOk()->assertSee('মসুর চেয়ে খেসারি পেয়েছি')->assertDontSee('কলেজ রোড');

        $this->post(route('panel.complaints.write', $row->number), ['body' => 'দুঃখিত, বদলে দিচ্ছি', 'photos' => [$this->picture()]])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(Complaint::BUYER, $row->refresh()->waits_on);
        $this->assertSame(1, $this->heard((string) $this->buyer->id, 'complaint.for_buyer'));
        $this->get(route('panel.complaints.photo', [$row->number, ComplaintPhoto::query()->value('id')]))->assertOk();

        // The buyer answers: the seller's turn again.
        $this->asBuyer($this->buyer);
        $this->get(route('complaints.show', $row->number))->assertOk()->assertSee('দুঃখিত, বদলে দিচ্ছি');
        $this->post(route('complaints.write', $row->number), ['body' => 'কবে আসবে?'])->assertSessionHasNoErrors();
        $this->assertSame(Complaint::SELLER, $row->refresh()->waits_on);

        Complaints::solve($row, (string) $this->buyer->id);
        $this->asSeller();
        $this->post(route('panel.complaints.write', $row->number), ['body' => 'আরেকটা কথা'])->assertSessionHasErrors();
        $this->get(route('panel.complaints.index', ['status' => 'closed']))->assertOk()->assertSee($row->number);
        $this->assertSame(3, $row->messages()->where('action', '!=', 'solved')->count());
    }

    public function test_another_business_never_sees_it(): void
    {
        $row = $this->complaint(['photos' => [$this->picture()]]);
        $this->seller();
        $this->get(route('panel.complaints.index'))->assertOk()->assertDontSee($row->number);
        $this->get(route('panel.complaints.show', $row->number))->assertNotFound();
        $this->post(route('panel.complaints.write', $row->number), ['body' => 'আমি অন্য দোকান'])->assertNotFound();
        $this->get(route('panel.complaints.photo', [$row->number, ComplaintPhoto::query()->value('id')]))->assertNotFound();
        $this->assertSame(1, $row->messages()->count());
    }

    public function test_who_may_answer(): void
    {
        $row = $this->complaint();
        $this->visitor();
        $this->signInStaff($this->business, 'data_entry');
        $this->post(route('panel.complaints.write', $row->number), ['body' => 'কর্মচারীর উত্তর'])->assertSessionHasNoErrors();
        $this->visitor();
        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.complaints.write', $row->number), ['body' => 'শুধু দেখি'])->assertForbidden();
        $this->assertSame(2, $row->messages()->count());
    }

    public function test_once_hisabdali_looks_at_it_the_sellers_words_go_there(): void
    {
        $row = Complaints::askHelp($this->complaint(), (string) $this->buyer->id);
        $this->asSeller();
        $this->get(route('panel.complaints.show', $row->number))->assertOk()->assertSee('HisabDali এখন এটা দেখছে।');
        $this->post(route('panel.complaints.write', $row->number), ['body' => 'আমি ঠিক জিনিস দিয়েছি'])->assertSessionHasNoErrors();
        $this->assertSame(Complaint::SUPPORT, $row->refresh()->waits_on);
    }

    public function test_the_job_passes_on_marks_late_and_closes_silent_ones(): void
    {
        $admin = $this->signInAdmin(['support']);
        $row = $this->complaint();
        $none = ['passed_on' => 0, 'late' => 0, 'silent' => 0];
        $this->assertSame($none, Complaints::run());

        // The seller has 24 hours.
        $this->travel(25)->hours();
        $this->assertSame(['passed_on' => 1] + $none, Complaints::run());
        $this->assertSame([Complaint::SUPPORT, 'passed_on'], [$row->refresh()->waits_on, $row->messages()->reorder()->orderByDesc('message_no')->value('action')]);
        $this->assertSame($none, Complaints::run());

        // 72 hours in all, told once.
        $this->travel(48)->hours();
        $this->assertSame(array_replace($none, ['late' => 1]), Complaints::run());
        $this->assertNotNull($row->refresh()->late_at);
        $this->assertSame($none, Complaints::run());
        $this->assertSame(2, $this->heard((string) $admin->id, 'complaint.for_support'));

        // The buyer is asked and silent for a week.
        Complaints::write($row, Complaint::SUPPORT, 'কোন চাল পেয়েছেন?', [], (string) $admin->id, Complaint::BUYER);
        $this->travel(6)->days();
        $this->assertSame($none, Complaints::run());
        $this->travel(2)->days();
        $this->assertSame(1, Complaints::run()['silent']);
        $this->assertSame([Complaint::SOLVED, Complaint::SYSTEM], [$row->refresh()->state, $row->closed_by]);
        $this->assertFalse(Complaints::holds($row->order));
        $this->assertSame($none, Complaints::run());
    }

    public function test_the_buyers_extra_lines_do_not_give_the_seller_more_time(): void
    {
        ComplaintSettings::fake(['seller_hours' => 10]);
        $row = $this->complaint();
        $this->travel(9)->hours();
        Complaints::write($row, Complaint::BUYER, 'কেউ আছেন?', [], (string) $this->buyer->id);
        $this->travel(2)->hours();
        $this->assertSame(1, Complaints::run()['passed_on']);
    }
}
