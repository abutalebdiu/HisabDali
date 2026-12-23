<?php

namespace App\Modules\DriverLedger\Tests;

use App\Models\User;
use App\Modules\DriverLedger\Models\DriverNote;
use App\Modules\DriverLedger\Models\DriverView;
use App\Modules\DriverLedger\Support\DriverViews;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyLink;
use App\Modules\Parties\Support\PartyLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M38.06 The driver sees the own account, and nobody else does: not before both sides agreed, not after it ended, not with another number. Added by hand (batch 24). */
class OwnAccountTest extends TestCase
{
    use DriverLedgerTestSetup;
    use RefreshDatabase;

    private function url(string $viewId): string
    {
        return route('account.driver_accounts.show', $viewId);
    }

    private function sees(User $user, DriverView $view): void
    {
        $this->at($user)->get($this->url((string) $view->id))->assertOk();
        $this->assertCount(1, DriverViews::live($user->fresh()));
    }

    private function seesNothing(User $user, DriverView $view, string $about = ''): void
    {
        $this->at($user)->get($this->url((string) $view->id))->assertNotFound();
        $this->get(route('account.driver_accounts.index'))->assertOk()->assertDontSee('"'.$this->url((string) $view->id).'"', false);
        $this->post(route('account.driver_accounts.note', $view->id), ['day' => self::DAY, 'body' => 'মেলে না', 'form_key' => (string) Str::uuid()])->assertNotFound();
        $this->assertCount(0, DriverViews::live($user->fresh()), $about);
    }

    public function test_both_sides_agree_by_pressing_and_then_he_sees_his_account(): void
    {
        [$owner, $business, $driver] = $this->ready(700, self::MOBILE);
        $this->openDay($business);
        $rahim = $this->account();
        $book = route('panel.driver_ledger.show', $driver);

        // Off at the start.
        $this->assertSame(0, DriverView::query()->withoutGlobalScope('business')->count());
        $this->get($book)->assertOk()->assertSee(__('driver_ledger.own.open'));
        $this->post(route('panel.driver_ledger.view.open', $driver))->assertRedirect($book.'#own')->assertSessionHas('success');
        $view = DriverView::query()->withoutGlobalScope('business')->sole();
        $this->get($book)->assertSee(__('driver_ledger.own.chips.waiting'))->assertDontSee('রহিম উদ্দিন');
        $this->assertSame(1, Notification::query()->where('user_id', $rahim->id)->where('type', 'party.link_request')->where('channel', 'in_app')->count());

        // Asked, not agreed: only the question, no figure.
        $this->at($rahim)->get(route('account.driver_accounts.index'))->assertOk()->assertSee($business->name)->assertSee(__('driver_account.yes'))->assertDontSee('৭০০');
        $this->get($this->url((string) $view->id))->assertNotFound();
        $this->post(route('account.driver_accounts.answer', $view->id), ['yes' => '1'])->assertSessionHas('status');
        $this->get($this->url((string) $view->id))->assertNotFound();
        $this->assertStringContainsString('/panel/driver_ledger/', (string) Notification::query()->where('user_id', $owner->id)->where('type', 'party.link_accepted')->where('channel', 'in_app')->value('url'));

        // The business sees the name of the account and says yes.
        $this->flushSession();
        $this->asMember($owner, $business);
        $this->get($book)->assertSee('রহিম উদ্দিন')->assertSee(__('driver_ledger.own.yes'));
        $this->post(route('panel.driver_ledger.view.confirm', $driver), ['view' => (string) $view->id, 'yes' => '1'])->assertSessionHas('success');

        $page = $this->at($rahim)->get($this->url((string) $view->id))->assertOk()->assertSee($business->name)->assertSee('৭০০')->assertSee('১১-১১১১');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertSame(1, Notification::query()->where('user_id', $rahim->id)->where('type', 'driver.account')->where('channel', 'in_app')->count());
        $this->get(route('account.driver_accounts.index'))->assertSee('"'.$this->url((string) $view->id).'"', false);
        // The link gives no more than this: the ordinary statement of M10.03 stays shut.
        $this->assertFalse(PartyLink::query()->withoutGlobalScope('business')->sole()->allow_statement);
        $this->assertSame(0, DB::table('sms_messages')->count());
    }

    public function test_another_person_and_a_guest_see_nothing(): void
    {
        [$owner, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);
        $this->sees($rahim, $view);

        $this->seesNothing($this->account('+8801712000002', 'অন্য মানুষ'), $view);
        // Not even the owner of the business on the driver's own page.
        $this->seesNothing($owner, $view);
        auth()->logout();
        $this->flushSession();
        $this->get($this->url((string) $view->id))->assertRedirect(route('login'));
    }

