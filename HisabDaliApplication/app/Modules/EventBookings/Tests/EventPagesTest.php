<?php

namespace App\Modules\EventBookings\Tests;

use App\Models\User;
use App\Modules\EventBookings\Database\Seeders\CateringDemoSeeder;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventBookings\Support\EventSettings;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\EventMoney\Support\EventRules;
use App\Modules\Home\Tests\Ids;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M68.01, M68.03 The pages: from the question of the telephone to the bill, in both languages, and nothing on them that a person may not see. Added by hand (batch 40). */
class EventPagesTest extends TestCase
{
    use EventSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvents();
    }

    /** Opens, and no word of these pages is missing. */
    private function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])event_(bookings|money)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/(href|action|src|for|id|name|formaction)="[^"]*"/', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    /** @param array<string, mixed> $more @return array<string, mixed> as the page sends it */
    private function sent(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->hasan->id, 'title' => 'মেয়ের বিয়ে', 'occasion' => 'wedding', 'wants' => ['hall', 'food'], 'hall_id' => (string) $this->ground->id, 'shift_id' => (string) $this->night->id, 'event_on' => '2027-02-12', 'guests' => '২০০',
            'packages' => [['package_id' => (string) $this->menu->id, 'rate' => '']], 'extras' => [['name' => 'জেনারেটর', 'unit' => 'fixed', 'qty' => '১', 'rate' => '৫,০০০']]];
    }

    public function test_from_the_question_to_the_bill(): void
    {
        $this->clean($this->get(route('panel.event_bookings.index', ['day' => '2027-02-12', 'guests' => '৩৫০'])))->assertSee('৩০০ জনের জায়গা, অতিথি বেশি', false)->assertDontSee('সর্বোচ্চ');
        $this->clean($this->get(route('panel.event_bookings.create', ['day' => '2027-02-12', 'hall' => (string) $this->ground->id, 'shift' => (string) $this->night->id, 'party' => (string) $this->hasan->id])))->assertSee('2027-02-12');

        $sent = $this->sent(['paid' => '১০,০০০']);
        $this->post(route('panel.event_bookings.store'), $sent)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.event_bookings.store'), $sent)->assertRedirect();
        $booking = EventBooking::query()->sole();
        $this->assertSame([13500000, 200], [$booking->total_paisa, $booking->guests]);
        $this->assertSame(1000000, EventMoney::figures($booking)['paid']);

        $page = $this->clean($this->get(route('panel.event_bookings.show', $booking)))->assertSee('DC বা UNO-র অনুমতি')->assertSee('কাচ্চি বিরিয়ানি');
        $page->assertDontSee('555111')->assertDontSee('৫৫৫১১১');
        // Taken: the same place is refused on the form, with the words.
        $this->from(route('panel.event_bookings.create'))->post(route('panel.event_bookings.store'), $this->sent())->assertRedirect(route('panel.event_bookings.create'))->assertSessionHasErrors('event_on');

        // First it says what changes, then it is saved.
        $line = $booking->lines->last();
        $change = array_diff_key($this->sent(['guests' => '২৫০', 'packages' => [], 'extras' => [], 'reason' => 'মেহমান বাড়ল', 'lines' => [(string) $line->id => ['name' => 'জেনারেটর', 'qty' => '২', 'rate' => '৫০০০']]]), ['form_key' => 1]);
        $this->clean($this->put(route('panel.event_bookings.update', $booking), $change))->assertSee('রাখলে যা বদলাবে')->assertSee('১,৬৫,০০০');
        $this->assertSame(200, $booking->fresh()->guests);
        // Refused from the page of what would change: back to the form, with what was typed.
        $this->from(route('panel.event_bookings.show', $booking))->put(route('panel.event_bookings.update', $booking), ['guests' => '৪০০'] + $change + ['sure' => '1'])->assertRedirect(route('panel.event_bookings.edit', $booking))->assertSessionHasErrors('fits');
        $this->from(route('panel.event_bookings.show', $booking))->put(route('panel.event_bookings.update', $booking), ['title' => ''] + $change)->assertRedirect(route('panel.event_bookings.edit', $booking))->assertSessionHasErrors('title');
        $this->put(route('panel.event_bookings.update', $booking), $change + ['sure' => '1'])->assertRedirect(route('panel.event_bookings.show', $booking));
        $this->assertSame([250, 16500000], [$booking->fresh()->guests, $booking->fresh()->total_paisa]);
        $this->clean($this->get(route('panel.event_bookings.show', $booking)))->assertSee('মেহমান বাড়ল');

        $this->post(route('panel.event_money.pay', $booking), ['form_key' => (string) Str::uuid(), 'paid' => '৫৫,০০০', 'account_id' => $this->cash])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.event_money.bill', $booking)))->assertSee('হয়ে গেলে বিল করুন');
        $this->clock('2027-02-13 09:00');
        $this->clean($this->get(route('panel.event_money.bill', $booking)))->assertSee('2027-02-12');
        $this->post(route('panel.event_money.bill.save', $booking), ['form_key' => (string) Str::uuid(), 'billed_on' => '2027-02-13'])->assertSessionHasNoErrors()->assertRedirect(route('panel.event_bookings.show', $booking));
        $this->assertSame(EventBooking::DONE, $booking->fresh()->state);
        $this->assertSame(10000000, SalesBook::receivable((string) $this->centre->id, (string) $this->hasan->id));
        $this->clean($this->get(route('panel.event_bookings.show', $booking)));
        $this->post(route('panel.event_money.unbill', $booking), ['form_key' => (string) Str::uuid(), 'reason' => 'ভুল হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(EventBooking::BOOKED, $booking->fresh()->state);
    }

    public function test_held_booked_and_called_off_on_the_pages(): void
    {
        $this->from(route('panel.event_bookings.create'))->post(route('panel.event_bookings.store'), $this->sent(['hold' => '1']))->assertSessionHasErrors('held_until');
        $this->post(route('panel.event_bookings.store'), $this->sent(['hold' => '1', 'held_until' => '2027-01-03']))->assertSessionHasNoErrors();
        $booking = EventBooking::query()->sole();
        $this->clean($this->get(route('panel.event_bookings.show', $booking)))->assertSee('০৩-০১-২০২৭');
        $this->clean($this->get(route('panel.event_bookings.edit', $booking)));
        $this->post(route('panel.event_bookings.book', $booking))->assertRedirect();
        $this->assertSame(EventBooking::BOOKED, $booking->fresh()->state);

        // The rules: both boxes of a row, and one day only once.
        $bad = ['advance_type' => 'percent', 'advance_value' => '', 'cancel' => [['days' => '৩০', 'percent' => ''], ['days' => '10', 'percent' => '5'], ['days' => '10', 'percent' => '6']]];
        $this->from(route('panel.event_money.rules'))->put(route('panel.event_money.rules.save'), $bad)->assertSessionHasErrors(['advance_value', 'cancel.0.days', 'cancel.2.days']);
        $this->put(route('panel.event_money.rules.save'), ['advance_type' => '', 'advance_value' => '১৫০'])->assertSessionHasErrors('advance_type'); // batch 41
        $this->put(route('panel.event_money.rules.save'), ['advance_type' => 'percent', 'advance_value' => '৩০', 'rest' => 'before', 'rest_days' => '৭', 'cancel' => [['days' => '০', 'percent' => '৫০'], ['days' => '৩০', 'percent' => '১০', 'words' => '']], 'move' => 'একবার বদলানো যায়'])->assertSessionHasNoErrors();
        $this->assertSame([30, 0], array_column(EventRules::of($this->centre->fresh())['cancel'], 'days'));
        $this->clean($this->get(route('panel.event_money.rules')))->assertSee('একবার বদলানো যায়');
        // Booked before there were rules: they are not his.
        $this->assertSame([], $booking->fresh()->rules['cancel']);

        EventMoney::take($booking, ['form_key' => (string) Str::uuid(), 'amount' => '20000'], $this->by);
        $this->clean($this->get(route('panel.event_money.cancel', $booking)))->assertSee('কোনো নিয়ম লেখা নেই');
        $this->from(route('panel.event_money.cancel', $booking))->post(route('panel.event_money.cancel.save', $booking), ['form_key' => (string) Str::uuid(), 'keep' => '৫,০০০', 'back' => '১০,০০০'])->assertSessionHasErrors('reason');
        $this->post(route('panel.event_money.cancel.save', $booking), ['form_key' => (string) Str::uuid(), 'keep' => '৫,০০০', 'back' => '১০,০০০', 'reason' => 'তারিখ মেলেনি'])->assertSessionHasNoErrors();
        $this->assertSame(-500000, $this->owed());
        $this->clean($this->get(route('panel.event_bookings.show', $booking)))->assertSee('তারিখ মেলেনি');
        $this->post(route('panel.event_money.settle', $booking), ['form_key' => (string) Str::uuid(), 'back' => '৫,০০০'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->owed());
    }

    public function test_every_page_in_english_and_in_print(): void
    {
        EventRules::save($this->centre, ['advance_type' => 'amount', 'advance_value' => '5000', 'rest' => 'day', 'rest_days' => null, 'cancel' => [['days' => 0, 'percent' => '25', 'words' => null]], 'move' => null]);
        EventSettings::setShut($this->centre, '2027-02-14', 'Cleaning');
        $out = $this->booking(['hall_id' => null, 'place' => 'Big field', 'starts_at' => '19:00', 'ends_at' => '23:30', 'note' => 'Near the road', 'discount_type' => 'amount', 'discount_value' => '500']);
        EventMoney::take($out, ['form_key' => (string) Str::uuid(), 'amount' => '3000'], $this->by);
        $this->booking(['event_on' => '2027-02-13', 'hold' => true, 'held_until' => '2027-01-02']);
        $done = $this->booking(['event_on' => '2026-12-20']);
        EventMoney::bill($done, ['form_key' => (string) Str::uuid()], $this->by);
        $off = $this->booking(['event_on' => '2027-02-16']);
        EventMoney::take($off, ['form_key' => (string) Str::uuid(), 'amount' => '4000'], $this->by);

        foreach (['bn', 'en'] as $locale) {
            $this->owner->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);
            $this->clean($this->get(route('panel.event_bookings.index', ['month' => '2027-02', 'day' => '2027-02-14'])))->assertSee('Cleaning');
            $this->clean($this->get(route('panel.event_bookings.index', ['month' => '2027-02', 'hall' => (string) $this->upper->id])));
            $this->clean($this->get(route('panel.event_bookings.create', ['hall' => 'outside', 'q' => 'হাসান'])));
            $this->clean($this->get(route('panel.event_bookings.settings')))->assertSee('Cleaning');

            foreach (['coming', 'past', 'held', 'done', 'cancelled'] as $tab) {
                $this->clean($this->get(route('panel.event_bookings.list', ['tab' => $tab])));
            }

            $this->clean($this->get(route('panel.event_bookings.list', ['q' => '০১৭১১৫৫৫১১১'])))->assertSee('মেয়ের বিয়ে');

            foreach (['all', 'advance', 'week', 'late', 'back'] as $tab) {
                $this->clean($this->get(route('panel.event_money.index', ['tab' => $tab])));
            }

            foreach (['month', 'occasion', 'hall'] as $by) {
                $this->clean($this->get(route('panel.event_money.report', ['by' => $by, 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2027-03-01'])));
            }

            foreach ([$out, $done, $off] as $one) {
                $this->clean($this->get(route('panel.event_bookings.show', $one)));
                $this->clean($this->get(route('panel.event_bookings.sheet', $one)))->assertDontSee('555111');
                $this->clean($this->get(route('panel.event_bookings.kitchen', $one)))->assertDontSee('555111');
            }

            $this->clean($this->get(route('panel.event_bookings.edit', $out)))->assertSee('Big field');
            $this->clean($this->get(route('panel.event_money.cancel', $off)));
            $this->clean($this->get(route('panel.event_money.rules')));
            $this->clean($this->get(route('panel.home')))->assertSee($locale === 'en' ? 'Events today and coming' : 'আজকের ও সামনের অনুষ্ঠান');
        }

        $this->get(route('panel.event_money.report', ['by' => 'month', 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2027-03-01', 'export' => 'csv']))->assertOk();
    }

    public function test_without_the_money_key_there_is_no_sum_anywhere(): void
    {
        $booking = $this->booking(['hall_rate_paisa' => 3141500, 'extras' => [['name' => 'মাইক', 'unit' => 'fixed', 'qty' => 1, 'rate_paisa' => 271800]], 'discount_type' => 'amount', 'discount_value' => '1618']);
        EventMoney::take($booking, ['form_key' => (string) Str::uuid(), 'amount' => '14142'], $this->by);
        Bookings::change($booking, ['guests' => 210, 'own_price' => true, 'sees' => true], $this->by);
        $sums = ['31,415', '৩১,৪১৫', '31415', '2,718', '২,৭১৮', '2718', '1,618', '১,৬১৮', '1618', '14,142', '১৪,১৪২', '৳'];
        $this->only(['service.events.booking.view', 'service.events.booking.manage']);

        foreach ([route('panel.event_bookings.show', $booking), route('panel.event_bookings.edit', $booking), route('panel.event_bookings.create'), route('panel.event_bookings.list'), route('panel.event_bookings.index', ['month' => '2027-02']), route('panel.event_bookings.kitchen', $booking)] as $url) {
            $page = Ids::without($this->clean($this->get($url))->getContent());

            foreach ($sums as $sum) {
                $this->assertStringNotContainsString($sum, $page);
            }
        }

        $sent = array_diff_key($this->sent(['guests' => '250', 'packages' => [], 'extras' => [], 'discount_value' => '50000', 'hall_rate' => '1']), ['form_key' => 1]);
        $page = Ids::without($this->clean($this->put(route('panel.event_bookings.update', $booking), $sent))->getContent());

        foreach ($sums as $sum) {
            $this->assertStringNotContainsString($sum, $page);
        }

        $before = $booking->fresh();
        $this->put(route('panel.event_bookings.update', $booking), $sent + ['sure' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $after = $booking->fresh();
        // Guests are changed, prices and the discount stay.
        $this->assertSame([250, $before->discount_paisa, $before->total_paisa + 40 * 50000], [$after->guests, $after->discount_paisa, $after->total_paisa]);

        foreach (['sheet'] as $name) {
            $this->get(route('panel.event_bookings.'.$name, $booking))->assertForbidden();
        }

        foreach (['panel.event_money.index', 'panel.event_money.report', 'panel.event_money.rules'] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        $this->post(route('panel.event_money.pay', $booking), ['form_key' => (string) Str::uuid(), 'paid' => '10'])->assertForbidden();
        $this->post(route('panel.event_money.bill.save', $booking), ['form_key' => (string) Str::uuid()])->assertForbidden();
        // Money on the form of who may not take any is not taken.
        $this->post(route('panel.event_bookings.store'), $this->sent(['event_on' => '2027-02-20', 'paid' => '100', 'extras' => []]))->assertSessionHasNoErrors();
        $this->assertSame(-1414200, $this->owed());
    }

    public function test_who_only_looks_changes_nothing_and_others_see_nothing(): void
    {
        $booking = $this->booking();
        $this->only(['service.events.booking.view']);
        $this->clean($this->get(route('panel.event_bookings.show', $booking)));
        $this->get(route('panel.event_bookings.create'))->assertForbidden();
        $this->post(route('panel.event_bookings.store'), $this->sent())->assertForbidden();
        $this->post(route('panel.event_bookings.release', $booking), ['reason' => 'লাগবে না'])->assertForbidden();
        $this->post(route('panel.event_bookings.shut'), ['day' => '2027-02-01'])->assertForbidden();

        $this->only(['service.events.booking.view', 'service.events.money.view', 'service.events.money.take']);
        $this->clean($this->get(route('panel.event_bookings.show', $booking)))->assertSee('১,৩০,০০০')->assertDontSee(route('panel.event_money.cancel', $booking));
        $this->post(route('panel.event_money.pay', $booking), ['form_key' => (string) Str::uuid(), 'paid' => '100'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.event_money.cancel.save', $booking), ['form_key' => (string) Str::uuid(), 'reason' => 'না'])->assertForbidden();

        // Another business.
        $this->freshAccess();
        $this->signInOwner('catering');
        DB::table('business_modules')->where('module', 'M68')->update(['enabled' => true]);
        $this->freshAccess();
        $this->get(route('panel.event_bookings.show', $booking))->assertNotFound();
        $this->put(route('panel.event_bookings.update', $booking), $this->sent())->assertNotFound();
        $this->get(route('panel.event_money.cancel', $booking))->assertNotFound();
    }

    public function test_settings_and_shut_days(): void
    {
        $this->put(route('panel.event_bookings.settings.save'), ['outside_most' => '২', 'remind_days' => '৩'])->assertSessionHasNoErrors();
        $this->assertSame([2, 3], array_values(array_intersect_key(EventSettings::of($this->centre->fresh()), ['outside_most' => 1, 'remind_days' => 1])));
        $this->put(route('panel.event_bookings.settings.save'), ['outside_most' => '', 'remind_days' => '৩'])->assertSessionHasNoErrors();
        $this->assertNull(EventSettings::of($this->centre->fresh())['outside_most']);
        $this->post(route('panel.event_bookings.shut'), ['day' => '2027-02-01', 'words' => ''])->assertSessionHasNoErrors();
        $this->assertSame('বন্ধ', EventSettings::shut($this->centre->fresh(), '2027-02-01'));
        $this->post(route('panel.event_bookings.shut'), ['day' => '2027-02-01', 'open' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(EventSettings::shut($this->centre->fresh(), '2027-02-01'));
    }

    public function test_the_demo_twice(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(CateringDemoSeeder::class);
        $this->seed(CateringDemoSeeder::class);
        $demo = CateringDemoSeeder::business();
        $all = Bookings::query($demo)->get();
        $this->assertEqualsCanonicalizing(['held', 'booked', 'done', 'cancelled'], $all->pluck('state')->all());
        $this->assertGreaterThan(0, EventMoney::figures($all->firstWhere('state', 'cancelled'))['kept']);
        $this->assertSame([], DB::table('party_roles')->join('parties', 'parties.id', '=', 'party_roles.party_id')->where('parties.business_id', $demo->id)->where('role_key', 'worker')->pluck('party_id')->all());

        // After a rollback of these tables and a new run nothing fails and no paper is written twice.
        $papers = DB::table('vouchers')->where('business_id', $demo->id)->count();
        $this->assertGreaterThan(0, $papers);
        DB::table('event_bookings')->where('business_id', $demo->id)->delete();
        $this->seed(CateringDemoSeeder::class);
        $this->assertSame($papers, DB::table('vouchers')->where('business_id', $demo->id)->count());
    }
}
