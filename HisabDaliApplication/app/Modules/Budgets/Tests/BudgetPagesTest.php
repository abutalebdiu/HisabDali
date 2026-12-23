<?php

namespace App\Modules\Budgets\Tests;

use App\Models\Asset;
use App\Modules\Budgets\Support\BudgetSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M23.07 The pages, the form, the print, the card of the dashboard and the line on the form of an expense. Added by hand (batch 23). */
class BudgetPagesTest extends TestCase
{
    use BudgetTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->open();
    }

    public function test_a_budget_is_typed_in_bangla_or_english_digits_and_shown_next_to_the_spending(): void
    {
        $this->spend('5130', 8500);
        $this->spend('5160', 300);
        $this->get(route('panel.budgets.index'))->assertOk()->assertSee('ডিসেম্বর ২০২৬-এর বাজেট এখনো নেই')->assertSee('সংসারের কোন খাতে')->assertSee('খাবার ও বাজার');

        $this->put(route('panel.budgets.save'), ['month' => '2026-12', 'amounts' => [$this->account('5130') => '১০,০০০', $this->account('5100') => '12000.50', 'whole' => '', $this->account('5160') => '']])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.budgets.index', ['month' => '2026-12']));
        $this->assertSame([1000000, 1200050, null, null], [$this->limit('5130'), $this->limit('5100'), $this->limit('whole'), $this->limit('5160')]);

        $this->get(route('panel.budgets.index'))->assertOk()->assertSee('৮৫%')->assertSee('৳১০,০০০.০০-এর মধ্যে ৳৮,৫০০.০০ খরচ')->assertSee('বাকি ৳১,৫০০.০০')
            ->assertSee('বাজেট নেই, কিন্তু খরচ হয়েছে')->assertSee('৳৩০০.০০');
        $log = DB::table('audit_logs')->where('event', 'core.report.budget.updated')->sole();
        $this->assertStringContainsString('10000.00', $log->changes);
    }

    public function test_wrong_sums_strange_headings_and_months_out_of_reach_are_refused(): void
    {
        $url = route('panel.budgets.save');
        $food = $this->account('5130');
        $this->put($url, ['month' => '2026-12', 'amounts' => [$food => '-5']])->assertSessionHasErrors('amounts.'.$food);
        $this->put($url, ['month' => '2026-12', 'amounts' => [$food => 'অনেক']])->assertSessionHasErrors('amounts.'.$food);
        $this->put($url, ['month' => '2026-13', 'amounts' => ['whole' => '5']])->assertSessionHasErrors('month');
        $this->put($url, ['month' => '2030-01', 'amounts' => ['whole' => '5']])->assertSessionHasErrors('month');
        $this->put($url, ['month' => '2026-12', 'amounts' => ['x' => '5']])->assertSessionHasErrors('amounts');
        $this->put($url, ['month' => '2026-12', 'amounts' => [$this->account('1010') => '5']])->assertSessionHasErrors('amounts');
        $this->put($url, ['month' => '2026-12', 'fill' => 'everything'])->assertSessionHasErrors('fill');
        $this->assertSame(0, DB::table('budgets')->count());

        // What was typed is still there beside the words.
        $this->followingRedirects()->from(route('panel.budgets.edit'))->put($url, ['month' => '2026-12', 'amounts' => [$food => '12x', $this->account('5100') => '777']])->assertOk()->assertSee('value="777"', false)->assertSee('value="12x"', false);
    }

    public function test_the_form_offers_last_month_and_the_average_and_keeps_what_was_typed(): void
    {
        $this->budget(['5130' => 9000, '5100' => 12000], '2026-11');
        $this->spend('5130', 3000, '2026-11-10');
        $this->get(route('panel.budgets.edit', ['month' => '2026-12']))->assertOk()->assertSee('নভেম্বর ২০২৬-এর বাজেট নিন')->assertSee('গত ১ মাসের গড় ৳৩,০০০.০০')->assertSee('গড় নিন')->assertSee('খালি ঘরে গড় বসান');

        $edit = route('panel.budgets.edit', ['month' => '2026-12']);
        $this->put(route('panel.budgets.save'), ['month' => '2026-12', 'fill' => 'copy', 'amounts' => [$this->account('5100') => '13000', $this->account('5130') => '']])->assertRedirect($edit)->assertSessionHas('success');
        $this->assertSame([1300000, 900000], [$this->limit('5100'), $this->limit('5130')]);
        $this->put(route('panel.budgets.save'), ['month' => '2026-12', 'fill' => $this->account('5130'), 'amounts' => [$this->account('5130') => '']])->assertRedirect($edit);
        $this->assertSame(300000, $this->limit('5130'));
        $this->put(route('panel.budgets.save'), ['month' => '2026-12', 'fill' => 'copy'])->assertSessionHas('error');

        // From the empty page of the next month with one press.
        $this->get(route('panel.budgets.index', ['month' => '2027-01']))->assertOk()->assertSee('ডিসেম্বর ২০২৬-এর বাজেট নিন');
        $this->put(route('panel.budgets.save'), ['month' => '২০২৭-০১', 'fill' => 'copy'])->assertSessionHasNoErrors();
        $this->assertSame(1300000, $this->limit('5100', '2027-01'));
    }

    public function test_the_list_of_months_and_how_few_questions_it_asks(): void
    {
        $this->get(route('panel.budgets.months'))->assertOk()->assertSee('এখনো কোনো মাসের বাজেট নেই');
        foreach (['2026-09', '2026-10', '2026-11', '2026-12'] as $i => $month) {
            $this->budget(['5130' => 1000, '5100' => 500], $month);
            $this->spend('5130', 1200, $month.'-05');
            $i > 1 && $this->budget(['whole' => 5000], $month);
        }

        // The look after those entries comes with the next page; count the one after.
        $this->get(route('panel.budgets.months'))->assertOk();
        $asked = 0;
        DB::listen(function ($q) use (&$asked) {
            preg_match('/ledger_lines|from "?budgets/', $q->sql) && $asked++;
        });
        $this->get(route('panel.budgets.months'))->assertOk()->assertSeeInOrder(['ডিসেম্বর ২০২৬', '২৪%', 'নভেম্বর ২০২৬', 'অক্টোবর ২০২৬', '৮০%'])->assertSee('১টি খাতে বেশি খরচ');
        $this->assertLessThanOrEqual(5, $asked);
    }

    public function test_print_excel_and_csv_go_the_way_of_every_report(): void
    {
        $this->budget(['5130' => 1000, 'whole' => 5000]);
        $this->spend('5130', 1200);
        $this->spend('5160', 300);

        $csv = $this->get(route('panel.budgets.index', ['export' => 'csv']))->assertOk();
        $this->assertStringContainsString('attachment', (string) $csv->headers->get('Content-Disposition'));
        $this->assertStringContainsString('"খাবার ও বাজার",1000.00,1200.00,-200.00,120%', $csv->getContent());
        $this->assertStringContainsString('মেরামত,—,300.00', $csv->getContent());
        $this->assertStringContainsString('5000.00,1500.00,3500.00,30%', $csv->getContent());
        $this->get(route('panel.budgets.index', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.budgets.index', ['export' => 'pdf']))->assertOk()->assertSee('মাসের বাজেট ও খরচ')->assertSee('খাবার ও বাজার');
        $this->get(route('panel.budgets.index', ['month' => '2026-11', 'export' => 'csv']))->assertOk();
        $this->get(route('panel.budgets.index', ['month' => '2027-01', 'export' => 'csv']))->assertRedirect()->assertSessionHas('error');
        $this->get(route('panel.budgets.index', ['export' => 'doc']))->assertRedirect();
        $this->get(route('panel.reports.index'))->assertOk()->assertSee('মাসের বাজেট ও খরচ');
    }

    public function test_the_card_of_the_dashboard_and_the_line_on_the_form_of_an_expense(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertDontSee('এই মাসের বাজেট');
        $this->get(route('panel.expenses.create'))->assertOk()->assertDontSee('বাজেট শেষের দিকে');

        $this->budget(['5130' => 1000, '5100' => 1000]);
        $this->spend('5130', 850);
        $this->get(route('panel.home'))->assertOk()->assertSee('এই মাসের বাজেট')->assertSee('৮৫%');
        $page = $this->get(route('panel.expenses.create'))->assertOk()->assertSee('বাজেট শেষের দিকে')->assertSee('খাবার ও বাজার: এই মাসে বাজেটের ৮৫% খরচ হয়েছে, বাকি ৳১৫০.০০।')->getContent();
        $this->assertStringContainsString($this->account('5100'), substr($page, (int) strpos($page, 'const lines = ')));
        $this->get(route('panel.incomes.create'))->assertOk()->assertDontSee('বাজেট শেষের দিকে');

        // Who may not see the budget sees nothing of it.
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.expenses.create'))->assertOk()->assertDontSee('বাজেট শেষের দিকে')->assertDontSee('const lines = ', false);
        $this->get(route('panel.home'))->assertOk()->assertDontSee('এই মাসের বাজেট');
        $this->get(route('panel.budgets.index'))->assertForbidden();
    }

    public function test_a_viewer_looks_and_changes_nothing(): void
    {
        $this->budget(['5130' => 1000]);
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.budgets.index'))->assertOk()->assertSee('খাবার ও বাজার')->assertDontSee('বাজেট বদলান');
        $this->get(route('panel.budgets.edit'))->assertForbidden();
        $this->put(route('panel.budgets.save'), ['month' => '2026-12', 'amounts' => ['whole' => '5']])->assertForbidden();
        $this->get(route('panel.budgets.settings'))->assertForbidden();
        $this->put(route('panel.budgets.settings.save'), ['first' => 1, 'second' => 2])->assertForbidden();
    }

    public function test_another_business_sees_and_touches_nothing(): void
    {
        $this->budget(['5130' => 1234]);
        $car = new Asset;
        $car->forceFill(['business_id' => $this->business->getKey(), 'asset_type' => 'vehicle', 'code' => 'VH-001', 'name' => 'গাড়ি'])->save();
        $food = $this->account('5130');

        $this->signInOwner('retail');
        $this->get(route('panel.budgets.index'))->assertOk()->assertDontSee('১,২৩৪')->assertDontSee('সংসারের');
        $this->get(route('panel.budgets.index', ['asset' => $car->getKey()]))->assertNotFound();
        $this->get(route('panel.budgets.edit', ['asset' => $car->getKey()]))->assertNotFound();
        $this->put(route('panel.budgets.save'), ['month' => '2026-12', 'amounts' => [$food => '5']])->assertSessionHasErrors('amounts');
        $this->put(route('panel.budgets.save'), ['month' => '2026-12', 'asset' => $car->getKey(), 'amounts' => ['whole' => '5']])->assertSessionHasErrors('asset');
        $this->assertSame(1, DB::table('budgets')->count());
    }

    public function test_when_to_warn_is_set_with_bangla_digits_and_the_second_is_larger(): void
    {
        $this->get(route('panel.budgets.settings'))->assertOk()->assertSee('৮০');
        $url = route('panel.budgets.settings.save');
        $this->put($url, ['notice' => 1, 'first' => '৯০', 'second' => '৯০'])->assertSessionHasErrors('second');
        $this->put($url, ['first' => '0', 'second' => '500'])->assertSessionHasErrors(['first', 'second']);
        $this->put($url, ['first' => '৭০', 'second' => '১১০'])->assertSessionHasNoErrors()->assertRedirect(route('panel.budgets.settings'));
        $this->assertSame(['notice' => 0, 'first' => 70, 'second' => 110], BudgetSettings::of($this->business->fresh()));
    }

    public function test_every_page_in_english_has_all_its_words(): void
    {
        $car = new Asset;
        $car->forceFill(['business_id' => $this->business->getKey(), 'asset_type' => 'vehicle', 'code' => 'VH-001', 'name' => 'Car'])->save();
        $this->budget(['5130' => 1000, '5100' => 9000, 'whole' => 5000]);
        $this->budget(['5130' => 1000], '2026-11');
        $this->budget(['5180' => 100], asset: (string) $car->getKey());
        foreach (['2026-12-02', '2026-12-08', '2026-12-15'] as $day) {
            $this->spend('5130', 500, $day);
        }
        $this->spend('5160', 300, '2026-11-02');
        $this->spend('5160', 300);

        $urls = [route('panel.budgets.index'), route('panel.budgets.index', ['month' => '2027-02']), route('panel.budgets.index', ['asset' => $car->getKey()]), route('panel.budgets.months'), route('panel.budgets.edit'), route('panel.budgets.edit', ['asset' => $car->getKey()]),
            route('panel.budgets.settings'), route('panel.budgets.index', ['export' => 'pdf']), route('panel.expenses.create'), route('panel.home')];

        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach ($urls as $url) {
                $html = $this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\bbudgets\.[a-z_]+/', preg_replace('#/panel/budgets[^"\s]*|panel\.budgets\.\w+#', '', $html), $locale.' '.$url);
            }
        }

        $this->withSession(['locale' => 'en'])->get(route('panel.budgets.index'))->assertSee('Food and groceries')->assertSee('No budget, but money was spent')->assertSee('a guess');
        // Both languages have the same words.
        $keys = fn (string $l) => array_keys(Arr::dot(require app_path('Modules/Budgets/lang/'.$l.'/budgets.php')));
        $this->assertSame($keys('bn'), $keys('en'));
    }
}