    public function test_a_stranger_cannot_answer_what_was_asked_of_another_number(): void
    {
        [, $business, $driver] = $this->ready(700, self::MOBILE);
        $view = DriverViews::open($driver, (string) $business->owner_id);
        $stranger = $this->account('+8801712000002', 'অন্য মানুষ');

        $this->at($stranger)->get(route('account.driver_accounts.index'))->assertOk()->assertDontSee($business->name);
        $this->post(route('account.driver_accounts.answer', $view->id), ['yes' => '1'])->assertSessionHas('error');
        $this->assertSame(PartyLink::PENDING, $view->link()->value('status'));

        // The right number, not proved by a code: neither.
        $unproved = $this->account(proved: false);
        $this->at($unproved)->get(route('account.driver_accounts.index'))->assertOk()->assertDontSee($business->name)->assertSee(__('driver_account.prove'));
        $this->post(route('account.driver_accounts.answer', $view->id), ['yes' => '1'])->assertRedirect(route('mobile.prove'));
        $this->assertSame(PartyLink::PENDING, $view->link()->value('status'));
    }

    public function test_a_wrong_number_that_says_yes_is_stopped_by_the_name(): void
    {
        [$owner, $business, $driver] = $this->ready(700, self::MOBILE);
        $other = $this->account(name: 'সালমা');
        $view = DriverViews::open($driver, (string) $business->owner_id);
        DriverViews::answer($other, (string) $view->id, true);

        $this->get(route('panel.driver_ledger.show', $driver))->assertSee('সালমা');
        $this->post(route('panel.driver_ledger.view.confirm', $driver), ['view' => (string) $view->id, 'yes' => '0'])->assertSessionHas('success');
        $this->assertSame('not_him', $view->fresh()->closed_why);
        $this->seesNothing($other, $view);
        $this->assertSame(PartyLink::CANCELLED, $view->link()->value('status'));

        // The answer to an opening that is over does nothing.
        $this->flushSession();
        $this->asMember($owner, $business);
        $this->post(route('panel.driver_ledger.view.confirm', $driver), ['view' => (string) $view->id, 'yes' => '1'])->assertSessionHas('error');
    }

    public function test_a_no_is_not_told_to_the_business(): void
    {
        [, $business, $driver] = $this->ready(700, self::MOBILE);
        $view = DriverViews::open($driver, (string) $business->owner_id);
        $user = $this->account();
        DriverViews::answer($user, (string) $view->id, false);

        $this->assertSame('waiting', DriverViews::of($driver)['state']);
        $this->assertCount(0, DriverViews::waiting($user)['asks']);
        $this->travel(31)->days();
        $this->assertSame(['off', 'no_answer'], [($now = DriverViews::of($driver))['state'], $now['last']->closed_why]);
    }

    public function test_it_ends_when_the_business_closes_it_the_driver_leaves_or_he_stops_it(): void
    {
        [$owner, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);

        $this->delete(route('panel.driver_ledger.view.close', $driver))->assertSessionHas('success');
        $this->seesNothing($rahim, $view);
        $this->assertSame(PartyLink::ENDED, $view->link()->value('status'));
        $this->assertNull($driver->party()->value('linked_user_id'));

        // Opened again it needs both sides again.
        $this->asMember($owner, $business);
        $second = DriverViews::open($driver, (string) $owner->id);
        $this->seesNothing($rahim, $second);
        DriverViews::answer($rahim, (string) $second->id, true);
        DriverViews::confirm($driver, (string) $second->id, (string) $owner->id);
        $this->sees($rahim, $second);

        Drivers::leave($driver, self::DAY, 'চাকরি ছেড়েছেন');
        $this->assertSame('left', $second->fresh()->closed_why);
        $this->seesNothing($rahim, $second);
        Drivers::back($driver);
        $this->seesNothing($rahim, $second);

        $third = $this->opened($business, $driver->fresh(['party']), $rahim);
        $this->at($rahim)->post(route('account.driver_accounts.end', $third->id))->assertSessionHas('status');
        $this->assertSame('driver', $third->fresh()->closed_why);
        $this->seesNothing($rahim, $third);

        // Not more than so often: each time asks a person at that number.
        $this->asMember($owner, $business);
        $this->post(route('panel.driver_ledger.view.open', $driver))->assertSessionHas('error', __('driver_ledger.errors.often', ['count' => '৩', 'days' => '৩০']));
    }

