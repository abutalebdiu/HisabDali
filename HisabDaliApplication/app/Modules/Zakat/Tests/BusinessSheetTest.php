<?php

namespace App\Modules\Zakat\Tests;

use App\Models\AuditLog;
use App\Modules\Loans\Support\Loans;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Modules\Zakat\Support\Sheets;
use App\Modules\Zakat\Support\ZakatException;
use App\Modules\Zakat\Support\ZakatSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M13.19 The sheet of a business: what comes out of the books, the choices, changes with a reason, finishing and a new version. Added by hand (batch 26). */
class BusinessSheetTest extends TestCase
{
    use RefreshDatabase;
    use ZakatSetup;

    private function books(): void
    {
        $this->book('1010', '3010', 300000);
        $this->book('1020', '3010', 100000);
        $this->goods('চাল', 100, 50, 60);
        $this->goods('ডাল', 10, 80, null);
        $this->goods('ব্যাগ', 5, 10, null, 'input');
        $this->book('1100', '4010', 20000, '2026-12-10', $this->party('করিম'));
        $this->book('1100', '4010', 7000, '2026-05-10', $this->party('মতিন'));
        $this->book('1400', '1010', 40000);
        $this->book('5010', '2010', 15000, '2026-12-05', $this->party('পাইকার'));
        $this->book('5140', '2020', 5000, '2026-12-05', $this->party('রিনা'));
    }

    public function test_the_lines_come_out_of_the_books_and_what_is_left_out_is_shown(): void
    {
        $this->books();
        $sheet = $this->sheet();
        $get = fn (string $id) => ($l = $this->line($sheet, $id)) === null ? null : [$l['software'] / 100, $l['used']];

        $this->assertSame([260000, true], $get('acc:1010'));
        $this->assertSame([100000, true], $get('acc:1020'));
        // 100 kg at ৳60 to sell, and 10 kg without a selling price at ৳80 cost.
        $this->assertSame([6800, true], $get('stock'));
        $this->assertSame([50, false], $get('stock_own'));
        $this->assertSame([20000, true], $get('dues'));
        $this->assertSame([7000, false], $get('dues_old'));
        $this->assertSame([40000, false], $get('fixed'));
        $this->assertSame([15000, true], $get('suppliers'));
        $this->assertSame([5000, true], $get('wages'));
        $this->assertNull($get('tax'));

        $page = $this->get(route('panel.zakat.show', $sheet))->assertOk()->assertSee('ফতোয়া নয়')->assertSee('এখনো কোনো আলেম দিয়ে যাচাই করা হয়নি')->assertSee('অনেক পুরনো বাকি')->assertSee('বিক্রির জন্য নয়, তাই ধরা হয়নি')
            ->assertSee('২ রকম মাল')->assertSee('১ রকমের বিক্রির দাম লেখা নেই')->assertSee('রূপার দাম লিখলে বোঝা যাবে');
        $page->assertDontSee('করিম')->assertDontSee('>zakat.', false);
        // The figures are not readable in the database.
        $this->assertStringNotContainsString('260000', (string) DB::table('zakat_sheets')->value('data_enc'));
    }

