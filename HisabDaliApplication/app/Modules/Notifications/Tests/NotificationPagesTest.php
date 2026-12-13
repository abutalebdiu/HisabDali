<?php

namespace App\Modules\Notifications\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\Devices;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Support\LogPushGateway;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M22.02 inbox, bell and the JSON twins of /me/notifications; M22.03 push
 * choices page. Written by hand (replaces the generated CRUD test: there is
 * no add, edit or delete). Each person sees only their own items (§7),
 * opening marks read and follows only a path on this site, "সব পড়া"
 * leaves later items unread, the unread filter refuses other values
 * [PROPOSED], and security can not be switched off (AC-M22.03-03).
 */
class NotificationPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        LogPushGateway::$sent = [];
        $this->travelTo(CarbonImmutable::parse('2026-12-15 15:00', 'Asia/Dhaka'));
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner();
        config(['hisabdali.notifications.types.test_owner' => ['ntf' => 'NTF-90', 'group' => 'system', 'permission' => null, 'module' => null, 'urgent' => false, 'push' => true, 'push_template' => null]]);
    }

    private function item(string $body, ?string $url = '/panel/stock'): Notification
    {
        Notify::send($this->business, null, 'test_owner', ['title' => 'মজুদ', 'body' => $body], $url);

        return Notification::query()->inAppRows()->where('body', $body)->sole();
    }

    public function test_the_inbox_lists_only_my_items_newest_first(): void
    {
        $this->get(route('panel.notifications.index'))->assertOk()->assertSee(__('notifications.msg.empty'));

        $this->item('ইউরিয়া সার ২ বস্তা কম');
        $this->travel(5)->minutes();
        $this->item('পটাশ ১ বস্তা কম');
        $stranger = User::factory()->create();
        Notify::send(null, [$stranger->getKey()], 'test_owner', ['body' => 'অন্যের খবর']);

        $this->get(route('panel.notifications.index'))->assertOk()
            ->assertSeeInOrder(['পটাশ ১ বস্তা কম', 'ইউরিয়া সার ২ বস্তা কম'])
            ->assertDontSee('অন্যের খবর')
            ->assertSee(__('notifications.msg.mark_all_read'));
    }

    public function test_the_unread_filter_takes_only_one_or_zero(): void
    {
        $read = $this->item('আগে দেখা খবর');
        Notify::markRead($this->user, $read);
        $this->item('নতুন খবর');

        $this->get(route('panel.notifications.index', ['unread' => 1]))->assertOk()->assertSee('নতুন খবর')->assertDontSee('আগে দেখা খবর');
        $this->get(route('panel.notifications.index', ['unread' => 'yes']))->assertSessionHasErrors('unread');
    }

    public function test_opening_marks_read_and_follows_only_a_local_path(): void
    {
        $item = $this->item('ইউরিয়া সার ২ বস্তা কম');

        $this->get(route('panel.notifications.open', $item->id))->assertRedirect('/panel/stock');
        $this->assertNotNull($item->refresh()->read_at);
        $this->assertSame(Notification::READ, $item->status);

        $evil = $this->item('বাইরের লিংক', 'https://example.org/x');
        $this->get(route('panel.notifications.open', $evil->id))
            ->assertRedirect(route('panel.notifications.index'))
            ->assertSessionHas('error', __('notifications.msg.no_access'));
    }

    public function test_someone_elses_item_is_not_found(): void
    {
        $stranger = User::factory()->create();
        Notify::send(null, [$stranger->getKey()], 'test_owner', ['body' => 'অন্যের খবর']);
        $other = Notification::query()->inAppRows()->where('user_id', $stranger->getKey())->sole();

        $this->get(route('panel.notifications.open', $other->id))->assertNotFound();
        $this->post(route('panel.notifications.read', $other->id))->assertNotFound();
        $this->assertNull($other->refresh()->read_at);
    }

    public function test_mark_all_read_leaves_items_that_came_later(): void
    {
        $this->item('আগের খবর');
        $shownAt = now()->toIso8601String();
        $this->travel(2)->minutes();
        $later = $this->item('পরের খবর');

        $this->post(route('panel.notifications.read_all'), ['before' => $shownAt])->assertSessionHas('success');

        $this->assertNull($later->refresh()->read_at);
        $this->assertSame(1, Notify::unreadCount($this->user));
    }

    public function test_the_bell_shows_the_unread_count(): void
    {
        $this->item('ইউরিয়া সার ২ বস্তা কম');
        $this->item('পটাশ ১ বস্তা কম');

        $this->view('notifications::partials.bell')->assertSee(\App\Support\Display::number(2))->assertSee('পটাশ ১ বস্তা কম');
    }

    public function test_push_choices_are_saved_per_business_and_security_stays_on(): void
    {
        $this->get(route('panel.notifications.preferences'))->assertOk()
            ->assertSee(__('notifications.msg.security_locked'));

        // Only "reminders" ticked: the other switchable groups go off for this business.
        $this->put(route('panel.notifications.preferences_update'), ['business_id' => $this->business->getKey(), 'groups' => ['reminders' => '1']])
            ->assertRedirect(route('panel.notifications.preferences', ['business' => $this->business->getKey()]))
            ->assertSessionHas('success', __('notifications.msg.preference_saved'));

        $this->assertFalse((bool) NotificationPreference::query()->where('business_id', $this->business->getKey())->where('group_key', 'stock')->value('enabled'));
        $this->assertFalse(NotificationPreference::query()->where('group_key', 'reminders')->exists());

        $this->put(route('panel.notifications.preferences_update'), ['groups' => ['security' => '0']])->assertSessionHasErrors('groups.security');
        $this->assertFalse(NotificationPreference::query()->where('group_key', 'security')->exists());

        $other = Business::query()->whereKeyNot($this->business->getKey())->value('id') ?? (string) Str::uuid();
        $this->put(route('panel.notifications.preferences_update'), ['business_id' => $other, 'groups' => []])->assertSessionHasErrors('business_id');
    }

    public function test_the_json_inbox_and_its_errors(): void
    {
        $item = $this->item('ইউরিয়া সার ২ বস্তা কম');

        $this->getJson(route('panel.api_notifications.index', ['unread' => 1]))->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.id', $item->id)
            ->assertJsonPath('items.0.business_name', $this->business->name)
            ->assertJsonPath('items.0.route', '/panel/stock');
        $this->getJson(route('panel.api_notifications.index', ['unread' => 'maybe']))->assertStatus(422)->assertJsonPath('field', 'unread');

        $this->getJson(route('panel.api_notifications.show', $item->id))->assertOk()->assertJsonPath('body', 'ইউরিয়া সার ২ বস্তা কম');
        $this->assertSame(Notification::DELIVERED, $item->refresh()->status);

        $this->postJson(route('panel.api_notifications.read', $item->id))->assertNoContent();
        $this->postJson(route('panel.api_notifications.read', (string) Str::uuid()))->assertNotFound()->assertJsonPath('error', 'NOT_FOUND');
        $this->postJson(route('panel.api_notifications.read_all'), ['business_id' => null])->assertOk()->assertJsonPath('marked', 0);
    }

    public function test_the_json_preferences_refuse_security(): void
    {
        $this->putJson(route('panel.api_notifications.preferences_update'), ['groups' => ['reminders' => false]])->assertOk()
            ->assertJsonPath('all.reminders', false)
            ->assertJsonPath('all.security', true);

        $this->putJson(route('panel.api_notifications.preferences_update'), ['groups' => ['security' => false]])->assertStatus(422);
        $this->getJson(route('panel.api_notifications.preferences'))->assertJsonPath('all.security', true);
    }

    public function test_the_push_token_of_this_device_is_kept_and_audited_without_the_token(): void
    {
        $device = new UserDevice(['platform' => 'android']);
        $device->forceFill(['user_id' => $this->user->getKey(), 'device_uuid' => (string) Str::uuid(), 'device_code' => 'GH78', 'signed_in_at' => now()])->save();

        $this->withSession([Devices::SESSION_KEY => $device->id])
            ->putJson(route('panel.api_notifications.push_token'), ['push_token' => 'fcm-abc'])->assertNoContent();

        $this->assertSame('fcm-abc', $device->refresh()->push_token);
        $log = \App\Models\AuditLog::query()->where('event', 'core.notification.push_token.updated')->sole();
        $this->assertStringNotContainsString('fcm-abc', json_encode([$log->changes, $log->meta]));
    }
}