    public function test_a_changed_mobile_of_the_driver_ends_it_for_the_old_and_the_new_number(): void
    {
        [, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);
        $new = $this->account('+8801712000009', 'নতুন মানুষ');

        // Straight in the table: nobody closed the row yet, and still nothing shows.
        DB::table('parties')->where('id', $driver->party_id)->update(['mobile' => '+8801712000009']);
        $this->assertNull($view->fresh()->closed_at);
        $this->seesNothing($rahim, $view);
        $this->seesNothing($new, $view);
        $this->assertNull(DriverViews::userOf((string) $business->id, (string) $driver->party_id));
        $this->assertSame(['closed' => 1, 'deleted' => 0], DriverViews::run());
        $this->assertSame('number', $view->fresh()->closed_why);

        // The old number back does not bring it back.
        DB::table('parties')->where('id', $driver->party_id)->update(['mobile' => self::MOBILE]);
        $this->seesNothing($rahim, $view);
    }

    public function test_changing_the_number_on_the_page_of_the_driver_closes_it_at_once(): void
    {
        [$user, $business, $driver] = $this->ready(700, self::MOBILE);
        $view = $this->opened($business, $driver, $this->account());
        Drivers::change($driver, ['name' => 'রহিম', 'mobile' => '+8801712000009', 'joined_on' => '2026-01-01'], [], (string) $user->id);
        $this->assertSame('number', $view->fresh()->closed_why);
        $this->assertSame('ended', $view->link()->value('status'));
    }

    /** Batch 27: as ordinary links since batch 26. Before it ended for good, and the driver had to be asked again. */
    public function test_a_changed_mobile_of_the_account_pauses_it_until_the_business_has_looked(): void
    {
        [, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);

        $rahim->forceFill(['mobile_verified_at' => null])->save();
        $this->assertCount(0, DriverViews::live($rahim->fresh()));
        $rahim->forceFill(['mobile' => '+8801712000009', 'mobile_verified_at' => now()])->save();
        // Somebody else has the old number now.
        $next = $this->account();
        $this->seesNothing($rahim, $view);
        $this->seesNothing($next, $view);
        DriverViews::run();
        $this->assertNull($view->fresh()->closed_at);
        $this->assertNull(DriverViews::userOf((string) $business->id, (string) $driver->party_id));
        $this->assertSame([(string) $driver->id => 'paused'], DriverViews::states((string) $business->id, [(string) $driver->id]));
        // The driver reads why; the one who has the old number now reads nothing of it.
        $words = __('driver_account.paused', ['business' => $business->name]);
        $this->at($rahim)->get(route('account.driver_accounts.index'))->assertOk()->assertSee($words);
        $this->at($next)->get(route('account.driver_accounts.index'))->assertOk()->assertDontSee($words)->assertDontSee($business->name);

        // Another view than the one on the page is refused; "the same person" shows it again.
        $this->asMember(User::query()->findOrFail($business->owner_id), $business);
        $book = route('panel.driver_ledger.show', $driver);
        $this->get($book)->assertOk()->assertSee(__('driver_ledger.own.same'))->assertDontSee('01712000009');
        $this->post(route('panel.driver_ledger.view.same', $driver), ['view' => (string) Str::uuid()])->assertSessionHas('error');
        $this->post(route('panel.driver_ledger.view.same', $driver), ['view' => (string) $view->id])->assertRedirect($book.'#own')->assertSessionHas('success');
        $this->get($book)->assertSee(__('driver_ledger.own.chips.open'));
        $this->sees($rahim, $view);
        $this->seesNothing($next, $view);
        app()->setLocale('en');
        $this->get(route('account.driver_accounts.index'))->assertOk()->assertDontSee('driver_account.');
    }

    /** The business may also stop it; opened again it asks the one who has the number now, and never uses the old agreement. */
    public function test_a_paused_view_can_be_stopped_and_asked_anew(): void
    {
        [, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);
        $rahim->forceFill(['mobile' => '+8801712000009'])->save();
        $next = $this->account();

        $told = fn () => Notification::query()->where('user_id', $rahim->id)->where('type', 'driver.account')->count();
        $before = $told();
        $this->assertGreaterThan(0, $before);

        DriverViews::close($driver, 'business', (string) $business->owner_id);
        $this->assertSame(['business', 'ended'], [$view->fresh()->closed_why, $view->link()->value('status')]);
        // Nothing is said to an account whose number is another one now.
        $this->assertSame($before, $told());
        $again = DriverViews::open($driver, (string) $business->owner_id);
        $this->assertCount(1, DriverViews::waiting($next)['asks']);
        $this->seesNothing($rahim, $again);
    }

