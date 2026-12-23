<?php

namespace App\Modules\TravelReminders\Tests;

use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Models\TravelBookingLine;
use App\Modules\TravelBookings\Support\Bookings;
use App\Modules\TravelBookings\Tests\BookingSetup;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\Packages;
use App\Modules\TravelReminders\Models\TravelMessage;
use App\Modules\TravelReminders\Support\Ahead;
use App\Modules\TravelReminders\Support\AheadNews;
use App\Modules\TravelReminders\Support\Consents;
use App\Modules\TravelReminders\Support\Gather;
use App\Modules\TravelReminders\Support\ReminderException;
use App\Modules\TravelReminders\Support\ReminderSettings;
use App\Modules\TravelReminders\Support\Telling;
use App\Modules\TravelReminders\Support\TellItem;
use App\Modules\TravelReminders\Support\TellSms;
use App\Modules\TravelReminders\Support\TellWords;
use App\Modules\TravelReminders\Support\Told;
use App\Modules\Travellers\Support\Travellers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M44.06 What is ahead, the one notice a day, whom to tell what, and the SMS: off at the start, only with a yes, in the day, once, within the limits, nothing about papers. Added by hand (batch 28). */
class TravelRemindersTest extends TestCase
{
    use BookingSetup;
    use RefreshDatabase;

    /** Two adults, instalments on 5 January and 5 February, ফাতেমা and করিম named. */
    private function family(array $more = []): TravelBooking
    {
        $booking = $this->book($more + ['plan' => ['kind' => 'own', 'rows' => [['due_on' => '2027-01-05', 'paisa' => 10000000], ['due_on' => '2027-02-05', 'paisa' => null]]]]);
        [$one, $two] = $booking->lines()->get()->all();
        Bookings::name($booking, [(string) $one->getKey() => ['traveller_id' => (string) $this->fatema->getKey()], (string) $two->getKey() => ['traveller_id' => (string) $this->karim->getKey()]], (string) $this->agencyOwner->getKey());

        return $booking->fresh();
    }

    private function smsOn(int $balance = 100, array $more = []): void
    {
        ReminderSettings::save($this->agency, ['sms' => 1] + $more);
        $balance > 0 && SmsWallet::credit($this->agency, $balance, 'purchase');
    }

    private function agrees(): void
    {
        Consents::set($this->agency, (string) $this->rahim->getKey(), true, (string) $this->agencyOwner->getKey());
    }

    private function gathers(string $at = '2027-03-09 20:00', ?string $place = 'হাজি ক্যাম্প'): void
    {
        $this->group->forceFill(['gather_at' => Gather::moment(str_replace(' ', 'T', $at)), 'gather_place' => $place])->save();
    }

    /** @return list<array{0: string, 1: string, 2: ?string}> kind, the day it is about, why no SMS */
    private function list(): array
    {
        return Telling::of($this->agency->fresh())->map(fn (TellItem $i) => [$i->kind, $i->about, $i->noSms])->all();
    }

    /** @return list<string> */
    private function sent(): array
    {
        return SmsMessage::query()->withoutGlobalScope('business')->where('purpose', 'travel_reminder')->orderBy('created_at')->orderBy('id')->pluck('body')->all();
    }

    public function test_groups_ahead_with_the_number_of_people_whose_papers_are_not_in_order(): void
    {
        $this->family();
        // One more, not named yet; and somebody who only waits is not counted.
        $this->book(['counts' => [(string) $this->adult->getKey() => 1]]);
        $this->book(['counts' => [(string) $this->adult->getKey() => 8], 'wait' => true]);
        $this->assertSame([], Ahead::leaving($this->agency, 30));
        $row = Ahead::leaving($this->agency, 77)[0];
        $this->assertSame([77, 3, 3], [$row['left'], $row['people'], $row['lacking']]);
        Travellers::save($this->agency, $this->fatema, ['visa' => 'V123', 'visa_until' => '2027-06-01'], (string) $this->agencyOwner->getKey());
        $this->assertSame(2, Ahead::leaving($this->agency, 90)[0]['lacking']);

        $missing = Ahead::missing($this->agency, $this->group);
        $this->assertSame([['আব্দুল করিম'], [null]], array_map(fn (array $m) => array_column($m['rows'], 'name'), $missing));
        $this->assertSame(['passport', 'visa', 'vaccine'], array_column($missing[0]['rows'][0]['lacking'], 'kind'));

        $this->assertSame([(string) $this->karim->getKey(), (string) $this->fatema->getKey()], Ahead::ending($this->agency, 200, 10)->map(fn ($t) => (string) $t->getKey())->all());
        $this->assertCount(0, Ahead::ending($this->agency, 60, 10));

        // The day is over and nobody pressed "the journey has begun"; then it is on its way and comes back.
        $this->travelClock('2027-03-12 11:00');
        $this->assertSame(-2, Ahead::leaving($this->agency, 30)[0]['left']);
        Groups::move($this->group, TravelGroup::TRAVELLING, (string) $this->agencyOwner->getKey());
        $this->assertSame([], Ahead::leaving($this->agency, 30));
        $this->assertSame(12, Ahead::returning($this->agency, 30)[0]['left']);
    }

