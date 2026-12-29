<?php

namespace App\Modules\EventHalls\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M68 A caterer with a community centre and its modules. The clock stands at 28 December 2026, noon in Dhaka. Added by hand (batch 40). */
trait HallSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-28 12:00');
        $this->seed([UnitSeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('catering');

        foreach (['M68', 'M09', 'M33', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function by(): string
    {
        return (string) $this->user->id;
    }

    /** A second business of somebody else; the first owner stays signed in. */
    protected function otherBusiness(): Business
    {
        [, $other] = $this->owner('catering');
        $this->asMember($this->user, $this->business);

        return $other;
    }

    /** A helper of this business with just these rights signs in. @param list<string> $keys */
    protected function only(array $keys): void
    {
        $this->signInStaff($this->business, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->id)->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->id, 'permission' => $key]);
        }

        $this->freshAccess();
    }

    /** Opens, and no word of these pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(event_halls|event_shifts|event_packages|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says (names given in English in the test). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace($this->business->name, '', (string) preg_replace('/<(script|style|nav|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
