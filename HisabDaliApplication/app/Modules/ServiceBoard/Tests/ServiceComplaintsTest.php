<?php

namespace App\Modules\ServiceBoard\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ServiceComplaints;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M81.15 Complaints about a service, of the buyer and of the provider: who, when, what each side sees, HisabDali's decision in words, the clock. Added by hand (batch 23). */
class ServiceComplaintsTest extends TestCase
{
    use BoardTestSetup, RefreshDatabase;

    public function test_a_buyer_complains_and_the_provider_answers(): void
    {
        $b = $this->booking();
        $this->asBuyer()->complain($b)->assertSessionHasErrors('body');
        $this->get(route('services.booking', $b->number))->assertOk()->assertDontSee(route('services.booking.complaint', $b->number));

        Bookings::confirm((string) $this->cool->business_id, $b->number, $this->cool->business->owner);
        $this->bringTo($b->refresh(), 'done');
        $this->asBuyer();
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(route('services.booking.complaint', $b->number))->assertSee('সমস্যা হলে জানান')->assertDontSee('tel:999', false);
        $this->complain($b, ['kind' => 'wrong'])->assertSessionHasErrors('kind');
        $this->complain($b, ['kind' => 'bad_work', 'body' => ''])->assertSessionHasErrors('body');
        $row = $this->complaint($b, ['photos' => [$this->picture()]]);
        $this->assertSame([Complaint::OPEN, Complaint::SELLER, Complaint::BUYER, (string) $this->cool->business_id, (string) $b->id, (string) $this->buyer->id], [$row->state, $row->waits_on, $row->by_side, (string) $row->business_id, (string) $row->service_booking_id, (string) $row->user_id]);
        $this->assertEqualsWithDelta(48 * 3600, $row->opened_at->diffInSeconds($row->due_by), 2);
        $this->assertSame(1, $this->heard($this->cool->business->owner, 'complaint.for_provider'));
        $this->assertSame(0, $this->heard($this->cool->business->owner, 'complaint.for_seller'));
        $this->complain($b)->assertSessionHasErrors('body');
        $this->assertSame(1, Complaint::query()->count());
        $this->get(route('complaints.show', $row->number))->assertOk()->assertSee('সেবাদাতার উত্তরের অপেক্ষা')->assertSee($b->number)->assertDontSee('বিক্রেতা')->assertDontSee('disputes');
        $this->get(route('complaints.index'))->assertOk()->assertSee('কাজ ভালো হয়নি');
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee($row->number)->assertDontSee('name="kind"', false);

        // The provider has no shop (M15 off) and still has the page, without the buyer's number.
        $this->asProvider();
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.complaints.index'));
        $this->get(route('panel.complaints.index'))->assertOk()->assertSee($row->number)->assertSee($b->number)->assertDontSee('বিক্রেতা');
        $this->get(route('panel.complaints.index', ['q' => $b->number]))->assertOk()->assertSee($row->number);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee($row->number);
        $this->get(route('panel.complaints.show', $row->number))->assertOk()->assertSee('পানি এখনো পড়ছে')->assertDontSee('5667788')->assertDontSee('৬৬৭৭৮৮')->assertDontSee('৭৭৮৮')->assertDontSee('বিক্রেতা');
        $photo = (string) $row->messages()->first()->photos()->value('id');
        $this->get(route('panel.complaints.photo', [$row->number, $photo]))->assertOk();
        $this->post(route('panel.complaints.solve', $row->number))->assertSessionHasErrors('body');
        $this->post(route('panel.complaints.write', $row->number), ['body' => 'কাল আবার আসব'])->assertSessionHasNoErrors();
        $this->assertSame(Complaint::BUYER, $row->refresh()->waits_on);
        $this->assertSame(1, $this->heard($this->buyer, 'complaint.for_buyer'));

        // Another provider, another buyer: nothing.
        $this->asProvider($this->cold);
        $this->get(route('panel.complaints.index'))->assertOk()->assertDontSee($row->number);
        $this->get(route('panel.complaints.show', $row->number))->assertNotFound();
        $this->asBuyer(User::factory()->create());
        $this->get(route('complaints.show', $row->number))->assertNotFound();
        $this->complain($b)->assertNotFound();

        $this->asBuyer();
        $this->post(route('complaints.solve', $row->number))->assertSessionHasNoErrors();
        $this->assertSame([Complaint::SOLVED, Complaint::BUYER], [$row->refresh()->state, $row->closed_by]);
        $this->post(route('complaints.reopen', $row->number), ['body' => 'আবার পানি পড়ছে'])->assertSessionHasNoErrors();
        $this->assertSame([Complaint::OPEN, Complaint::SUPPORT], [$row->refresh()->state, $row->waits_on]);
        $this->assertEqualsWithDelta(48 * 3600, now()->diffInSeconds($row->due_by), 5);
    }

