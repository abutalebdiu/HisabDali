<?php

namespace App\Modules\HomeReports\Tests;

use App\Models\AuditLog;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\HomeReports\Support\HomeFigures;
use App\Modules\HomeReports\Support\HomeReport;
use App\Modules\HomeReports\Support\Wealth;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M52.06 Reports of a home. Hand-written (batch 32). */
class HomeReportsTest extends TestCase
{
    use HomeHelpers;
    use HomeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHome();
        $this->homeEntry('income', '4030', 40000_00, '2026-11-05', '1020');
        $this->homeEntry('expense', '5130', 8000_00, '2026-11-10');
        $this->homeEntry('income', '4030', 42000_00, '2026-12-05', '1020');
        $this->homeEntry('expense', '5130', 9000_00, '2026-12-10', '1020');
        $this->homeEntry('expense', '5170', 1500_00, '2026-12-12', '1010', 'ডাক্তার দেখালাম');
    }

    /** Money put away, lent, borrowed or moved between own accounts. */
    private function moves(): void
    {
        SystemAccounts::ensure($this->home, '1510');
        $party = (string) $this->homeParty()->getKey();
        $this->write('2026-12-15', ['1010' => ['debit' => 3000_00], '1020' => ['credit' => 3000_00]], 'moved');
        $this->write('2026-12-16', ['1510' => ['debit' => 5000_00], '1020' => ['credit' => 5000_00]], 'saved');
        $this->write('2026-12-17', [['account' => '1120', 'debit' => 2000_00, 'party_id' => $party], ['account' => '1010', 'credit' => 2000_00]], 'lent');
        $this->write('2026-12-18', [['account' => '1010', 'debit' => 1000_00], ['account' => '2100', 'credit' => 1000_00, 'party_id' => (string) $this->homeParty('করিম', '+8801711000902')->getKey()]], 'borrowed');
    }

    public function test_moving_saving_and_lending_is_neither_income_nor_expense(): void
    {
        $this->moves();
        $r = HomeReport::month($this->home, '2026-12');

        $this->assertSame([42000_00, 10500_00, 31500_00], [$r['now']['in'], $r['now']['out'], $r['now']['left']]);
        $this->assertSame(32000_00, $r['before']['left']);
        $this->assertSame(['saving' => -5000_00, 'lent' => -2000_00, 'borrowed' => 1000_00, 'start' => 0, 'rest' => 0], $r['why']);
        $this->assertSame($r['closing'] - $r['opening'], $r['now']['left'] + array_sum($r['why']));
        $this->assertSame([92000_00, 117500_00], [$r['opening'], $r['closing']]);
        $this->assertSame($r['closing'], $this->homeBooks('1010') + $this->homeBooks('1020'));
        $this->assertSame(8000_00, $r['heads']['expense'][0]['before']);
    }

    public function test_the_year_from_january_and_from_july(): void
    {
        $r = HomeReport::year($this->home, 2026, 1);
        $this->assertSame(['2026-11', '2026-12'], array_keys($r['months']));
        $this->assertSame([82000_00, 18500_00], [$r['now']['in'], $r['now']['out']]);
        $this->assertSame(['2026-11' => 92000_00, '2026-12' => 123500_00], $r['balances']);
        // The running month is not held against the others, and one month alone is neither the best nor the hardest.
        $this->assertNull($r['most']);

        $this->homeClock('2027-01-10 10:00');
        $this->homeEntry('expense', '5100', 500_00, '2027-01-05');
        $r = HomeReport::year($this->home, 2026, 7);
        $this->assertSame(['2026-27', '2027-06-30', '2027-01-10', 3], [str_replace(['০', '২', '৬', '৭'], ['0', '2', '6', '7'], $r['name']), $r['to'], $r['until'], count($r['months'])]);
        $this->assertSame(['2026-11', '2026-12'], [$r['most'], $r['least']]);
        $this->assertSame(82000_00 - 19000_00, $r['now']['left']);
    }

    public function test_an_entry_taken_back_leaves_its_month(): void
    {
        $voucher = $this->homeEntry('expense', '5260', 7000_00, '2026-11-20');
        Vouchers::reverse($voucher, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);

        $this->assertSame(8000_00, HomeFigures::flows((string) $this->home->getKey(), '2026-11-01', '2026-11-30')['out']);
    }

    public function test_what_there_is_and_what_is_owed_meets_the_books(): void
    {
        $this->moves();
        $w = Wealth::of($this->home, '2026-12-24');

        $this->assertSame([124500_00, 1000_00, 123500_00], [$w['has'], $w['owes'], $w['net']]);
        $this->assertSame([5000_00, 'রফিক', 'করিম'], [$w['have']['savings'][0]['paisa'], $w['have']['lent'][0]['name'], $w['owe']['borrowed'][0]['name']]);
        // Before the money was lent; and without a name for who may not see the page of lending.
        $this->assertSame([], Wealth::of($this->home, '2026-12-16')['have']['lent']);
        $this->assertStringNotContainsString('রফিক', json_encode(Wealth::of($this->home, '2026-12-24', false, false), JSON_UNESCAPED_UNICODE));
        $this->assertSame($w['net'], Wealth::of($this->home, '2026-12-24', false, false)['net']);

        // Somebody who gave back too much stands on the side of what there is.
        $this->write('2026-12-20', [['account' => '2100', 'debit' => 1500_00, 'party_id' => $this->partyId('করিম')], ['account' => '1010', 'credit' => 1500_00]], 'back');
        $w = Wealth::of($this->home, '2026-12-24');
        $this->assertSame([[], 'করিম'], [$w['owe']['borrowed'], collect($w['have']['lent'])->firstWhere('paisa', 500_00)['name']]);
        $this->assertSame(123500_00, $w['net']);
    }

    private function partyId(string $name): string
    {
        return (string) Party::query()->withoutGlobalScope('business')->where('business_id', $this->home->getKey())->where('name', $name)->value('id');
    }

    public function test_the_pages_open_in_both_languages_with_the_files(): void
    {
        $this->moves();

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);

            foreach ([route('panel.home_reports.index'), route('panel.home_reports.index', ['month' => '2026-11']), route('panel.home_reports.index', ['month' => '2025-02']), route('panel.home_reports.year'), route('panel.home_reports.year', ['start' => 7]), route('panel.home_reports.year', ['year' => 2020]), route('panel.home_reports.wealth'), route('panel.home_reports.wealth', ['day' => '০১/১২/২০২৬'])] as $url) {
                $html = $this->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/home_reports\.[a-z_]+|\+?88017|017110009/', $html, $url);
            }

            foreach (['index', 'year', 'wealth'] as $page) {
                foreach (['pdf', 'xlsx', 'csv'] as $format) {
                    $res = $this->get(route('panel.home_reports.'.$page, ['export' => $format]))->assertOk();
                    $format === 'xlsx' || $this->assertDoesNotMatchRegularExpression('/home_reports\.[a-z_]+/', $res->getContent());
                }
            }
        }

        $this->withSession(['locale' => 'bn'])->get(route('panel.home_reports.index'))->assertSee('বাজার ও খাবার')->assertSee('৳৪২,০০০')->assertDontSee('ডাক্তার দেখালাম')->assertDontSee('লাভ-ক্ষতি');
        $csv = $this->get(route('panel.home_reports.year', ['export' => 'csv']))->getContent();
        $this->assertStringContainsString('82000', $csv);
        // The log of downloads holds no sum.
        $log = AuditLog::query()->where('event', 'like', 'home.personal.%exported')->get();
        $this->assertCount(19, $log);
        $this->assertStringNotContainsString('82000', json_encode($log->toArray()));
        // No page of a month or year that has not come.
        $this->get(route('panel.home_reports.index', ['month' => '2030-01']))->assertOk()->assertDontSee('২০৩০');
        $this->get(route('panel.home_reports.year', ['year' => '2030']))->assertOk()->assertDontSee('২০৩০');
    }

    public function test_only_for_a_home_and_only_with_the_permission(): void
    {
        $this->assertNotNull(ReportRegistry::find(HomeReport::MONTH));
        $this->assertSame([], array_values(array_filter(ReportRegistry::errors(), fn (string $e) => str_contains($e, 'home.personal'))));
        $this->helperWith($this->home, []);
        $this->get(route('panel.home_reports.index'))->assertForbidden();
        $this->get(route('panel.home_reports.wealth'))->assertForbidden();
        $this->helperWith($this->home, ['home.personal.report.view']);
        $this->get(route('panel.home_reports.index'))->assertOk();
        // Seen, but not taken away.
        $this->get(route('panel.home_reports.index', ['export' => 'csv']))->assertForbidden();
        $this->moves();
        $this->get(route('panel.home_reports.wealth'))->assertOk()->assertDontSee('রফিক')->assertDontSee('করিম');

        $this->signInOwner('farm');
        CurrentBusiness::get() && $this->get(route('panel.home_reports.index'))->assertRedirect();
    }
}