    /** The driver tells the new number and the business writes it on his page: one person, one number, so it goes on. */
    public function test_the_new_number_on_both_sides_goes_on(): void
    {
        [$user, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);
        $rahim->forceFill(['mobile' => '+8801712000009'])->save();
        $this->seesNothing($rahim, $view);

        Drivers::change($driver, ['name' => 'রহিম', 'mobile' => '+8801712000009', 'joined_on' => '2026-01-01'], [], (string) $user->id);
        $this->assertNull($view->fresh()->closed_at);
        $this->sees($rahim, $view);
    }

    public function test_the_module_off_or_a_closed_business_shows_nothing(): void
    {
        [, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);

        DB::table('business_modules')->where('business_id', $business->id)->where('module', 'M38')->update(['enabled' => false]);
        $this->seesNothing($rahim, $view, 'module off');
        DriverViews::run();
        DB::table('business_modules')->where('business_id', $business->id)->where('module', 'M38')->update(['enabled' => true]);
        $this->sees($rahim, $view);
        DB::table('businesses')->where('id', $business->id)->update(['status' => 'closed']);
        $this->seesNothing($rahim, $view, 'closed');
        DriverViews::run();
        $this->assertSame('gone', $view->fresh()->closed_why);
    }

    public function test_he_sees_only_his_own_in_each_business_and_no_secret_of_the_owner(): void
    {
        [$owner, $business, $driver] = $this->ready(700, self::MOBILE);
        $karim = $this->driver($business, 'করিম শেখ', '+8801712000005');
        $this->target($business, $this->duty($business, $this->vehicle($business, 'ঢাকা থ ২২-২২২২'), $karim), 911);
        $this->openDay($business);
        $this->oldMoney($business, $driver, 200, self::DAY);
        $this->letOff($business, $driver, 60);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);

        // A second business where he drives too, which opened nothing.
        [$second, $other] = $this->owner();
        $there = $this->driver($other, 'রহিম', self::MOBILE);
        $this->target($other, $this->duty($other, $this->vehicle($other, 'ঢাকা থ ৩৩-৩৩৩৩'), $there), 823);
        $this->openDay($other);

        $html = (string) $this->at($rahim)->get($this->url((string) $view->id))->assertOk()->getContent();
        $this->assertStringContainsString('৪৪০', $html);

        foreach (['করিম', '২২-২২২২', '৯১১', '৩৩-৩৩৩৩', '৮২৩', 'গোপন কারণ', $owner->name, '01712000005', self::MOBILE, '/panel/'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, $secret);
        }

