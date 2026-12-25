<?php

namespace App\Modules\MyBills\Tests;

use App\Models\Role;
use App\Models\User;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\Home\Tests\Ids;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * M56 A person with an assistant for the tests: call $this->setUpMine() in
 * setUp(). It is Thursday 24 December 2026, 11:00 in Dhaka; see HomeSetup
 * for the money. Names are invented. Added by hand (batch 34).
 */
trait MySetup
{
    use HomeSetup;

    protected function setUpMine(): void
    {
        Storage::fake('local');
        $this->setUpHome('assistant');
    }

    /** Somebody with a role of exactly these keys (and what everybody needs to come in). @param list<string> $keys */
    protected function asMyStaff(array $keys): User
    {
        $user = $this->signInStaff($this->home, 'viewer');
        Role::query()->withoutGlobalScope('business')->where('business_id', $this->home->getKey())->where('key', 'viewer')->firstOrFail()->syncPermissions(['core.business.profile.view', 'core.report.dashboard.view', ...$keys]);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->home);

        return $user;
    }

    protected function asMe(): void
    {
        $this->actingAs($this->homeOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->home->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->homeOwner, $this->home);
    }

    /** What stands in the database, the log and the notices about this home, as one text. @param list<string> $tables */
    protected function stored(array $tables): string
    {
        return implode("\n", array_map(fn (string $t) => Ids::without(json_encode(DB::table($t)->where('business_id', $this->home->getKey())->get(), JSON_UNESCAPED_UNICODE)), [...$tables, 'audit_logs', 'notifications']));
    }

    /** @return list<string> bodies of the notices of a type in the app, oldest first */
    protected function told(string $type): array
    {
        return DB::table('notifications')->where('type', $type)->where('channel', 'in_app')->orderBy('created_at')->orderBy('id')->pluck('body')->all();
    }

    /** The page in English has every word. */
    protected function assertEnglish(string $url, string $words): void
    {
        $this->app->setLocale('en');
        $html = (string) $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/\b'.$words.'\.[a-z_]+/', preg_replace('/(href|action|src)="[^"]*"/', '', $html), $url);
        $this->app->setLocale('bn');
        $this->withSession(['locale' => 'bn']);
    }
}
