<?php

namespace App\Modules\Complaints\Tests;

use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Models\ComplaintPhoto;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** M20.01 The buyer complains about an order or something else, answers, asks for help, says it is settled, opens it again. Added by hand (batch 15). */
class BuyerComplaintsTest extends TestCase
{
    use ComplaintTestSetup, RefreshDatabase;

    public function test_a_buyer_complains_about_one_sellers_part_with_photos(): void
    {
        $part = $this->bought();
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee('অভিযোগ করুন')->assertSee('২৪ ঘণ্টায়')->assertSee('৭২ ঘণ্টার');

        $this->complainAbout($part, ['photos' => [$this->picture(), $this->picture('two.png')]])->assertSessionHasNoErrors();
        $row = Complaint::query()->sole();
        $this->assertMatchesRegularExpression('/^CT-\d{2}-000001$/', $row->number);
        $this->assertSame([Complaint::OPEN, Complaint::SELLER, (string) $this->business->id, (string) $part->id, (string) $this->buyer->id], [$row->state, $row->waits_on, (string) $row->business_id, (string) $row->seller_order_id, (string) $row->user_id]);
        $this->assertEqualsWithDelta(72 * 3600, $row->opened_at->diffInSeconds($row->due_by), 2);
        $this->assertSame([2, 2], [ComplaintPhoto::query()->count(), $this->files()]);
        $this->assertTrue(Complaints::holds($part));

        $page = $this->get(route('complaints.show', $row->number))->assertOk()->assertSee($row->number)->assertSee('মসুর চেয়ে খেসারি পেয়েছি')->assertSee('ভুল পণ্য দিয়েছে');
        $page->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('complaints.photo', [$row->number, ComplaintPhoto::query()->value('id')]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('complaints.index'))->assertOk()->assertSee($row->number);
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee('অভিযোগ '.$row->number.' চলছে');

        // The seller hears it, the buyer does not hear of their own.
        $this->assertSame([1, 0], [$this->heard($this->ownerId, 'complaint.for_seller'), $this->heard((string) $this->buyer->id, 'complaint.for_buyer')]);
    }

    public function test_a_visitor_complains_in_the_browser_the_order_was_placed_in_and_nobody_else_sees_it(): void
    {
        $this->visitor();
        $this->add('1');
        $part = $this->place(160)->parts()->sole();
        $this->complainAbout($part, ['kind' => 'not_come', 'body' => 'এখনো কিছু আসেনি'])->assertSessionHasNoErrors();
        $row = Complaint::query()->sole();
        $this->assertNull($row->user_id);
        $this->get(route('complaints.show', $row->number))->assertOk();
        $this->post(route('complaints.write', $row->number), ['body' => 'কেউ ফোনও ধরে না'])->assertSessionHasNoErrors();
        $this->assertSame(2, $row->messages()->count());

        session()->flush();
        $this->get(route('complaints.show', $row->number))->assertNotFound();
        $this->post(route('complaints.write', $row->number), ['body' => 'আমি অন্য মানুষ'])->assertNotFound();
        $this->asBuyer();
        $this->get(route('complaints.show', $row->number))->assertNotFound();
        $this->get(route('complaints.show', 'CT-26-999999'))->assertNotFound();
        $this->complainAbout($part)->assertNotFound();
        $this->assertSame(1, Complaint::query()->count());
    }

    public function test_photos_are_only_for_the_people_of_the_complaint_and_a_bad_file_is_refused(): void
    {
        $row = $this->complaint(['photos' => [$this->picture()]]);
        $photo = (string) ComplaintPhoto::query()->value('id');
        $this->asBuyer();
        $this->get(route('complaints.photo', [$row->number, $photo]))->assertNotFound();
        $this->asBuyer($this->buyer);

        // Another complaint's address does not open it.
        $this->post(route('complaints.store'), ['kind' => 'fee', 'body' => 'বিলটা বুঝতে পারছি না'])->assertSessionHasNoErrors();
        $other = Complaint::query()->whereNull('seller_order_id')->sole();
        $this->get(route('complaints.photo', [$other->number, $photo]))->assertNotFound();

        $this->post(route('complaints.write', $row->number), ['body' => 'এই দেখুন ছবি', 'photos' => [UploadedFile::fake()->create('page.html', 5, 'text/html')]])->assertSessionHasErrors('photos.0');
        $this->post(route('complaints.write', $row->number), ['body' => 'এই দেখুন ছবি', 'photos' => array_fill(0, 4, $this->picture())])->assertSessionHasErrors('photos');
        $this->assertSame(1, $this->files());
    }

    public function test_what_is_refused(): void
    {
        $part = $this->bought();
        $this->complainAbout($part, ['kind' => 'fee'])->assertSessionHasErrors('kind');
        $this->complainAbout($part, ['body' => 'কম'])->assertSessionHasErrors('body');
        $this->complainAbout($part)->assertSessionHasNoErrors();
        $this->complainAbout($part)->assertSessionHasErrors(['order' => 'এই অর্ডার নিয়ে একটা অভিযোগ আগেই খোলা আছে।']);
        $this->assertSame(1, Complaint::query()->count());

        // Settled: a second one may come, until the order is over for too long.
        $this->post(route('complaints.solve', Complaint::query()->sole()->number))->assertSessionHasNoErrors();
        $this->assertFalse(Complaints::holds($part));
        SellerOrders::cancel($this->business, $part->refresh(), 'আর লাগবে না', (string) $this->buyer->id, 'buyer');
        $this->assertNull(Complaints::whyNot($part->refresh()));
        $this->travel(31)->days();
        $this->complainAbout($part)->assertSessionHasErrors(['order' => 'অর্ডার শেষ হওয়ার ৩০ দিন পর আর অভিযোগ করা যায় না।']);
    }

