<?php

namespace App\Modules\DairyCows\Tests;

use App\Models\Role;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairyException;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\DairyMilk\Support\Milkings;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M58 A dairy farm for the tests: M58 on, no M30; its day is 2026-12-22. Added by hand (batch 35). */
trait DairySetup
{
    use TradeSetup;

    protected function farmType(): string
    {
        return 'dairy';
    }

    /** A cow of the dairy page. @param array<string, mixed> $data */
    protected function dairyCow(string $name = 'লালী', array $data = []): LivestockUnit
    {
        return Cows::add($this->business, $data + ['form_key' => (string) Str::uuid(), 'name' => $name, 'sex' => 'female', 'stage' => 'milking', 'in_milk_since' => '2026-11-02', 'calvings_before' => 2, 'got' => 'had', 'got_on' => '2026-10-01'], null, (string) $this->user->id);
    }

    /** Milk of one cow at one time, whatever stands there now. */
    protected function milk(LivestockUnit $cow, string $day, string $time, ?float $litre): int
    {
        $id = (string) $cow->getKey();

        return Milkings::write($this->business, $day, $time, [$id => $litre], [$id => $this->litre($cow, $day, $time)], [], [], (string) $this->user->id);
    }

    protected function litre(LivestockUnit $cow, string $day, string $time): ?float
    {
        $id = (string) $cow->getKey();

        return MilkFigures::days($this->business, [$id], $day, $day)[$id][$day][$time] ?? null;
    }

    /** Opens, and no word of the dairy pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(dairy_cows|dairy_milk|livestock|livestock_books|mess)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }

    /** A helper of this farm with just these rights signs in. @param list<string> $keys */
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

    /** The English page has no Bangla word left in what it says (names typed in Bangla, menu and scripts aside). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace($this->business->name, '', (string) preg_replace('/<(script|style|nav|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }

    protected function language(string $locale): void
    {
        $this->user->forceFill(['locale' => $locale])->save();
        $this->withSession(['locale' => $locale]);
        app()->setLocale($locale);
    }

    protected function dairyRefusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (DairyException $e) {
            $this->assertStringNotContainsString('dairy_cows.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