    public function test_one_notice_on_the_chosen_days_with_a_number_and_no_name(): void
    {
        $this->travelClock('2027-02-08 08:20');
        $this->assertSame(0, AheadNews::run(), 'nobody has booked');
        $this->family();
        $this->assertSame(1, AheadNews::run());
        $this->assertSame(0, AheadNews::run(), 'told already today');
        $note = Notification::query()->where('type', 'travel.ahead')->where('channel', Notification::IN_APP)->sole();
        $this->assertSame('ওমরাহ মার্চ: ৩০ দিন পরে, ২ জন। ২ জনের কাগজ ঠিক নেই।', $note->body);
        $this->assertStringEndsWith('/panel/travel_reminders', (string) $note->url);

        $this->travelClock('2027-02-20 08:20');
        $this->assertSame(0, AheadNews::run(), '18 days is none of the days');
        $this->travelClock('2027-03-09 08:20');
        $this->assertSame(1, AheadNews::run());
        $this->assertStringContainsString('আগামীকাল', (string) Notification::query()->where('type', 'travel.ahead')->where('channel', Notification::IN_APP)->orderByDesc('created_at')->value('body'));

        $this->travelClock('2027-03-03 08:20');
        ReminderSettings::save($this->agency, ['notice' => 0]);
        $this->assertSame(0, AheadNews::run());
        ReminderSettings::save($this->agency, ['notice' => 1, 'step_2' => 0]);
        $this->assertSame(0, AheadNews::run());
        ReminderSettings::save($this->agency, ['step_2' => 7]);
        $this->travelModule('M44', false);
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $this->assertSame(0, AheadNews::run());
        $this->assertSame([], $this->sent());
    }

    public function test_whom_to_tell_what_and_when(): void
    {
        $booking = $this->family();
        $this->assertSame([], $this->list());
        $this->travelClock('2027-01-02 11:00');
        $this->assertSame([['due', '2027-01-05', 'off']], $this->list());
        $item = Telling::of($this->agency)->sole();
        $this->assertSame([10000000, 3, '+8801711223344'], [$item->due, $item->days, $item->mobile()]);
        $this->assertStringContainsString('ওমরাহ মার্চ যাত্রার কিস্তি ৳১,০০,০০০, দেওয়ার দিন ০৫-০১-২০২৭।', TellWords::text($this->agency, $item));
        $this->pay($booking, 40000);
        $this->assertSame(6000000, Telling::of($this->agency)->sole()->due, 'what is left, as on the page of instalments');
        $this->pay($booking, 60000);
        $this->assertSame([], $this->list());

        // Papers from 30 days on, the departure from 3 days on.
        $this->travelClock('2027-02-08 11:00');
        $this->assertSame([['papers', '2027-03-10', 'off']], $this->list());
        $text = TellWords::text($this->agency, Telling::of($this->agency)->sole());
        $this->assertStringContainsString('আপনার কাগজ জমা দিন', $text);
        foreach (['পাসপোর্ট', 'টিকা', 'ভিসা', 'করিম', '4321', '৪৩২১'] as $word) {
            $this->assertStringNotContainsString($word, $text);
        }
        Told::mark($this->agency, (string) $booking->getKey(), 'papers', '2027-03-10', 'told', $this->agencyOwner);
        $this->assertSame([], $this->list());
        $this->assertTrue(Told::undo(TravelMessage::query()->sole()));
        $this->assertCount(1, $this->list());
        Told::mark($this->agency, (string) $booking->getKey(), 'papers', '2027-03-10', 'left', $this->agencyOwner);
        $this->assertThrows(fn () => Told::mark($this->agency, (string) $booking->getKey(), 'papers', '2027-03-10', 'told', $this->agencyOwner), ReminderException::class);

        $this->travelClock('2027-03-07 11:00');
        $this->assertSame([['departure', '2027-03-10', 'off']], $this->list());
        $this->assertStringContainsString('সময় ও জায়গা জানতে ফোন করুন', TellWords::text($this->agency, Telling::of($this->agency)->sole()));
        $this->gathers();
        $this->assertStringContainsString('জমায়েত: ০৯-০৩-২০২৭, রাত ৮:০০, হাজি ক্যাম্প।', TellWords::text($this->agency, Telling::of($this->agency)->sole()));
        // They have gathered: too late to say it.
        $this->travelClock('2027-03-09 20:01');
        $this->assertSame([], $this->list());
    }

