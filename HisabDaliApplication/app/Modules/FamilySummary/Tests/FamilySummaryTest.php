<?php

namespace App\Modules\FamilySummary\Tests;

use App\Models\Role;
use App\Modules\Budgets\Support\Budgets;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Family\Support\Levels;
use App\Modules\Family\Tests\FamilySetup;
use App\Modules\FamilyRemits\Support\Remits;
use App\Modules\FamilyRemits\Support\RemitUses;
use App\Modules\FamilySummary\Support\MonthSummary;
use App\Modules\FamilySummary\Support\SummaryNews;
use App\Modules\FamilyYear\Support\YearPlans;
use App\Modules\HomeReports\Support\HomeFigures;
use App\Modules\HomeSavings\Support\Savings;
use App\Modules\Ledger\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M53.05 The month of a family on one page: sums that agree with the books, each level its own part, the head's word, the news on the 1st. Today is 24 December 2026. Added by hand (batch 33). */
class FamilySummaryTest extends TestCase
{
    use FamilySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFamily();
        $this->as(null);
    }

    /** A month with everything in it. */
    private function month(): void
    {
        $this->homeEntry('income', '4030', 40000_00, '2026-12-01', '1020', 'বেতন-গোপন');
        $this->familyCost('5130', 3111_00, null, 'যৌথ-বাজার', day: '2026-12-05');
        $this->familyCost('5170', 2222_00, $this->head, 'প্রধানের-গোপন', day: '2026-12-06');
        $this->familyCost('5120', 433_00, $this->member[Levels::OWN_SHARED], day: '2026-12-07');
        $this->familyCost('5190', 544_00, $this->member[Levels::OWN], day: '2026-12-08');
        // The month before, the same days and later ones.
        $this->familyCost('5130', 5000_00, null, day: '2026-11-05');
        $this->familyCost('5130', 9000_00, null, day: '2026-11-28');
        $this->familyCost('5170', 100_00, null, day: '2026-11-05');
        $remit = Remits::record($this->home, FamilyRights::mine(), ['day' => '2026-12-02', 'account' => $this->homeAccount('1020'), 'paisa' => 20000_00, 'incentive_paisa' => 500_00, 'member_id' => null, 'party_id' => null, 'new_name' => 'বিদেশের-মামা', 'words' => null], $this->homeUserId);
        RemitUses::tick($this->home, (string) $remit->voucher->newQuery()->where('total_paisa', 3111_00)->value('id'), $this->homeUserId);
        Savings::save($this->home, null, ['kind' => 'dps', 'name' => 'গোপন-সঞ্চয়', 'instalment_paisa' => 1500_00, 'from_on' => '2026-12-03', 'until_on' => '2031-12-03', 'pay_freq' => 'monthly', 'pay_from' => '2026-12-03', 'first_paisa' => 1500_00, 'first_on' => '2026-12-03', 'account_id' => $this->homeAccount('1020')], $this->homeUserId);
        $loan = \App\Modules\HomeLending\Support\Lending::add($this->home, ['side' => 'lent', 'party_id' => $this->homeParty('গোপন-বন্ধু')->id, 'amount_paisa' => 7000_00, 'day' => '2026-12-04', 'account_id' => $this->homeAccount('1020')], $this->homeUserId);
        \App\Modules\HomeLending\Support\Lending::back($loan, ['amount_paisa' => 2500_00, 'day' => '2026-12-09', 'account_id' => $this->homeAccount('1020')], $this->homeUserId);
        Budgets::save($this->home, '2026-12', null, ['whole' => 10000_00], null, $this->homeUserId);
        YearPlans::save($this->home, null, ['starts_on' => '2026-07-01', 'words' => null, 'lines' => [['account_id' => $this->homeAccount('5170'), 'member_id' => (string) $this->head->id, 'paisa' => 2400_00, 'months' => [], 'words' => null], ['account_id' => $this->homeAccount('5250'), 'member_id' => null, 'paisa' => 6600_00, 'months' => [1], 'words' => 'গোপন-দাওয়াত']]], $this->homeUserId);
    }

    public function test_for_who_sees_everything_the_sums_agree_with_the_books(): void
    {
        $this->month();
        $s = MonthSummary::of($this->home, FamilyRights::mine(), '2026-12');
        $flows = HomeFigures::flows((string) $this->home->id, '2026-12-01', '2026-12-31');
        $this->assertSame([60500_00, 6310_00, 54190_00], [$s['money']['in'], $s['money']['out'], $s['money']['left']]);
        $this->assertSame([$flows['in'], $flows['out']], [$s['money']['in'], $s['money']['out']]);
        $this->assertSame([$flows['out'], $flows['out']], [$s['total'], array_sum(array_column($s['heads'], 'paisa'))]);
        $this->assertSame([20500_00, 3111_00, 17389_00], [$s['abroad']['came'], $s['abroad']['used'], $s['abroad']['left']]);
        $this->assertSame(['saved' => 1500_00, 'taken' => 0, 'lent' => 7000_00, 'got_back' => 2500_00, 'given_back' => 0, 'borrowed' => 0], $s['moves']);
        $why = HomeFigures::why((string) $this->home->id, '2026-12-01', '2026-12-31');
        $this->assertSame([-$why['saving'], -$why['lent']], [$s['moves']['saved'] - $s['moves']['taken'], $s['moves']['lent'] - $s['moves']['got_back']]);
        $this->assertSame([10000_00, 63], [$s['budget']['limit'], $s['budget']['percent']]);
        $this->assertSame([1, 9000_00], [$s['year']['look'], $s['year']['limit']]);
        $this->assertSame([['saving', 'গোপন-সঞ্চয়', 1500_00], ['year', 'উৎসব ও দাওয়াত (গোপন-দাওয়াত)', 6600_00]], array_map(fn ($n) => [$n['kind'], $n['name'], $n['sum']], $s['next']));

        // Until the 24th only: the 9,000 of 28 November are not held against it.
        $this->assertTrue($s['same_days']);
        $this->assertSame(['বাজার ও খাবার' => 1889_00], array_column($s['shrank'], 'paisa', 'name'));
        $this->assertSame(['চিকিৎসা' => 2122_00, 'শিক্ষা' => 544_00, 'যাতায়াত' => 433_00], array_column($s['grew'], 'paisa', 'name'));

        $this->get(route('panel.family_summary.index'))->assertOk()->assertSee(Money::show(60500_00))->assertSee('ভালো খবর')->assertSee(Money::show(1889_00).' কম লেগেছে')->assertSee('গোপন-সঞ্চয়');
        $this->get(route('panel.family_summary.index', ['month' => '2026-11']))->assertOk()->assertSee('নভেম্বর')->assertSee(Money::show(14100_00));
    }

    public function test_bills_that_wait_and_bills_that_come(): void
    {
        $bill = \App\Modules\RecurringBills\Support\Bills::save($this->home, null, ['name' => 'ওয়াইফাই বিল', 'bill_kind' => 'internet', 'frequency' => 'monthly', 'starts_on' => '2026-12-05', 'day_of_month' => 5, 'amount_kind' => 'fixed', 'amount_paisa' => 800_00, 'due_after_days' => 5, 'remind_before_days' => 1, 'auto_create' => 'draft', 'expense_account_id' => $this->homeAccount('5150'), 'active' => true], $this->homeUserId);
        \App\Modules\RecurringBills\Support\BillScheduler::makeRuns($bill);
        $s = MonthSummary::of($this->home, FamilyRights::mine(), '2026-12');
        $this->assertSame([['ওয়াইফাই বিল', 800_00]], array_map(fn ($b) => [$b['name'], $b['sum']], $s['bills']));
        $this->assertSame([['bill', 'ওয়াইফাই বিল', 800_00]], array_map(fn ($n) => [$n['kind'], $n['name'], $n['sum']], $s['next']));
        $this->get(route('panel.family_summary.index'))->assertOk()->assertSee('যে বিল দেওয়া বাকি')->assertSee('পরের মাসে যা আসছে');
    }

    // ------------------------------------------------------------- each level its own part

    public function test_the_lower_levels_read_only_their_part_on_page_paper_and_file(): void
    {
        $this->month();
        $this->post(route('panel.family_summary.word'), ['month' => '2026-12', 'words' => 'সবাইকে ধন্যবাদ'])->assertSessionHasNoErrors();
        $hidden = ['গোপন', 'বিদেশের-মামা', 'রাশেদা', 'আব্বাস', 'বিদেশ থেকে', 'সঞ্চয়', 'ধার', 'বাজেট', 'বিল'];
        $sums = [40000_00, 20500_00, 60500_00, 54190_00, 2222_00, 6310_00, 17389_00, 1500_00, 7000_00, 2122_00];

        foreach ([Levels::OWN_SHARED => [['যৌথ', Money::show(3111_00), Money::show(433_00)], ['মিতালি', 544_00]], Levels::OWN => [[Money::show(544_00)], ['সোহেল', 'যৌথ', 433_00, 3111_00, 1889_00]]] as $level => [$seen, $more]) {
            $this->as($level);
            $page = $this->get(route('panel.family_summary.index'))->assertOk()->assertSee('সবাইকে ধন্যবাদ');
            // Menus and the page of rights aside: only what stands inside the page.
            $main = $this->main($page);
            $paper = (string) $this->get(route('panel.family_summary.print'))->assertOk()->getContent();
            $this->get(route('panel.family_summary.export'))->assertOk();

            foreach ($seen as $say) {
                $this->assertStringContainsString($say, $main);
            }
            foreach ([...$hidden, ...$sums, ...$more] as $secret) {
                $secret = is_int($secret) ? Money::show($secret) : $secret;
                $this->assertStringNotContainsString($secret, $main, "{$level} page");
                $this->assertStringNotContainsString($secret, $paper, "{$level} paper");
            }

            $s = MonthSummary::of($this->home, FamilyRights::mine(), '2026-12');
            $this->assertSame([null, null, null, null, null, null, null], [$s['money'], $s['abroad'], $s['budget'], $s['year'], $s['moves'], $s['bills'], $s['next']]);
            $this->post(route('panel.family_summary.word'), ['month' => '2026-12', 'words' => 'আমি'])->assertForbidden();
            $this->post(route('panel.family_summary.setting'))->assertForbidden();
        }

        foreach ([Levels::FULL, Levels::LOOK] as $level) {
            $this->as($level);
            $this->get(route('panel.family_summary.index'))->assertOk()->assertSee(Money::show(60500_00))->assertDontSee(route('panel.family_summary.word'));
        }
    }

    /** What is between the menu and the foot. */
    private function main(TestResponse $page): string
    {
        $html = (string) $page->getContent();
        $this->assertSame(1, preg_match('#<main.*?</main>#s', $html, $found));

        return $found[0];
    }

    // ------------------------------------------------------------- the word and the news

    public function test_the_word_of_the_head_is_one_for_a_month_and_encrypted(): void
    {
        $this->post(route('panel.family_summary.word'), ['month' => '2026-11', 'words' => 'গোপন এক'])->assertRedirect(route('panel.family_summary.index', ['month' => '2026-11']));
        $this->post(route('panel.family_summary.word'), ['month' => '2026-11', 'words' => 'গোপন দুই'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('family_month_words')->count());
        $this->assertStringNotContainsString('গোপন', json_encode([DB::table('family_month_words')->get(), DB::table('audit_logs')->get()], JSON_UNESCAPED_UNICODE));
        $this->get(route('panel.family_summary.index', ['month' => '2026-11']))->assertOk()->assertSee('গোপন দুই');
        $this->get(route('panel.family_summary.index'))->assertOk()->assertDontSee('গোপন দুই');
        $this->post(route('panel.family_summary.word'), ['month' => '2026-11', 'words' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('family_month_words')->count());
    }

    public function test_the_news_on_the_first_goes_once_to_every_member_who_may_open_the_page(): void
    {
        $this->month();
        $this->homeClock('2027-01-01 09:10');
        $this->assertSame(5, SummaryNews::run());
        $this->assertSame(0, SummaryNews::run());
        $rows = DB::table('notifications')->where('type', 'family.summary')->where('channel', 'in_app')->get();
        $this->assertCount(5, $rows->pluck('user_id')->unique());
        $this->assertSame(['গত মাসের হিসাব তৈরি। খুলে দেখুন।'], $rows->pluck('body')->unique()->all());
        $this->assertSame('/panel/family_summary?month=2026-12', $rows[0]->url);
        $this->as(Levels::OWN);
        $this->get($rows[0]->url)->assertOk()->assertSee('ডিসেম্বর')->assertDontSee('ভালো খবর');

        // Switched off by the head, or nothing written in the month.
        $this->as(null);
        $this->post(route('panel.family_summary.setting'), [])->assertSessionHasNoErrors();
        $this->assertFalse(Family::setting($this->home->refresh(), 'summary_news', true));
        $this->familyCost('5130', 100_00, null, day: '2027-01-01');
        $this->homeClock('2027-02-01 09:10');
        $this->assertSame(0, SummaryNews::run());
        $this->post(route('panel.family_summary.setting'), ['summary_news' => '1']);
        $this->homeClock('2027-03-01 09:10');
        $this->assertSame(0, SummaryNews::run());
    }

    // ------------------------------------------------------------- roles of older families

    public function test_older_families_get_the_new_keys_and_nothing_else_changes(): void
    {
        $roles = fn () => Role::query()->withoutGlobalScope('business')->where('business_id', $this->home->id)->whereIn('key', Levels::ALL)->get()->mapWithKeys(fn (Role $r) => [$r->key => $r->permissionKeys()])->map(fn (array $k) => collect($k)->sort()->values()->all())->all();
        $full = $roles();
        $new = 'home.family.';
        // As batch 32 made them; the head took one key away since.
        DB::table('role_permissions')->where(fn ($q) => $q->where('permission', 'like', $new.'year.%')->orWhere('permission', 'like', $new.'remit.%')->orWhere('permission', 'like', $new.'summary.%')->orWhere('permission', 'core.party.party.view'))->delete();
        $migration = require base_path('app/Modules/Family/Database/Migrations/2027_01_07_101300_give_the_new_pages_to_the_levels_of_a_family.php');
        $migration->up();
        $migration->up();
        $now = $roles();
        foreach (Levels::ALL as $level) {
            $this->assertSame(array_values(array_diff($full[$level], ['core.party.party.view'])), $now[$level], $level);
        }
        $this->assertContains('home.family.summary.view', $now[Levels::OWN]);
        $this->assertNotContains('home.family.year.view', $now[Levels::OWN]);
        $this->assertSame([], array_filter($now[Levels::FULL], fn (string $k) => str_starts_with($k, 'home.mess') || str_starts_with($k, 'home.rent')));
    }

    // ------------------------------------------------------------- own copy, deletion, demo

    public function test_the_owners_copy_holds_it_and_a_deleted_account_leaves_nothing_readable(): void
    {
        $this->month();
        $this->post(route('panel.family_summary.word'), ['month' => '2026-12', 'words' => 'গোপন কথা'])->assertSessionHasNoErrors();
        $sets = collect(\App\Modules\DataExports\Support\ExportSets::business($this->home)['sets'])->keyBy('key');
        foreach (['family_year_plans' => 1, 'family_remits' => 1, 'family_remit_uses' => 1, 'family_month_words' => 1] as $key => $n) {
            $this->assertSame($n, \App\Modules\DataExports\Support\ExportSets::count($sets[$key]), $key);
        }

        // While the family is open nothing goes.
        $forget = function (): void {
            YearPlans::forget($this->homeUserId);
            Remits::forget($this->homeUserId);
            \App\Modules\FamilySummary\Support\MonthWords::forget($this->homeUserId);
        };
        $forget();
        $this->assertSame([1, 1, 1], [DB::table('family_year_plans')->whereNotNull('data_enc')->count(), DB::table('family_remits')->whereNotNull('data_enc')->count(), DB::table('family_month_words')->count()]);
        DB::table('businesses')->where('id', $this->home->id)->update(['status' => 'closed']);
        $forget();
        $this->assertSame([0, 0, 0, 0], [DB::table('family_year_plans')->whereNotNull('data_enc')->count(), DB::table('family_remits')->whereNotNull('data_enc')->count(), DB::table('family_remits')->whereNotNull('party_id')->count(), DB::table('family_month_words')->count()]);
    }

    public function test_the_demo_family_has_them_and_a_second_run_adds_nothing(): void
    {
        \App\Models\User::factory()->create(['mobile' => '+8801711000001', 'mobile_verified_at' => now()]);
        $counts = fn () => array_map(fn (string $t) => DB::table($t)->count(), ['family_year_plans', 'family_remits', 'family_remit_uses', 'family_month_words', 'vouchers']);
        $this->seed(\App\Modules\Family\Database\Seeders\FamilyDemoSeeder::class);
        $first = $counts();
        $this->assertSame([1, 2, 1], [$first[0], $first[1], $first[3]]);
        $this->assertGreaterThan(3, $first[2]);
        $this->seed(\App\Modules\Family\Database\Seeders\FamilyDemoSeeder::class);
        $this->assertSame($first, $counts());
    }

    public function test_paper_file_and_english(): void
    {
        $this->month();
        $this->get(route('panel.family_summary.print'))->assertOk()->assertSee(Money::show(60500_00))->assertSee('সঞ্চয়ে রাখা');
        $this->get(route('panel.family_summary.export'))->assertOk();
        $this->withSession(['locale' => 'en']);
        foreach (['index', 'print'] as $page) {
            $text = strip_tags((string) $this->get(route('panel.family_summary.'.$page))->assertOk()->getContent());
            $this->assertDoesNotMatchRegularExpression('/family(_summary)?\.[a-z_]+/', $text);
        }
        $this->get(route('panel.family_summary.index'))->assertSee('Came in')->assertSee('Groceries and food: '.Money::show(1889_00).' less.');
    }

    /** A cost of a locked month is taken back in the next one: there it is less, not one more cost. */
    public function test_a_cost_taken_back_later_is_less_on_page_and_paper(): void
    {
        $old = $this->familyCost('5130', 700_00, null, day: '2026-11-20');
        $this->familyCost('5170', 1000_00, null, day: '2026-12-20');
        $this->home->forceFill(['lock_date' => '2026-11-30'])->save();
        \App\Modules\Vouchers\Support\Vouchers::reverse($old, 'ভুল লেখা হয়েছিল তাই', $this->homeUserId);

        foreach (['panel.family_summary.index', 'panel.family_summary.print', 'panel.family_costs.index'] as $route) {
            $this->get(route($route, ['month' => '2026-12']))->assertOk()->assertSee(Money::signed(-700_00))->assertSee(Money::show(300_00));
        }
    }
}
