<?php

namespace App\Modules\ServiceBookings\Tests;

use App\Http\Middleware\ThrottleEachPage;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\AnswerTime;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceCatalog\Models\ServiceClosedArea;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Support\Site\Upazilas;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** M81.04 The booking form: what it shows, what it sends and what it refuses. Added by hand (batch 22). */
class BookServiceTest extends TestCase
{
    use BookingTestSetup, RefreshDatabase;

    public function test_a_buyer_sees_who_is_free_with_their_prices_and_books(): void
    {
        $page = $this->asBuyer()->get(route('services.book', ['slug' => $this->item->slug, 'provider' => $this->cold->slug, 'quantity' => '২', 'day' => '2026-12-28', 'slot' => '11-13']))->assertOk();
        $page->assertSeeInOrder(['কুল কেয়ার', 'ঠান্ডা ঘর'])->assertSee('৳১,০০০')->assertSee('৳১,২০০')->assertSee('value="'.$this->cold->slug.'" checked', false)->assertSee('সোমবার, ২৮-১২-২০২৬');
        $page->assertHeader('Cache-Control')->assertDontSee($this->cool->business->owner->localMobile())->assertDontSee('service_booking.');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));

        $this->send(['quantity' => '২', 'day' => '২০২৬-১২-২৮', 'seen' => [$this->cool->slug => '50000-x-100000'], 'photos' => [$this->picture(), $this->picture()]])->assertSessionHasNoErrors();
        $booking = ServiceBooking::query()->sole();
        $this->assertSame(['SB-261227-0001', 'requested', 2, 50000, 100000, '+8801755667788', '2026-12-28', '11-13', 'cash', 2], [$booking->number, $booking->state, $booking->quantity, $booking->unit_paisa, $booking->estimate_paisa, $booking->buyer_mobile, $booking->day->toDateString(), $booking->slot, $booking->payment, $booking->photos()->count()]);
        $this->assertSame(['2026-12-28 05:00', '2026-12-28 07:00', '2026-12-27 02:30'], [$booking->starts_at->format('Y-m-d H:i'), $booking->ends_at->format('Y-m-d H:i'), $booking->answer_by->format('Y-m-d H:i')]);
        $this->assertSame([BookingAsk::WAITING, 1], [$booking->asks()->sole()->result, $this->heard($this->cool->business->owner, 'service.for_provider')]);

        $this->get(route('services.booking', $booking->number))->assertOk()->assertSee('কুল কেয়ার')->assertSee('কলেজ রোড')->assertSee('৳৫০০.০০ × ২ = ৳১,০০০.০০')->assertDontSee($this->cool->business->owner->localMobile())->assertDontSee('service_booking.');
        $this->withSession(['locale' => 'en'])->get(route('services.booking', $booking->number))->assertOk()->assertSee('Waiting for')->assertDontSee('service_booking.');
        $this->get(route('account.bookings'))->assertOk()->assertSee('SB-261227-0001');
        $this->get(route('services.booking.photo', [$booking->number, $booking->photos()->first()->getKey()]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Nobody else finds it: another person, or a visitor.
        $this->asBuyer(User::factory()->create())->get(route('services.booking', $booking->number))->assertNotFound();
        $this->get(route('services.booking.photo', [$booking->number, $booking->photos()->first()->getKey()]))->assertNotFound();
        $this->post(route('services.booking.cancel', $booking->number))->assertNotFound();
        auth('web')->logout();
        $this->get(route('services.booking', $booking->number))->assertNotFound();
    }

    public function test_a_visitor_fills_it_in_logs_in_and_finds_everything_again(): void
    {
        $this->get(route('services.book', ['slug' => $this->item->slug, 'district' => 'dhaka', 'upazila' => 'সাভার']))->assertOk()->assertSee('কুল কেয়ার')->assertSee(__('service_booking.form.photos_later'))->assertDontSee('name="photos[]"', false);
        $this->buyer->forceFill(['password' => bcrypt('Secret-123')])->save();
        $this->send(['address' => 'রোড ৭, বাড়ি ৪৪, মিরপুর', 'slot' => '14-16'])->assertRedirect(route('login'));
        $this->assertSame(0, ServiceBooking::query()->count());
        $back = (string) session('url.intended');
        // Neither the address of the home nor a number stands in the address of a page.
        $this->assertStringNotContainsString('1755', $back);
        $this->assertStringNotContainsString(rawurlencode('মিরপুর'), $back);

        $this->post(route('login.store'), ['mobile' => '01755667788', 'password' => 'Secret-123'])->assertRedirect($back);
        $this->get($back)->assertOk()->assertSee('রোড ৭, বাড়ি ৪৪, মিরপুর')->assertSee('ঠান্ডা হয় না')->assertSee(__('service_booking.form.kept'))->assertSee('value="'.$this->cool->slug.'" checked', false)->assertSee('value="14-16" selected', false);
        $this->send(['slot' => '14-16'])->assertSessionHasNoErrors();
        $this->assertSame(1, ServiceBooking::query()->count());
        $this->get(route('services.book', $this->item->slug))->assertOk()->assertDontSee('রোড ৭, বাড়ি ৪৪')->assertDontSee(__('service_booking.form.kept'));
    }

    public function test_a_new_account_goes_back_to_the_booking(): void
    {
        $this->send(['mobile' => '01711000001'])->assertRedirect(route('login'));
        $back = (string) session('url.intended');
        Otp::$sent = [];
        $form = ['name' => 'রহিম উদ্দিন', 'mobile' => '01711000001', 'district' => 'dhaka', 'upazila' => 'সাভার', 'password' => 'dhan2026bd', 'password_confirmation' => 'dhan2026bd', 'consent' => '1', 'is_minor' => '0'];
        $this->post(route('register.code'), $form)->assertSessionHasNoErrors();
        $this->post(route('register.store'), $form + ['otp' => (string) end(Otp::$sent)['code']])->assertSessionHasNoErrors()->assertRedirect($back);
        $this->get($back)->assertOk()->assertSee('কলেজ রোড')->assertSee(__('service_booking.form.kept'));
        $this->send()->assertSessionHasNoErrors();
        $this->assertSame('+8801711000001', ServiceBooking::query()->sole()->user->mobile);
    }

    public function test_a_number_that_was_not_proved_is_proved_first(): void
    {
        $this->asBuyer(User::factory()->unverified()->create())->send()->assertRedirect(route('mobile.prove'));
        $this->assertSame(0, ServiceBooking::query()->count());
        $this->assertStringContainsString($this->item->slug, (string) session('url.intended'));
    }

    public function test_what_is_wrong_is_refused_and_the_other_answers_stay(): void
    {
        $this->asBuyer()->withoutMiddleware(ThrottleEachPage::class);
        foreach (['quantity' => ['0', '১১', 'দুই'], 'day' => ['2026-12-26', '2027-01-27', 'কাল'], 'slot' => ['10-12', ''], 'address' => ['ছোট'], 'mobile' => ['12345'], 'name' => ['৳৳'], 'payment' => ['card'], 'upazila' => ['নেই এমন'], 'option' => ['x', ''], 'provider' => ['']] as $field => $values) {
            foreach ($values as $value) {
                $this->send([$field => $value])->assertSessionHasErrors($field);
            }
        }
        $other = $this->serviceItem('test-fan', options: [['একটা', 'one']]);
        $this->send(['option' => (string) $other->options[0]->getKey()])->assertSessionHasErrors('option');
        $this->send(['problem' => str_repeat('ক', 501)])->assertSessionHasErrors('problem');
        $this->send(['photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('photos.0');
        $this->send(['photos' => array_fill(0, 6, $this->picture())])->assertSessionHasErrors('photos');
        $this->assertSame(0, ServiceBooking::query()->count());

        $answer = $this->send(['address' => 'x', 'problem' => 'পানি পড়ে']);
        $this->get($answer->headers->get('Location'))->assertOk()->assertSee('পানি পড়ে')->assertSee(__('service_booking.form.fix'))->assertSee('value="'.$this->cool->slug.'" checked', false);
        $this->get(route('services.book', 'no-such-service'))->assertNotFound();
        $this->post(route('services.book.store', 'no-such-service'), $this->fields())->assertNotFound();
    }

    public function test_a_provider_that_does_not_fit_or_is_not_free_is_refused(): void
    {
        $this->asBuyer();
        // Its "য়" is kept in one sign in the list: cleaned text would not be found there.
        $patiya = collect(Upazilas::of('chattogram'))->firstWhere(1, 'Patiya')[0];
        $far = $this->provider([[$this->item, [400, null]]], ['name' => 'চট্টগ্রাম কুলিং', 'district' => 'chattogram', 'upazila' => $patiya]);
        $seen = fn ($p, $v = '40000-x-40000') => ['provider' => $p->slug, 'seen' => [$p->slug => $v]];
        $this->send($seen($far))->assertSessionHasErrors(['provider' => __('service_booking.errors.provider_area')]);
        $this->send(['district' => 'chattogram', 'upazila' => $patiya, 'option' => (string) $this->item->options[1]->getKey()] + $seen($far))->assertSessionHasErrors(['provider' => __('service_booking.errors.provider_service')]);
        $this->send(['provider' => 'nobody'])->assertSessionHasErrors('provider');
        $this->cold->forceFill(['resting' => true])->save();
        $this->send($seen($this->cold))->assertSessionHasErrors(['provider' => __('service_booking.errors.provider_gone')]);

        $this->send(['district' => 'chattogram', 'upazila' => $patiya] + $seen($far))->assertSessionHasNoErrors();
        ServiceBooking::query()->delete();

        // The place is full, or the time too near.
        $this->booking(user: User::factory()->create());
        $this->send()->assertSessionHasErrors(['slot' => __('service_booking.errors.taken')]);
        $this->send(['day' => '2026-12-27', 'slot' => '09-11'])->assertSessionHasErrors('slot');
        $this->get(route('services.book', ['slug' => $this->item->slug, 'provider' => $this->cool->slug, 'day' => '2026-12-28', 'slot' => '11-13']))->assertOk()->assertSee(__('service_booking.form.busy', ['provider' => 'কুল কেয়ার']))->assertSee(__('service_booking.form.who_none', ['when' => BookingWords::when('2026-12-28', '11-13')]));

        // One's own shop.
        $this->asBuyer($this->cool->business->owner)->send(['slot' => '14-16'])->assertSessionHasErrors(['provider' => __('service_booking.errors.own')]);
        $this->assertSame(1, ServiceBooking::query()->count());
    }

    public function test_a_price_that_moved_is_told_first(): void
    {
        $this->asBuyer();
        Offers::save($this->cool, collect([$this->item]), [(string) $this->item->getKey() => ['on' => true, 'visit_paisa' => null, 'note' => null, 'prices' => [(string) $this->item->options[0]->getKey() => 55000]]]);
        $answer = $this->send()->assertSessionHasErrors(['provider' => __('service_booking.errors.price_moved', ['price' => '৳৫৫০.০০'])]);
        $this->assertSame(0, ServiceBooking::query()->count());
        $this->get($answer->headers->get('Location'))->assertOk()->assertSee('55000-x-55000')->assertSee('কলেজ রোড');
        $this->send(['seen' => []])->assertSessionHasErrors('provider');
        $this->send(['seen' => [$this->cool->slug => '55000-x-55000']])->assertSessionHasNoErrors();
        // Later changes leave the booking alone.
        Offers::save($this->cool, collect([$this->item]), [(string) $this->item->getKey() => ['on' => true, 'visit_paisa' => null, 'note' => null, 'prices' => [(string) $this->item->options[0]->getKey() => 99000]]]);
        $this->assertSame(55000, ServiceBooking::query()->sole()->unit_paisa);
    }

    public function test_pressing_twice_books_once_and_there_is_a_limit(): void
    {
        $this->asBuyer();
        $form = $this->fields(['photos' => [$this->picture()]]);
        $first = $this->post(route('services.book.store', $this->item->slug), $form)->headers->get('Location');
        $this->assertSame($first, $this->post(route('services.book.store', $this->item->slug), $form)->headers->get('Location'));
        $this->assertSame([1, 1], [ServiceBooking::query()->count(), count(BookingPhotos::disk()->allFiles('platform/service_bookings'))]);
        // The same key from somebody else opens nothing.
        $this->asBuyer($other = User::factory()->create())->post(route('services.book.store', $this->item->slug), $form)->assertSessionHasErrors('booking');

        config(['hisabdali.services.booking.open_per_person' => 2, 'hisabdali.services.booking.per_day' => 3]);
        $this->asBuyer()->send(['slot' => '14-16'])->assertSessionHasNoErrors();
        $this->send(['slot' => '16-18'])->assertSessionHasErrors(['booking' => __('service_booking.errors.many_open', ['count' => '২'])]);
        Bookings::cancel($this->buyer, 'SB-261227-0001');
        $this->send(['slot' => '16-18'])->assertSessionHasNoErrors();
        Bookings::cancel($this->buyer, 'SB-261227-0002');
        $this->send(['slot' => '18-20'])->assertSessionHasErrors(['booking' => __('service_booking.errors.many_today', ['count' => '৩'])]);
        $this->assertSame(0, ServiceBooking::query()->where('user_id', $other->getKey())->count());
    }

    public function test_a_shut_place_and_a_shut_service_take_no_booking(): void
    {
        $this->asBuyer();
        ServiceClosedArea::query()->forceCreate(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->get(route('services.book', $this->item->slug))->assertOk()->assertSee(__('service_booking.form.shut'))->assertDontSee('id="book"', false);
        $this->send()->assertSessionHasErrors(['district' => __('service_booking.errors.area_closed')]);
        ServiceClosedArea::query()->delete();
        $this->rules(['open' => 0]);
        $this->get(route('services.book', $this->item->slug))->assertOk()->assertSee(__('service_booking.form.closed'));
        $this->send()->assertSessionHasErrors(['booking' => __('service_booking.errors.closed')]);
        $this->rules([]);
        ServiceItem::query()->whereKey($this->item->getKey())->update(['is_active' => false]);
        $this->send()->assertNotFound();
        $this->assertSame(0, ServiceBooking::query()->count());
    }

    public function test_the_place_comes_from_the_account_or_a_saved_address(): void
    {
        $this->asBuyer()->get(route('services.book', $this->item->slug))->assertOk()->assertSee('কুল কেয়ার')->assertDontSee(__('service_booking.form.upazila_first'));
        $home = Addresses::create($this->buyer, ['label' => 'অফিস', 'district' => 'gazipur', 'upazila' => collect(Upazilas::of('gazipur'))->firstWhere(1, 'Kaliakair')[0], 'address_line' => 'প্লট ৯, চন্দ্রা']);
        $this->get(route('services.book', ['slug' => $this->item->slug, 'saved' => (string) $home->getKey()]))->assertOk()->assertSee(__('service_booking.form.who_nobody'))->assertSee('অফিস');
        $near = Addresses::create($this->buyer, ['label' => 'মায়ের বাসা', 'district' => 'dhaka', 'upazila' => 'ধামরাই', 'address_line' => 'থানা রোড, ধামরাই']);
        $this->get(route('services.book', ['slug' => $this->item->slug, 'saved' => (string) $near->getKey()]))->assertOk()->assertSee('থানা রোড, ধামরাই')->assertSee('কুল কেয়ার');
        $this->send(['address' => 'নতুন রোড ৫, বাসা ২', 'remember' => '1'])->assertSessionHasNoErrors();
        $this->assertCount(3, Addresses::of($this->buyer));
        // A visitor from nowhere picks the upazila first; what makes no sense in the address of the page is left out.
        auth('web')->logout();
        session()->flush();
        $this->withSession(['locale' => 'en'])->get(route('services.book', ['slug' => $this->item->slug, 'district' => 'mars', 'day' => '1999-01-01', 'slot' => 'x', 'quantity' => '-4', 'option' => ['a'], 'provider' => 'zz']))->assertOk()->assertSee(e(__('service_booking.form.upazila_first', [], 'en')), false)->assertDontSee('service_booking.');
    }

    public function test_a_visit_first_and_an_hourly_service(): void
    {
        $tv = $this->serviceItem('test-tv', ServiceItem::VISIT_QUOTE, []);
        $clean = $this->serviceItem('test-clean', ServiceItem::HOURLY, [['একজন', 'one person']]);
        $p = $this->provider([[$tv, 300], [$clean, [250]]], ['name' => 'সব পারি']);
        $this->asBuyer()->get(route('services.book', $tv->slug))->assertOk()->assertSee(__('service_booking.form.quoted'));
        $this->post(route('services.book.store', $tv->slug), $this->fields(['option' => '', 'provider' => $p->slug, 'seen' => [$p->slug => 'x-30000-30000']]))->assertSessionHasNoErrors();
        $this->get(route('services.book', ['slug' => $clean->slug, 'quantity' => 3]))->assertOk()->assertSee(__('service_booking.fields.hours'));
        $this->post(route('services.book.store', $clean->slug), $this->fields(['option' => (string) $clean->options[0]->getKey(), 'quantity' => '3', 'slot' => '16-18', 'provider' => $p->slug, 'seen' => [$p->slug => '25000-x-75000']]))->assertSessionHasNoErrors();
        [$a, $b] = ServiceBooking::query()->orderBy('number')->get()->all();
        $this->assertSame([null, 30000, 30000, 25000, 75000], [$a->unit_paisa, $a->visit_paisa, $a->estimate_paisa, $b->unit_paisa, $b->estimate_paisa]);
        $this->get(route('services.booking', $a->number))->assertOk()->assertSee('ভিজিট চার্জ ৳৩০০.০০');
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee('ঘণ্টায় ৳২৫০.০০ × ৩ = ৳৭৫০.০০');
    }

    public function test_bookings_and_requests_share_one_row_of_numbers_and_requests_open_as_before(): void
    {
        $ask = fn () => $this->post(route('services.ask'), ['kind' => 'test-ac', 'need' => 'দেড় টনের এসি ঠান্ডা হয় না '.random_int(1, 999), 'district' => 'dhaka', 'area' => 'সাভার', 'date' => '', 'slot' => '', 'name' => 'করিম উদ্দিন', 'mobile' => '01712345678']);
        $this->booking();
        $ask()->assertSessionHasNoErrors();
        $this->assertSame('SB-261227-0002', SiteMessage::query()->sole()->number);
        $this->assertSame('SB-261227-0003', $this->booking(['slot' => '14-16'])->number);
        $this->get(route('services.booking', 'SB-261227-0002'))->assertOk()->assertSee('দেড় টনের এসি');
        // The number of somebody's booking opens nothing for this visitor.
        $this->get(route('services.booking', 'SB-261227-0001'))->assertNotFound();
        session()->flush();
        $this->get(route('services.booking', 'SB-261227-0002'))->assertNotFound();
        $this->asBuyer();
        $ask()->assertSessionHasNoErrors();
        $this->get(route('account.bookings'))->assertOk()->assertSee('SB-২৬১২২৭-০০০৪')->assertSee(__('service_booking.list.requests'));
    }

    public function test_the_minutes_to_answer_run_only_by_day(): void
    {
        $by = fn (string $from, int $minutes, string $starts) => AnswerTime::by(CarbonImmutable::parse($from, 'Asia/Dhaka'), $minutes, CarbonImmutable::parse($starts, 'Asia/Dhaka'))->setTimezone('Asia/Dhaka')->format('d H:i');
        $this->assertSame('10 12:30', $by('2026-12-10 12:00', 30, '2026-12-12 09:00'));
        $this->assertSame('11 08:30', $by('2026-12-10 23:00', 30, '2026-12-12 09:00'));
        $this->assertSame('11 08:15', $by('2026-12-10 21:45', 30, '2026-12-12 09:00'));
        $this->assertSame('10 08:30', $by('2026-12-10 03:10', 30, '2026-12-12 09:00'));
        $this->assertSame('11 08:59', $by('2026-12-10 23:00', 120, '2026-12-11 09:00'));
        $this->assertSame('11 12:00', $by('2026-12-10 12:00', 840, '2026-12-20 09:00'));
        config(['hisabdali.services.booking.answer_from' => 'x', 'hisabdali.services.booking.answer_to' => '24']);
        $this->assertSame('10 23:30', $by('2026-12-10 23:00', 30, '2026-12-12 09:00'));
    }

    public function test_words_about_people(): void
    {
        $this->assertSame(['করিম', 'Rahim', 'মো', 'আয়েশা'], array_map(BookingWords::firstName(...), ['মো. করিম উদ্দিন', 'Md. Rahim', 'মো.', 'আয়েশা বেগম']));
        $this->assertSame('কল দিন ••••• নম্বরে, ২ টনের এসি', BookingWords::covered('কল দিন ০১৭১২-৩৪৫৬৭৮ নম্বরে, ২ টনের এসি'));
    }
}