    public function test_until_when_one_can_complain(): void
    {
        $b = $this->bringTo($this->confirmed(), 'done');
        $b->forceFill(['warranty_days' => 3])->save();
        $this->travel(6)->days();
        $this->assertNull(ServiceComplaints::whyNot($b, ServiceComplaints::ask($b), Complaint::BUYER));
        $this->travel(2)->days();
        $this->asBuyer()->complain($b)->assertSessionHasErrors('body');
        $this->get(route('services.booking', $b->number))->assertOk()->assertDontSee(route('services.booking.complaint', $b->number));

        // A longer warranty gives longer.
        $b->forceFill(['warranty_days' => 30])->save();
        $this->complain($b)->assertSessionHasNoErrors();
        $this->assertSame(1, Complaint::query()->count());
    }

    public function test_the_one_who_never_came_and_the_next_one(): void
    {
        $b = $this->confirmed();
        Bookings::callOff((string) $this->cool->business_id, $b->number, $this->cool->business->owner, 'ill');
        $first = $this->complaint($b, ['kind' => 'no_show']);
        $this->assertSame((string) $this->cool->business_id, (string) $first->business_id);
        Bookings::pick($this->buyer, $b->number, $this->cold->slug, '2026-12-28', '11-13');
        // Only asked, not confirmed: nothing to complain of yet.
        $this->complain($b, ['provider' => (string) $this->cold->business_id])->assertSessionHasErrors('body');
        Bookings::confirm((string) $this->cold->business_id, $b->number, $this->cold->business->owner);

        // Money of the new one is not held for what the old one did.
        $this->assertFalse(Complaints::holdsService((string) $b->id));
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee($first->number)->assertSee(route('services.booking.complaint', $b->number));
        $second = $this->complaint($b, ['kind' => 'came_late', 'provider' => (string) $this->cold->business_id]);
        $this->assertSame([(string) $this->cold->business_id, true], [(string) $second->business_id, Complaints::holdsService((string) $b->id)]);
        $this->asProvider();
        $this->get(route('panel.complaints.show', $second->number))->assertNotFound();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee($first->number)->assertDontSee($second->number);
        Complaints::solve($second, (string) $this->buyer->id);
        $this->assertFalse(Complaints::holdsService((string) $b->id));
    }