    public function test_papers_the_customer_does_not_have_to_bring_are_not_asked_for(): void
    {
        $booking = $this->book(['counts' => [(string) $this->adult->getKey() => 1]]);
        $this->travelClock('2027-02-08 11:00');
        $this->assertSame('papers', $this->list()[0][0] ?? null, 'nobody is named yet');
        Bookings::name($booking, [(string) $booking->lines()->sole()->getKey() => ['traveller_id' => (string) $this->fatema->getKey()]], (string) $this->agencyOwner->getKey());
        $this->assertSame([], $this->list(), 'only the visa is missing, and the agency makes it');
        ReminderSettings::save($this->agency, ['visa_ours' => 0]);
        $this->assertCount(1, $this->list());

        // The group goes on another day: that is another thing to tell.
        Told::mark($this->agency, (string) $booking->getKey(), 'papers', '2027-03-10', 'told', $this->agencyOwner);
        TravelGroup::query()->whereKey($this->group->getKey())->update(['departs_on' => '2027-03-09']);
        $this->assertSame([['papers', '2027-03-09', 'off']], $this->list());
        Bookings::cancel($booking->fresh(), 'পারিবারিক কারণে যাবেন না', (string) $this->agencyOwner->getKey());
        $this->assertSame([], $this->list());
    }

    public function test_sms_only_when_on_with_a_yes_in_the_day_and_once(): void
    {
        $this->family();
        $this->gathers();
        SmsWallet::credit($this->agency, 100, 'purchase');
        $this->agrees();
        $this->travelClock('2027-03-07 11:00');
        // Off at the start.
        $this->assertSame(['sent' => 0, 'failed' => 0], TellSms::run());
        ReminderSettings::save($this->agency, ['sms' => 1, 'papers_days' => 0]);
        Consents::set($this->agency, (string) $this->rahim->getKey(), false, (string) $this->agencyOwner->getKey());
        $this->assertSame('not_agreed', $this->list()[0][2]);
        TellSms::run();
        $this->agrees();
        $this->rahim->forceFill(['sms_opt_out' => true])->save();
        $this->assertSame('opted_out', $this->list()[0][2]);
        TellSms::run();
        $this->rahim->forceFill(['sms_opt_out' => false])->save();
        $this->travelClock('2027-03-07 21:00');
        TellSms::run();
        $this->travelClock('2027-03-08 08:59');
        TellSms::run();
        $this->assertSame([], $this->sent());

        $this->travelClock('2027-03-08 09:00');
        $this->assertSame(['sent' => 1, 'failed' => 0], TellSms::run());
        $this->assertSame(['sent' => 0, 'failed' => 0], TellSms::run());
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('রাত ৮:০০', $this->sent()[0]);
        $parts = (int) SmsMessage::query()->withoutGlobalScope('business')->value('segments');
        $this->assertSame(100 - $parts, SmsWallet::balance($this->agency));
        $this->assertLessThanOrEqual(TellSms::cost($this->agency->fresh())['parts'], $parts);
        $this->assertSame(['day' => 1, 'month' => 1], TellSms::used($this->agency));
        // An SMS that went out cannot be taken back.
        $this->assertFalse(Told::undo(TravelMessage::query()->sole()));
    }