    public function test_one_about_something_else_goes_to_hisabdali_and_one_person_has_a_limit(): void
    {
        $admin = $this->signInAdmin(['support']);
        $content = $this->signInAdmin(['content']);
        ComplaintSettings::fake(['max_open' => 2]);
        $this->visitor();
        auth()->shouldUse('web');
        $this->post(route('complaints.store'), ['kind' => 'account', 'body' => 'লগইন করতে পারছি না'])->assertRedirect(route('login'));
        $this->asBuyer($this->buyer);
        $this->get(route('complaints.index'))->assertOk()->assertSee('আপনি এখনো কোনো অভিযোগ করেননি।');
        $this->post(route('complaints.store'), ['kind' => 'wrong', 'body' => 'এটা অর্ডারের ধরন'])->assertSessionHasErrors('kind');
        $this->post(route('complaints.store'), ['kind' => 'account', 'body' => 'লগইন করতে পারছি না'])->assertSessionHasNoErrors();
        $row = Complaint::query()->sole();
        $this->assertSame([Complaint::SUPPORT, null, null], [$row->waits_on, $row->business_id, $row->seller_order_id]);
        $this->assertSame([1, 0], [$this->heard((string) $admin->id, 'complaint.for_support'), $this->heard((string) $content->id, 'complaint.for_support')]);

        $this->post(route('complaints.store'), ['kind' => 'ad', 'body' => 'বিজ্ঞাপনটা মিথ্যা কথা'])->assertSessionHasNoErrors();
        $this->post(route('complaints.store'), ['kind' => 'shop', 'body' => 'দোকানটা ভুয়া মনে হয়'])->assertSessionHasErrors(['body' => 'আপনার ২ টা অভিযোগ এখনো খোলা। একটা মিটলে আরেকটা করতে পারবেন।']);
        $this->assertSame(2, Complaint::query()->count());
    }

    public function test_the_buyer_asks_hisabdali_says_it_is_settled_and_opens_it_again(): void
    {
        $admin = $this->signInAdmin(['operations']);
        $row = $this->complaint();
        $this->post(route('complaints.help', $row->number))->assertSessionHasNoErrors();
        $this->assertSame(Complaint::SUPPORT, $row->refresh()->waits_on);
        $this->post(route('complaints.help', $row->number));
        $this->assertSame([2, 1], [$row->messages()->count(), $this->heard((string) $admin->id, 'complaint.for_support')]);

        $this->post(route('complaints.solve', $row->number))->assertSessionHasNoErrors();
        $this->assertSame([Complaint::SOLVED, Complaint::BUYER, null], [$row->refresh()->state, $row->closed_by, $row->waits_on]);
        $this->post(route('complaints.write', $row->number), ['body' => 'আরেকটা কথা আছে'])->assertSessionHasErrors();
        $this->get(route('complaints.show', $row->number))->assertOk()->assertSee('আবার খুলুন');

        $this->travel(2)->days();
        $this->post(route('complaints.reopen', $row->number), ['body' => 'টাকা এখনো পাইনি'])->assertSessionHasNoErrors();
        $this->assertSame([Complaint::OPEN, Complaint::SUPPORT, 1, null], [$row->refresh()->state, $row->waits_on, $row->reopened, $row->closed_at]);
        $this->assertTrue($row->due_by->isFuture());
        $this->post(route('complaints.reopen', $row->number), ['body' => 'আরেকবার খুলি'])->assertSessionHasErrors();

        $this->post(route('complaints.solve', $row->number));
        $this->travel(8)->days();
        $this->get(route('complaints.show', $row->number))->assertOk()->assertDontSee('আবার খুলুন');
        $this->post(route('complaints.reopen', $row->number), ['body' => 'অনেক দিন পরে'])->assertSessionHasErrors();
        $this->assertSame(Complaint::SOLVED, $row->refresh()->state);
    }

    public function test_an_online_order_that_was_never_paid_has_nothing_to_complain_about(): void
    {
        $part = $this->bought();
        \Illuminate\Support\Facades\DB::table('seller_orders')->where('id', $part->id)->update(['payment_method' => 'bkash', 'paid_at' => null]);
        $this->complainAbout($part)->assertSessionHasErrors('order');
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertDontSee('অভিযোগ করুন');
        \Illuminate\Support\Facades\DB::table('seller_orders')->where('id', $part->id)->update(['paid_at' => now()]);
        $this->complainAbout($part)->assertSessionHasNoErrors();
    }

    public function test_an_older_one_cannot_be_opened_while_a_new_one_is_open(): void
    {
        $part = $this->bought();
        $this->complainAbout($part);
        $old = Complaint::query()->sole();
        $this->post(route('complaints.solve', $old->number));
        $this->complainAbout($part)->assertSessionHasNoErrors();
        $this->post(route('complaints.reopen', $old->number), ['body' => 'আগেরটাও খুলি'])->assertSessionHasErrors();
        $this->assertSame([Complaint::SOLVED, 2], [$old->refresh()->state, Complaint::query()->count()]);
    }

    public function test_the_pages_open_in_english(): void
    {
        $row = $this->complaint();
        $this->withSession(['locale' => 'en'])->get(route('complaints.show', $row->number))->assertOk()->assertSee(__('complaint.kinds.wrong', [], 'en'))->assertDontSee('ভুল পণ্য দিয়েছে');
        $this->withSession(['locale' => 'en'])->get(route('complaints.index'))->assertOk()->assertSee(__('complaint.mine', [], 'en'));
    }
}