    public function test_a_provider_writes_about_a_buyer(): void
    {
        $b = $this->booking();
        $send = fn (array $over = []) => $this->post(route('panel.service_bookings.complaint', $b->number), array_replace(['kind' => 'not_paid', 'body' => 'কাজের পরে টাকা দেননি'], $over));
        $admin = $this->signInAdmin(['support']);
        $this->asProvider();
        $send()->assertSessionHasErrors('body');
        Bookings::confirm((string) $this->cool->business_id, $b->number, $this->cool->business->owner);
        $this->bringTo($b->refresh(), 'done');
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(route('panel.service_bookings.complaint', $b->number));
        $send(['kind' => 'bad_work'])->assertSessionHasErrors('kind');
        $send()->assertSessionHasNoErrors();
        $row = Complaint::query()->sole();
        $this->assertSame([Complaint::SELLER, Complaint::SUPPORT, false], [$row->by_side, $row->waits_on, Complaints::holdsService((string) $b->id)]);
        $this->assertSame([1, 1], [$this->heard($admin, 'complaint.for_support'), $this->heard($this->buyer, 'complaint.for_buyer')]);
        $send()->assertSessionHasErrors('body');
        $this->get(route('panel.complaints.show', $row->number))->assertOk()->assertSee('ক্রেতা টাকা দেননি')->assertDontSee('৭৭৮৮');

        // The buyer reads it, writes their side, cannot close it, and can still complain themselves.
        $this->asBuyer();
        $this->get(route('complaints.show', $row->number))->assertOk()->assertSee('কাজের পরে টাকা দেননি')->assertSee('আপনার কথাও নিচে লিখুন')->assertDontSee(route('complaints.solve', $row->number));
        $this->post(route('complaints.solve', $row->number))->assertSessionHasErrors('body');
        $this->post(route('complaints.write', $row->number), ['body' => 'হাতে হাতে দিয়েছি'])->assertSessionHasNoErrors();
        $this->complaint($b);
        $this->assertSame(2, Complaint::query()->where('state', Complaint::OPEN)->count());

        // Asked by HisabDali and silent: it does not end for that, HisabDali looks again. The provider who is silent ends their own.
        $this->travelTo(now()->addMinute());
        Complaints::write($row->refresh(), Complaint::SUPPORT, 'রসিদ আছে?', [], (string) $admin->id, Complaint::BUYER);
        $this->travel(25)->hours();
        Complaints::run();
        $this->assertSame(Complaint::SUPPORT, $row->refresh()->waits_on);
        Complaints::write($row, Complaint::SUPPORT, 'কোন দিন?', [], (string) $admin->id, Complaint::SELLER);
        $this->travel(8)->days();
        Complaints::run();
        $this->assertSame([Complaint::SOLVED, Complaint::SYSTEM], [$row->refresh()->state, $row->closed_by]);
        $this->asProvider();
        $this->post(route('panel.complaints.reopen', $row->number), ['body' => 'এখনো টাকা পাইনি'])->assertSessionHasNoErrors();
        $this->post(route('panel.complaints.solve', $row->number))->assertSessionHasNoErrors();
        $this->assertSame([Complaint::SOLVED, Complaint::SELLER], [$row->refresh()->state, $row->closed_by]);
        $this->post(route('panel.complaints.write', $row->number), ['body' => 'আর কিছু না'])->assertSessionHasErrors('body');
    }