    public function test_no_sms_about_a_departure_while_hour_or_place_is_missing(): void
    {
        $this->family();
        $this->smsOn(more: ['papers_days' => 0]);
        $this->agrees();
        $this->travelClock('2027-03-08 11:00');
        $this->gathers(place: null);
        $this->assertSame([['departure', '2027-03-10', 'no_gather']], $this->list());
        TellSms::run();
        $this->assertSame([], $this->sent());
        // Own words that do not name it may go.
        ReminderSettings::save($this->agency, ['departure_bn' => '{business}: {group} যাত্রা {days} দিন পরে।']);
        TellSms::run();
        $this->assertSame([$this->agency->name.': ওমরাহ মার্চ যাত্রা ২ দিন পরে।'], $this->sent());
    }

    public function test_limits_and_an_empty_balance(): void
    {
        $this->family();
        $second = $this->travelCustomer('সেলিনা', '+8801911000722');
        $this->book(['party_id' => (string) $second->getKey(), 'counts' => [(string) $this->adult->getKey() => 1]]);
        $this->gathers();
        $this->agrees();
        Consents::set($this->agency, (string) $second->getKey(), true, (string) $this->agencyOwner->getKey());
        $this->travelClock('2027-03-08 11:00');
        $this->smsOn(0, ['papers_days' => 0, 'sms_day' => 1]);
        TellSms::run();
        TellSms::run();
        $this->assertSame([], $this->sent());
        $this->assertCount(2, $this->list(), 'they stay in the list for a call');
        $this->assertSame(1, Notification::query()->where('type', 'travel.sms_empty')->where('channel', Notification::IN_APP)->count());
        $this->get(route('panel.travel_reminders.tell'))->assertOk()->assertSee(__('travel_reminders.empty_sms'));

        SmsWallet::credit($this->agency, 100, 'purchase');
        $this->assertSame(1, TellSms::run()['sent']);
        $this->assertNull(ReminderSettings::emptySince($this->agency->fresh()));
        $this->assertSame(0, TellSms::run()['sent'], 'one a day');
        ReminderSettings::save($this->agency, ['sms_day' => 5, 'sms_month' => 1]);
        $this->assertSame(0, TellSms::run()['sent'], 'one a month');
        ReminderSettings::save($this->agency, ['sms_month' => 5]);
        $this->travelModule('M44', false);
        $this->assertSame(0, TellSms::run()['sent']);
        $this->travelModule('M44');
        $this->assertSame(1, TellSms::run()['sent']);
    }

    public function test_a_gateway_that_fails_leaves_the_customer_for_a_call(): void
    {
        $this->family();
        $this->gathers();
        $this->smsOn(more: ['papers_days' => 0]);
        $this->agrees();
        $this->travelClock('2027-03-08 11:00');
        $this->mock(SmsGateway::class)->shouldReceive('send')->andThrow(new \RuntimeException('down'));
        TellSms::run();
        $this->assertSame(TravelMessage::FAILED, TravelMessage::query()->sole()->state);
        $this->assertSame([['departure', '2027-03-10', 'failed']], $this->list());
        Told::mark($this->agency, (string) TravelMessage::query()->sole()->booking_id, 'departure', '2027-03-10', 'told', $this->agencyOwner);
        $this->assertSame([], $this->list());
    }

    public function test_the_hour_and_place_of_a_group(): void
    {
        $form = ['name' => 'ওমরাহ মার্চ', 'departs_on' => '2027-03-10', 'returns_on' => '2027-03-24', 'seats' => '১০', 'booking_open' => '1', 'prices' => $this->group->prices->map(fn ($p) => ['id' => (string) $p->getKey(), 'name' => $p->name, 'for_whom' => $p->for_whom, 'no_seat' => $p->takes_seat ? '0' : '1', 'price' => (string) ($p->price_paisa / 100)])->all()];
        $url = route('panel.travel_packages.groups.update', $this->group);
        $this->put($url, ['gather_at' => '2027-03-11T01:00'] + $form)->assertSessionHasErrors('gather_at');
        $this->put($url, ['gather_at' => '2027-02-20T01:00'] + $form)->assertSessionHasErrors('gather_at');
        $this->put($url, ['gather_at' => '2027-03-09T20:00', 'gather_place' => 'হাজি ক্যাম্প'] + $form)->assertSessionHasNoErrors()->assertRedirect();
        $group = $this->group->fresh();
        $this->assertSame('09-03-2027, 8:00 PM, হাজি ক্যাম্প', Gather::text($group, locale: 'en'));
        $this->get(route('panel.travel_packages.groups.show', $group))->assertOk()->assertSee('রাত ৮:০০, হাজি ক্যাম্প');
        $this->get(route('panel.travel_packages.groups.edit', $group))->assertOk()->assertSee('2027-03-09T20:00');
        $this->get(route('panel.travel_packages.groups.paper', ['travelGroup' => $group, 'print' => 1]))->assertOk()->assertSee('হাজি ক্যাম্প');
        $this->assertStringContainsString('জমায়েত: ০৯-০৩-২০২৭, রাত ৮:০০', Packages::shareText($this->agency, $group->load('package', 'prices')));
        $copy = Groups::copy($group, '2027-04-10', 'ওমরাহ এপ্রিল', (string) $this->agencyOwner->getKey());
        $this->assertSame('2027-04-09T20:00', Gather::box($copy->gather_at));
    }

