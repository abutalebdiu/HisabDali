<?php

namespace App\Modules\AreaMessages\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AreaMessages\Models\AreaMessage;
use App\Modules\AreaMessages\Support\AreaAudience;
use App\Modules\AreaMessages\Support\AreaMessageException;
use App\Modules\AreaMessages\Support\AreaMessages;
use App\Modules\AreaMessages\Support\AreaSender;
use App\Modules\AreaMessages\Support\AreaSettings;
use App\Modules\AreaMessages\Support\NewsStops;
use App\Modules\Locations\Tests\LocationTree;
use App\Modules\Notifications\Database\Seeders\NotificationTemplatesSeeder;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Privacy\Support\Consents;
use App\Modules\Sms\Support\SmsGateway;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M22.05 Messages to everybody in a place: who is in it, two admins, waves without anybody twice, stopping, SMS with its limits, the switch for news. Added by hand (batch 18). */
class AreaMessagesTest extends TestCase
{
    use LocationTree;
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $tree;

    private User $writer;

    private object $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        // A Tuesday, 12:00 in Dhaka.
        Carbon::setTestNow(Carbon::parse('2026-12-22 06:00:00'));
        AreaSettings::fake([]);
        $this->tree = $this->locationTree();
        $this->sms = new class implements SmsGateway
        {
            /** @var list<array{0: string, 1: string}> */
            public array $sent = [];

            public ?string $refuse = null;

            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                $this->sent[] = [$mobile, $body];

                return ['ok' => $mobile !== $this->refuse, 'provider_ref' => 'x', 'error' => $mobile !== $this->refuse ? null : 'refused'];
            }
        };
        $this->app->instance(SmsGateway::class, $this->sms);
        $this->writer = $this->signInAdmin(['content']);
        $this->writer->forceFill(['district' => null, 'upazila' => null])->save();
    }

    protected function tearDown(): void
    {
        AreaSettings::fake(null);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function person(array $over = []): User
    {
        $user = User::factory()->create();
        $user->forceFill($over + ['district' => null, 'upazila' => null, 'location_level' => null, 'location_id' => null])->save();

        return $user;
    }

    private function business(User $owner, string $type = 'farm', string $upazila = 'সাভার', string $district = 'dhaka'): Business
    {
        $business = new Business;
        $business->forceFill(['owner_id' => $owner->id, 'name' => 'ব্যবসা', 'type' => $type, 'district' => $district, 'upazila' => $upazila, 'status' => 'active'])->save();

        return $business;
    }

    private function at(string $key): string
    {
        return $this->tree[$key]->level().':'.$this->tree[$key]->id;
    }

    private function form(array $over = []): array
    {
        return $over + [
            'kind' => 'important', 'place' => $this->at('savar'), 'who' => 'everyone', 'title_bn' => 'বন্যার সতর্কতা', 'title_en' => 'Flood warning',
            'body_bn' => 'আগামী দুই দিন {পানি} বাড়তে পারে। গবাদি পশু উঁচু জায়গায় রাখুন।', 'body_en' => 'Water may rise for two days. Keep cattle on high ground.', 'link' => '/help',
        ];
    }

    private function draft(array $over = []): AreaMessage
    {
        $values = $this->form($over);

        return AreaMessages::save(null, $values + ['title_en' => null, 'body_en' => null, 'link' => null], (string) $this->writer->id);
    }

    private function approved(array $over = []): AreaMessage
    {
        $approver = $this->signInAdmin(['operations']);
        $approver->forceFill(['district' => null, 'upazila' => null])->save();
        $message = AreaMessages::ask($this->draft($over), (string) $this->writer->id);

        return AreaMessages::approve($message, (string) $approver->id);
    }

    /** @return list<string> names are ids here */
    private function reached(array $over): array
    {
        return AreaAudience::query($this->draft($over))->pluck('id')->map(strval(...))->sort()->values()->all();
    }

    private function same(array $users, array $over): void
    {
        $this->assertSame(collect($users)->map(fn (User $u) => (string) $u->id)->sort()->values()->all(), $this->reached($over), json_encode($over, JSON_UNESCAPED_UNICODE));
    }

    private function notices(User $user, string $type = 'area.important', string $channel = 'in_app'): int
    {
        return Notification::query()->where('user_id', $user->id)->where('type', $type)->where('channel', $channel)->count();
    }

    /** Both languages, no word missing. */
    private function reads(string $url): TestResponse
    {
        foreach (['en', 'bn'] as $locale) {
            $page = $this->withSession(['locale' => $locale])->get($url)->assertOk();
            $this->assertDoesNotMatchRegularExpression('/\b(area_messages|locations|ui)\.[a-z_]+(\.[a-z_]+)*\b/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $page->getContent())), $url);
        }

        return $page;
    }

    public function test_a_place_covers_everything_below_it_and_nobody_else(): void
    {
        DB::table('users')->where('id', $this->writer->id)->update(['status' => 'locked']);
        $savar = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $english = $this->person(['district' => 'dhaka', 'upazila' => 'Savar']);
        $dhamrai = $this->person(['district' => 'dhaka', 'upazila' => 'ধামরাই']);
        $village = $this->person(['location_level' => 'village', 'location_id' => $this->tree['village']->id]);
        $town = $this->person(['location_level' => 'union', 'location_id' => $this->tree['pourashava']->id]);
        $inDistrict = $this->person(['location_level' => 'district', 'location_id' => $this->tree['district']->id]);
        $nowhere = $this->person();
        $bogura = $this->person(['district' => 'bogura', 'upazila' => 'শেরপুর']);
        $locked = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার', 'status' => 'locked']);
        // Lives in Bogura by the old field, but picked a village of Savar.
        $moved = $this->person(['district' => 'bogura', 'upazila' => 'শেরপুর', 'location_level' => 'village', 'location_id' => $this->tree['village']->id]);
        // An owner is where the business is too.
        $farmer = $this->person(['district' => 'bogura', 'upazila' => 'শেরপুর']);
        $this->business($farmer);
        $closed = $this->person();
        $this->business($closed)->forceFill(['status' => 'closed'])->save();
        $all = [$savar, $english, $dhamrai, $village, $town, $inDistrict, $moved, $farmer];

        $this->same($all, ['place' => $this->at('division')]);
        $this->same($all, ['place' => $this->at('district')]);
        $this->same([$savar, $english, $village, $town, $moved, $farmer], ['place' => $this->at('savar')]);
        $this->same([$dhamrai], ['place' => $this->at('dhamrai')]);
        $this->same([$village, $moved], ['place' => $this->at('union')]);
        $this->same([$town], ['place' => $this->at('pourashava')]);
        // Without a place only the whole country's.
        $this->same([...$all, $nowhere, $bogura, $closed], ['place' => 'country']);
        $this->assertNotContains((string) $locked->id, $this->reached(['place' => 'country']));

        // Owners by kind of business, and buyers.
        $shop = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->business($shop, 'retail');
        $this->same([$farmer, $shop], ['who' => 'owners']);
        $this->same([$farmer], ['who' => 'owners', 'business_types' => ['farm']]);
        $this->same([], ['who' => 'owners', 'place' => $this->at('dhamrai')]);
        $this->same([], ['who' => 'buyers']);
        foreach ([$savar, $bogura] as $buyer) {
            DB::table('shop_orders')->insert(['id' => (string) Str::uuid7(), 'number' => 'W-'.Str::random(6), 'client_key' => (string) Str::uuid(), 'buyer_user_id' => $buyer->id, 'buyer_name' => 'ক', 'buyer_mobile' => '', 'payment_method' => 'cod', 'sellers' => 1, 'items_paisa' => 100, 'vat_paisa' => 0, 'delivery_paisa' => 0, 'total_paisa' => 100, 'placed_at' => now()]);
        }
        $this->same([$savar], ['who' => 'buyers']);
        $this->same([$savar, $bogura], ['who' => 'buyers', 'place' => 'country']);

        // A place that was merged into another one.
        $this->tree['dhamrai']->forceFill(['status' => 'merged', 'replaced_by_id' => $this->tree['savar']->id])->save();
        $this->assertContains((string) $dhamrai->id, $this->reached(['place' => $this->at('savar')]));
    }

    public function test_news_can_be_switched_off_and_important_ones_not(): void
    {
        $user = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $said_no = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        Consents::setOptional($said_no, 'marketing', true, 'web');
        Carbon::setTestNow(now()->addSecond());
        Consents::setOptional($said_no, 'marketing', false, 'web');
        $this->same([$user], ['kind' => 'news']);

        $this->actingAs($user, 'web');
        $this->reads(route('account.notices'))->assertSee(__('area_messages.person.switch_off', [], 'bn'));
        $this->post(route('account.news'), ['news' => 0])->assertSessionHas('status');
        $this->assertFalse(NewsStops::wants($user));
        $this->get(route('account.notices'))->assertSee(__('area_messages.person.switch_on'));
        $this->same([], ['kind' => 'news']);
        $this->same([$user, $said_no], []);
        $this->post(route('account.news'), ['news' => 1]);
        $this->assertTrue(NewsStops::wants($user));

        // They stop it after the list was made, before their wave.
        $late = $this->approved(['kind' => 'news']);
        AreaSettings::fake([]);
        config(['hisabdali.area_messages.batch' => 0]);
        AreaSender::run();
        $this->assertSame('sending', $late->refresh()->state);
        NewsStops::set($user, false);
        config(['hisabdali.area_messages.batch' => 200]);
        AreaSender::run();
        $this->assertSame([0, 'done', 1], [$this->notices($user, 'area.news'), $late->refresh()->state, AreaSender::figures($late)['skipped']]);

        // An account that is deleted takes its switch along.
        AccountDeletion::request($user, 'web', null);
        Carbon::setTestNow(now()->addDays(31));
        AccountDeletion::runDue();
        $this->assertSame(0, DB::table('area_message_stops')->count());

        $this->app['auth']->guard('web')->logout();
        $this->app['auth']->shouldUse('web');
        $this->post(route('account.news'), ['news' => 0])->assertRedirect(route('login'));
        ['user' => $owner] = $this->signInOwner();
        $this->reads(route('panel.notifications.preferences'))->assertSee(__('area_messages.person.title', [], 'bn'));
        $this->assertTrue(NewsStops::wants($owner));
    }

    public function test_writing_it_choosing_the_place_and_asking_a_second_admin(): void
    {
        $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->reads(route('admin.area_messages.index'));
        $this->get(route('admin.area_messages.create'))->assertRedirect(route('admin.area_messages.place'));
        $this->reads(route('admin.area_messages.place'))->assertSee('ঢাকা');
        $this->reads(route('admin.area_messages.place', ['at' => $this->at('savar')]))->assertSee('আশুলিয়া');
        $this->reads(route('admin.area_messages.place', ['at' => $this->at('union')]));
        $this->get(route('admin.area_messages.place', ['q' => 'savar']))->assertSee(route('admin.area_messages.create', ['place' => $this->at('savar')]));
        $this->get(route('admin.area_messages.place', ['q' => ['x'], 'at' => 'village:'.$this->tree['village']->id]))->assertOk();
        $this->reads(route('admin.area_messages.create', ['place' => $this->at('savar')]))->assertSee('সাভার, ঢাকা');

        $send = fn (array $over) => $this->post(route('admin.area_messages.store'), $this->form($over));
        foreach (['https://evil.example/x', '//evil.example', 'javascript:alert(1)', '/admin/settings', '/shop/../admin', 'http://localhost/x'] as $bad) {
            $send(['link' => $bad])->assertSessionHasErrors('link');
        }
        $send(['place' => 'district:'.Str::uuid()])->assertSessionHasErrors('place');
        $send(['title_bn' => '', 'body_bn' => str_repeat('ক', 481), 'kind' => 'x', 'who' => 'y'])->assertSessionHasErrors(['title_bn', 'body_bn', 'kind', 'who']);
        $send(['send_day' => '2026-12-21', 'send_time' => '10:00'])->assertSessionHasErrors('send_day');
        $send(['by_sms' => 1])->assertSessionHasErrors('sms_bn');
        $send(['by_sms' => 1, 'sms_bn' => str_repeat('ক', 300)])->assertSessionHasErrors('sms_bn');
        $this->assertSame(0, AreaMessage::query()->count());
        $send(['send_day' => '২০২৬-১২-২৩', 'send_time' => '০৯:৩০', 'link' => config('app.url').'/help?x=1'])->assertSessionHasNoErrors();
        $message = AreaMessage::query()->sole();
        $this->assertSame(['draft', 'upazila', 'সাভার, ঢাকা', 'Savar, Dhaka', '/help?x=1', '2026-12-23 03:30'], [$message->state, $message->level, $message->place_bn, $message->place_en, $message->link, $message->send_at->format('Y-m-d H:i')]);

        $show = route('admin.area_messages.show', $message);
        $this->reads($show)->assertSee('১ জন');
        $this->reads(route('admin.area_messages.edit', $message));
        $this->put(route('admin.area_messages.update', $message), $this->form(['place' => $this->at('dhamrai')]))->assertSessionHasNoErrors();
        // Nobody lives there.
        $this->post(route('admin.area_messages.ask', $message))->assertSessionHas('error', __('area_messages.errors.nobody'));
        $this->put(route('admin.area_messages.update', $message), $this->form())->assertSessionHasNoErrors();
        $this->post(route('admin.area_messages.ask', $message))->assertSessionHas('success');
        $this->assertSame(['asked', 1], [$message->refresh()->state, $message->expected['people']]);
        $this->put(route('admin.area_messages.update', $message), $this->form(['title_bn' => 'অন্য কথা']))->assertSessionHas('error');
        $this->delete(route('admin.area_messages.destroy', $message))->assertSessionHas('error');
        // A writer cannot approve, in no way.
        $this->post(route('admin.area_messages.approve', $message))->assertForbidden();
        DB::table('platform_admins')->where('user_id', $this->writer->id)->update(['roles' => json_encode(['super'])]);
        $this->freshAccess();
        $this->app['auth']->guard('admin')->setUser($this->writer->fresh());
        $this->reads($show)->assertSee(__('area_messages.errors.own', [], 'bn'))->assertDontSee(route('admin.area_messages.approve', $message));
        $this->post(route('admin.area_messages.approve', $message))->assertSessionHas('error', __('area_messages.errors.own'));
        try {
            DB::transaction(fn () => DB::table('area_messages')->update(['approved_by' => $this->writer->id]));
            $this->fail('The database let a writer approve.');
        } catch (QueryException) {
        }

        $second = $this->signInAdmin(['operations']);
        $this->post(route('admin.area_messages.reject', $message), [])->assertSessionHasErrors('reason');
        $this->post(route('admin.area_messages.reject', $message), ['reason' => 'তারিখ লিখুন'])->assertSessionHas('success');
        $this->assertSame(['draft', 1], [$message->refresh()->state, $this->notices($this->writer, 'area.for_admin')]);
        AreaMessages::ask($message, (string) $this->writer->id);
        $this->assertSame(1, $this->notices($second, 'area.for_admin'));
        $this->post(route('admin.area_messages.approve', $message))->assertSessionHas('success');
        $this->assertSame(['approved', (string) $second->id], [$message->refresh()->state, (string) $message->approved_by]);
        $this->reads($show)->assertSee(__('area_messages.people.approver', [], 'bn'));

        // Those who look only, and the others.
        $this->signInAdmin(['support']);
        $this->get($show)->assertOk();
        $this->get(route('admin.area_messages.place'))->assertForbidden();
        $this->post(route('admin.area_messages.store'), $this->form())->assertForbidden();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.area_messages.index'))->assertForbidden();
    }

    public function test_waves_at_the_right_time_nobody_twice_and_a_stop_midway(): void
    {
        $this->seed(NotificationTemplatesSeeder::class);
        config(['hisabdali.area_messages.batch' => 2]);
        $people = array_map(fn () => $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']), range(1, 5));
        $people[0]->forceFill(['locale' => 'en'])->save();
        $message = $this->approved(['send_at' => now()->addHour()]);
        $this->assertSame(['begun' => 0, 'told' => 0, 'sms' => 0, 'done' => 0], AreaSender::run());
        Carbon::setTestNow(now()->addHour());
        $this->assertSame(['begun' => 1, 'told' => 2, 'sms' => 0, 'done' => 0], AreaSender::run());

        $approver = $this->signInAdmin(['operations']);
        $this->post(route('admin.area_messages.cancel', $message), ['reason' => 'থাক'])->assertSessionHas('error');
        $this->post(route('admin.area_messages.stop', $message), ['reason' => 'ভুল তারিখ'])->assertSessionHas('success');
        $this->assertSame(0, AreaSender::run()['told']);
        $this->reads(route('admin.area_messages.show', $message))->assertSee('ভুল তারিখ');
        $this->post(route('admin.area_messages.go_on', $message))->assertSessionHas('success');
        // A wave that broke off: taken but not told, and one that was told and not marked.
        DB::table('area_message_people')->where('state', 'sent')->limit(1)->update(['state' => 'taken', 'taken_at' => now()->subMinutes(11)]);
        AreaSender::run();
        AreaSender::run();
        AreaSender::run();
        $this->assertSame('done', $message->refresh()->state);
        $this->assertSame([1, 1, 1, 1, 1], array_map($this->notices(...), $people));
        $this->assertSame([1, 1, 1, 1, 1], array_map(fn (User $u) => $this->notices($u, 'area.important', 'push'), $people));
        $this->assertSame(0, AreaSender::run()['told']);

        // In their language, with the link, and nothing after a typed brace is lost.
        $en = Notification::query()->where('user_id', $people[0]->id)->where('channel', 'in_app')->sole();
        $bn = Notification::query()->where('user_id', $people[1]->id)->where('channel', 'in_app')->sole();
        $this->assertSame(['Flood warning', '/help'], [$en->title, $en->url]);
        $this->assertStringContainsString('(পানি) বাড়তে পারে', $bn->body);
        $this->assertStringContainsString('আপনার এলাকার জরুরি বার্তা আছে', Notification::query()->where('user_id', $people[1]->id)->where('channel', 'push')->value('body'));
        $this->actingAs($people[1], 'web')->get(route('account.notices.open', $bn))->assertRedirect('/help');
        $this->actingAs($approver, 'admin');
        $figures = AreaSender::figures($message);
        $this->assertSame([5, 5, 0, 1], [$figures['people'], $figures['reached'], $figures['waiting'], $figures['read']]);

        // Called off before the end: the rest never get it.
        $other = $this->approved();
        AreaSender::run();
        AreaMessages::stop($other, 'ভুল', (string) $approver->id);
        AreaMessages::cancel($other, 'ভুল', (string) $approver->id);
        AreaSender::run();
        $this->assertSame(['cancelled', 2, 3], [$other->refresh()->state, AreaSender::figures($other)['reached'], AreaSender::figures($other)['skipped']]);
        $this->expectException(AreaMessageException::class);
        AreaMessages::goOn($other);
    }

    public function test_sms_only_when_switched_on_with_limit_quiet_hours_and_cost(): void
    {
        $sms = ['by_sms' => true, 'sms_bn' => 'HisabDali: বন্যার পানি বাড়তে পারে।', 'sms_en' => 'HisabDali: flood water may rise.'];
        $people = array_map(fn (int $i) => $this->person(['district' => 'dhaka', 'upazila' => 'সাভার', 'mobile' => '+88018112233'.$i, 'locale' => $i === 41 ? 'en' : 'bn']), [41, 42, 43]);
        $this->person(['district' => 'dhaka', 'upazila' => 'সাভার', 'mobile' => null]);
        // Off at the start.
        try {
            AreaMessages::ask($this->draft($sms), (string) $this->writer->id);
            $this->fail('SMS are off.');
        } catch (AreaMessageException $e) {
            $this->assertSame('sms_off', $e->reason);
        }

        $form = ['sms_per_day' => '২', 'sms_parts_max' => '3', 'keep_months' => '12', 'sms_important' => 1];
        $this->signInAdmin(['content']);
        $this->reads(route('admin.area_messages.settings'));
        $this->put(route('admin.area_messages.settings.save'), $form)->assertForbidden();
        $this->signInAdmin(['operations']);
        DB::table('settings')->updateOrInsert(['key' => 'sms_packs.costs'], ['value' => json_encode(['cost_per_segment_nonmasking' => '0', 'cost_per_segment_masking' => '0', 'masking_monthly_fee' => '0'])]);
        $this->put(route('admin.area_messages.settings.save'), $form)->assertSessionHasErrors('sms_important');
        DB::table('settings')->where('key', 'sms_packs.costs')->update(['value' => json_encode(['cost_per_segment_nonmasking' => '0.35', 'cost_per_segment_masking' => '0.60', 'masking_monthly_fee' => '0'])]);
        $this->put(route('admin.area_messages.settings.save'), $form)->assertSessionHasNoErrors();
        $this->assertSame([true, false, 2], [AreaSettings::smsOn('important'), AreaSettings::smsOn('news'), AreaSettings::get('sms_per_day')]);

        $draft = $this->draft($sms);
        $this->assertSame(['people' => 4, 'sms' => 3, 'parts' => 3, 'cost_e4' => 10500, 'parts_bn' => 1, 'parts_en' => 1], AreaAudience::count($draft));
        $this->reads(route('admin.area_messages.show', $draft))->assertSee('৳১.০৫');

        // At night in the app at once, the SMS wait for the morning; two a day.
        Carbon::setTestNow(Carbon::parse('2026-12-22 17:00:00'));
        $message = $this->approved($sms);
        AreaSender::run();
        $this->assertSame([1, 0, 'sending'], [$this->notices($people[0]), count($this->sms->sent), $message->refresh()->state]);
        Carbon::setTestNow(Carbon::parse('2026-12-23 01:05:00'));
        $this->sms->refuse = '+8801811223342';
        $this->assertSame(2, AreaSender::run()['sms']);
        // One was refused; it does not count for the day, and is not tried again.
        AreaSender::run();
        AreaSender::run();
        $this->assertSame('done', $message->refresh()->state);
        $figures = AreaSender::figures($message);
        $this->assertSame([2, 1, 2, 0], [$figures['sms'], $figures['sms_failed'], $figures['sms_parts'], $figures['sms_waiting']]);
        $this->assertCount(3, $this->sms->sent);
        $this->assertContains(['+8801811223341', 'HisabDali: flood water may rise.'], $this->sms->sent);
        $this->reads(route('admin.area_messages.show', $message));

        // The day is full; the next one waits until tomorrow. One marked for the night goes at night.
        $next = $this->approved($sms);
        AreaSender::run();
        $this->assertCount(3, $this->sms->sent);
        Carbon::setTestNow(Carbon::parse('2026-12-23 20:00:00'));
        AreaSender::run();
        $this->assertCount(3, $this->sms->sent);
        DB::table('area_messages')->where('id', $next->id)->update(['at_night' => true]);
        AreaSender::run();
        $this->assertCount(5, $this->sms->sent);
        // Switched off midway: the rest are left out, never sent later.
        AreaSettings::fake(['sms_important' => false]);
        AreaSender::run();
        $this->assertSame(['done', 5], [$next->refresh()->state, count($this->sms->sent)]);
        $this->assertSame(0, DB::table('sms_messages')->count());
    }

    public function test_sms_of_news_only_to_grown_ups_who_agreed(): void
    {
        AreaSettings::fake(['sms_news' => true]);
        $yes = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $young = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার', 'is_minor' => true]);
        $never = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        Consents::setOptional($yes, 'marketing', true, 'web');
        // Agreed once, but nobody asked about the age (batch 49).
        $unasked = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        Consents::setOptional($unasked, 'marketing', true, 'web');
        $unasked->forceFill(['age_asked_at' => null])->save();
        DB::table('consents')->insert(['id' => (string) Str::uuid7(), 'user_id' => $young->id, 'consent_type' => 'marketing', 'granted' => true, 'by_guardian' => false, 'channel' => 'web', 'created_at' => now()]);
        $message = $this->approved(['kind' => 'news', 'by_sms' => true, 'sms_bn' => 'HisabDali: নতুন অফার।']);
        AreaSender::run();
        $this->assertSame([$yes->mobile], array_column($this->sms->sent, 0));
        $this->assertSame([1, 1, 'done'], [$this->notices($never, 'area.news'), $this->notices($young, 'area.news'), $message->refresh()->state]);
    }

    public function test_old_lists_go_and_the_sums_stay(): void
    {
        $user = $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $message = $this->approved();
        AreaSender::run();
        Notification::query()->where('user_id', $user->id)->update(['read_at' => now()]);
        Carbon::setTestNow(now()->addMonths(11));
        $this->assertSame(0, AreaSender::purge());
        Carbon::setTestNow(now()->addMonths(2));
        $this->assertSame([1, 0], [AreaSender::purge(), AreaSender::purge()]);
        $this->assertSame(0, DB::table('area_message_people')->count());
        $this->assertSame([1, 1], [AreaSender::figures($message->refresh())['reached'], AreaSender::figures($message)['read']]);
        $this->signInAdmin();
        $this->reads(route('admin.area_messages.show', $message));
    }

    public function test_down_and_up_again_with_rows(): void
    {
        $this->person(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->approved();
        AreaSender::run();
        $file = glob(app_path('Modules/AreaMessages/Database/Migrations/*.php'))[0];
        (require $file)->down();
        $this->assertFalse(Schema::hasTable('area_messages') || Schema::hasTable('area_message_people') || Schema::hasTable('area_message_stops'));
        (require $file)->up();
        $this->assertSame(0, AreaMessage::query()->count());
    }
}
