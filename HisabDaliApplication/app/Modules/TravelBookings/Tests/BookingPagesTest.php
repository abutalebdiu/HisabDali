<?php

namespace App\Modules\TravelBookings\Tests;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Support\Bookings;
use App\Modules\TravelBookings\Support\BookingSettings;
use App\Modules\TravelBookings\Support\DueList;
use App\Modules\TravelBookings\Support\Dues;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\TravelPackages\Database\Seeders\TravelDemoSeeder;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M44.03 The pages of bookings as people use them, and who may do and see what. Added by hand (batch 27). */
class BookingPagesTest extends TestCase
{
    use BookingSetup;
    use RefreshDatabase;

    public function test_from_an_empty_page_to_a_paid_booking_with_bangla_digits(): void
    {
        $this->get(route('panel.travel_bookings.index'))->assertOk()->assertSee(__('travel_bookings.none'));
        $this->get(route('panel.travel_bookings.create'))->assertOk()->assertSee('৳১,৪৫,০০০');
        $form = ['group_id' => (string) $this->group->getKey(), 'mobile' => '০১৭১১৫৫৬৬৭৭', 'name' => 'সালাম মিয়া', 'counts' => [(string) $this->adult->getKey() => '২', (string) $this->infant->getKey() => '১', (string) $this->child->getKey() => ''], 'discount' => '২০,০০০',
            'plan' => 'months', 'first' => '১,০০,০০০', 'times' => '২', 'from_on' => '2027-01-15', 'on_day' => '2026-12-23', 'rows' => [['due_on' => '', 'amount' => '']], 'pay_amount' => '১,০০,০০০', 'pay_account' => $this->cash(), 'pay_day' => '2026-12-23', 'key' => (string) Str::uuid()];
        $this->post(route('panel.travel_bookings.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.travel_bookings.store'), $form)->assertSessionHasNoErrors();
        $booking = TravelBooking::query()->sole();
        $this->assertSame([30000000, 3, '+8801711556677', 1], [$booking->total_paisa, $booking->lines()->count(), $booking->party->mobile, Voucher::query()->count()]);
        $this->assertSame([10000000, 10000000, 10000000], array_column(Dues::rows($booking->dues()->get()), 'paisa'));
        $this->assertBooks([100000, -100000, 0, 0, 0]);

        // The same number under another name is asked about once.
        $other = ['name' => 'কালাম', 'key' => (string) Str::uuid(), 'pay_amount' => ''] + $form;
        $this->post(route('panel.travel_bookings.store'), $other)->assertRedirect(route('panel.travel_bookings.create', ['group' => $this->group->getKey()]))->assertSessionHasErrors('same_person');
        $this->post(route('panel.travel_bookings.store'), $other + ['same_person' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, TravelBooking::query()->where('party_id', $booking->party_id)->count());

        $page = $this->get(route('panel.travel_bookings.show', $booking))->assertOk()->assertSee('৳৩,০০,০০০')->assertSee('value="১০০০০০"', false);
        $page->assertSee(__('travel_bookings.states.active'));
        $send = $this->form('receive', ['amount' => '২,০০,০০০']);
        $this->post(route('panel.travel_bookings.receive', $booking), $send)->assertSessionHasNoErrors()->assertRedirect(route('panel.travel_bookings.show', $booking).'#dues');
        $this->post(route('panel.travel_bookings.receive', $booking), $send)->assertSessionHasNoErrors();
        $this->assertBooks([300000, -300000, 0, 0, 0]);
        $this->post(route('panel.travel_bookings.receive', $booking), $this->form('receive', ['amount' => '১']))->assertRedirect(route('panel.travel_bookings.show', $booking).'#receive')->assertSessionHasErrors('receive_amount');
        $receipt = Payments::live($booking)->orderByDesc('total_paisa')->first();
        $this->get(route('panel.travel_bookings.receipt', [$booking, $receipt]))->assertOk()->assertSee('২,০০,০০০')->assertSee(Display::digits($receipt->number));
        $this->post(route('panel.travel_bookings.reverse', [$booking, $receipt]), ['reverse_why' => 'টাকাটা অন্যজনের ছিল'])->assertSessionHasNoErrors();
        $this->assertBooks([100000, -100000, 0, 0, 0]);
        $this->get(route('panel.travel_bookings.receipt', [$booking, $receipt]))->assertOk()->assertSee(__('travel_bookings.receipt.reversed'));
    }

    public function test_no_seats_offers_the_waiting_list_and_a_wrong_plan_comes_back(): void
    {
        $this->book(['counts' => [(string) $this->adult->getKey() => 9]]);
        $form = ['group_id' => (string) $this->group->getKey(), 'party_id' => (string) $this->rahim->getKey(), 'counts' => [(string) $this->adult->getKey() => '2'], 'plan' => 'once', 'on_day' => '2026-12-30', 'key' => (string) Str::uuid()];
        $back = route('panel.travel_bookings.create', ['group' => $this->group->getKey()]);
        $this->post(route('panel.travel_bookings.store'), $form)->assertRedirect($back)->assertSessionHasErrors('wait');
        $this->from($back)->followingRedirects()->post(route('panel.travel_bookings.store'), $form)->assertOk()->assertSee('name="wait"', false)->assertSee(__('travel_bookings.fields.wait'));
        $this->followRedirects = false;
        $this->post(route('panel.travel_bookings.store'), ['wait' => '1'] + $form)->assertSessionHasNoErrors();
        $waits = TravelBooking::query()->where('state', 'waiting')->sole();
        $this->get(route('panel.travel_bookings.show', $waits))->assertOk()->assertSee(__('travel_bookings.parts.waits'))->assertDontSee('name="receive_amount"', false);
        $this->get(route('panel.travel_bookings.index', ['group' => $this->group->getKey()]))->assertOk()->assertSee(__('travel_bookings.seats', ['seats' => '১০', 'taken' => '৯', 'left' => '১']));

        $own = ['plan' => 'own', 'rows' => [['due_on' => '2026-12-30', 'amount' => '১০০'], ['due_on' => '2027-01-30', 'amount' => '২০০']], 'counts' => [(string) $this->adult->getKey() => '1'], 'key' => (string) Str::uuid()] + $form;
        $this->post(route('panel.travel_bookings.store'), $own)->assertSessionHasErrors(['rows']);
        $this->post(route('panel.travel_bookings.store'), ['counts' => []] + $own)->assertSessionHasErrors('counts');
        $this->post(route('panel.travel_bookings.store'), ['counts' => ['x' => 'দুই']] + $own)->assertSessionHasErrors('counts.x');
        // A plan of days changed later.
        $booking = TravelBooking::query()->where('state', 'active')->sole();
        $this->get(route('panel.travel_bookings.dues', $booking))->assertOk();
        $this->post(route('panel.travel_bookings.dues.save', $booking), ['plan' => 'own', 'rows' => [['due_on' => '2026-12-30', 'amount' => '৫,০০,০০০'], ['due_on' => '2027-01-30', 'amount' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([50000000, 80500000], array_column(Dues::rows($booking->dues()->get()), 'paisa'));
        // A waiting one gets its seats when some are given up.
        $draft = ['group_id' => (string) $this->group->getKey(), 'lines' => [(string) $booking->lines()->first()->getKey() => ['out' => '1']]];
        $this->post(route('panel.travel_bookings.review', $booking), $draft)->assertOk();
        $this->post(route('panel.travel_bookings.cancel', $booking), ['cancel_why' => 'সবাই অন্য সময়ে যাবেন'])->assertSessionHasNoErrors();
        $this->post(route('panel.travel_bookings.seat', $waits))->assertSessionHasNoErrors();
        $this->assertSame('active', $waits->fresh()->state);
    }

    public function test_a_change_is_shown_first_and_then_written(): void
    {
        $booking = $this->book(['plan' => ['kind' => 'months', 'first_paisa' => 5000000, 'times' => 2, 'from_on' => '2027-01-15']]);
        $this->pay($booking, 50000);
        $line = (string) $booking->lines()->first()->getKey();
        $this->get(route('panel.travel_bookings.edit', $booking))->assertOk()->assertSee(__('travel_bookings.same_price'));
        $sent = ['group_id' => (string) $this->group->getKey(), 'lines' => [$line => ['price_id' => (string) $this->child->getKey()]], 'counts' => [(string) $this->infant->getKey() => '১'], 'discount' => '৫০০০', 'note' => 'জানালার পাশে'];
        $page = $this->post(route('panel.travel_bookings.review', $booking), $sent)->assertOk()->assertSee('৳২,৯০,০০০');
        $this->assertSame(1, preg_match('/name="seen" value="([0-9a-f]{64})"/', (string) $page->getContent(), $seen));
        $this->assertSame(29000000, (int) $booking->fresh()->total_paisa);
        $this->put(route('panel.travel_bookings.update', $booking), ['seen' => str_repeat('0', 64)] + $sent)->assertSessionHasErrors('booking');
        // 120000 + 145000 + 30000 - 5000 is what it was before.
        $this->put(route('panel.travel_bookings.update', $booking), ['seen' => $seen[1]] + $sent)->assertSessionHasNoErrors()->assertRedirect(route('panel.travel_bookings.show', $booking));
        $this->assertSame([29000000, 500000, 'জানালার পাশে', 3], [(int) $booking->fresh()->total_paisa, (int) $booking->fresh()->discount_paisa, $booking->fresh()->note, $booking->lines()->count()]);
        $this->post(route('panel.travel_bookings.review', $booking), ['group_id' => (string) $this->group->getKey(), 'discount' => '5000', 'note' => 'জানালার পাশে'])->assertRedirect(route('panel.travel_bookings.show', $booking))->assertSessionHas('success', __('travel_bookings.done.same'));

        $this->post(route('panel.travel_bookings.who', $booking), ['who' => [$line => ['traveller_id' => (string) $this->karim->getKey()]]])->assertSessionHasNoErrors();
        // His passport ends too early for this group.
        $this->get(route('panel.travel_bookings.show', $booking))->assertOk()->assertSee('আব্দুল করিম')->assertSee('মেয়াদ')->assertDontSee('B07654321');
        $this->get(route('panel.travel_bookings.form', $booking))->assertOk()->assertSee('আব্দুল করিম')->assertSee(__('travel_bookings.paper.sign_customer'))->assertDontSee('7654321');
    }

    public function test_cancelling_giving_back_and_the_income_of_a_group(): void
    {
        $gone = $this->book();
        $this->pay($gone, 50000);
        $this->post(route('panel.travel_bookings.cancel', $gone), ['cancel_why' => 'না'])->assertSessionHasErrors('cancel_why');
        $this->post(route('panel.travel_bookings.cancel', $gone), ['cancel_why' => 'পারিবারিক কারণে যেতে পারছেন না'])->assertSessionHasNoErrors();
        $this->get(route('panel.travel_bookings.show', $gone))->assertOk()->assertSee('name="back_keep"', false);
        $this->post(route('panel.travel_bookings.back', $gone), $this->form('back', ['back' => '৪০,০০০', 'keep' => '১০,০০০', 'reason' => '']))->assertSessionHasErrors('back_reason');
        $this->post(route('panel.travel_bookings.back', $gone), $this->form('back', ['back' => '৪০,০০০', 'keep' => '১০,০০০', 'reason' => 'ভিসার খরচ']))->assertSessionHasNoErrors();
        $this->assertBooks([10000, 0, 0, 0, -10000]);

        TravelSettings::save($this->agency->fresh(), ['booking_income_auto' => false]);
        $this->freshAccess();
        $this->asAgencyOwner();
        $booking = $this->book();
        $this->pay($booking, 290000);
        $this->travelClock('2027-03-10 10:00');
        $this->post(route('panel.travel_bookings.income', $this->group))->assertSessionHasErrors('booking');
        Groups::move($this->group, TravelGroup::TRAVELLING, (string) $this->agencyOwner->getKey());
        $this->get(route('panel.travel_bookings.index', ['group' => $this->group->getKey()]))->assertOk()->assertSee(__('travel_bookings.buttons.income'));
        $this->post(route('panel.travel_bookings.income', $this->group))->assertSessionHasNoErrors();
        $this->assertBooks([300000, 0, 0, -290000, -10000]);
        // The pages of the books know them.
        foreach (Voucher::query()->get() as $voucher) {
            $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee(__('travel_bookings.of_booking', ['code' => Display::digits(Payments::bookingOf($voucher)->number())]));
        }
        $this->get(route('panel.vouchers.index'))->assertOk();
        $this->get(route('panel.parties.show', $this->rahim))->assertOk();
        $this->get(route('panel.tasks.index'))->assertOk();
    }

    public function test_the_list_of_instalments_and_the_reports(): void
    {
        $a = $this->book(['plan' => ['kind' => 'own', 'rows' => [['due_on' => '2026-12-23', 'paisa' => 1000000], ['due_on' => '2027-02-01', 'paisa' => null]]]]);
        $this->travelClock('2026-12-28 10:00');
        $late = $this->get(route('panel.travel_payments.index', ['state' => 'late']))->assertOk()->assertSee('৳১০,০০০')->assertSee('tel:+8801711223344', false);
        $late->assertDontSee('৳২,৮০,০০০</p>', false);
        $this->pay($a, 4000);
        $this->get(route('panel.parties.show', $this->rahim))->assertOk()->assertSee(__('travel_bookings.help.party'))->assertSee('৳৪,০০০');
        $this->get(route('panel.travel_payments.index', ['group' => $this->group->getKey()]))->assertOk()->assertSee('৳২,৮০,০০০');
        $this->get(route('panel.travel_bookings.report.groups'))->assertOk()->assertSee('ওমরাহ মার্চ');
        $this->get(route('panel.travel_bookings.report.months'))->assertOk()->assertSee('ফেব্রু');
        foreach (['panel.travel_bookings.report.groups', 'panel.travel_bookings.report.months'] as $name) {
            foreach (['xlsx', 'csv', 'pdf'] as $format) {
                $this->get(route($name, ['export' => $format]))->assertOk();
            }
        }
        $this->assertSame([], ReportRegistry::errors());
        $this->get(route('panel.travel_bookings.index', ['q' => '১৭১১২২৩৩৪৪']))->assertOk()->assertSee(Display::digits($a->number()));
        $this->get(route('panel.travel_bookings.index', ['q' => 'কেউ না']))->assertOk()->assertSee(__('ui.no_match'));
    }

    public function test_every_page_in_both_languages(): void
    {
        $this->agency->forceFill(['name' => 'Noor Travels'])->save();
        $this->rahim->forceFill(['name' => 'Rahim Uddin'])->save();
        $this->umrah->forceFill(['name' => 'Umrah 14 days', 'terms' => 'As agreed'])->save();
        DB::table('travel_groups')->where('id', $this->group->getKey())->update(['name' => 'Umrah March']);
        DB::table('travel_prices')->whereNotNull('name')->update(['name' => 'Room of 4']);
        $this->travelGroup($this->umrah, 'Umrah April', '2027-04-10', '2027-04-24', 5, ['prices' => [['name' => 'Room of 4', 'for_whom' => 'adult', 'takes_seat' => true, 'price_paisa' => 100]]]);
        $this->fatema->forceFill(['name_bn' => null])->save();
        $this->karim->forceFill(['name_bn' => null])->save();
        $a = $this->book(['counts' => [(string) $this->adult->getKey() => 8, (string) $this->infant->getKey() => 1], 'discount_paisa' => 500000, 'note' => 'near the window', 'plan' => ['kind' => 'months', 'first_paisa' => 5000000, 'times' => 3, 'from_on' => '2027-02-15']]);
        Bookings::name($a, [(string) $a->lines()->first()->getKey() => ['traveller_id' => (string) $this->karim->getKey()]], (string) $this->agencyOwner->getKey());
        $voucher = $this->pay($a, 60000);
        $waits = $this->book(['counts' => [(string) $this->adult->getKey() => 3], 'wait' => true]);
        $gone = $this->book(['counts' => [(string) $this->child->getKey() => 1]]);
        $this->pay($gone, 1000);
        Bookings::cancel($gone, 'cannot travel now', (string) $this->agencyOwner->getKey());
        $group = ['group' => $this->group->getKey()];
        $urls = [route('panel.travel_bookings.index'), route('panel.travel_bookings.index', $group), route('panel.travel_bookings.create'), route('panel.travel_bookings.create', $group), ...array_map(fn ($b) => route('panel.travel_bookings.show', $b), [$a, $waits, $gone]), route('panel.travel_bookings.edit', $a), route('panel.travel_bookings.dues', $a),
            route('panel.travel_payments.index'), route('panel.travel_bookings.report.groups', ['past' => 1]), route('panel.travel_bookings.report.months'), route('panel.travel_bookings.settings'), route('panel.travel_bookings.form', $a), route('panel.travel_bookings.form', $gone), route('panel.travel_bookings.receipt', [$a, $voucher]), route('panel.travel_bookings.receipt', [$a, $voucher, 'paper' => 'a4'])];
        $this->pages($urls);
        $this->travelClock('2027-03-10 10:00');
        Groups::move($this->group, TravelGroup::TRAVELLING, (string) $this->agencyOwner->getKey());
        $this->pages([route('panel.travel_bookings.show', $a), route('panel.travel_bookings.index', $group)]);
    }

    public function test_who_may_do_what(): void
    {
        $booking = $this->book();
        Bookings::name($booking, [(string) $booking->lines()->first()->getKey() => ['traveller_id' => (string) $this->fatema->getKey()]], (string) $this->agencyOwner->getKey());
        $voucher = $this->pay($booking, 1000);
        $urls = fn () => [
            'create' => $this->get(route('panel.travel_bookings.create'))->getStatusCode(),
            'receive' => $this->post(route('panel.travel_bookings.receive', $booking), $this->form('receive', ['amount' => '10']))->getStatusCode(),
            'cancel' => $this->post(route('panel.travel_bookings.cancel', $booking), ['cancel_why' => 'x'])->getStatusCode(),
            'back' => $this->post(route('panel.travel_bookings.back', $booking), $this->form('back', []))->getStatusCode(),
            'reverse' => $this->post(route('panel.travel_bookings.reverse', [$booking, $voucher]), ['reverse_why' => 'x'])->getStatusCode(),
            'income' => $this->post(route('panel.travel_bookings.income', $this->group))->getStatusCode(),
            'settings' => $this->get(route('panel.travel_bookings.settings'))->getStatusCode(),
        ];
        $this->asAgencyStaff('viewer');
        $this->get(route('panel.travel_bookings.show', $booking))->assertOk()->assertDontSee('ফাতেমা')->assertDontSee('1711223344')->assertDontSee('receive_amount');
        $this->get(route('panel.travel_payments.index'))->assertOk()->assertDontSee('1711223344');
        $this->get(route('panel.travel_bookings.form', $booking))->assertOk()->assertDontSee('ফাতেমা');
        $this->assertSame([403], array_values(array_unique($urls())));

        $this->asAgencyStaff('data_entry');
        $this->get(route('panel.travel_bookings.show', $booking))->assertOk()->assertSee('ফাতেমা')->assertSee('receive_amount');
        $this->assertSame(['create' => 200, 'receive' => 302, 'cancel' => 403, 'back' => 403, 'reverse' => 403, 'income' => 403, 'settings' => 403], $urls());
        $this->assertBooks([1010, -1010, 0, 0, 0]);

        // Another business sees none of it.
        ['business' => $other] = $this->signInOwner('travel');
        $this->freshAccess();
        $this->get(route('panel.travel_bookings.show', $booking))->assertNotFound();
        $this->get(route('panel.travel_bookings.form', $booking))->assertNotFound();
        $this->post(route('panel.travel_bookings.store'), ['group_id' => (string) $this->group->getKey(), 'mobile' => '01711556677', 'name' => 'Salam', 'counts' => [(string) $this->adult->getKey() => '1'], 'plan' => 'once', 'key' => (string) Str::uuid()])->assertSessionHasErrors('group_id');
        $this->assertSame(0, TravelBooking::query()->withoutGlobalScope('business')->where('business_id', $other->getKey())->count());
        $this->get(route('panel.travel_bookings.index'))->assertOk()->assertDontSee('রহিম উদ্দিন');
    }

    /** Whoever may move a group but not undo money cannot set it back once its income is written. */
    public function test_setting_a_group_back_needs_the_right_to_undo_money(): void
    {
        $this->book();
        $this->travelClock('2027-03-10 10:00');
        Groups::move($this->group, TravelGroup::TRAVELLING, (string) $this->agencyOwner->getKey());
        $this->asAgencyStaff('manager');
        \Illuminate\Support\Facades\DB::table('role_permissions')->where('permission', 'service.travel.money.manage')->delete();
        $this->freshAccess();
        $this->post(route('panel.travel_packages.groups.move', $this->group), ['to' => 'active'])->assertForbidden();
        $this->assertSame(TravelGroup::TRAVELLING, $this->group->fresh()->state);
        $this->asAgencyOwner();
        $this->post(route('panel.travel_packages.groups.move', $this->group), ['to' => 'active'])->assertSessionHas('success');
        $this->assertBooks([0, 0, 0, 0, 0]);
    }

    public function test_settings_export_and_the_end_of_an_account(): void
    {
        $this->put(route('panel.travel_bookings.settings.save'), ['booking_remind_days' => '৩'])->assertSessionHasNoErrors();
        $this->assertSame(['booking_income_auto' => false, 'booking_notice' => false, 'booking_remind_days' => 3], BookingSettings::of(Business::query()->findOrFail($this->agency->getKey())));
        $this->put(route('panel.travel_bookings.settings.save'), ['booking_remind_days' => '৯৯'])->assertSessionHasErrors('booking_remind_days');
        $booking = $this->book();
        $sets = collect(ExportSets::business($this->agency)['sets'])->keyBy('key');
        foreach (['travel_bookings', 'travel_booking_lines', 'travel_dues'] as $table) {
            $this->assertGreaterThan(0, $sets[$table]['query']->count(), $table);
        }
        Bookings::name($booking, [(string) $booking->lines()->first()->getKey() => ['name' => 'ছোট ভাই']], (string) $this->agencyOwner->getKey());
        $this->agency->forceFill(['status' => 'closed'])->save();
        Bookings::forget((string) $this->agencyOwner->getKey());
        $this->assertSame(0, DB::table('travel_booking_lines')->whereNotNull('name')->count());
    }

    public function test_the_demo_rows_fit_the_books_and_are_made_once(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(TravelDemoSeeder::class);
        $this->seed(TravelDemoSeeder::class);
        $demo = TravelDemoSeeder::business();
        $of = TravelBooking::query()->withoutGlobalScope('business')->where('business_id', $demo->getKey());
        $this->assertSame(['active' => 2, 'cancelled' => 1], $of->groupBy('state')->selectRaw('state, count(*) as n')->orderBy('state')->pluck('n', 'state')->all());
        $this->assertSame(27500000, DueList::heldInBooks($demo));
    }

    /** @param list<string> $urls */
    private function pages(array $urls): void
    {
        foreach (['bn', 'en'] as $lang) {
            foreach ($urls as $url) {
                $html = (string) $this->withSession(['locale' => $lang])->get($url)->assertOk()->getContent();
                $html = (string) preg_replace(['/<script.*?<\/script>/s', '/<style.*?<\/style>/s', '/(href|action|formaction|src)="[^"]*"/'], '', $html);
                $this->assertDoesNotMatchRegularExpression('/(travel_bookings|travel_packages|travellers|ui|vouchers|reports)\.[a-z_]+/', $html, $lang.' '.$url);
                $this->assertDoesNotMatchRegularExpression('/@(if|elseif|else|endif|include|foreach|endforeach|class|error|php|csrf|checked|selected|section)\b/', $html, $lang.' '.$url);

                if ($lang === 'en' && preg_match('/<main.*?<\/main>/s', $html, $main) === 1) {
                    $left = str_replace(['৳', '০-৯', '০১৭১২৩৪৫৬৭৮'], '', $main[0]);
                    $this->assertSame([], preg_match_all('/.{0,40}[\x{0980}-\x{09FF}]+.{0,40}/u', $left, $found) > 0 ? $found[0] : [], $url);
                }
            }
        }
    }
}