    public function test_the_tick_at_the_booking(): void
    {
        $form = ['group_id' => (string) $this->group->getKey(), 'party_id' => (string) $this->rahim->getKey(), 'counts' => [(string) $this->adult->getKey() => '১'], 'plan' => 'once'];
        $this->get(route('panel.travel_bookings.create', ['group' => $this->group->getKey()]))->assertOk()->assertDontSee('name="sms_ok"', false);
        $this->smsOn();
        $this->agency->refresh();
        $this->get(route('panel.travel_bookings.create', ['group' => $this->group->getKey()]))->assertOk()->assertSee('name="sms_ok"', false);
        $booking = $this->book();
        $this->get(route('panel.travel_bookings.show', $booking))->assertOk()->assertSee(__('travel_reminders.consent.question'));
        $this->assertNull(Consents::of($this->agency, (string) $this->rahim->getKey()));
        $this->post(route('panel.travel_bookings.store'), $form + ['key' => (string) Str::uuid(), 'form_key' => (string) Str::uuid(), 'sms_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(Consents::of($this->agency, (string) $this->rahim->getKey()));
        $this->get(route('panel.travel_bookings.show', $booking))->assertOk()->assertSee(__('travel_reminders.consent.said_yes'));
    }

    public function test_the_settings(): void
    {
        $this->get(route('panel.travel_reminders.settings'))->assertOk()->assertSee('৫০০');
        $form = ['notice' => '1', 'step_1' => '২০', 'step_2' => '৫', 'step_3' => '', 'ending_days' => '৯০', 'departure_days' => '২', 'papers_days' => '৪৫', 'due_days' => '৪', 'sms' => '1', 'sms_day' => '৪০', 'sms_month' => '৮০০', 'papers_bn' => '{business}: কাগজ জমা দিন।', 'due_bn' => TellWords::start('due', 'bn')];
        $url = route('panel.travel_reminders.settings.save');
        $this->put($url, ['papers_bn' => '{due} দিন'] + $form)->assertSessionHasErrors('papers_bn');
        $this->put($url, ['papers_bn' => 'আপনার পাসপোর্ট নম্বর দিন'] + $form)->assertSessionHasErrors('papers_bn');
        $this->put($url, ['papers_en' => 'Send your passport no.'] + $form)->assertSessionHasErrors('papers_en');
        $this->put($url, ['due_en' => str_repeat('ক', 390)] + $form)->assertSessionHasErrors('due_en');
        $this->put($url, ['papers_days' => '৪০০'] + $form)->assertSessionHasErrors('papers_days');
        $this->put($url, $form)->assertSessionHasNoErrors();
        $set = ReminderSettings::of($this->agency->fresh());
        $this->assertSame([1, 0, 1, 40, 800, 45, '{business}: কাগজ জমা দিন।', null], [$set['notice'], $set['visa_ours'], $set['sms'], $set['sms_day'], $set['sms_month'], $set['papers_days'], $set['papers_bn'], $set['due_bn']]);
        $this->assertSame([20, 5], ReminderSettings::steps($set));
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.travel.reminder.settings']);
    }

    public function test_the_pages_and_who_sees_what(): void
    {
        $booking = $this->family();
        $this->travelClock('2027-02-08 11:00');
        $this->get(route('panel.travel_reminders.index'))->assertOk()->assertSee('ওমরাহ মার্চ')->assertSee(__('travel_reminders.lacking', ['n' => '২']))->assertSee(route('panel.travel_reminders.group', $this->group), false);
        $page = route('panel.travel_reminders.group', $this->group);
        $this->get($page)->assertOk()->assertSee('আব্দুল করিম')->assertSee('tel:+8801711223344', false)->assertDontSee('B07654321')->assertDontSee('4321');
        $this->get($page.'?print=1')->assertOk()->assertSee('আব্দুল করিম')->assertDontSee('1711223344');
        $this->get(route('panel.travel_reminders.tell'))->assertOk()->assertSee('tel:+8801711223344', false)->assertSee(__('travel_reminders.list.told'));

        $mark = ['booking' => (string) $booking->getKey(), 'kind' => 'papers', 'about' => '2027-03-10', 'state' => 'told'];
        $this->post(route('panel.travel_reminders.mark'), $mark)->assertSessionHas('success');
        $this->post(route('panel.travel_reminders.mark'), $mark)->assertSessionHas('error');
        $this->post(route('panel.travel_reminders.mark'), ['booking' => 'x'] + $mark)->assertNotFound();
        $this->get(route('panel.travel_reminders.tell'))->assertOk()->assertSee(__('travel_reminders.list.undo'));

        $this->agencyOwner->forceFill(['locale' => 'en'])->save();
        foreach ([route('panel.travel_reminders.index'), route('panel.travel_reminders.tell'), route('panel.travel_reminders.settings'), $page, $page.'?print=1', route('panel.travel_packages.groups.edit', $this->group), route('panel.travel_packages.groups.show', $this->group)] as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\btravel_[a-z]+\.[a-z_]+/', (string) preg_replace('/(href|action|src|for|id|name)="[^"]*"/', '', $html), $url);
        }
        $this->agencyOwner->forceFill(['locale' => 'bn'])->save();
        $this->withSession(['locale' => 'bn']);
        $this->delete(route('panel.travel_reminders.undo', TravelMessage::query()->sole()))->assertSessionHas('success');

        // The viewer sees numbers of people, no traveller and no mobile.
        $this->asAgencyStaff('viewer');
        $this->get(route('panel.travel_reminders.index'))->assertOk()->assertSee('ওমরাহ মার্চ')->assertDontSee('করিম')->assertDontSee('1711223344');
        $this->get(route('panel.travel_reminders.tell'))->assertOk()->assertSee('রহিম উদ্দিন')->assertDontSee('1711223344')->assertDontSee('name="state"', false);
        $this->get($page)->assertForbidden();
        $this->get(route('panel.travel_reminders.settings'))->assertForbidden();
        $this->post(route('panel.travel_reminders.mark'), $mark)->assertForbidden();
        $this->post(route('panel.travel_reminders.consent', $this->rahim), ['yes' => '1'])->assertForbidden();
        $this->asAgencyStaff('data_entry');
        $this->get(route('panel.travel_reminders.tell'))->assertOk()->assertSee('tel:+8801711223344', false);
        $this->post(route('panel.travel_reminders.consent', $this->rahim), ['yes' => '1'])->assertSessionHas('success');
        $this->get(route('panel.travel_reminders.settings'))->assertForbidden();

        // Another agency.
        $this->signInOwner('travel');
        $this->get(route('panel.travel_reminders.index'))->assertOk()->assertDontSee('ওমরাহ মার্চ');
        $this->get($page)->assertNotFound();
        $this->post(route('panel.travel_reminders.mark'), $mark)->assertSessionHas('error');
        $this->post(route('panel.travel_reminders.consent', $this->rahim), ['yes' => '0'])->assertNotFound();
        $this->signInOwner('retail');
        $this->get(route('panel.travel_reminders.index'))->assertRedirect();
    }

    public function test_old_rows_go_and_the_account_is_forgotten(): void
    {
        $this->family();
        $this->agrees();
        $this->travelClock('2027-02-08 11:00');
        $item = Telling::of($this->agency)->sole();
        Told::take($this->agency, $item, 'told');
        $this->assertFalse(Told::take($this->agency, $item, 'told'));
        $this->travelClock('2028-02-08 11:00');
        $this->assertSame(0, Told::purge());
        $this->travelClock('2028-02-09 11:00');
        $this->assertSame(1, Told::purge());
        Told::forget((string) $this->agencyOwner->getKey());
        $this->assertNull(Consents::of($this->agency, (string) $this->rahim->getKey()));
        $this->assertSame(0, DB::table('travel_messages')->count());
        $this->assertSame(2, TravelBookingLine::query()->count());
    }
}