    public function test_hisabdali_decides_in_words(): void
    {
        $row = $this->complaint($b = $this->bringTo($this->confirmed(), 'done'));
        $this->travel(25)->hours();
        $this->assertSame(1, Complaints::run()['passed_on']);
        $this->travel(24)->hours();
        $this->assertSame(1, Complaints::run()['late']);
        $this->signInAdmin(['support']);
        $this->get(route('admin.complaints.index', ['about' => 'service', 'status' => 'late']))->assertOk()->assertSee($row->number)->assertSee($b->number);
        $this->get(route('admin.complaints.index', ['about' => 'order']))->assertOk()->assertDontSee($row->number);
        $this->get(route('admin.complaints.index', ['kind' => 'bad_work', 'q' => $b->number]))->assertOk()->assertSee($row->number);
        $this->get(route('admin.complaints.show', $row->number))->assertOk()->assertSee('সেবাদাতাকে, তাঁর উত্তর চাই')->assertSee(route('admin.service_board.show', $b->number))->assertDontSee('5667788')->assertDontSee('কলেজ রোড')->assertDontSee('value="by_return"', false);
        $this->post(route('admin.complaints.decide', $row->number), ['result' => 'by_return', 'note' => 'ফেরত হবে'])->assertSessionHasErrors('result');
        $this->post(route('admin.complaints.decide', $row->number), ['result' => 'provider_fault', 'note' => 'কাজ ঠিকমতো হয়নি'])->assertSessionHasNoErrors();
        $this->assertSame([Complaint::DECIDED, 'provider_fault', false], [$row->refresh()->state, $row->result, Complaints::holdsService((string) $b->id)]);
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'commerce.complaint.decided')->count());
        $this->asProvider();
        $this->get(route('panel.complaints.show', $row->number))->assertOk()->assertSee('সেবাদাতার দোষ পাওয়া গেছে')->assertSee('কাজ ঠিকমতো হয়নি');
    }

    public function test_the_hours_of_the_admin_count_for_services_only(): void
    {
        $this->rules(['complaint_hours' => 10]);
        $row = $this->complaint($this->bringTo($this->confirmed(), 'done'));
        $this->assertEqualsWithDelta(10 * 3600, $row->opened_at->diffInSeconds($row->due_by), 2);
        $this->assertSame([5, 72, 24], [Complaints::answerHours(true), Complaints::dueHours(false), Complaints::answerHours(false)]);
        $this->travel(6)->hours();
        $this->assertSame(1, Complaints::run()['passed_on']);
    }

    public function test_danger_line_only_while_somebody_is_there(): void
    {
        $b = $this->confirmed();
        $this->asBuyer();
        $page = fn () => $this->get(route('services.booking', $b->number))->assertOk();
        $page()->assertDontSee('tel:999', false);
        $this->bringTo($b, ServiceBooking::ON_THE_WAY);
        $page()->assertSee('tel:999', false)->assertSee('৯৯৯');
        $this->bringTo($b, 'started');
        $page()->assertSee('tel:999', false);
        $this->bringTo($b, 'done');
        $page()->assertDontSee('tel:999', false);
    }

    public function test_who_in_the_business_may(): void
    {
        $row = $this->complaint($this->bringTo($this->confirmed(), 'done'));
        $this->freshAccess();
        $this->signInStaff($this->cool->business, 'viewer');
        $this->post(route('panel.complaints.write', $row->number), ['body' => 'শুধু দেখি'])->assertForbidden();
        $this->asProvider();
        $this->cool->business->modules()->where('module', 'M81')->update(['enabled' => false]);
        $this->freshAccess();
        $this->asProvider();
        $this->get(route('panel.complaints.show', $row->number))->assertRedirect(route('panel.home'));
        $this->post(route('panel.service_bookings.complaint', $row->booking->number), ['kind' => 'not_paid', 'body' => 'টাকা দেননি'])->assertRedirect(route('panel.home'));
    }

    public function test_every_page_in_english(): void
    {
        app()->setLocale('en');
        $b = $this->bringTo($this->confirmed(), 'started');
        $row = $this->complaint($b);
        $this->buyer->forceFill(['locale' => 'en'])->save();
        $pages = [route('services.booking', $b->number), route('complaints.show', $row->number), route('complaints.index')];
        $see = function (array $urls): void {
            foreach ($urls as $url) {
                $html = strip_tags((string) $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent());
                $this->assertDoesNotMatchRegularExpression('/\b(service_board|service_booking|complaint_service|complaint)\.[a-z_]+/', $html);
            }
        };
        $this->asBuyer();
        $see($pages);
        $this->asProvider()->forceFill(['locale' => 'en'])->save();
        Complaints::openByProvider($b, (string) $this->cool->business_id, 'buyer_manner', 'They shouted at us', [], null);
        $see([route('panel.complaints.index'), route('panel.complaints.show', $row->number), route('panel.service_bookings.show', $b->number)]);
        $this->signInAdmin()->forceFill(['locale' => 'en'])->save();
        $see([route('admin.complaints.index', ['about' => 'service']), route('admin.complaints.show', $row->number), route('admin.complaints.settings')]);
    }
}
