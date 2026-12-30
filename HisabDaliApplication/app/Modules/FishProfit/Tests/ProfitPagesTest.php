<?php

namespace App\Modules\FishProfit\Tests;

use App\Models\Business;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\FishCycles\Database\Seeders\FishDemoSeeder;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishDaily\Support\BeforeFish;
use App\Modules\FishProfit\Support\Counted;
use App\Modules\FishProfit\Support\FarmProfit;
use App\Modules\FishProfit\Support\HatchProfit;
use App\Modules\Hatchery\Database\Seeders\HatcheryDemo;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M85.06 The pages of profit by cycle: what they say, in both languages, who may see them, ticks, prices in Bangla digits, paper and Excel. Added by hand (batch 48). */
class ProfitPagesTest extends TestCase
{
    use ProfitSetup;
    use RefreshDatabase;

    /** Opens, and no word is missing. */
    private function fine(string $url): TestResponse
    {
        $page = $this->clean($this->get($url));
        $this->assertSame(0, preg_match('/(?<![\w.\/])(fish_profit|fish_daily|hatchery)\.[a-z_]+(\.[a-z_]+)*(?![\w(\/])/', strip_tags((string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    public function test_the_list_and_the_page_of_a_cycle(): void
    {
        $this->fine(route('panel.fish_profit.index'))->assertSee('এখনো কোনো চক্র নেই');
        $f = $this->farm();
        $this->fine(route('panel.fish_profit.index'))->assertSee('৳৮,১২৪.০০')->assertSee('৳১০০.৬৯')->assertSee('আনুমানিক ৳৫১.৬০')->assertSee('খালি দিনের লিজ')->assertSee('উত্তর পুকুর: ২০ দিন')->assertSee('পুরো খামার')->assertSee('৳১৯,৫২৬.০০');
        $one = $this->fine(route('panel.fish_profit.show', $f['one']));
        $one->assertSee('৳১১,০৭৬.০০')->assertSee('১.৫')->assertSee('পুকুরের লিজ')->assertSee('বিদ্যুৎ')->assertSee('নিজে খাওয়া ও দেওয়া')->assertSee('পথে ও আড়তে ওজন কমেছে ৪ কেজি')->assertDontSee('যদি আজ সব বিক্রি হতো')->assertDontSee('চক্র চলছে');
        $this->fine(route('panel.fish_profit.show', $f['nursery']))->assertSee('নমুনা ওজন লিখুন')->assertSee('মাছের সাথে চলে গেছে')->assertSee(route('panel.fish_profit.show', $f['two']));
        $this->fine(route('panel.fish_profit.hatchery'))->assertSee('এখনো হ্যাচারির কোনো ব্যাচ');
        // The page of the cycle leads here.
        $this->fine(route('panel.fish_cycles.show', $f['one']))->assertSee(route('panel.fish_profit.show', $f['one']))->assertDontSee('পরের ধাপে');

        // A price in Bangla digits; nothing is written by it.
        $before = DB::table('vouchers')->count();
        $this->fine(route('panel.fish_profit.show', ['cycle' => $f['two'], 'price' => '১০০']))->assertSee('চক্র চলছে')->assertSee('৳৫,০০০.০০')->assertSee('থাকত ৳২,৪২০.০০')->assertSee('কেজিতে লাগত ৳৫১.৬০');
        $this->fine(route('panel.fish_profit.show', ['cycle' => $f['two'], 'price' => 'abc']))->assertSee('দর সংখ্যায় লিখুন');
        $this->get(route('panel.fish_profit.show', ['cycle' => $f['two'], 'price' => ['x']]))->assertOk();
        $this->assertSame($before, DB::table('vouchers')->count());

        $this->language('en');
        foreach (['one', 'two', 'nursery'] as $k) {
            $this->fine(route('panel.fish_profit.show', ['cycle' => $f[$k], 'price' => '100']))->assertSee('Cost')->assertDontSee('খরচ');
        }
        $this->fine(route('panel.fish_profit.index'))->assertSee('Profit by cycle')->assertDontSee('খরচ');
    }

    public function test_fish_without_a_slip_and_a_cycle_with_nothing(): void
    {
        $empty = $this->began($this->water('ক', null), '2026-12-10', [['name' => 'রুই', 'heads' => 500]]);
        $this->fine(route('panel.fish_profit.show', $empty))->assertSee('এখনো কোনো খরচ লেখা নেই')->assertSee('কোনো খাবার লেখা নেই');
        $this->harvest('arot', '2026-12-20', [$this->out($empty, 'রুই', '60', 100)]);
        $this->fine(route('panel.fish_profit.show', $empty))->assertSee('৬০ কেজি মাছ আড়তে গেছে, চালান এখনো লেখা হয়নি');
        $this->language('en');
        $this->fine(route('panel.fish_profit.show', $empty))->assertSee('60 kg of fish went to the arot');
    }

    public function test_the_ticks_are_kept_and_only_who_may_change_them_does(): void
    {
        $f = $this->farm();
        $url = route('panel.fish_profit.counted', $f['one']);
        $this->post($url, ['linked' => '1'])->assertRedirect(route('panel.fish_profit.show', $f['one']))->assertSessionHasNoErrors();
        $this->assertSame([1107600 - 60000, ['lease' => false, 'linked' => true, 'before' => false, 'own' => false]], [$this->cycleOf($f['one'])['cost'], Counted::all($this->business)[(string) $f['one']->id]]);
        $this->fine(route('panel.fish_profit.show', $f['one']))->assertSee('৳১০,৪৭৬.০০');
        $this->post($url, ['lease' => ['x']])->assertSessionHasErrors('lease');
        $this->assertStringNotContainsString('600', (string) DB::table('audit_logs')->where('event', 'agri.livestock.unit.profit_counted')->value('meta'));

        // A helper sees no profit at all.
        $this->signInStaff($this->business, 'data_entry');
        foreach ([route('panel.fish_profit.index'), route('panel.fish_profit.show', $f['one']), route('panel.fish_profit.hatchery')] as $page) {
            $this->get($page)->assertForbidden();
        }
        $this->post($url, [])->assertForbidden();
        $this->get(route('panel.fish_cycles.show', $f['one']))->assertOk()->assertDontSee(route('panel.fish_profit.show', $f['one']));
    }

    public function test_another_farm_and_a_cycle_opened_by_mistake(): void
    {
        $mine = $this->began($this->water('ক', 10), '2026-12-10', [['name' => 'রুই', 'heads' => 500, 'amount_paisa' => 10000]]);
        Cycles::cancel($mine, 'ভুলে খোলা হয়েছে', $this->me());
        $this->get(route('panel.fish_profit.show', $mine))->assertNotFound();
        $this->post(route('panel.fish_profit.counted', $mine), [])->assertNotFound();
        $this->get(route('panel.fish_profit.index'))->assertOk()->assertDontSee('ভুলে খোলা');

        $theirs = $this->began($this->water('খ', 10), '2026-12-10', [['name' => 'রুই', 'heads' => 500]]);
        [$user, $other] = $this->owner('fish');
        $this->livestockOn($other);
        $this->assertInstanceOf(Business::class, $other);
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $other->getKey()]);
        $this->freshAccess();
        $this->get(route('panel.fish_profit.show', $theirs))->assertNotFound();
        $this->post(route('panel.fish_profit.counted', $theirs), ['lease' => '1'])->assertNotFound();
        $this->get(route('panel.fish_profit.show', (string) Str::uuid()))->assertNotFound();
        $this->get(route('panel.fish_profit.index'))->assertOk()->assertDontSee('রুই');
    }

    public function test_paper_excel_the_hatchery_and_the_export_of_data(): void
    {
        $f = $this->farm();
        HatcheryDemo::fill($this->business, $this->me());
        $rounds = HatchProfit::of($this->business);
        $done = collect($rounds)->last();
        // Hormone 2,500 + oxygen 1,200 (and carriage of the sale 500); spawn 1,200 g at 3 + 20 thousand fry at 600.
        $this->assertSame([2, 1560000, $done['income'] - $done['cost']], [count($rounds), $done['income'], $done['left']]);
        $this->assertGreaterThanOrEqual(370000, $done['cost']);
        $this->fine(route('panel.fish_profit.hatchery'))->assertSee('৳১৫,৬০০.০০')->assertSee('ব্রুড মাছের খরচ');

        foreach ([route('panel.fish_profit.index'), route('panel.fish_profit.show', $f['one']), route('panel.fish_profit.hatchery')] as $page) {
            $this->get($page.'?export=pdf')->assertOk()->assertDontSee('fish_profit.');
            $this->get($page.'?export=xlsx')->assertOk();
        }
        $this->get(route('panel.fish_profit.show', ['cycle' => $f['one'], 'export' => 'pdf']))->assertSee('৳১১,০৭৬.০০');
        Counted::save($f['one'], ['lease' => false, 'linked' => true, 'before' => true, 'own' => false], $this->me());
        $set = collect(ExportSets::business($this->business)['sets'])->keyBy('table')['fish_profit_choices'];
        $this->assertSame(1, (clone $set['query'])->count());
    }

    public function test_the_demo_shows_every_line_of_a_finished_cycle(): void
    {
        $this->user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(FishDemoSeeder::class);
        $demo = FishDemoSeeder::business();
        $farm = FarmProfit::of($demo);
        $old = collect($farm->cycles)->filter(fn (array $c) => ! $c['running'])->first(fn (array $c) => $c['pond'] === 'দক্ষিণ পুকুর (নমুনা)');
        $this->assertNotContains(0, $old['parts']);
        $this->assertNotContains(null, $old['extras']);
        $this->assertCount(2, $old['extras']['linked']['lines']);
        $this->assertGreaterThan(0, min($old['moved_in'], $old['kg']['sent'], $old['kg']['lost'], $old['kg']['own'], $old['fcr'], $old['per_kg'], $old['price']));
        $this->assertCount(4, $old['kinds']);
        $this->actingAs($this->user)->withSession([CurrentBusiness::SESSION_KEY => $demo->getKey()]);
        $this->freshAccess();
        $this->fine(route('panel.fish_profit.index'));
        $this->fine(route('panel.fish_profit.show', $old['id']))->assertSee('নিজের হ্যাচারির পোনার দাম');
        $books = ProfitService::totals((string) $demo->id, '2020-01-01', '2026-12-22');
        $this->assertSame([$books['expense'], $books['income']], [array_sum(array_column($farm->books, 'cost')), array_sum(array_column($farm->books, 'income'))]);
    }

    public function test_many_cycles_need_no_more_questions_to_the_database(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('panel.fish_profit.index'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        // Each with lime and a bill of the pond from before the fish, said to be for it.
        $make = function (string $name) {
            $this->wrote($pond = $this->water($name, 10), 'water', '2026-11-28', ['work' => 'lime', 'name' => 'চুন'] + $this->bought(500));
            $this->pondCost($pond, '2026-11-29', 'power', 700);
            $cycle = $this->began($pond, '2026-12-01', [['name' => 'রুই', 'heads' => 500, 'kg' => 5, 'amount_paisa' => 10000]]);
            BeforeFish::join($cycle, $this->me());
            $this->fed($cycle, '2026-12-02', 5, 1000);
        };
        $make('ক');
        $count();
        $few = $count();
        array_map($make, ['খ', 'গ', 'ঘ', 'ঙ']);
        $this->assertLessThanOrEqual($few + 2, $count());

        // Read together or one by one: the same.
        $all = Cycles::all($this->business)->keyBy(fn ($b) => (string) $b->getKey());
        $plain = fn (array $of) => [$of['records']->modelKeys(), $of['costs']->map(fn (object $c) => (array) $c)->all()];
        $together = BeforeFish::ofAll($this->business, $all);
        $this->assertCount(5, $together);

        foreach ($together as $id => $of) {
            $this->assertSame([1, 1], [$of['records']->count(), $of['costs']->count()]);
            $this->assertSame($plain(BeforeFish::of($all[$id])), $plain($of));
        }
    }
}
