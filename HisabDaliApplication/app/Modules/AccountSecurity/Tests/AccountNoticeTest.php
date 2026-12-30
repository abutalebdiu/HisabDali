<?php

namespace App\Modules\AccountSecurity\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Support\LogPushGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Notice::inApp is a real row in the person's notices; Notice::sms still sends nothing. Added by hand (batch 49). */
class AccountNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Notice::$sent = [];
        LogPushGateway::$sent = [];
    }

    public function test_a_note_is_a_row_the_person_reads(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $long = str_repeat('আপনার ফাইল তৈরি {code}। ', 60);

        $this->assertTrue(Notice::inApp($a, $long));

        $row = Notification::query()->where('user_id', $a->getKey())->where('channel', 'in_app')->sole();
        $this->assertSame(['security', 'security.account', null, false, 'আপনার একাউন্টের খবর'], [$row->group_key, $row->type, $row->business_id, $row->pinned, $row->title]);
        $this->assertSame(trim($long), trim($row->body));
        $this->assertSame([['channel' => 'in_app', 'to' => (string) $a->getKey(), 'text' => $long]], Notice::$sent);

        $this->actingAs($a)->get(route('account.notices'))->assertOk()->assertSee('আপনার একাউন্টের খবর')->assertSee('আপনার ফাইল তৈরি {code}।');
        $this->actingAs($b)->get(route('account.notices'))->assertOk()->assertDontSee('আপনার ফাইল তৈরি');

        // The push says nothing of what it is about.
        $this->assertStringNotContainsString('ফাইল', (string) Notification::query()->where('user_id', $a->getKey())->where('channel', 'push')->value('body'));
    }

    public function test_the_same_key_is_told_once_and_a_rolled_back_work_tells_nothing(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $this->assertTrue(Notice::inApp($user, 'One', ['dedupe' => 'x', 'title' => ['bn' => 'শিরোনাম', 'en' => 'A title'], 'url' => '/account/privacy', 'pinned' => true]));
        $this->assertFalse(Notice::inApp($user, 'One', ['dedupe' => 'x']));
        $row = Notification::query()->where('user_id', $user->getKey())->where('channel', 'in_app')->sole();
        $this->assertSame(['A title', '/account/privacy', true], [$row->title, $row->safeUrl(), $row->pinned]);

        DB::beginTransaction();
        Notice::inApp($user, 'Two');
        DB::rollBack();
        $this->assertSame(1, Notification::query()->where('user_id', $user->getKey())->where('channel', 'in_app')->count());
    }

    public function test_the_notices_go_with_the_account(): void
    {
        [$gone, $stays] = User::factory()->count(2)->create();
        Notice::inApp($gone, 'আপনার ফাইল তৈরি');
        Notice::inApp($stays, 'আপনার ফাইল তৈরি');
        $request = (new DeletionRequest)->forceFill(['user_id' => $gone->getKey(), 'status' => DeletionRequest::REQUESTED, 'channel' => 'web', 'requested_at' => now()->subDays(31), 'effective_at' => now()->subDay()]);
        $request->save();

        $this->assertTrue(AccountDeletion::complete((string) $request->getKey()));
        $this->assertSame([0, 1], [Notification::query()->where('user_id', $gone->getKey())->count(), Notification::query()->where('user_id', $stays->getKey())->where('channel', 'in_app')->count()]);
    }

    public function test_sms_sends_nothing(): void
    {
        Http::fake();
        Notice::sms('01711000001', 'কথা');
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('otp_requests')->count() + DB::table('notifications')->count());
    }
}
