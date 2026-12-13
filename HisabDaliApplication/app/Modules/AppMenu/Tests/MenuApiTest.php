<?php

namespace App\Modules\AppMenu\Tests;

use App\Models\BusinessModule;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Fields\CustomFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M31.05 GET /panel/api/menu: both languages, entries filtered by the
 * member's permissions and by the modules on, menu_version with ETag and
 * 304 (FR-M31.05-10), bad platform refused, sign-in needed. Added by hand.
 */
class MenuApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
    }

    /** Item keys of every group in the answer. @return list<string> */
    private function keys(array $json): array
    {
        return collect($json['groups'])->flatMap(fn ($g) => array_column($g['items'], 'key'))->all();
    }

    public function test_owner_gets_the_menu_in_both_languages_with_a_version(): void
    {
        ['business' => $business] = $this->signInOwner('retail');

        $response = $this->getJson(route('panel.api_menu'))->assertOk();
        $json = $response->json();

        $this->assertMatchesRegularExpression('/^m-[0-9a-f]{16}$/', $json['menu_version']);
        $this->assertSame('"'.$json['menu_version'].'"', $response->headers->get('ETag'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertSame((string) $business->getKey(), $json['business']['id']);
        $this->assertSame('app', $json['platform']);

        $home = collect($json['groups'])->flatMap(fn ($g) => $g['items'])->firstWhere('key', 'home');
        $this->assertNotEmpty($home['label_bn']);
        $this->assertNotEmpty($home['label_en']);
        $this->assertSame('/panel', $home['path']);

        $this->assertContains('staff', $this->keys($json));
        $this->assertContains('core.business.member.view', $json['permissions']);
        $this->assertSame('মেনু হালনাগাদ হয়েছে', $json['messages']['refreshed']['bn']);
        $this->assertCount(count($this->keys($json)), $json['screens']);
    }

    public function test_the_same_menu_answers_304(): void
    {
        $this->signInOwner('retail');
        $version = $this->getJson(route('panel.api_menu'))->json('menu_version');

        $this->get(route('panel.api_menu'), ['If-None-Match' => '"'.$version.'"'])->assertStatus(304);
        $this->get(route('panel.api_menu'), ['If-None-Match' => 'W/"'.$version.'"'])->assertStatus(304);
        $this->get(route('panel.api_menu'), ['If-None-Match' => '"m-0000000000000000"'])->assertOk();
    }

    public function test_the_app_build_is_echoed(): void
    {
        $this->signInOwner('retail');

        $this->getJson(route('panel.api_menu'), ['X-App-Build' => '১২০'])->assertOk()->assertJsonPath('app_build', 120);
    }

    public function test_a_viewer_sees_only_what_the_role_allows(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $ownerVersion = $this->getJson(route('panel.api_menu'))->json('menu_version');

        $this->signInStaff($business, 'viewer');
        $json = $this->getJson(route('panel.api_menu'))->assertOk()->json();

        $this->assertNotContains('staff', $this->keys($json));
        $this->assertNotContains('modules', $this->keys($json));
        $this->assertNotContains('core.business.member.view', $json['permissions']);
        $this->assertNotSame($ownerVersion, $json['menu_version']);
    }

    public function test_an_entry_of_a_module_that_is_off_is_left_out(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        BusinessModule::updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M09'], ['enabled' => true]);
        $this->assertContains('M09', CustomFields::modulesOn($business->refresh()));
        $before = $this->getJson(route('panel.api_menu'))->json();

        BusinessModule::where('business_id', $business->getKey())->where('module', 'M09')->update(['enabled' => false]);
        $after = $this->getJson(route('panel.api_menu'))->json();

        $this->assertNotContains('M09', $after['modules']);
        $this->assertNotContains('items', $this->keys($after));
        $this->assertNotSame($before['menu_version'], $after['menu_version']);
    }

    public function test_a_bad_platform_is_refused(): void
    {
        $this->signInOwner('retail');

        $this->getJson(route('panel.api_menu', ['platform' => 'desktop']))
            ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->getJson(route('panel.api_menu', ['platform' => 'web']))->assertOk()->assertJsonPath('platform', 'web');
    }

    public function test_sign_in_is_needed(): void
    {
        $this->getJson(route('panel.api_menu'))->assertUnauthorized();
    }
}
