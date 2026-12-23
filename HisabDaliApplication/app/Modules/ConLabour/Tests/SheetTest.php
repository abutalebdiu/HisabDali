<?php

namespace App\Modules\ConLabour\Tests;

use App\Modules\ConLabour\Models\ConLabourSheet;
use App\Modules\ConLabour\Support\Rates;
use App\Modules\ConLabour\Support\Sheets;
use App\Modules\ConLabour\Support\Wages;
use App\Modules\ConLabour\Support\Workers;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Support\WagePosting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.03 Attendance of sites: the wages in the books, gangs, overtime, warnings, changing and cancelling. Added by hand (batch 28). */
class SheetTest extends TestCase
{
    use LabourSetup;
    use RefreshDatabase;

    public function test_a_sheet_writes_wages_of_people_overtime_and_a_gang_with_the_project(): void
    {
        $rows = $this->sheet([[$this->karim, 'full', ['overtime' => '2.5', 'overtime_rate' => 15000]], [$this->rafiq, 'half']], [$this->gang('mason', 2, 950), $this->gang('helper', 5, 550, 'half')]);

        // 900 + 2.5 × 150; 300; 2 × 950; 5 × ½ × 550.
        $this->assertEqualsCanonicalizing([127500, 30000, 190000, 137500], $rows->pluck('amount_paisa')->all());
        $this->assertSame(485000, $this->contractorBalance('5140', $this->school));
        $this->assertSame(-327500, $this->contractorBalance('2020', null, (string) $this->jobbar->party_id));
        $this->assertSame(['wages' => 485000, 'owed' => 485000], Wages::figures($this->school));
        $this->assertSame(['wages' => 0, 'owed' => 0], Wages::figures($this->house));
        // The first rates are kept for the next time.
        $this->assertSame(['mason' => 95000, 'helper' => 55000], collect(Rates::of($this->contractor, [(string) $this->jobbar->party_id])[(string) $this->jobbar->party_id])->sortDesc()->all());
        $this->sheet([[$this->karim, 'full', ['overtime' => '1']]], [$this->gang('mason', 1)], day: '2026-12-22');
        $this->assertSame(485000 + 105000 + 95000, $this->contractorBalance('5140', $this->school));
        // Never a wage in the audit log.
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'service.contractor.labour%')->whereRaw("(coalesce(summary, '') || changes::text || meta::text) ~ '(90000|900|৯০০|127500|১,২৭৫)'")->count());
    }

    public function test_the_same_form_sent_twice_is_one_sheet(): void
    {
        $key = (string) Str::uuid();
        $send = fn () => Sheets::save($this->school, '2026-12-23', [(string) $this->karim->party_id => ['mark' => 'full']], [], ['key' => $key, 'rates' => false], $this->conUserId);
        $this->assertFalse($send()['again']);
        $this->assertTrue($send()['again']);
        $this->assertSame(1, ConLabourSheet::query()->count());
        $this->assertSame(90000, $this->contractorBalance('5140'));
    }

    public function test_somebody_written_on_another_site_that_day_needs_a_yes(): void
    {
        $this->sheet([[$this->karim, 'half']]);
        $this->refused('warnings', fn () => $this->sheet([[$this->karim, 'half']], project: $this->house));
        $this->assertSame(45000, $this->contractorBalance('5140'));
        $this->sheet([[$this->karim, 'half']], project: $this->house, yes: true);
        $this->assertSame(45000, $this->contractorBalance('5140', $this->house));
        // Another day, and the gang of somebody whose own day is written, are nothing to ask about.
        $this->sheet([[$this->karim, 'full']], day: '2026-12-22');
        $this->sheet([[$this->jobbar, 'full', ['rate' => 100000]]], [$this->gang('mason', 2, 900)], day: '2026-12-21');
        $this->refused('warnings', fn () => $this->sheet([], [$this->gang('mason', 2)], $this->house, '2026-12-21'));
    }

    public function test_what_is_missing_or_over_is_refused_and_nothing_is_written(): void
    {
        $new = $this->worker('নতুন লোক', 'helper');
        $this->refused('no_rate', fn () => $this->sheet([[$this->karim, 'full'], [$new, 'full']]));
        $this->refused('no_overtime_rate', fn () => $this->sheet([[$this->karim, 'full', ['overtime' => '2']]]));
        $this->refused('no_gang_rate', fn () => $this->sheet([[$this->karim, 'full']], [$this->gang('mason', 3)]));
        $this->refused('nobody', fn () => $this->sheet([]));
        // Without the right to set rates a typed one does not count.
        $this->refused('no_rate', fn () => Sheets::save($this->school, '2026-12-23', [(string) $new->party_id => ['mark' => 'full', 'rate' => 50000]], [], ['key' => (string) Str::uuid(), 'rates' => false], $this->conUserId));
        Workers::archive($this->rafiq, true);
        $this->refused('not_worker', fn () => $this->sheet([[$this->rafiq, 'full']]));
        ConProject::query()->whereKey($this->school->getKey())->update(['state' => 'closed']);
        $this->refused('project_over', fn () => $this->sheet([[$this->karim, 'full']]));
        $this->assertSame([0, 0], [Attendance::query()->count(), ConLabourSheet::query()->count()]);
    }

    public function test_a_row_can_be_corrected_and_cancelled(): void
    {
        [$row] = $this->sheet([[$this->karim, 'full', ['overtime' => '2', 'overtime_rate' => 10000]]])->all();
        $data = ['project' => $this->house, 'day' => '2026-12-22', 'mark' => 'half', 'headcount' => 9, 'rate' => 100000, 'overtime' => null];
        $changed = Sheets::change($row, $data);
        $this->assertSame([50000, 2, 1], [$changed->amount_paisa, $changed->revision, $changed->headcount]);
        $this->assertSame([0, 50000], [$this->contractorBalance('5140', $this->school), $this->contractorBalance('5140', $this->house)]);
        $this->refused('no_rate', fn () => Sheets::change($row, ['rate' => 0] + $data));
        Sheets::cancel($row, 'ভুল নামে লেখা হয়েছিল');
        $this->assertSame([0, 0], [$this->contractorBalance('5140'), $this->contractorBalance('2020')]);
        $this->refused('row_cancelled', fn () => Sheets::cancel($row, 'আবার বাতিল করা'));
        $this->refused('row_cancelled', fn () => Sheets::change($row, $data));
    }

    public function test_the_last_days_and_the_last_sheet_are_filled_in(): void
    {
        $this->sheet([[$this->karim, 'half', ['overtime' => '1', 'overtime_rate' => 10000]]], [$this->gang('rod', 3, 800)], day: '2026-12-21');
        $this->sheet([[$this->rafiq, 'full']], day: '2026-12-18');
        $this->sheet([[$this->jobbar, 'full', ['rate' => 100000]]], day: '2026-12-01');
        $usual = Sheets::before($this->school, '2026-12-23', false);
        $this->assertEqualsCanonicalizing([(string) $this->karim->party_id, (string) $this->rafiq->party_id], array_keys($usual['people']));
        $this->assertSame(['full', []], [$usual['people'][(string) $this->karim->party_id]['mark'], $usual['gangs']]);
        $copy = Sheets::before($this->school, '2026-12-23', true);
        $this->assertSame([(string) $this->karim->party_id => ['mark' => 'half', 'overtime' => '1.00']], $copy['people']);
        $this->assertSame([['party_id' => (string) $this->jobbar->party_id, 'trade' => 'rod', 'headcount' => 3, 'mark' => 'full']], $copy['gangs']);
        $this->assertSame([[], null], [Sheets::before($this->house, '2026-12-23', true)['people'], Sheets::before($this->house, '2026-12-23', true)['day']]);
    }

    public function test_the_report_equals_the_ledger_and_owed_goes_to_the_last_work(): void
    {
        $this->sheet([[$this->karim, 'full'], [$this->rafiq, 'full']], day: '2026-11-30');
        $this->sheet([[$this->karim, 'full', ['overtime' => '1.5', 'overtime_rate' => 9999]]], [$this->gang('mason', 2, 900)], $this->house, '2026-12-20');
        $all = [(string) $this->school->operation_id, (string) $this->house->operation_id];

        foreach (['person', 'project', 'month'] as $by) {
            $report = Wages::report($this->contractor, $all, '2026-11-01', '2026-12-31', $by);
            $this->assertSame($this->contractorBalance('5140'), array_sum(array_column($report, 'total')), $by);
            $this->assertSame(14999, array_sum(array_column($report, 'overtime_paisa')));
        }

        $this->assertCount(1, Wages::report($this->contractor, [$all[1]], '2026-12-01', '2026-12-31', 'project'));
        // Karim gets 900 for his oldest day, at the school; the house is still owed.
        $this->payAll([[$this->karim, 900]]);
        $this->assertSame(60000, Wages::figures($this->school)['owed']);
        $this->assertSame(90000 + 14999 + 180000, Wages::figures($this->house)['owed']);
        $this->assertSame(-$this->contractorBalance('2020'), Wages::figures($this->school)['owed'] + Wages::figures($this->house)['owed']);
        $sheet = Wages::sheet($this->contractor, $all, '2026-12-19', '2026-12-25');
        $this->assertSame([1.0, 1.5, 104999], [$sheet[0]['days'], $sheet[0]['hours'], $sheet[0]['total']]);
    }

    public function test_pages_of_the_farm_stay_whole_for_a_business_with_both(): void
    {
        $this->contractorModule('M07');
        [$row] = $this->sheet([[$this->karim, 'full', ['overtime' => '2', 'overtime_rate' => 10000]]])->all();
        $this->get(route('panel.attendance.index'))->assertOk()->assertSee('স্কুল ভবন');
        $this->get(route('panel.attendance.show', $row))->assertOk();
        $this->get(route('panel.attendance.create'))->assertOk();
        $this->get(route('panel.wage_register.index'))->assertOk()->assertSee('করিম মিয়া');
        $this->get(route('panel.workers.show', $this->karim))->assertOk()->assertSee('রাজমিস্ত্রি');
        $this->get(route('panel.workers.index'))->assertOk()->assertSee('জোগালি');
        // It would lose its overtime there.
        $this->get(route('panel.attendance.edit', $row))->assertRedirect(route('panel.attendance.show', $row))->assertSessionHas('error');
        $this->post(route('panel.attendance.cancel', $row), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHas('error', __('attendance.of_site'));
        $this->assertSame(110000, $this->contractorBalance('5140', $this->school));
        // Changed on the farm's form, the trade stays.
        $this->get(route('panel.workers.edit', $this->karim))->assertOk()->assertSee('value="mason" selected', false);
        $this->put(route('panel.workers.update', $this->karim), ['name' => 'করিম মিয়া', 'skill' => 'mason', 'daily_rate' => '950'])->assertSessionHasNoErrors();
        $this->assertSame(['mason', 95000], [$this->karim->refresh()->skill, $this->karim->daily_rate_paisa]);
        // A row of the farm is not a row of a site.
        $farm = (new Attendance(['work' => 'নিড়ানি']))->forceFill(['business_id' => $this->contractor->getKey(), 'party_id' => $this->rafiq->party_id, 'worked_on' => '2026-12-22', 'qty' => 1, 'day_portion' => 'full', 'rate_paisa' => 50000, 'amount_paisa' => 50000]);
        WagePosting::create($farm);
        $this->get(route('panel.con_labour.row', $farm))->assertNotFound();
        $this->get(route('panel.attendance.edit', $farm))->assertOk();
    }
}
