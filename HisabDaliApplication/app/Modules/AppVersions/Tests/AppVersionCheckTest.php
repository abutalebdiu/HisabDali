<?php

namespace App\Modules\AppVersions\Tests;

use App\Models\AuditLog;
use App\Modules\AppVersions\Database\Seeders\AppVersionSeeder;
use App\Modules\AppVersions\Models\AppRelease;
use App\Modules\AppVersions\Models\AppVersion;
use App\Modules\AppVersions\Support\VersionCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M25.07 The thresholds form (order, reason, audit, someone else saved
 * first) and the version check the app calls before it syncs
 * (BR-M25.07-01 decision table, schema answer, bad input, no row).
 * Written by hand.
 */
class AppVersionCheckTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'পুরনো বিল্ডে সিঙ্কের ভুল আছে, তাই সীমা বাড়ানো হলো';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(AppVersionSeeder::class);
    }

    /** SRS example thresholds: push 118, minimum 125, latest 130. */
    private function srsThresholds(): void
    {
        AppVersion::query()->where('platform', 'android')->update(['min_push_build' => 118, 'min_supported_build' => 125, 'latest_build' => 130]);
        AppRelease::create([
            'platform' => 'android', 'version_name' => '1.3.0', 'build' => 130, 'local_schema_version' => 8,
            'released_on' => '2026-12-12', 'notes_bn' => 'ডাটাবেস নতুন সংস্করণে।', 'status' => 'live',
        ]);
    }

    private function form(array $changes = []): array
    {
        $row = AppVersion::query()->where('platform', 'android')->firstOrFail();

        return array_replace([
            'min_push_build' => 118, 'min_supported_build' => 125, 'latest_build' => 130,
            'message_bn' => $row->message_bn, 'message_en' => $row->message_en, 'store_url' => $row->store_url,
            'reason' => self::REASON, 'loaded_at' => (string) $row->updated_at->getTimestamp(),
        ], $changes);
    }

    public function test_decision_table_of_br_m25_07_01(): void
    {
        $this->srsThresholds();

        $cases = [
            130 => ['current', 'ok', true],
            127 => ['update_available', 'update_suggested', true],
            120 => ['update_required', 'update_required', true],
            115 => ['update_required', 'update_required', false],
        ];

        foreach ($cases as $build => [$state, $action, $push]) {
            $answer = VersionCheck::answer('android', $build);
            $this->assertSame($state, $answer['state'], "build {$build}");
            $this->assertSame($action, $answer['action'], "build {$build}");
            $this->assertSame($push, $answer['push_allowed'], "build {$build}");
        }

        $this->assertSame(8, VersionCheck::answer('android', 120)['db_schema_version']);
        $this->assertSame('1.3.0', VersionCheck::answer('android', 120)['latest_version']);
    }

    public function test_the_panel_check_answers_json_with_cache_header_and_bangla_digits(): void
    {
        $this->srsThresholds();
        $this->signInFor('panel');

        $this->getJson(route('panel.app_version_check', ['platform' => 'android', 'build' => '১২০', 'schema' => '7']))
            ->assertOk()
            ->assertHeader('Cache-Control')
            ->assertJsonPath('state', 'update_required')
            ->assertJsonPath('action', 'update_required')
            ->assertJsonPath('push_allowed', true)
            ->assertJsonPath('min_supported_build', 125)
            ->assertJsonPath('db_schema_version', 8)
            ->assertJsonPath('db_schema_state', 'upgrade_with_update')
            ->assertJsonPath('message', 'app-এর এই সংস্করণ আর চলবে না। আপডেট করুন। আপনার এন্ট্রি হারাবে না।');

        $this->getJson(route('panel.app_version_check', ['platform' => 'android']), ['X-App-Build' => '130'])
            ->assertOk()->assertJsonPath('state', 'current')->assertJsonPath('message', null);

        $this->getJson(route('panel.app_version_check', ['platform' => 'android', 'build' => '130', 'schema' => '9']))
            ->assertOk()->assertJsonPath('db_schema_state', 'too_new');
    }

    public function test_bad_input_answers_validation_failed(): void
    {
        $this->signInFor('panel');

        $this->getJson(route('panel.app_version_check', ['platform' => 'symbian', 'build' => '5000000']))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['fields' => ['platform', 'build']]]);
    }

    public function test_a_platform_without_thresholds_is_current(): void
    {
        $answer = VersionCheck::answer('ios', 1);

        $this->assertSame('current', $answer['state']);
        $this->assertTrue($answer['push_allowed']);
        $this->assertNull($answer['min_supported_build']);
    }

    public function test_thresholds_are_saved_with_reason_and_audited(): void
    {
        $this->signInFor('admin');

        $this->get(route('admin.app_versions.platform_edit', 'android'))->assertOk()->assertSee('এন্ট্রি পাঠাতে সর্বনিম্ন সংস্করণ');

        $this->put(route('admin.app_versions.platform_update', 'android'), $this->form())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.app_versions.index', ['show' => 'android']));

        $row = AppVersion::query()->where('platform', 'android')->firstOrFail();
        $this->assertSame([118, 125, 130], [$row->min_push_build, $row->min_supported_build, $row->latest_build]);

        $log = AuditLog::query()->where('event', 'admin.app_version.updated')->latest('id')->firstOrFail();
        $this->assertSame([102, 125], $log->changes['min_supported_build']);
        $this->assertSame(self::REASON, $log->meta['reason']);
    }

    public function test_out_of_order_builds_are_refused_with_msg_m25_07_10(): void
    {
        $this->signInFor('admin');

        // AC-M25.07-04: push 130 above minimum 125.
        $this->put(route('admin.app_versions.platform_update', 'android'), $this->form(['min_push_build' => 130]))
            ->assertSessionHasErrors(['min_supported_build' => 'সংস্করণের ক্রম ঠিক নেই: পাঠাতে সর্বনিম্ন ≤ সর্বনিম্ন ≤ সর্বশেষ হতে হবে']);

        $this->put(route('admin.app_versions.platform_update', 'android'), $this->form(['min_supported_build' => 140]))
            ->assertSessionHasErrors('min_supported_build');

        $this->put(route('admin.app_versions.platform_update', 'android'), $this->form(['reason' => '']))
            ->assertSessionHasErrors('reason');

        $this->put(route('admin.app_versions.platform_update', 'android'), $this->form(['store_url' => 'http://example.com']))
            ->assertSessionHasErrors('store_url');

        $this->assertSame(102, AppVersion::query()->where('platform', 'android')->value('min_supported_build'));
    }

    public function test_a_save_over_someone_elses_change_is_refused(): void
    {
        $this->signInFor('admin');
        $form = $this->form(['loaded_at' => (string) now()->subHour()->getTimestamp()]);

        $this->put(route('admin.app_versions.platform_update', 'android'), $form)->assertSessionHasErrors('reason');
    }

    public function test_a_new_platform_row_is_made_from_the_form(): void
    {
        $this->signInFor('admin');

        $this->put(route('admin.app_versions.platform_update', 'ios'), [
            'min_push_build' => '১', 'min_supported_build' => '১', 'latest_build' => '৩',
            'message_bn' => 'app-এর এই সংস্করণ আর চলবে না। আপডেট করুন।', 'message_en' => 'This version no longer works. Please update.',
            'store_url' => '', 'reason' => self::REASON, 'loaded_at' => '',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('app_versions', ['platform' => 'ios', 'latest_build' => 3, 'store_url' => null]);
    }
}
