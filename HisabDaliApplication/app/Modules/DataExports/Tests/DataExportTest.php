<?php

namespace App\Modules\DataExports\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\DataExports\Models\DataExport;
use App\Modules\DataExports\Support\DataExports;
use App\Modules\DataExports\Support\ExportException;
use App\Modules\DataExports\Support\ExportSettings;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * M26.07 A user's own data export. Written by hand (not run yet: needs the
 * permission key core.security.business_data.export in Permissions and
 * routes/site.php loading module route files; see the batch report).
 * The queue is sync in phpunit, so a request builds its file at once.
 * Covers AC-M26.07-01 (personal copy without a code, full own mobile),
 * AC-M26.07-02 (Manager 403), AC-M26.07-03 (missing code), AC-M26.07-04
 * (open export replayed), the daily limit, AC-M26.07-07 (downloads used),
 * AC-M26.07-08 (expiry by the hourly job), another person's file (404),
 * admin list without download, admin cancel with a reason, expireAll.
 */
class DataExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake((string) ExportSettings::get('disk'));
        Notice::$sent = [];
        Otp::$sent = [];
    }

    private function zipOf(DataExport $export): ZipArchive
    {
        $part = $export->partList()[0];
        $path = Storage::disk((string) ExportSettings::get('disk'))->path($part['path']);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);

        return $zip;
    }

    public function test_personal_copy_needs_no_code_and_holds_the_full_own_number(): void
    {
        $rahim = User::factory()->create(['mobile' => '+8801711000001']);
        $this->actingAs($rahim);

        $this->post(route('account.data_exports.store'), ['language' => 'bn'])
            ->assertRedirect(route('account.data_exports.index'))->assertSessionHas('status');

        $export = DataExport::query()->sole();
        $this->assertSame('ready', $export->status);
        $this->assertSame('personal', $export->scope);
        $this->assertNull($export->business_id);
        $this->assertTrue($export->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));

        $zip = $this->zipOf($export);
        $this->assertNotFalse($zip->locateName('my_data.json'));
        $this->assertNotFalse($zip->locateName('README_bn.txt'));
        $json = json_decode((string) $zip->getFromName('my_data.json'), true);
        $this->assertSame('+8801711000001', $json['profile'][0]['mobile']);
        $this->assertArrayNotHasKey('password', $json['profile'][0]);
        $this->assertArrayNotHasKey('remember_token', $json['profile'][0]);

        $this->assertTrue(AuditLog::query()->where('event', 'core.security.export.requested')->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.export.ready')->exists());
        $this->assertNotEmpty(Notice::$sent);

        // The download link counts one download and serves the file.
        $response = $this->post(route('account.data_exports.link', $export), ['part' => 1]);
        $response->assertRedirect();
        $this->get($response->headers->get('Location'))->assertOk();
        $this->assertSame(1, $export->fresh()->downloads_count);
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.export.downloaded')->exists());
    }

    public function test_the_download_url_must_be_signed_and_belong_to_the_person(): void
    {
        $rahim = User::factory()->create();
        [$export] = DataExports::request($rahim, 'personal', null);

        $this->actingAs($rahim)->get(route('account.data_exports.download', $export))->assertForbidden();

        $karim = User::factory()->create();
        $this->actingAs($karim)->post(route('account.data_exports.link', $export), ['part' => 1])->assertNotFound();
        $this->assertSame(0, $export->fresh()->downloads_count);
    }

    public function test_manager_cannot_export_the_whole_business(): void
    {
        ['business' => $business] = $this->signInOwner();
        $manager = $this->signInStaff($business, 'manager');

        $this->actingAs($manager)->get(route('panel.data_exports.index'))->assertForbidden();
        $this->post(route('panel.data_exports.store'), ['format' => 'xlsx', 'language' => 'bn', 'verification_token' => '123456'])->assertForbidden();

        $this->expectException(ExportException::class);
        DataExports::request($manager, 'business', $business, ['format' => 'xlsx']);
    }

    public function test_owner_needs_the_code_and_an_open_export_is_replayed(): void
    {
        ['user' => $owner, 'business' => $business] = $this->signInOwner();

        $this->get(route('panel.data_exports.index'))->assertOk();

        // AC-M26.07-03: no code, no export.
        $this->post(route('panel.data_exports.store'), ['format' => 'xlsx', 'language' => 'bn'])
            ->assertSessionHasErrors('verification_token');
        $this->assertFalse(DataExport::query()->exists());

        $this->post(route('panel.data_exports.code'))->assertSessionHas('success');
        $this->assertSame('data_export', end(Otp::$sent)['purpose']);

        $this->post(route('panel.data_exports.store'), ['format' => 'xlsx', 'language' => 'bn', 'verification_token' => (string) end(Otp::$sent)['code']])
            ->assertRedirect(route('panel.data_exports.index'));

        $export = DataExport::query()->sole();
        $this->assertSame('business', $export->scope);
        $this->assertSame((string) $business->getKey(), (string) $export->business_id);
        $this->assertSame('ready', $export->status);
        $this->assertStringEndsWith('.xlsx', $export->partList()[0]['name']);
        $this->assertTrue(AuditLog::query()->where('event', 'core.business.data.exported')->exists());

        // AC-M26.07-04: while one is open the same row comes back (no second row).
        $open = DataExport::query()->forceCreate([
            'user_id' => $owner->getKey(), 'business_id' => $business->getKey(), 'scope' => 'business',
            'format' => 'full', 'language' => 'bn', 'status' => 'running', 'requested_at' => now(), 'parts' => [],
        ]);
        [$again, $replayed] = DataExports::request($owner, 'business', $business, ['format' => 'xlsx']);
        $this->assertTrue($replayed);
        $this->assertTrue($again->is($open));
    }

    public function test_attachments_need_the_complete_zip(): void
    {
        ['user' => $owner, 'business' => $business] = $this->signInOwner();

        try {
            DataExports::request($owner, 'business', $business, ['format' => 'xlsx', 'include_attachments' => true]);
            $this->fail('attachments with xlsx were accepted');
        } catch (ExportException $e) {
            $this->assertSame('include_attachments', $e->field);
        }

        [$export] = DataExports::request($owner, 'business', $business, ['format' => 'full', 'include_attachments' => true]);
        $zip = $this->zipOf($export->fresh());
        $this->assertNotFalse($zip->locateName('manifest.json'));
        $this->assertNotFalse($zip->locateName('README_bn.txt'));
    }

    public function test_daily_limit(): void
    {
        Carbon::setTestNow('2026-12-13 04:00:00'); // 10:00 in Dhaka
        $rahim = User::factory()->create();

        for ($i = 0; $i < (int) ExportSettings::get('personal_per_day'); $i++) {
            DataExports::request($rahim, 'personal', null);
        }

        try {
            DataExports::request($rahim, 'personal', null);
            $this->fail('the daily limit was not kept');
        } catch (ExportException $e) {
            $this->assertSame('RATE_LIMITED', $e->errorCode);
            $this->assertSame(__('data_exports.msg.limit_reached'), $e->getMessage());
        }

        // The next day in Dhaka the person may ask again.
        Carbon::setTestNow('2026-12-13 18:30:00'); // 00:30 on 14 Dec in Dhaka
        [$export] = DataExports::request($rahim, 'personal', null);
        $this->assertSame('ready', $export->fresh()->status);
    }

    public function test_downloads_are_counted_and_used_up(): void
    {
        $rahim = User::factory()->create();
        [$export] = DataExports::request($rahim, 'personal', null);
        $path = $export->fresh()->partList()[0]['path'];
        $max = (int) ExportSettings::get('max_downloads');

        for ($i = 0; $i < $max; $i++) {
            DataExports::link($export->fresh(), $rahim, 1);
        }

        try {
            DataExports::link($export->fresh(), $rahim, 1);
            $this->fail('a sixth download was allowed');
        } catch (ExportException $e) {
            $this->assertSame(__('data_exports.msg.downloads_used', ['n' => Display::number((string) $max)]), $e->getMessage());
        }

        // The hourly job removes the file once the last link is old.
        $this->travel((int) ExportSettings::get('link_minutes') + 1)->minutes();
        DataExports::purge();
        $row = $export->fresh();
        $this->assertSame('expired', $row->status);
        $this->assertSame('downloads_used', $row->expired_reason);
        Storage::disk((string) ExportSettings::get('disk'))->assertMissing($path);
    }

    public function test_files_expire_after_seven_days(): void
    {
        $rahim = User::factory()->create();
        [$export] = DataExports::request($rahim, 'personal', null);
        $path = $export->fresh()->partList()[0]['path'];

        $this->travel(7)->days();
        $this->travel(1)->minutes();
        $this->assertSame(1, DataExports::purge()['time']);

        $row = $export->fresh();
        $this->assertSame('expired', $row->status);
        $this->assertSame('time', $row->expired_reason);
        Storage::disk((string) ExportSettings::get('disk'))->assertMissing($path);
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.export.expired')->exists());

        $this->actingAs($rahim)->post(route('account.data_exports.link', $export), ['part' => 1])
            ->assertSessionHas('error', __('data_exports.msg.expired'));
    }

    public function test_person_removes_a_ready_file(): void
    {
        $rahim = User::factory()->create();
        [$export] = DataExports::request($rahim, 'personal', null);
        $path = $export->fresh()->partList()[0]['path'];

        $this->actingAs($rahim)->delete(route('account.data_exports.cancel', $export))->assertSessionHas('status');
        $this->assertSame('user_cancelled', $export->fresh()->expired_reason);
        // The row keeps what the file was (name, size, hash); the file itself and its path are gone.
        $this->assertNotNull($path);
        Storage::disk((string) ExportSettings::get('disk'))->assertMissing($path);
        $this->assertSame([null], array_column($export->fresh()->partList(), 'path'));
    }

    public function test_admin_lists_but_cannot_download_and_cancels_with_a_reason(): void
    {
        $rahim = User::factory()->create(['mobile' => '+8801711000001']);
        [$ready] = DataExports::request($rahim, 'personal', null);
        $queued = DataExport::query()->forceCreate([
            'user_id' => User::factory()->create()->getKey(), 'scope' => 'personal', 'format' => 'full',
            'language' => 'bn', 'status' => 'queued', 'requested_at' => now(), 'parts' => [],
        ]);

        $this->signInAdmin(['support']);
        $this->get(route('admin.data_exports.index'))->assertOk()
            ->assertSee($rahim->name)
            ->assertDontSee('01711000001')
            ->assertDontSee('/download', false);
        $this->patch(route('admin.data_exports.cancel', $queued), ['reason' => 'ভুল করে চাওয়া হয়েছে'])->assertForbidden();

        $this->signInAdmin(['operations']);
        $this->patch(route('admin.data_exports.cancel', $queued), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->patch(route('admin.data_exports.cancel', $queued), ['reason' => 'ব্যবহারকারী ফোনে বাতিল করতে বলেছেন'])->assertSessionHas('success');
        $this->assertSame('cancelled', $queued->fresh()->status);
        $this->assertSame('ব্যবহারকারী ফোনে বাতিল করতে বলেছেন', $queued->fresh()->cancel_reason);

        $this->patch(route('admin.data_exports.expire', $ready), ['reason' => 'ব্যবহারকারী ফোন হারিয়েছেন'])->assertSessionHas('success');
        $this->assertSame('admin', $ready->fresh()->expired_reason);
    }

    public function test_breach_response_expires_every_ready_file_of_the_people(): void
    {
        $rahim = User::factory()->create();
        $karim = User::factory()->create();
        [$a] = DataExports::request($rahim, 'personal', null);
        [$b] = DataExports::request($karim, 'personal', null);

        $this->assertSame(1, DataExports::expireAll([$rahim->getKey()]));
        $this->assertSame('breach_response', $a->fresh()->expired_reason);
        $this->assertSame('ready', $b->fresh()->status);

        $this->assertSame(1, DataExports::expireAll(null));
        $this->assertSame('expired', $b->fresh()->status);
    }
}