    public function test_choices_change_what_counts_and_the_work_of_the_person_stays(): void
    {
        $this->books();
        $sheet = $this->sheet();
        $this->saveForm($sheet, ['prices' => ['silver' => ['taka' => '২,০০০']], 'lines' => ['acc:1010' => ['taka' => '২৫০০০০', 'why' => 'গুনে কম পাওয়া গেছে'], 'dues_old' => ['used' => '1']]])->assertSessionHasNoErrors()->assertRedirect(route('panel.zakat.show', $sheet).'#result');
        $this->assertSame([25000000, 26000000, 'গুনে কম পাওয়া গেছে'], [$this->line($sheet, 'acc:1010')['paisa'], $this->line($sheet, 'acc:1010')['software'], $this->line($sheet, 'acc:1010')['why']]);
        // 250,000 + 100,000 + 6,800 + 20,000 + 7,000 − 20,000 = 363,800; nisab 52.5 × 2,000 = 105,000; 2.5% = 9,095.
        $this->get(route('panel.zakat.show', $sheet))->assertOk()->assertSee('৳৩,৬৩,৮০০.০০')->assertSee('৳১,০৫,০০০.০০')->assertSee('৳৯,০৯৫.০০')->assertSee('খাতায় ৳২,৬০,০০০.০০');

        $this->saveForm($sheet, ['prices' => ['silver' => ['taka' => '2000']], 'choices' => ['stock' => 'cost', 'dues' => 'none', 'debts' => 'none', 'rate' => 'solar']])->assertSessionHasNoErrors();
        $this->assertSame([580000, true], [$this->line($sheet, 'stock')['paisa'], $this->line($sheet, 'stock')['used']]);
        $this->assertFalse($this->line($sheet, 'dues')['used']);
        // Ticked by hand before, so it stays ticked whatever the choice says.
        $this->assertTrue($this->line($sheet, 'dues_old')['used']);
        $this->assertFalse($this->line($sheet, 'suppliers')['used']);
        $this->assertSame(25000000, $this->line($sheet, 'acc:1010')['paisa']);
        // (250,000 + 100,000 + 5,800 + 7,000) × 2.58% = 9,360.24.
        $this->get(route('panel.zakat.show', $sheet))->assertSee('৳৯,৩৬০.২৪')->assertSee('২.৫৮%');

        // The books move on: what was left alone follows them, an emptied box goes back to them.
        $this->book('1020', '3010', 1000, '2026-12-20');
        $this->saveForm($sheet, ['lines' => ['acc:1010' => ['taka' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([26000000, null], [$this->line($sheet, 'acc:1010')['paisa'], $this->line($sheet, 'acc:1010')['why']]);
        $this->assertSame(10100000, $this->line($sheet, 'acc:1020')['paisa']);
    }

    public function test_a_changed_sum_needs_a_reason_and_wrong_input_is_refused(): void
    {
        $this->books();
        $sheet = $this->sheet();
        $this->saveForm($sheet, ['lines' => ['acc:1010' => ['taka' => '5']]])->assertSessionHasErrors('lines.acc:1010.why');
        $this->saveForm($sheet, ['lines' => ['acc:1010' => ['taka' => '-5']]])->assertSessionHasErrors('lines.acc:1010.taka');
        $this->saveForm($sheet, ['lines' => ['acc:1010' => ['taka' => 'অনেক']]])->assertSessionHasErrors('lines.acc:1010.taka');
        $this->saveForm($sheet, ['on_day' => '2026-12-23'])->assertSessionHasErrors('on_day');
        $this->saveForm($sheet, ['choices' => ['nisab' => 'copper']])->assertSessionHasErrors('choices.nisab');
        $this->saveForm($sheet, ['new' => [['side' => 'asset', 'name' => 'জমি', 'taka' => '']]])->assertSessionHasErrors('new.0.taka');
        $this->saveForm($sheet, ['do' => 'finish'])->assertSessionHasErrors('prices.silver');
        $this->assertSame(26000000, $this->line($sheet, 'acc:1010')['paisa']);

        // What was typed is still there beside the words, and a tick that was taken off does not come back.
        $form = $this->form($sheet, ['lines' => ['acc:1010' => ['taka' => '12x']], '_ticks' => ['lines.acc:1020.used']]);
        unset($form['lines']['acc:1020']['used']);
        $html = (string) $this->followingRedirects()->from(route('panel.zakat.show', $sheet))->put(route('panel.zakat.update', $sheet), $form)->assertOk()->assertSee('value="12x"', false)->getContent();
        $ticked = fn (string $id) => preg_match('/name="lines\['.preg_quote($id, '/').'\]\[used\]" value="1"[^>]*\bchecked\b/', $html) === 1;
        $this->assertSame([false, true], [$ticked('acc:1020'), $ticked('stock')]);
    }

    public function test_own_lines_can_be_added_changed_and_taken_away(): void
    {
        $sheet = $this->sheet();
        $this->saveForm($sheet, ['prices' => ['silver' => ['taka' => '100']], 'new' => [['side' => 'asset', 'name' => 'বিক্রির জমি', 'taka' => '১০,০০০'], ['side' => 'debt', 'name' => 'দোকান ভাড়া', 'taka' => '2000']]])->assertSessionHasNoErrors();
        $own = array_values(array_filter($sheet->fresh()->content()['lines'], fn (array $l) => $l['own']));
        $this->assertSame([['বিক্রির জমি', 'asset', 1000000], ['দোকান ভাড়া', 'debt', 200000]], array_map(fn (array $l) => [$l['name'], $l['side'], $l['paisa']], $own));
        // 8,000 × 2.5% = 200; the nisab is 52.5 × 100 = 5,250.
        $this->get(route('panel.zakat.show', $sheet))->assertOk()->assertSee('৳২০০.০০')->assertSee('value="বিক্রির জমি"', false);
        $this->saveForm($sheet, ['lines' => [$own[0]['id'] => ['name' => '']]])->assertSessionHasNoErrors();
        $this->assertNull($this->line($sheet, $own[0]['id']));
        $this->assertNotNull($this->line($sheet, $own[1]['id']));
    }

    public function test_of_a_loan_only_the_running_instalment_is_taken_off(): void
    {
        $this->book('1010', '3010', 100000);
        $loan = fn (array $more) => Loans::create($this->business, $more + ['loan_kind' => 'borrowing', 'party_id' => $this->party('ঋণ '.count($more))->id, 'started_on' => '2026-10-01', 'account_id' => $this->account('1010')], (string) $this->user->getKey());
        // 12 instalments of 1,000 from November: two are late, the one of January is the running one.
        $loan(['amount_paisa' => 1200000, 'plan' => ['freq' => 'monthly', 'instalment_paisa' => 100000, 'count' => 12, 'first_due_on' => '2026-11-15']]);
        $loan(['amount_paisa' => 500000, 'due_on' => '2026-12-01', 'fee_paisa' => 0]);
        $loan(['amount_paisa' => 700000]);

        $sheet = $this->sheet();
        $get = fn (string $id) => [$this->line($sheet, $id)['software'] / 100, $this->line($sheet, $id)['used']];
        $this->assertSame([8000, true], $get('instalments'));
        $this->assertSame([7000, false], $get('loans_open'));
        $this->assertSame([9000, false], $get('loans_rest'));
        $this->saveForm($sheet, ['choices' => ['debts' => 'all']])->assertSessionHasNoErrors();
        $this->assertSame([[8000, true], [7000, true], [9000, true]], [$get('instalments'), $get('loans_open'), $get('loans_rest')]);
    }

    public function test_under_the_nisab_nothing_is_due_and_at_the_nisab_it_is(): void
    {
        $this->book('1010', '3010', 105000);
        $sheet = $this->sheet();
        $this->saveForm($sheet, ['prices' => ['silver' => ['taka' => '2000.02']]])->assertSessionHasNoErrors();
        $this->get(route('panel.zakat.show', $sheet))->assertSee('হিসাবে যাকাত আসে না')->assertSee('নিজের যাকাতের হিসাবে এই ব্যবসাকেও ধরুন');
        $this->saveForm($sheet, ['prices' => ['silver' => ['taka' => '2000']]])->assertSessionHasNoErrors();
        $this->get(route('panel.zakat.show', $sheet))->assertDontSee('হিসাবে যাকাত আসে না')->assertSee('৳২,৬২৫.০০');
        // By gold: 7.5 bhori.
        $this->saveForm($sheet, ['prices' => ['silver' => ['taka' => '2000'], 'gold' => ['taka' => '20000']], 'choices' => ['nisab' => 'gold']])->assertSessionHasNoErrors();
        $this->get(route('panel.zakat.show', $sheet))->assertSee('৳১,৫০,০০০.০০')->assertSee('হিসাবে যাকাত আসে না');
    }

    public function test_a_finished_sheet_is_frozen_and_a_new_version_takes_its_place_only_when_finished(): void
    {
        $this->book('1010', '3010', 200000);
        $sheet = $this->sheet();
        $this->saveForm($sheet, ['do' => 'finish', 'prices' => ['silver' => ['taka' => '2000']]])->assertSessionHasNoErrors();
        $this->assertTrue($sheet->fresh()->isFinal());
        $this->book('1010', '3010', 50000, '2026-12-21');
        $this->get(route('panel.zakat.show', $sheet))->assertOk()->assertSee('৳৫,০০০.০০')->assertSee('অঙ্ক আর বদলাবে না')->assertDontSee('name="do"', false);
        $this->put(route('panel.zakat.update', $sheet), $this->form($sheet))->assertSessionHas('error');
        $this->delete(route('panel.zakat.destroy', $sheet))->assertSessionHas('error');

        $this->post(route('panel.zakat.reopen', $sheet))->assertRedirect();
        $new = ZakatSheet::query()->where('version_no', 2)->sole();
        $this->assertTrue($sheet->fresh()->isFinal());
        $this->post(route('panel.zakat.reopen', $sheet))->assertSessionHas('error');
        // Thrown away: the finished one stands as before.
        $this->delete(route('panel.zakat.destroy', $new))->assertRedirect(route('panel.zakat.index'));
        $this->post(route('panel.zakat.reopen', $sheet));
        $new = ZakatSheet::query()->where('version_no', 2)->sole();
        $this->saveForm($new, ['do' => 'finish', 'prices' => ['silver' => ['taka' => '2000']]])->assertSessionHasNoErrors();
        $this->assertSame(['replaced', 'final'], [$sheet->fresh()->state, $new->fresh()->state]);
        $this->get(route('panel.zakat.show', $new))->assertSee('৳৬,২৫০.০০')->assertSee('আগের সংস্করণ')->assertSee('সংস্করণ ২');
        $this->get(route('panel.zakat.show', $sheet))->assertSee('পুরনো সংস্করণ')->assertDontSee('আবার ঠিক করুন');

        $logs = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'core.ledger.zakat.%')->get();
        $this->assertSame(['discarded' => 1, 'finished' => 2, 'reopened' => 2, 'started' => 1], $logs->countBy(fn ($l) => str_replace('core.ledger.zakat.', '', $l->event))->sortKeys()->all());
        $this->assertStringNotContainsString('200000', $logs->toJson());
    }

    public function test_one_draft_at_a_time_the_last_choices_and_the_same_year_twice(): void
    {
        $this->post(route('panel.zakat.store'), ['kind' => 'business', 'on_day' => '2026-12-20'])->assertRedirect();
        $first = ZakatSheet::query()->sole();
        $this->post(route('panel.zakat.store'), ['kind' => 'business', 'on_day' => '2026-12-22'])->assertRedirect(route('panel.zakat.show', $first));
        $this->assertSame(1, ZakatSheet::query()->count());
        $this->saveForm($first, ['do' => 'finish', 'choices' => ['nisab' => 'gold', 'stock' => 'cost'], 'prices' => ['gold' => ['taka' => '150000']]])->assertSessionHasNoErrors();

        $this->post(route('panel.zakat.store'), ['kind' => 'business', 'on_day' => '2026-12-22']);
        $second = ZakatSheet::query()->where('state', 'draft')->sole();
        $this->assertSame(['gold', 'cost'], [$second->content()['choices']['nisab'], $second->content()['choices']['stock']]);
        // The last price is told with its day, never filled in.
        $this->get(route('panel.zakat.show', $second))->assertSee('একই বছরের আরেকটা')->assertSee('গতবার আপনি লিখেছিলেন ৳১,৫০,০০০.০০, ২২-১২-২০২৬')->assertDontSee('value="১৫০০০০"', false);
        $this->post(route('panel.zakat.store'), ['kind' => 'business', 'on_day' => '2027-01-01'])->assertSessionHasErrors('on_day');
        $this->post(route('panel.zakat.store'), ['kind' => 'other', 'on_day' => '2026-12-01'])->assertSessionHasErrors('kind');
    }

    public function test_a_day_in_the_past_reads_the_books_of_that_day(): void
    {
        $this->book('1010', '3010', 1000, '2026-11-01');
        $this->book('1010', '3010', 9000, '2026-12-15');
        $this->goods('চাল', 10, 50, 60, day: '2026-11-01');
        $this->goods('আটা', 10, 50, 60, day: '2026-12-10');
        $sheet = $this->sheet(day: '2026-11-30');
        $this->assertSame([100000, 60000], [$this->line($sheet, 'acc:1010')['software'], $this->line($sheet, 'stock')['software']]);
        $this->saveForm($sheet, ['on_day' => '2026-12-22'])->assertSessionHasNoErrors();
        $this->assertSame([1000000, 120000], [$this->line($sheet, 'acc:1010')['software'], $this->line($sheet, 'stock')['software']]);
    }

    public function test_two_drafts_cannot_be_forced(): void
    {
        $sheet = $this->sheet();
        $this->expectException(ZakatException::class);
        Sheets::reopen($sheet, $this->user);
    }

    public function test_every_page_in_english(): void
    {
        $this->books();
        $this->user->forceFill(['locale' => 'en'])->save();
        app()->setLocale('en');
        $sheet = $this->sheet();
        $see = fn (string $url) => $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertDontSee('>zakat.', false);
        $see(route('panel.zakat.index'))->assertSee('My own zakat');
        $see(route('panel.zakat.show', $sheet))->assertSee('not a fatwa')->assertSee('No scholar has confirmed the method yet')->assertSee('Very old dues');
        $this->saveForm($sheet, ['do' => 'finish', 'prices' => ['silver' => ['taka' => '2000']]])->assertSessionHasNoErrors();
        $see(route('panel.zakat.show', $sheet))->assertSee('Finished on');
        $see(route('panel.zakat.show', [$sheet, 'print' => 1]))->assertSee('Goods for sale')->assertSee('Prothom Alo');
        $this->assertNull(ZakatSettings::checked());
    }
}
