<?php

namespace App\Modules\ModuleRegistry\Tests;

use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * M31.03 A business that switched off all it can: every plain page of the
 * panel opens, sends on or says no, none breaks, and no page that opens has a
 * link to one that is closed. Added by hand (batch 49).
 */
class PartsOffPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
    }

    public function test_a_shop_with_only_its_accounts(): void
    {
        $this->openAll('retail', ['M09', 'M11', 'M12', 'M14', 'M15', 'M33', 'M34', 'M35', 'M36', 'M79', 'M81'], []);
    }

    public function test_a_farm_without_all_that_is_extra(): void
    {
        // Stock and assets stay: the crops stand on them.
        $this->openAll('farm', ['M07', 'M08', 'M11', 'M12', 'M14', 'M15', 'M27', 'M28', 'M29', 'M30', 'M34', 'M35', 'M36', 'M79'], ['M09', 'M33']);
    }

    public function test_a_transport_business_without_the_daily_deposit(): void
    {
        $this->openAll('transport', ['M09', 'M35', 'M36', 'M38', 'M39', 'M40', 'M79'], ['M33', 'M34']);
    }

    /** @param list<string> $off @param list<string> $stay on, because the own part of the type stands on them */
    private function openAll(string $type, array $off, array $stay): void
    {
        $business = $this->signInOwner($type)['business'];

        foreach (array_keys(BusinessModules::offered($business)) as $code) {
            BusinessModules::switch($business, $code, true, null, true);
        }
        for ($i = 0; $i < 6; $i++) {
            foreach (BusinessModules::offered($business) as $code => $state) {
                $state['on'] && $state['needed_by'] === [] && BusinessModules::switch($business, $code, false);
            }
        }

        ModuleSwitch::flush();
        $on = array_keys(array_filter(BusinessModules::offered($business->refresh()), fn (array $m) => $m['on']));
        $this->assertSame([], array_values(array_intersect($off, $on)));
        $this->assertSame([], array_values(array_diff($stay, $on)));

        $broken = $closed = $links = [];
        $words = [__('sync.module.disabled'), __('workers.module_off'), __('ai_drafts.messages.module_off')];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || $route->parameterNames() !== [] || ! str_starts_with($route->uri(), 'panel')) {
                continue;
            }

            $level = DB::transactionLevel();
            DB::beginTransaction();
            $response = $this->get('/'.$route->uri());
            $status = $response->getStatusCode();

            if ($status >= 500 && $status !== 503) {
                $broken[] = $route->getName().': '.mb_substr((string) $response->exception?->getMessage(), 0, 200);
            } elseif ($status === 403 || ($status === 302 && in_array(session('error'), $words, true))) {
                $closed['/'.$route->uri()] = true;
            } elseif ($status === 200 && preg_match_all('/<a\b[^>]*href="([^"#?]+)/', (string) $response->getContent(), $found)) {
                foreach (array_unique($found[1]) as $url) {
                    $links[parse_url(html_entity_decode($url), PHP_URL_PATH) ?: '/'][] = (string) $route->getName();
                }
            }
            session()->forget('error');

            while (DB::transactionLevel() > $level) {
                DB::rollBack();
            }
        }

        $this->assertSame([], $broken);
        $this->assertGreaterThan(50, count($closed));
        $this->assertSame([], array_map(fn (array $from) => implode(', ', array_slice(array_unique($from), 0, 3)), array_intersect_key($links, $closed)));
    }
}
