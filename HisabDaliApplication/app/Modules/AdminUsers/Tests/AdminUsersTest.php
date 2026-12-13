<?php

namespace App\Modules\AdminUsers\Tests;

use App\Models\AdminMfa;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M24.02 Users (PG-D04): search, masked numbers, lock, unlock, sign out,
 * reveal, permissions and the audit entries (SRS AC-M24.02-01, -02;
 * FR-M24.02-02, -08, -10). Written by hand: the module has no add or edit
 * form, so the generated CRUD test does not apply.
 */
class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'মালিকের অনুরোধে সাময়িক বন্ধ';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function rahim(): User
    {
        return User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
    }

    public function test_list_masks_numbers_and_whole_bangla_number_finds_the_person(): void
    {
        $rahim = $this->rahim();
        User::factory()->create(['name' => 'সেলিম মিয়া', 'mobile' => '+8801811000002']);
        $this->signInAdmin(['support']);

        $this->get(route('admin.users.index', ['q' => '০১৭১১-০০০০০১']))
            ->assertOk()
            ->assertSee('রহিম উদ্দিন')
            ->assertDontSee('সেলিম মিয়া')
            ->assertSee('•••••••০০০১')
            ->assertDontSee('01711000001')
            ->assertDontSee('০১৭১১০০০০০১');

        $this->get(route('admin.users.index', ['q' => 'সেলিম']))->assertOk()->assertSee('সেলিম মিয়া')->assertDontSee('রহিম উদ্দিন');
        $this->get(route('admin.users.show', $rahim))->assertOk()->assertSee('•••••••০০০১')->assertDontSee('০১৭১১০০০০০১');
    }

    public function test_part_of_a_number_finds_nobody(): void
    {
        $this->rahim();
        $this->signInAdmin(['support']);

        $this->get(route('admin.users.index', ['q' => '0001']))
            ->assertOk()
            ->assertDontSee('রহিম উদ্দিন')
            ->assertSee(__('users.search_full_number'));
    }

    public function test_status_tab_and_new_today_filter(): void
    {
        $this->rahim();
        $old = User::factory()->create(['name' => 'পুরনো জন']);
        $old->forceFill(['created_at' => now()->subDays(10), 'status' => 'locked'])->save();
        $this->signInAdmin(['support']);

        $this->get(route('admin.users.index', ['status' => 'locked']))->assertOk()->assertSee('পুরনো জন')->assertDontSee('রহিম উদ্দিন');
        $this->get(route('admin.users.index', ['joined' => 'today']))->assertOk()->assertSee('রহিম উদ্দিন')->assertDontSee('পুরনো জন');
    }

    public function test_support_admin_cannot_lock(): void
    {
        $rahim = $this->rahim();
        $this->signInAdmin(['support']);

        $this->post(route('admin.users.lock', $rahim), ['reason' => self::REASON])->assertForbidden();

        $this->assertSame('active', $rahim->fresh()->status);
        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_operations_admin_locks_with_a_reason_and_it_is_audited(): void
    {
        $rahim = $this->rahim();
        $token = $rahim->remember_token;
        $admin = $this->signInAdmin(['operations']);

        $this->post(route('admin.users.lock', $rahim), ['reason' => self::REASON])
            ->assertRedirect(route('admin.users.show', $rahim))
            ->assertSessionHas('success');

        $rahim->refresh();
        $this->assertSame('locked', $rahim->status);
        $this->assertSame(self::REASON, $rahim->locked_reason);
        $this->assertNotNull($rahim->locked_at);
        $this->assertNotSame($token, $rahim->remember_token);

        $log = AuditLog::query()->sole();
        $this->assertSame('admin.user.locked', $log->event);
        $this->assertSame('admin', $log->actor_type);
        $this->assertSame($admin->getKey(), $log->actor_user_id);
        $this->assertSame('user', $log->subject_type);
        $this->assertSame($rahim->getKey(), $log->subject_id);
        $this->assertNull($log->business_id);
        $this->assertSame(self::REASON, $log->meta['reason']);
        $this->assertSame(['active', 'locked'], $log->changes['status']);
    }

    public function test_every_action_needs_a_reason_of_ten_characters(): void
    {
        $rahim = $this->rahim();
        $this->signInAdmin(['operations']);

        $this->post(route('admin.users.lock', $rahim), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('admin.users.sign_out', $rahim), [])->assertSessionHasErrors('reason');

        $this->assertSame('active', $rahim->fresh()->status);
    }

    public function test_unlock_and_sign_out(): void
    {
        $rahim = $this->rahim();
        $rahim->forceFill(['status' => 'locked', 'locked_at' => now(), 'locked_reason' => self::REASON])->save();
        $this->signInAdmin(['operations']);

        $this->post(route('admin.users.unlock', $rahim), ['reason' => 'ফোন করে নিশ্চিত হয়েছি, খুলে দিলাম'])->assertSessionHas('success');
        $this->assertSame('active', $rahim->fresh()->status);
        $this->assertNull($rahim->fresh()->locked_reason);

        $this->post(route('admin.users.sign_out', $rahim), ['reason' => 'ফোন হারিয়ে গেছে, সব জায়গা থেকে বের করা'])->assertSessionHas('success');
        $this->assertSame('active', $rahim->fresh()->status);

        $this->assertSame(['admin.user.unlocked', 'admin.user.signed_out'], AuditLog::query()->orderBy('id')->pluck('event')->all());
    }

    public function test_no_admin_acts_on_their_own_account(): void
    {
        $admin = $this->signInAdmin(['super']);

        $this->post(route('admin.users.lock', $admin), ['reason' => self::REASON])
            ->assertRedirect(route('admin.users.show', $admin))
            ->assertSessionHas('error', __('users.self_action'));

        $this->assertSame('active', $admin->fresh()->status);
    }

    public function test_only_a_super_admin_locks_an_admin_account(): void
    {
        $other = $this->signInAdmin(['support']);
        $this->signInAdmin(['operations']);

        $this->post(route('admin.users.lock', $other), ['reason' => self::REASON])->assertSessionHas('error', __('users.admin_needs_super'));
        $this->assertSame('active', $other->fresh()->status);
    }

    public function test_reveal_needs_a_fresh_code_and_writes_a_masked_audit_entry(): void
    {
        $rahim = $this->rahim();
        $admin = $this->signInAdmin(['support']);
        $secret = Totp::newSecret();
        AdminMfa::query()->create(['user_id' => $admin->getKey(), 'secret' => $secret, 'confirmed_at' => now()]);

        $this->post(route('admin.users.reveal', $rahim), ['reason' => 'হেল্পলাইনে নম্বর মিলিয়ে দেখা', 'code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertSame(0, AuditLog::query()->count());

        $code = Totp::code($secret, Totp::step());
        $bangla = strtr($code, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);

        $this->post(route('admin.users.reveal', $rahim), ['reason' => 'হেল্পলাইনে নম্বর মিলিয়ে দেখা', 'code' => $bangla])
            ->assertOk()
            ->assertSee('০১৭১১০০০০০১')
            ->assertSee(__('users.reveal.done'));

        $log = AuditLog::query()->sole();
        $this->assertSame('admin.user.mobile_revealed', $log->event);
        $this->assertSame('•••••••0001', $log->meta['mobile']);
        $this->assertStringNotContainsString('01711000001', json_encode($log->getAttributes(), JSON_UNESCAPED_UNICODE));
    }

    public function test_reveal_needs_its_permission(): void
    {
        $rahim = $this->rahim();
        $this->signInAdmin(['content']);

        $this->post(route('admin.users.reveal', $rahim), ['reason' => 'হেল্পলাইনে নম্বর মিলিয়ে দেখা', 'code' => '123456'])->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_page_reads_in_english(): void
    {
        $this->rahim();
        $this->signInAdmin(['support']);

        $this->withSession(['locale' => 'en'])->get(route('admin.users.index'))->assertOk()->assertSee('Users');
    }
}
