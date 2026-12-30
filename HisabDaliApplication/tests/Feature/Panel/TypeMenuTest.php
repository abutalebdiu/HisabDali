<?php

namespace Tests\Feature\Panel;

use App\Models\Business;
use App\Models\User;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Business\BusinessSetup;
use App\Support\Panel\PanelMenu;
use App\Support\Site\SiteContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every line of the menu of every business type (Plan/06) opens a page that
 * is there, of a part of the software the type has from the start, and no
 * two lines lead to the same page. Added by hand (batch 51), after 14 lines
 * were found that still opened the "next step" page.
 */
class TypeMenuTest extends TestCase
{
    use RefreshDatabase;

    /** Lines whose page is not built; none now. A new type that comes before its pages is named here: "type:English label". */
    private const NOT_BUILT = [];

    /** Lines the panel leaves out on purpose: the plan has no page for these steps of a laboratory (batch 45). */
    private const LEFT_OUT = ['diagnostic:Sample collection', 'diagnostic:Lab workflow'];

    public function test_every_line_of_every_type_opens_a_page_of_its_own(): void
    {
        $wrong = [];
        $types = array_column(SiteContent::businessTypes(), 'code');
        $this->assertGreaterThanOrEqual(46, count($types));

        foreach ($types as $type) {
            $lines = $this->menuOf($type);
            $labels = array_column($lines, 'label');
            $codes = BusinessTypeCatalog::moduleCodes($type);
            $has = [...ModuleCatalog::alwaysOn(), ...$codes['own'], ...$codes['signup']];

            foreach (BusinessTypeCatalog::panelMenus($type) as $line) {
                $name = $type.':'.$line['en'];

                if (! in_array($line['en'], $labels, true) && ! in_array($name, self::LEFT_OUT, true)) {
                    $wrong[] = $name.' is not in the menu';
                }
            }
            foreach ($lines as $line) {
                $name = $type.':'.$line['label'];

                if ($line['soon']) {
                    in_array($name, self::NOT_BUILT, true) || $wrong[] = $name.' opens the "next step" page';

                    continue;
                }
                foreach ($this->modulesOf($line['url']) as $any) {
                    array_intersect($any, $has) === [] && $wrong[] = $name.' needs '.implode('/', $any).', which the type does not have';
                }
            }
            foreach (array_count_values(array_column($lines, 'url')) as $url => $times) {
                $times > 1 && $wrong[] = $type.': '.$times.' lines open '.$url;
            }
        }

        $this->assertSame([], $wrong, implode(PHP_EOL, $wrong));
    }

    public function test_the_lines_of_a_shop_a_supplier_transport_and_repair_open_their_pages(): void
    {
        $pages = [
            'retail' => ['বাকি খাতা' => 'dues.index', 'দিন শেষের হিসাব' => 'pos_shifts.index', 'বিক্রি ও ইনভয়েস' => 'sales.index', 'কেনা ও সাপ্লায়ার' => 'purchases.index'],
            'supplier' => ['কোটেশন ও অর্ডার' => 'quotations.index', 'ইনভয়েস ও চালান' => 'sales.index', 'মূল্য তালিকা' => 'price_lists.index', 'বাকি আদায়' => 'collections.index'],
            'transport' => ['বকেয়া' => 'daily_arrears.index', 'চালকের হিসাব মেটানো' => 'driver_ledger.index'],
            'repair' => ['জব কার্ড' => 'service_jobs.index', 'কোটেশন' => 'quotations.index', 'ওয়ারেন্টি' => 'service_warranty.index'],
        ];

        foreach ($pages as $type => $lines) {
            $this->withoutVite()->signInOwner($type);
            $home = $this->get(route('panel.home'))->assertOk()->getContent();

            foreach ($lines as $label => $route) {
                $this->assertMatchesRegularExpression('~href="'.preg_quote(route('panel.'.$route), '~').'"[^>]*>(?:(?!</a>).)*'.preg_quote($label, '~').'~su', $home, $type.': '.$label);
                $this->get(route('panel.'.$route))->assertOk()->assertSee('</html>', false);
            }
        }
    }

    public function test_the_warranty_list_of_a_repair_business_opens_in_english(): void
    {
        $this->withoutVite()->signInOwner('repair');
        $this->withSession(['locale' => 'en'])->get(route('panel.service_warranty.index'))->assertOk()->assertSee('Nobody has asked you to come again yet.')->assertDontSee('service_warranty.');
    }

    /** @return list<array{label: string, url: string, soon: bool}> the lines of the type's own group and of the others, in English */
    private function menuOf(string $type): array
    {
        $user = User::factory()->create();
        $business = Business::query()->findOrFail(BusinessSetup::create($user, ['name' => 'নমুনা', 'type' => $type, 'district' => 'dhaka', 'upazila' => 'সাভার'])->getKey());
        $this->freshAccess();
        $this->openBusinessAs($user, $business);
        app()->setLocale('en');
        $groups = PanelMenu::groups($business);
        app()->setLocale('bn');

        return array_merge(...array_column($groups, 'items'));
    }

    /** @return list<list<string>> for each "module:" of the page's route the parts of which one must be on */
    private function modulesOf(string $url): array
    {
        $route = Route::getRoutes()->match(request()->create($url));

        return array_values(array_map(fn (string $name) => explode(',', substr($name, strpos($name, ':') + 1)), array_filter($route->gatherMiddleware(), fn ($name) => is_string($name) && preg_match('/(^module|\\\\RequireModule):/', $name) === 1)));
    }
}
