<?php

namespace App\Modules\HomeTax\Tests;

use App\Models\AuditLog;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\HomeReports\Tests\HomeHelpers;
use App\Modules\HomeTax\Models\HomeTaxSheet;
use App\Modules\HomeTax\Support\Entries;
use App\Modules\HomeTax\Support\TaxFigures;
use App\Modules\HomeTax\Support\TaxPaper;
use App\Modules\HomeTax\Support\TaxSheets;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

/** M52.06 Lists for the income tax return. Hand-written (batch 32); takes the place of the generated test. */
class HomeTaxTest extends TestCase
{
    use HomeHelpers;
    use HomeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHome();

        foreach (['1510', '4987', '5973', '5974'] as $code) {
            SystemAccounts::ensure($this->home, $code);
        }
        $this->homeEntry('income', '4030', 40000_00, '2026-11-05', '1020', 'নভেম্বরের বেতন');
        $this->homeEntry('income', '4050', 10000_00, '2026-11-06');
        $this->homeEntry('income', '4070', 20000_00, '2026-12-01', '1020');
        $this->homeEntry('expense', '5130', 9000_00, '2026-12-10');
        $this->homeEntry('expense', '5190', 3000_00, '2026-12-11');
        $this->homeEntry('expense', '5270', 1000_00, '2026-12-12');
        // Profit on savings with what the bank kept back.
        $this->write('2026-12-15', ['1020' => ['debit' => 900_00], '5973' => ['debit' => 100_00], '4987' => ['credit' => 1000_00]], 'profit');
        $this->write('2026-12-16', ['1510' => ['debit' => 5000_00], '1020' => ['credit' => 5000_00]], 'saved');
    }

    private function figures(int $year = 2026): array
    {
        return TaxFigures::of($this->home, $year, TaxSheets::content($this->home, $year));
    }

    public function test_the_book_is_sorted_by_the_lines_of_the_form(): void
    {
        $f = $this->figures();

        $this->assertSame([40000_00, 10000_00, 1000_00, 51000_00, 20000_00], [$f['income']['1']['counted'], $f['income']['2']['counted'], $f['income']['6']['counted'], $f['income_total'], $f['ask']]);
        $this->assertSame([9000_00, 3000_00, 1000_00, 100_00, 13100_00], [$f['costs']['1']['counted'], $f['costs']['5']['counted'], $f['costs']['7']['counted'], $f['costs']['8']['counted'], $f['costs_total']]);
        // On the last day: cash, bank and savings, and nothing owed.
        $this->assertSame([7000_00, 105900_00, 5000_00, 117900_00, 0], [$f['assets']['k2']['counted'], $f['assets']['k1']['counted'], $f['assets']['f6']['counted'], $f['assets_total'], $f['debts_total']]);
        $this->assertTrue($f['running']);
        $this->assertSame([60000_00, null], [$f['began'], $f['check']['difference']]);
        $kept = TaxFigures::kept($this->home, 2026);
        $this->assertSame([['2026-12-15', 100_00]], array_map(fn ($e) => [$e['day'], $e['paisa']], $kept));
    }

    public function test_a_person_changes_lines_writes_sums_and_it_agrees(): void
    {
        $gift = $this->homeAccount('4070');
        $this->put(route('panel.home_tax.update', [2026, 'income']), ['heads' => [$gift => 'exempt'], 'lines' => ['1' => ['taka' => '৪২,০০০', 'words' => 'বেতনের সনদ দেখে'], '5' => ['taka' => '০'], '3' => ['taka' => '']]])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.home_tax.edit', [2026, 'income']));
        $f = $this->figures();
        $this->assertSame([42000_00, 40000_00, 53000_00, 20000_00, 0], [$f['income']['1']['counted'], $f['income']['1']['book'], $f['income_total'], $f['income']['exempt']['counted'], $f['ask']]);

        $this->put(route('panel.home_tax.update', [2026, 'costs']), ['heads' => [$this->homeAccount('5270') => 'out'], 'lines' => []])->assertSessionHasNoErrors();
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), ['last_wealth' => '৬০০০০', 'words' => 'উপদেষ্টা: করিম সাহেব', 'places' => ['have_1010' => 'k2'],
            'new' => [['name' => 'গ্রামের জমি', 'line' => 'e', 'taka' => '৫,০০,০০০'], ['name' => '', 'line' => '', 'taka' => ''], ['name' => 'ব্যাংকের ঋণ', 'line' => 'da', 'taka' => '100000']]])->assertSessionHasNoErrors();
        $f = $this->figures();
        // The part written before stays.
        $this->assertSame([42000_00, 1000_00, 12100_00], [$f['income']['1']['counted'], $f['costs']['out']['counted'], $f['costs_total']]);
        $this->assertSame([617900_00, 100000_00, 517900_00], [$f['assets_total'], $f['debts_total'], $f['check']['there']]);
        // 60,000 + 53,000 + 20,000 less 12,100 and 1,000 should be there; the land was never in the papers.
        $this->assertSame([119900_00, 398000_00], [$f['check']['papers'], $f['check']['difference']]);
        $this->get(route('panel.home_tax.show', 2026))->assertOk()->assertSee('মিলছে না: ৳৩,৯৮,০০০.০০ বেশি আছে')->assertSee('বেতনের সনদ দেখে');
    }

    public function test_a_form_sent_twice_adds_a_thing_once(): void
    {
        preg_match('/name="form_key" value="([^"]+)"/', (string) $this->get(route('panel.home_tax.edit', [2026, 'wealth']))->assertOk()->getContent(), $m);
        $sent = ['form_key' => $m[1] ?? '', 'new' => [['name' => 'গ্রামের জমি', 'line' => 'e', 'taka' => '500000'], ['name' => 'গ্রামের জমি', 'line' => 'e', 'taka' => '500000']]];
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), $sent)->assertSessionHasNoErrors();
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), $sent)->assertSessionHasNoErrors();
        // Two pieces of land alike are two; the second press adds nothing.
        $this->assertCount(2, \App\Modules\HomeTax\Support\TaxSheets::content($this->home, 2026)['things']);
    }

    public function test_with_the_wealth_of_last_year_book_and_papers_meet(): void
    {
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), ['last_wealth' => '60000'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->figures()['check']['difference']);
        $this->get(route('panel.home_tax.show', 2026))->assertSee('মিলে গেছে।');
    }

    public function test_nothing_a_person_writes_stands_in_plain_text(): void
    {
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), ['last_wealth' => '777123', 'words' => 'গোপন নোট', 'new' => [['name' => 'মায়ের গয়না', 'line' => 'h', 'taka' => '888321']]])->assertSessionHasNoErrors();
        $this->put(route('panel.home_tax.update', [2026, 'income']), ['lines' => ['7' => ['taka' => '999456', 'words' => 'গোপন আয়']]])->assertSessionHasNoErrors();
        $this->get(route('panel.home_tax.excel', 2026))->assertOk();

        $row = json_encode(DB::table('home_tax_sheets')->sole(), JSON_UNESCAPED_UNICODE);
        $log = json_encode(DB::table('audit_logs')->where('event', 'like', 'home.personal.tax.%')->get(), JSON_UNESCAPED_UNICODE);
        $this->assertSame(3, DB::table('audit_logs')->where('event', 'like', 'home.personal.tax.%')->count());

        foreach (['777123', '888321', '999456', 'গয়না', 'গোপন'] as $secret) {
            $this->assertStringNotContainsString($secret, $row);
            $this->assertStringNotContainsString($secret, $log);
        }
        $this->assertSame(777123_00, HomeTaxSheet::query()->sole()->content()['last_wealth']);

        // Only the owner's own copy of the data shows it.
        $set = collect(ExportSets::business($this->home)['sets'])->firstWhere('key', 'home_tax_sheets');
        $this->assertNotNull($set);
        $this->assertStringContainsString('77712300', json_encode(ExportSets::clean($set, (array) $set['query']->first(), 'business')));
    }

    public function test_the_next_year_takes_over_choices_and_things_and_asks_if_they_are_still_right(): void
    {
        $this->put(route('panel.home_tax.update', [2026, 'income']), ['heads' => [$this->homeAccount('4070') => 'gift'], 'lines' => ['1' => ['taka' => '42000']]]);
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), ['new' => [['name' => 'গ্রামের জমি', 'line' => 'e', 'taka' => '500000'], ['name' => 'পুরোনো গাড়ি', 'line' => 'g', 'taka' => '200000']]]);
        $this->homeClock('2027-08-01 10:00');
        $this->homeEntry('income', '4070', 5000_00, '2027-07-20');

        $f = $this->figures(2027);
        $this->assertSame([5000_00, 0, null, 2], [$f['income']['gift']['counted'], $f['ask'], $f['income']['1']['typed'], $f['unseen']]);
        // Net wealth at the end of last year comes from its list: 1,17,900 in the book and 7,00,000 written.
        $this->assertSame([817900_00, 0], [$f['check']['last'], $f['check']['difference']]);
        $this->get(route('panel.home_tax.edit', [2027, 'wealth']))->assertOk()->assertSee('এখনো ঠিক আছে?')->assertSee('গ্রামের জমি');

        [$land, $car] = TaxSheets::content($this->home, 2027)['things'];
        $this->put(route('panel.home_tax.update', [2027, 'wealth']), ['last_wealth' => '817900', 'things' => [$land['id'] => ['name' => $land['name'], 'line' => 'e', 'taka' => '500000', 'ok' => '1'], $car['id'] => ['name' => $car['name'], 'line' => 'g', 'taka' => '200000', 'gone' => '1']]])->assertSessionHasNoErrors();
        $f = $this->figures(2027);
        $this->assertSame([0, 0, -200000_00], [$f['unseen'], $f['assets']['g']['counted'], $f['check']['difference']]);
        // The list of the year before is as it was.
        $this->assertCount(2, TaxSheets::content($this->home, 2026)['things']);
        $this->get(route('panel.home_tax.show', 2027))->assertSee('৳২,০০,০০০.০০ কম আছে');
    }

    public function test_own_businesses_are_a_hint_on_a_press_and_only_the_own(): void
    {
        $mine = BusinessSetup::create($this->homeOwner, ['name' => 'আমার দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $home = $this->home;
        $owner = $this->homeOwner;
        BusinessBooks::setUp($mine);
        Posting::post($mine, '2026-12-11', ['1010' => ['debit' => 7000_00], '4010' => ['credit' => 7000_00]], $mine);
        $this->signInOwner('retail');
        $this->actingAs($owner)->withSession([CurrentBusiness::SESSION_KEY => $home->getKey()]);
        $this->freshAccess();

        $this->get(route('panel.home_tax.edit', [2026, 'income']))->assertOk()->assertDontSee('৳৭,০০০');
        $this->get(route('panel.home_tax.edit', [2026, 'income', 'own' => 1]))->assertOk()->assertSee('আমার দোকান')->assertSee('৳৭,০০০')->assertDontSee('পরীক্ষার দোকান');
        // Written nowhere by the software.
        $this->assertSame(0, $this->figures()['income']['4']['counted']);

        // Somebody who helps sees no business of the owner, nor the own ones here.
        $this->helperWith($home, ['home.personal.tax.view', 'home.personal.tax.manage']);
        $this->get(route('panel.home_tax.edit', [2026, 'income', 'own' => 1]))->assertOk()->assertDontSee('আমার দোকান')->assertDontSee(__('home_tax.own.show'));
    }

    public function test_every_entry_stands_behind_its_line(): void
    {
        $wrong = $this->homeEntry('expense', '5260', 7000_00, '2026-12-20');
        Vouchers::reverse($wrong, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $f = $this->figures();
        $behind = TaxPaper::behind($f, Entries::of((string) $this->home->getKey(), $f['from'], $f['to']));

        foreach (['income', 'costs'] as $side) {
            foreach ($f[$side] as $key => $l) {
                $this->assertSame($l['book'], array_sum(array_column(array_filter($behind[$side], fn ($e) => $e['line'] === (string) $key), 'paisa')), "{$side} {$key}");
            }
        }
        $this->assertNotContains(7000_00, array_column($behind['costs'], 'paisa'));

        $res = $this->get(route('panel.home_tax.excel', 2026))->assertOk();
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'tx'), $res->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertSame(6, count(array_filter(range(0, $zip->numFiles - 1), fn ($i) => str_contains((string) $zip->getNameIndex($i), 'worksheets/'))));
        $this->assertStringContainsString('<v>40000.00</v>', (string) $zip->getFromName('xl/worksheets/sheet5.xml'));
        $this->assertStringContainsString('নভেম্বরের বেতন', (string) $zip->getFromName('xl/worksheets/sheet5.xml'));
        $this->assertStringContainsString('রিটার্ন নয়', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($path);
        $this->get(route('panel.home_tax.print', [2026, 'entries' => 1]))->assertOk()->assertSee('নভেম্বরের বেতন')->assertSee('আয়ের সব লেনদেন');
        $this->get(route('panel.home_tax.print', 2026))->assertOk()->assertDontSee('আয়ের সব লেনদেন');
    }

    public function test_the_pages_open_in_both_languages_and_say_what_they_are(): void
    {
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), ['new' => [['name' => 'গ্রামের জমি', 'line' => 'e', 'taka' => '500000']]]);
        $party = (string) $this->homeParty()->getKey();
        $this->write('2026-12-17', [['account' => '1120', 'debit' => 2000_00, 'party_id' => $party], ['account' => '1010', 'credit' => 2000_00]], 'lent');

        foreach (['bn' => 'রিটার্ন নয়', 'en' => 'not a return'] as $locale => $words) {
            $this->withSession(['locale' => $locale]);

            foreach (['index' => [], 'show' => [2026], 'print' => [2026, 'entries' => 1]] as $page => $args) {
                $html = $this->get(route('panel.home_tax.'.$page, $args))->assertOk()->assertSee($words)->assertSee('IT-11GA')->getContent();
                $this->assertDoesNotMatchRegularExpression('/home_tax\.[a-z_]+|88017|017110009/', $html, $page);
            }

            foreach ([2026, 2025] as $year) {
                foreach (TaxSheets::PARTS as $part) {
                    $html = $this->get(route('panel.home_tax.edit', [$year, $part]))->assertOk()->assertSee($words)->getContent();
                    $this->assertDoesNotMatchRegularExpression('/home_tax\.[a-z_]+|88017|017110009/', $html, $part);
                }
                $this->get(route('panel.home_tax.show', $year))->assertOk();
            }
        }
    }

    public function test_refusals(): void
    {
        $this->put(route('panel.home_tax.update', [2026, 'income']), ['heads' => [$this->homeAccount('4030') => '99']])->assertSessionHasErrors('heads.*');
        $this->put(route('panel.home_tax.update', [2026, 'income']), ['lines' => ['1' => ['taka' => 'abc']]])->assertSessionHasErrors('lines.1.taka');
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), ['new' => [['name' => 'জমি', 'line' => '', 'taka' => '']]])->assertSessionHasErrors(['new.0.line', 'new.0.taka']);
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), ['last_wealth' => '12a'])->assertSessionHasErrors('last_wealth');
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), ['last_wealth' => '-৫০০'])->assertSessionHasNoErrors();
        $this->assertSame(-500_00, $this->figures()['check']['last']);
        // Years that have not come, or too long ago.
        $this->get(route('panel.home_tax.show', 2027))->assertNotFound();
        $this->get(route('panel.home_tax.show', 2001))->assertNotFound();

        $this->delete(route('panel.home_tax.destroy', 2026))->assertRedirect(route('panel.home_tax.index'));
        $this->assertSame(0, HomeTaxSheet::query()->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'home.personal.tax.removed')->count());
    }

    public function test_only_who_the_owner_lets_in(): void
    {
        $this->put(route('panel.home_tax.update', [2026, 'wealth']), ['new' => [['name' => 'গ্রামের জমি', 'line' => 'e', 'taka' => '500000']]]);
        $this->helperWith($this->home, ['home.personal.report.view', 'home.personal.money.view']);
        $this->get(route('panel.home_tax.index'))->assertForbidden();
        $this->get(route('panel.home_tax.excel', 2026))->assertForbidden();

        $party = (string) $this->homeParty()->getKey();
        $this->write('2026-12-17', [['account' => '1120', 'debit' => 2000_00, 'party_id' => $party], ['account' => '1010', 'credit' => 2000_00]], 'lent');
        $this->helperWith($this->home, ['home.personal.tax.view']);
        $this->get(route('panel.home_tax.show', 2026))->assertOk()->assertDontSee(route('panel.home_tax.edit', [2026, 'income']));
        $this->get(route('panel.home_tax.print', 2026))->assertOk()->assertSee('গ্রামের জমি')->assertDontSee('রফিক');
        $this->get(route('panel.home_tax.edit', [2026, 'income']))->assertForbidden();
        $this->put(route('panel.home_tax.update', [2026, 'income']), [])->assertForbidden();

        // Another person's home has nothing of it.
        $this->signInOwner('personal');
        $this->get(route('panel.home_tax.print', 2026))->assertOk()->assertDontSee('গ্রামের জমি');
    }
}
