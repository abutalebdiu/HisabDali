<?php

namespace App\Modules\Notifications\Tests;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Support\LogPushGateway;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\Preferences;
use App\Modules\Notifications\Support\Render;
use App\Modules\Templates\Models\NotificationTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/**
 * M22.02 / M22.03 The sender (Support\Notify), written by hand: audience by
 * permission or owner (FR-M22.02-03), one in-app and one push row per person
 * and event (BR-M22.02-03), push choices (FR-M22.03-07, AC-M22.03-04),
 * security locked (AC-M22.03-03), quiet hours (AC-M22.02-04), daily limit
 * and summary (AC-M22.02-06), removed members (AC-M22.02-03), NTF-05 with
 * business NULL, rollback sends nothing (FR-M22.02-02), lock-safe push
 * (AC-M22.02-02), the payload keys (FR-M22.02-04) and cancelling a queued
 * push of a person who left.
 */
class NotifyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        LogPushGateway::$sent = [];
        // 15:00 Dhaka: outside quiet hours.
        $this->travelTo(CarbonImmutable::parse('2026-12-15 15:00', 'Asia/Dhaka'));
        ['user' => $this->owner, 'business' => $this->business] = $this->signInOwner();

        // Test types with no module switch, so every business type gets them.
        config([
            'hisabdali.notifications.types.test_owner' => ['ntf' => 'NTF-90', 'group' => 'system', 'permission' => null, 'module' => null, 'urgent' => false, 'push' => true, 'push_template' => null],
            'hisabdali.notifications.types.test_stock' => ['ntf' => 'NTF-91', 'group' => 'stock', 'permission' => 'core.party.party.view', 'module' => null, 'urgent' => false, 'push' => true, 'push_template' => null],
        ]);
    }

    private function device(User $user, string $code): UserDevice
    {
        $device = new UserDevice(['platform' => 'android', 'model' => 'Walton Primo']);
        $device->forceFill([
            'user_id' => $user->getKey(), 'device_uuid' => (string) Str::uuid(), 'device_code' => $code,
            'push_token' => 'fcm-test-'.$code, 'signed_in_at' => now()->subDay(), 'last_seen_at' => now(),
        ])->save();

        return $device;
    }

    private function member(string $roleKey, string $status = Membership::ACTIVE): User
    {
        $user = User::factory()->create();
        $role = Role::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', $roleKey)->firstOrFail();
        $membership = new Membership(['name' => $user->name, 'mobile' => $user->mobile, 'role_id' => $role->getKey()]);
        $membership->forceFill(['business_id' => $this->business->getKey(), 'user_id' => $user->getKey(), 'status' => $status, 'joined_at' => now()])->save();

        return $user;
    }

    private function rows(User $user, string $channel)
    {
        return Notification::query()->where('user_id', $user->getKey())->where('channel', $channel)->get();
    }

    public function test_an_owner_event_writes_one_in_app_row_and_pushes_only_a_lock_safe_text(): void
    {
        $this->device($this->owner, 'AB12');

        $written = Notify::send($this->business, null, 'test_owner', ['title' => 'মজুদ কম পড়েছে', 'body' => '"ইউরিয়া সার" হিসাবের চেয়ে {qty} কম', 'qty' => 2], '/panel/stock');

        $this->assertSame(1, $written);
        $inApp = $this->rows($this->owner, 'in_app')->sole();
        $this->assertSame('"ইউরিয়া সার" হিসাবের চেয়ে ২ কম', $inApp->body);
        $this->assertSame(Notification::SENT, $inApp->status);
        $this->assertSame($this->business->getKey(), $inApp->business_id);

        $push = $this->rows($this->owner, 'push')->sole();
        $this->assertSame(Notification::SENT, $push->status);
        $this->assertStringStartsWith('log:', (string) $push->provider_ref);

        $payload = LogPushGateway::$sent[0]['payload'];
        $this->assertSame(['nid', 'b', 'route', 'text'], array_keys($payload));
        $this->assertStringNotContainsString('ইউরিয়া', $payload['text']);
        $this->assertStringNotContainsString('২', $payload['text']);
        $this->assertSame('/panel/stock', $payload['route']);
    }

    public function test_the_in_app_text_comes_from_the_active_template_in_the_persons_language(): void
    {
        NotificationTemplate::create(['key' => 'test_owner', 'channel' => 'in_app', 'name_bn' => 'পরীক্ষা', 'name_en' => 'Test', 'paid_by' => 'platform',
            'placeholders' => ['amount'], 'title_bn' => 'টাকা', 'title_en' => 'Money', 'body_bn' => 'জমা ৳{amount}', 'body_en' => 'Paid Tk {amount}']);
        $this->owner->forceFill(['locale' => 'en'])->save();

        Notify::send($this->business, null, 'test_owner', ['amount' => 12500.5]);

        $row = $this->rows($this->owner, 'in_app')->sole();
        $this->assertSame('Money', $row->title);
        $this->assertSame('Paid Tk 12,500.50', $row->body);
    }

    public function test_the_audience_is_the_members_holding_the_permission(): void
    {
        $manager = $this->member('manager');
        $viewer = $this->member('viewer');
        $removed = $this->member('manager', Membership::REMOVED);
        Role::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', 'manager')->firstOrFail()->syncPermissions(['core.party.party.view']);
        Role::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', 'viewer')->firstOrFail()->syncPermissions([]);

        $this->assertSame(2, Notify::send($this->business, null, 'test_stock', ['body' => 'মজুদ নিয়ে খবর']));

        $this->assertCount(1, $this->rows($this->owner, 'in_app'));
        $this->assertCount(1, $this->rows($manager, 'in_app'));
        $this->assertCount(0, $this->rows($viewer, 'in_app'));
        $this->assertCount(0, $this->rows($removed, 'in_app'));
    }

    public function test_the_same_event_twice_writes_nothing_new(): void
    {
        $data = ['body' => 'আজকের কাজ', '_dedupe' => 'oc31', '_push_dedupe' => 'f001-2026-12-15'];

        $this->assertSame(1, Notify::send($this->business, null, 'test_owner', $data));
        $this->assertSame(0, Notify::send($this->business, null, 'test_owner', $data));

        $this->assertCount(1, $this->rows($this->owner, 'in_app'));
        $push = $this->rows($this->owner, 'push')->sole();
        $this->assertSame('NTF-90:f001-2026-12-15:'.$this->owner->getKey().':push', $push->dedupe_key);
    }

    public function test_two_occurrences_on_one_day_give_two_in_app_rows_and_one_push(): void
    {
        foreach (['oc31', 'oc32'] as $occurrence) {
            Notify::send($this->business, null, 'test_owner', ['body' => 'আজকের কাজ', '_dedupe' => $occurrence, '_push_dedupe' => 'f001-2026-12-15']);
        }

        $this->assertSame(['NTF-90:oc31:'.$this->owner->getKey().':in_app', 'NTF-90:oc32:'.$this->owner->getKey().':in_app'],
            $this->rows($this->owner, 'in_app')->pluck('dedupe_key')->sort()->values()->all());
        $this->assertCount(1, $this->rows($this->owner, 'push'));
    }

    public function test_push_off_for_one_business_keeps_the_in_app_row(): void
    {
        Preferences::save($this->owner, $this->business->getKey(), ['stock' => false]);

        Notify::send($this->business, null, 'test_stock', ['body' => 'মজুদ নিয়ে খবর']);

        $this->assertCount(1, $this->rows($this->owner, 'in_app'));
        $this->assertCount(0, $this->rows($this->owner, 'push'));
        $this->assertFalse(Preferences::pushOn($this->owner, $this->business, 'stock'));
        $this->assertTrue(Preferences::pushOn($this->owner, null, 'stock'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.notification.preference.updated']);
    }

    public function test_security_can_not_be_switched_off(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(__('notifications.msg.security_locked'));

        Preferences::save($this->owner, null, ['security' => false]);
    }

    public function test_quiet_hours_hold_a_push_until_seven_but_not_an_urgent_one(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 23:10', 'Asia/Dhaka'));

        Notify::send($this->business, null, 'test_owner', ['body' => 'মজুদ কম পড়েছে']);
        Notify::send(null, [$this->owner->getKey()], 'security.notice', ['title' => 'নিরাপত্তা', 'body' => 'পাসওয়ার্ড বদলানো হয়েছে']);

        $pushes = $this->rows($this->owner, 'push')->keyBy('type');
        $this->assertSame(Notification::QUEUED, $pushes['test_owner']->status);
        $this->assertTrue($pushes['test_owner']->scheduled_for->equalTo(CarbonImmutable::parse('2026-12-15 07:00', 'Asia/Dhaka')));
        // Urgent: tried at once (no device, so failed), not scheduled.
        $this->assertNull($pushes['security.notice']->scheduled_for);
        $this->assertSame('no_device', $pushes['security.notice']->failure_reason);
        $this->assertCount(2, $this->rows($this->owner, 'in_app'));
    }

    public function test_after_the_daily_limit_only_in_app_and_one_summary_push(): void
    {
        config(['hisabdali.notifications.daily_push_limit' => 2]);
        $this->device($this->owner, 'CD34');

        foreach (range(1, 5) as $i) {
            Notify::send($this->business, null, 'test_owner', ['body' => 'খবর '.$i]);
        }

        $this->assertCount(5, $this->rows($this->owner, 'in_app'));
        $pushes = $this->rows($this->owner, 'push');
        $this->assertSame(2, $pushes->where('status', Notification::SENT)->count());
        $this->assertSame(3, $pushes->where('status', Notification::SKIPPED)->count());
        $summary = $pushes->firstWhere('ntf_id', Notify::SUMMARY);
        $this->assertSame(Notification::QUEUED, $summary->status);

        $this->assertSame(1, Notify::dispatchDue(null, now()->addMinutes(31)));
        $this->assertSame('আজ আরও ৩টি নোটিফিকেশন app-এ আছে', $summary->refresh()->body);
        $this->assertSame(Notification::SENT, $summary->status);
    }

    public function test_named_users_who_left_get_nothing_but_ntf_05_reaches_the_removed_person(): void
    {
        $removed = $this->member('manager', Membership::REMOVED);

        $this->assertSame(0, Notify::send($this->business, [$removed->getKey()], 'test_owner', ['body' => 'খবর']));
        $this->assertSame(1, Notify::send($this->business, [$removed->getKey()], 'team.removed', ['body' => 'আপনাকে "পরীক্ষার দোকান" থেকে বাদ দেওয়া হয়েছে']));

        $this->assertNull($this->rows($removed, 'in_app')->sole()->business_id);
    }

    public function test_a_rolled_back_entry_notifies_nobody(): void
    {
        $this->device($this->owner, 'EF56');

        try {
            DB::transaction(function () {
                Notify::send($this->business, null, 'test_owner', ['body' => 'খবর']);
                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Notification::query()->count());
        $this->assertSame([], LogPushGateway::$sent);
    }

    public function test_a_push_template_with_a_name_is_refused(): void
    {
        NotificationTemplate::create(['key' => 'test_owner', 'channel' => 'push', 'name_bn' => 'পরীক্ষা', 'name_en' => 'Test', 'paid_by' => 'platform',
            'placeholders' => ['app', 'plot'], 'body_bn' => '{app}: আজ {plot}-এ কাজ', 'body_en' => '{app}: work at {plot}']);

        $this->assertNull(Render::push('test_owner', 'system', null, 'bn', ['plot' => 'পুকুর পাড়ের জমি']));

        Notify::send($this->business, null, 'test_owner', ['body' => 'খবর', 'plot' => 'পুকুর পাড়ের জমি']);
        $this->assertCount(1, $this->rows($this->owner, 'in_app'));
        $this->assertCount(0, $this->rows($this->owner, 'push'));
    }

    public function test_a_queued_push_is_cancelled_when_the_person_left_the_business(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 23:10', 'Asia/Dhaka'));
        $manager = $this->member('manager');
        Notify::send($this->business, [$manager->getKey()], 'test_owner', ['body' => 'খবর']);

        Membership::withoutGlobalScopes()->where('user_id', $manager->getKey())->update(['status' => Membership::REMOVED, 'removed_at' => now()]);
        Notify::dispatchDue(null, CarbonImmutable::parse('2026-12-15 07:01', 'Asia/Dhaka'));

        $this->assertSame(Notification::CANCELLED, $this->rows($manager, 'push')->sole()->status);
    }

    public function test_unread_count_and_mark_read(): void
    {
        Notify::send($this->business, null, 'test_owner', ['body' => 'এক']);
        Notify::send($this->business, null, 'test_owner', ['body' => 'দুই']);
        Notify::send(null, [$this->owner->getKey()], 'test_owner', ['body' => 'হিসাবডালির খবর']);

        $this->assertSame(3, Notify::unreadCount($this->owner));
        $this->assertSame(2, Notify::unreadCount($this->owner, $this->business));

        $first = $this->rows($this->owner, 'in_app')->first();
        $this->assertTrue(Notify::markRead($this->owner, $first));
        $this->assertFalse(Notify::markRead($this->owner, $first));
        $this->assertSame(2, Notify::unreadCount($this->owner));

        $other = User::factory()->create();
        $this->assertFalse(Notify::markRead($other, $this->rows($this->owner, 'in_app')->last()));
        $this->assertSame(2, Notify::markAllRead($this->owner));
        $this->assertSame(0, Notify::unreadCount($this->owner));
    }

    public function test_old_rows_are_deleted_after_a_year(): void
    {
        Notify::send($this->business, null, 'test_owner', ['body' => 'পুরনো খবর']);

        $this->assertSame(0, Notify::purgeOld());
        $this->assertSame(2, Notify::purgeOld(now()->addDays(366)));
    }
}