        $this->assertCount(1, DriverViews::live($rahim));
        // Opened there as well, he has two, each its own.
        $two = $this->opened($other, $there, $rahim);
        $this->at($rahim)->get($this->url((string) $two->id))->assertOk()->assertSee('৩৩-৩৩৩৩')->assertDontSee('১১-১১১১');
        $this->assertCount(2, DriverViews::live($rahim));
    }

    public function test_a_link_of_the_ordinary_kind_is_used_and_kept(): void
    {
        [, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $link = PartyLinks::request($driver->party, true, (string) $business->owner_id);
        PartyLinks::accept($link, $rahim);
        PartyLinks::confirm($link, (string) $business->owner_id);
        $this->assertCount(0, DriverViews::live($rahim), 'a link alone opens nothing');

        $view = DriverViews::open($driver, (string) $business->owner_id);
        $this->assertFalse($view->made_link);
        $this->sees($rahim, $view);
        DriverViews::close($driver, 'business', (string) $business->owner_id);
        $this->seesNothing($rahim, $view);
        $this->assertSame(PartyLink::LINKED, $link->fresh()->status);

        // Ended on the page of links, the look at the account ends with it.
        $view = DriverViews::open($driver, (string) $business->owner_id);
        PartyLinks::endByUser($link->fresh(), $rahim);
        $this->seesNothing($rahim, $view);
        $this->assertSame('off', DriverViews::of($driver)['state']);
    }

    public function test_only_who_may_opens_it_and_only_for_a_driver_with_a_number(): void
    {
        [$owner, $business, $driver] = $this->ready();
        $this->post(route('panel.driver_ledger.view.open', $driver))->assertSessionHas('error', __('driver_ledger.errors.mobile', ['name' => 'রহিম']));
        Party::query()->withoutGlobalScope('business')->whereKey($driver->party_id)->update(['mobile' => self::MOBILE]);

        $this->signInStaff($business, 'viewer');
        $this->get(route('panel.driver_ledger.show', $driver))->assertOk()->assertDontSee(route('panel.driver_ledger.view.open', $driver));
        $this->post(route('panel.driver_ledger.view.open', $driver))->assertForbidden();
        $this->delete(route('panel.driver_ledger.view.close', $driver))->assertForbidden();

        // Another business finds no such driver.
        $this->owner();
        $this->get(route('panel.driver_ledger.show', $driver))->assertNotFound();
        $this->post(route('panel.driver_ledger.view.open', $driver))->assertNotFound();
        $this->assertSame(0, DriverView::query()->withoutGlobalScope('business')->count());

        $this->asMember($owner, $business);
        $this->post(route('panel.driver_ledger.view.open', $driver))->assertSessionHas('success');
        // Pressed twice it is one.
        $this->post(route('panel.driver_ledger.view.open', $driver));
        $this->assertSame([1, 1], [DriverView::query()->withoutGlobalScope('business')->count(), PartyLink::query()->withoutGlobalScope('business')->count()]);
    }

    public function test_a_note_is_sent_answered_and_settled(): void
    {
        [$owner, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);
        $send = route('account.driver_accounts.note', $view->id);
        $form = ['day' => '২০২৬-১২-২৩', 'body' => 'ওই দিন ৭০০ দিয়েছি', 'form_key' => (string) Str::uuid()];

        $this->at($rahim)->post($send, $form)->assertSessionHas('status');
        $this->post($send, $form);
        $note = DriverNote::query()->withoutGlobalScope('business')->sole();
        $this->assertSame([self::DAY, 'open'], [$note->day->toDateString(), $note->state]);
        $this->assertSame(1, Notification::query()->where('user_id', $owner->id)->where('type', 'driver.note')->where('channel', 'in_app')->count());
        $this->post($send, ['day' => '2026-01-01', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('day');
        $this->post($send, ['body' => '', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('body');

        foreach (range(1, 5) as $i) {
            $response = $this->post($send, ['form_key' => (string) Str::uuid()] + $form);
        }
        $response->assertSessionHasErrors('body');
        $this->assertSame(5, DriverNote::query()->withoutGlobalScope('business')->count());

        // Another driver's note is not found; a member without the right may not answer.
        $this->flushSession();
        $this->asMember($owner, $business);
        $karim = $this->driver($business, 'করিম');
        $this->post(route('panel.driver_ledger.notes.answer', [$karim, $note]), ['answer' => 'ঠিক আছে'])->assertNotFound();
        $this->get(route('panel.driver_ledger.index'))->assertSee('ওই দিন ৭০০ দিয়েছি');
        $this->post(route('panel.driver_ledger.notes.answer', [$driver, $note]), ['answer' => 'ঠিক করে দিয়েছি'])->assertSessionHas('success');
        $this->post(route('panel.driver_ledger.notes.answer', [$driver, $note]), ['answer' => 'আবার'])->assertSessionHas('error');
        $this->assertSame('ঠিক করে দিয়েছি', $note->fresh()->answer);
        $this->assertSame(70000, $this->owes($business, $driver), 'a note changes no book');
        $this->signInStaff($business, 'viewer');
        $this->post(route('panel.driver_ledger.notes.close', [$driver, $note]))->assertForbidden();

        $this->at($rahim)->get($this->url((string) $view->id))->assertSee('ঠিক করে দিয়েছি');
        $this->post(route('account.driver_accounts.note.close', [$view->id, $note->id]))->assertSessionHas('status');
        $this->assertSame(['closed', 'driver'], [$note->fresh()->state, $note->fresh()->closed_side]);
    }

    public function test_a_deleted_account_leaves_no_note_and_no_view_and_old_ones_go(): void
    {
        [, $business, $driver] = $this->ready(700, self::MOBILE);
        $rahim = $this->account();
        $view = $this->opened($business, $driver, $rahim);
        $this->at($rahim)->post(route('account.driver_accounts.note', $view->id), ['day' => self::DAY, 'body' => 'মেলে না', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();

        DriverViews::forget((string) $rahim->id);
        $this->assertSame([0, 'gone'], [DriverNote::query()->withoutGlobalScope('business')->count(), $view->fresh()->closed_why]);
        $this->travel(13)->months();
        $this->assertSame(1, DriverViews::run()['deleted']);
        // Notes to the change log hold no number.
        $this->assertStringNotContainsString('1712000001', (string) DB::table('audit_logs')->where('event', 'like', 'transport.driver_view%')->get()->toJson());
    }
}
