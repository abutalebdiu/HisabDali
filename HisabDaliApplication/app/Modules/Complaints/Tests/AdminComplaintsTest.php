<?php

namespace App\Modules\Complaints\Tests;

use App\Models\AuditLog;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Models\ComplaintPhoto;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ComplaintSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M20.01 HisabDali's side: the queue, taking one, answering, the decision, opening again, time limits, permissions. Added by hand (batch 15). */
class AdminComplaintsTest extends TestCase
{
    use ComplaintTestSetup, RefreshDatabase;

    public function test_support_takes_answers_and_decides(): void
    {
        $row = Complaints::askHelp($this->complaint(), (string) $this->buyer->id);
        $admin = $this->signInAdmin(['support']);
        $this->get(route('admin.complaints.index'))->assertOk()->assertSee($row->number)->assertDontSee('০১৭১২৩৪৫৬৭৮')->assertDontSee('01712345678');
        $this->get(route('admin.complaints.index', ['q' => '১২৩৪৫৬৭৮']))->assertOk()->assertSee($row->number);
        $this->get(route('admin.complaints.index', ['q' => $row->order->number, 'kind' => 'damaged']))->assertOk()->assertSee('খোঁজার সাথে কিছু মেলেনি।');

        $this->post(route('admin.complaints.take', $row->number))->assertSessionHas('success');
        $this->get(route('admin.complaints.index', ['status' => 'mine']))->assertOk()->assertSee($row->number);
        $this->get(route('admin.complaints.show', $row->number))->assertOk()->assertSee('মসুর চেয়ে খেসারি পেয়েছি')->assertDontSee('01712345678')->assertDontSee('কলেজ রোড');

        // To the seller, to the buyer, and a note neither of them sees.
        $this->post(route('admin.complaints.write', $row->number), ['asks' => 'seller', 'body' => 'কোন বস্তা থেকে দিয়েছেন?'])->assertSessionHasNoErrors();
        $this->assertSame(Complaint::SELLER, $row->refresh()->waits_on);
        $this->post(route('admin.complaints.write', $row->number), ['asks' => 'buyer', 'body' => 'প্যাকেটের ছবি দিন'])->assertSessionHasNoErrors();
        $this->assertSame(Complaint::BUYER, $row->refresh()->waits_on);
        $this->post(route('admin.complaints.write', $row->number), ['asks' => 'note', 'body' => 'বিক্রেতার আগেও এমন হয়েছে', 'photos' => [$this->picture()]])->assertSessionHasNoErrors();
        $this->assertSame(Complaint::BUYER, $row->refresh()->waits_on);
        $this->post(route('admin.complaints.write', $row->number), ['asks' => 'all', 'body' => 'সবাইকে বলছি'])->assertSessionHasErrors('asks');
        $note = (string) ComplaintPhoto::query()->value('id');
        $this->get(route('admin.complaints.show', $row->number))->assertOk()->assertSee('বিক্রেতার আগেও এমন হয়েছে');
        $this->get(route('admin.complaints.photo', [$row->number, $note]))->assertOk();

        $this->asSeller();
        $this->get(route('panel.complaints.show', $row->number))->assertOk()->assertSee('কোন বস্তা থেকে দিয়েছেন?')->assertDontSee('বিক্রেতার আগেও এমন হয়েছে')->assertDontSee($note);
        $this->get(route('panel.complaints.photo', [$row->number, $note]))->assertNotFound();
        $this->asBuyer($this->buyer);
        $this->get(route('complaints.show', $row->number))->assertOk()->assertSee('প্যাকেটের ছবি দিন')->assertDontSee('বিক্রেতার আগেও এমন হয়েছে')->assertDontSee($note);
        $this->get(route('complaints.photo', [$row->number, $note]))->assertNotFound();

        // The decision ends it; both read it, no money and no goods move.
        $this->post(route('admin.complaints.decide', $row->number), ['result' => 'seller_puts_right'])->assertSessionHasErrors('note');
        $this->post(route('admin.complaints.decide', $row->number), ['result' => 'pay_back', 'note' => 'টাকা ফেরত'])->assertSessionHasErrors('result');
        $this->post(route('admin.complaints.decide', $row->number), ['result' => 'seller_puts_right', 'note' => 'বিক্রেতা কাল ঠিক ডাল দেবেন'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([Complaint::DECIDED, Complaint::SUPPORT, 'seller_puts_right', (string) $admin->id], [$row->refresh()->state, $row->closed_by, $row->result, (string) $row->taken_by]);
        $this->post(route('admin.complaints.decide', $row->number), ['result' => 'other', 'note' => 'আবার বলছি'])->assertSessionHas('error');
        $this->get(route('complaints.show', $row->number))->assertOk()->assertSee('বিক্রেতা কাল ঠিক ডাল দেবেন');
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'commerce.complaint.decided')->count());

        // An admin may open it again at any time.
        $this->travel(60)->days();
        $this->signInAdmin(['support']);
        $this->post(route('admin.complaints.reopen', $row->number), ['body' => 'বিক্রেতা কথা রাখেননি'])->assertSessionHas('success');
        $this->assertSame([Complaint::OPEN, null], [$row->refresh()->state, $row->result]);
    }

    public function test_who_may_do_what(): void
    {
        $row = $this->complaint();
        $this->signInAdmin(['content']);
        $this->get(route('admin.complaints.index'))->assertForbidden();
        $this->post(route('admin.complaints.take', $row->number))->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.complaints.settings'))->assertOk();
        $this->put(route('admin.complaints.settings.save'), [])->assertForbidden();
        $this->visitor();
        auth('admin')->logout();
        $this->get(route('admin.complaints.show', $row->number))->assertRedirect();
    }

    public function test_the_time_limits_take_bangla_digits(): void
    {
        $this->signInAdmin();
        $values = ['due_hours' => '৪৮', 'seller_hours' => '১২', 'silent_days' => '৫', 'reopen_days' => '৩', 'after_days' => '২০', 'max_open' => '৪'];
        $this->put(route('admin.complaints.settings.save'), array_replace($values, ['seller_hours' => '৪৯']))->assertSessionHasErrors('seller_hours');
        $this->put(route('admin.complaints.settings.save'), array_replace($values, ['due_hours' => '০']))->assertSessionHasErrors('due_hours');
        $this->put(route('admin.complaints.settings.save'), $values)->assertSessionHasNoErrors();
        ComplaintSettings::fake(null);
        $this->assertSame([48, 12, 5, 3, 20, 4], [ComplaintSettings::get('due_hours'), ComplaintSettings::get('seller_hours'), ComplaintSettings::get('silent_days'), ComplaintSettings::get('reopen_days'), ComplaintSettings::get('after_days'), ComplaintSettings::get('max_open')]);
        $this->get(route('admin.complaints.settings'))->assertOk()->assertSee('৪৮');
        $row = $this->complaint();
        $this->assertEqualsWithDelta(48 * 3600, $row->opened_at->diffInSeconds($row->due_by), 2);
    }
}
