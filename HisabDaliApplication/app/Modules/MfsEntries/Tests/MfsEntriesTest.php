<?php

namespace App\Modules\MfsEntries\Tests;

use App\Models\Role;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsEntries\Support\Entries;
use App\Modules\MfsEntries\Support\EntryReport;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\MfsFloats\Tests\MfsSetup;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M65.02 Cash in and out at the counter, the total of a day, taking back, and the report. Added by hand (batch 39). */
class MfsEntriesTest extends TestCase
{
    use MfsSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAgent();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(MfsFloat $float, string $kind, string $amount, array $more = []): array
    {
        return $more + ['float_id' => (string) $float->id, 'kind' => $kind, 'amount' => $amount, 'form_key' => (string) Str::uuid()];
    }

    public function test_cash_in_and_out_with_bangla_digits_and_ready_for_the_next(): void
    {
        $this->get('/panel/mfs_entries')->assertOk()->assertSee('bKash এজেন্ট')->assertDontSee('গ্রামীণফোন রিচার্জ');
        $this->post('/panel/mfs_entries', $form = $this->form($this->bkash, 'in', '২,৫০০'))->assertRedirect('/panel/mfs_entries?float='.$this->bkash->id.'&kind=in')->assertSessionHasNoErrors();
        $this->post('/panel/mfs_entries', $form)->assertRedirect();
        $this->assertSame(1, MfsEntry::query()->count(), 'pressed twice, written once');
        $this->assertEquals([17500, 10000, 3000, 17500], array_values($this->balances()));
        $this->post('/panel/mfs_entries', $this->form($this->bkash, 'out', '500'))->assertSessionHasNoErrors();
        $this->assertEquals([18000, 10000, 3000, 17000], array_values($this->balances()));

        // The form sent again with another sum (the back button) is not lost without a word.
        $this->post('/panel/mfs_entries', ['amount' => '900'] + $form)->assertSessionHasErrors('form_key');

        $entry = MfsEntry::query()->orderBy('entered_at')->orderBy('id')->first();
        $this->assertSame(['mfs_entry', null], [$entry->voucher->voucher_type, $entry->voucher->party_id]);
        $this->assertStringStartsWith('AE', $entry->voucher->number);
        $this->get('/panel/mfs_entries')->assertOk()->assertSee('৳২,৫০০');
        $this->get('/panel/vouchers/'.$entry->voucher_id)->assertOk();
    }

    public function test_what_is_refused(): void
    {
        foreach (['0' => 'amount', '10.50' => 'amount', '-5' => 'amount', '500001' => 'amount', '' => 'amount'] as $sum => $field) {
            $this->post('/panel/mfs_entries', $this->form($this->bkash, 'in', (string) $sum))->assertSessionHasErrors($field);
        }
        $this->post('/panel/mfs_entries', $this->form($this->bkash, 'recharge', '50'))->assertSessionHasErrors('kind');
        $this->post('/panel/mfs_entries', $this->form($this->gp, 'in', '50'))->assertSessionHasErrors('kind');
        $this->assertSame(0, MfsEntry::query()->count());

        $this->from('/panel/mfs_entries')->post('/panel/mfs_entries', $form = $this->form($this->nagad, 'in', '10001'))->assertRedirect('/panel/mfs_entries')->assertSessionHas('mfs_below');
        $this->assertSame(0, MfsEntry::query()->count());
        $this->withSession(['mfs_below' => 'x'])->get('/panel/mfs_entries')->assertSee('name="sure"', false);
        $this->post('/panel/mfs_entries', $form + ['sure' => '1'])->assertSessionHasNoErrors();
        $this->assertEquals(-1, $this->balances()[$this->nagad->id]);
        $this->post('/panel/mfs_entries', $this->form($this->bkash, 'out', '30000'))->assertSessionHas('mfs_below');
    }

    public function test_commission_at_once_and_what_was_taken_above_the_balance(): void
    {
        $in = $this->write($this->bkash, 'in', 1000, 1, ['commission' => 410]);
        $this->assertEquals([19004.10, 16000, 4.10], [$this->balances()[$this->bkash->id], $this->balances()['drawer'], $this->ledger('4994')]);
        $pack = $this->write($this->gp, 'recharge', 98, 1, ['commission' => 270, 'taken' => 10000]);
        $this->assertSame([410, 470, 10000], [$in->commission_paisa, $pack->commission_paisa, $pack->takenPaisa()]);
        $this->assertEquals([2904.70, 16100, 8.80], [$this->balances()[$this->gp->id], $this->balances()['drawer'], $this->ledger('4994')]);
        $out = $this->write($this->nagad, 'out', 500, 1, ['commission' => 200]);
        $this->assertEquals(10502, $this->balances()[$this->nagad->id]);
        foreach ([['in', 100, 20000], ['recharge', 100, 9900], ['recharge', 100, 10050]] as [$kind, $sum, $taken]) {
            try {
                $this->write($kind === 'in' ? $this->bkash : $this->gp, $kind, $sum, 1, ['taken' => $taken]);
                $this->fail('taken');
            } catch (MfsException $e) {
                $this->assertSame('taken', $e->reason);
            }
        }
        Entries::undo($pack, 'ভুল লেখা হয়েছিল।', $this->by);
        Entries::undo($in, 'ভুল লেখা হয়েছিল।', $this->by);
        $this->assertEquals([20000, 10502, 3000, 14500], array_values($this->balances()));
        $this->assertEquals(2, $this->ledger('4994'));
        $this->assertTrue($out->stands());
    }

    public function test_the_total_of_a_day(): void
    {
        $this->get('/panel/mfs_entries/total')->assertOk()->assertDontSee('গ্রামীণফোন রিচার্জ');
        $b = (string) $this->bkash->id;
        $n = (string) $this->nagad->id;
        $form = ['day' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'rows' => [$b => ['in' => '১২০০০', 'in_n' => '২৪', 'out' => '7000', 'out_n' => '9'], $n => ['in' => '']]];
        $this->post('/panel/mfs_entries/total', ['rows' => [$b => ['in' => '100']]] + $form)->assertSessionHasErrors('rows.'.$b.'.in_n');
        $this->post('/panel/mfs_entries/total', ['rows' => [$b => ['in' => '']]] + $form)->assertSessionHasErrors('rows');
        $this->post('/panel/mfs_entries/total', ['day' => '2026-12-30'] + $form)->assertSessionHasErrors('day');
        $this->post('/panel/mfs_entries/total', ['rows' => [$b => ['in' => '30000', 'in_n' => 3]]] + $form)->assertSessionHas('mfs_below');
        $this->post('/panel/mfs_entries/total', $form)->assertRedirect('/panel/mfs_entries')->assertSessionHasNoErrors();
        $this->post('/panel/mfs_entries/total', $form)->assertRedirect('/panel/mfs_entries');
        $this->assertSame([['in', 24, 1200000, '2026-12-28'], ['out', 9, 700000, '2026-12-28']], MfsEntry::query()->orderBy('kind')->get()->map(fn ($e) => [$e->kind, $e->n, $e->amount_paisa, $e->day->toDateString()])->all());
        $this->assertEquals([15000, 10000, 3000, 20000], array_values($this->balances('2026-12-28')));
        // One company of another business in the form: nothing is written.
        $this->post('/panel/mfs_entries/total', ['form_key' => (string) Str::uuid(), 'rows' => [$b => ['in' => '10', 'in_n' => 1], (string) Str::uuid() => ['in' => '10', 'in_n' => 1]]] + $form)->assertSessionHasErrors('float');
        $this->assertSame(2, MfsEntry::query()->count());
        $big = $this->write($this->bkash, 'out', 9000000, 200);
        $this->assertSame(900000000, $big->amount_paisa);
    }

    public function test_a_mistake_is_taken_back_by_who_may(): void
    {
        $mine = $this->write($this->bkash, 'in', 1000);
        $staff = $this->signInStaff($this->agent, 'data_entry');
        $this->post('/panel/mfs_entries/'.$mine->id.'/undo')->assertForbidden();
        Carbon::setTestNow('2026-12-29 11:01:00 Asia/Dhaka');
        $this->post('/panel/mfs_entries', $this->form($this->bkash, 'in', '200'))->assertSessionHasNoErrors();
        Carbon::setTestNow('2026-12-29 11:02:00 Asia/Dhaka');
        $this->post('/panel/mfs_entries', $this->form($this->bkash, 'in', '300'))->assertSessionHasNoErrors();
        [$last, $before] = MfsEntry::query()->where('created_by', $staff->getKey())->orderByDesc('entered_at')->get()->all();
        $this->assertSame(1, substr_count($this->get('/panel/mfs_entries')->getContent(), '/undo"'), 'only the own last one');
        $this->post('/panel/mfs_entries/'.$before->id.'/undo')->assertForbidden();
        $this->post('/panel/mfs_entries/'.$last->id.'/undo', ['word' => 'করিম ০১৭১১ ২২৩৩৪৪'])->assertSessionHasErrors('word');
        $this->post('/panel/mfs_entries/'.$last->id.'/undo')->assertSessionHasNoErrors();
        $this->post('/panel/mfs_entries/'.$last->id.'/undo')->assertSessionHasNoErrors();
        $this->assertFalse($last->fresh()->stands());
        $this->assertFalse($last->voucher->fresh()->isPosted());
        Carbon::setTestNow('2026-12-29 11:20:00 Asia/Dhaka');
        $this->post('/panel/mfs_entries/'.$before->id.'/undo')->assertForbidden();

        $this->backAs($this->owner);
        $this->post('/panel/mfs_entries/'.$before->id.'/undo', ['word' => 'আউট হবে'])->assertSessionHasNoErrors();
        // Taken back on the page of vouchers: the entry knows.
        Vouchers::reverse($mine->voucher, 'ভুল করে লেখা হয়েছিল', $this->by);
        $this->assertFalse($mine->fresh()->stands());
        $this->assertEquals([20000, 10000, 3000, 15000], array_values($this->balances()));
    }

    public function test_the_report_agrees_with_the_ledger(): void
    {
        $this->write($this->bkash, 'in', 1000);
        $this->write($this->bkash, 'in', 9000, 12, ['day' => '2026-12-28']);
        $this->write($this->nagad, 'out', 700);
        $this->write($this->gp, 'recharge', 98, 1, ['taken' => 10000]);
        Entries::undo($this->write($this->nagad, 'out', 5000), 'ভুল লেখা হয়েছিল।', $this->by);
        $period = ReportPeriod::fromRequest(Request::create('/', 'GET', ['period' => 'custom', 'from' => '2026-12-28', 'to' => '2026-12-29']));

        foreach (EntryReport::BY as $by) {
            $report = EntryReport::report($this->agent, $period, $by);
            $this->assertSame([13, 1000000, 1, 70000, 1, 9800], array_values(array_intersect_key($report['sums'], array_flip(['in_n', 'in', 'out_n', 'out', 'recharge_n', 'recharge']))));
            $this->assertSame($report['sums']['paisa'], array_sum(array_column($report['rows'], 'paisa')), $by);
        }
        $credit = fn (MfsFloat $f, string $side) => (int) DB::table('ledger_lines as l')->join('vouchers as v', 'v.journal_entry_id', '=', 'l.entry_id')->where('v.voucher_type', 'mfs_entry')->where('v.status', 'posted')->where('l.account_id', $f->account_id)->sum('l.'.$side);
        $this->assertSame([1000000, 70000, 9800], [$credit($this->bkash, 'credit'), $credit($this->nagad, 'debit'), $credit($this->gp, 'credit')]);

        $this->get('/panel/mfs_entries/report?by=float')->assertOk()->assertSee('bKash এজেন্ট');
        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            $this->get('/panel/mfs_entries/report?by=kind&export='.$format)->assertSuccessful();
        }
        $this->get('/panel/mfs_entries/all?day=2026-12-28')->assertOk()->assertSee('৳৯,০০০')->assertDontSee('৳৭০০');
        $this->get('/panel/reports')->assertOk()->assertSee('ক্যাশ ইন, ক্যাশ আউট ও রিচার্জ');
    }

    public function test_the_counter_without_the_right_to_see_balances(): void
    {
        $this->write($this->bkash, 'in', 1234);
        $staff = $this->signInStaff($this->agent, 'data_entry');
        $role = DB::table('memberships')->where('user_id', $staff->getKey())->value('role_id');
        $role = Role::withoutGlobalScope('business')->findOrFail($role);
        $role->syncPermissions(array_diff($role->permissionKeys(), ['commerce.mfs_agent.float.view']));
        $this->freshAccess();
        $this->get('/panel/mfs_entries')->assertOk()->assertDontSee('১৮,৭৬৬')->assertDontSee('১,২৩৪')->assertDontSee('১৬,২৩৪');
        $this->get('/panel/mfs_entries/all')->assertForbidden();
        $this->get('/panel/mfs_entries/report')->assertForbidden();
    }

    public function test_the_same_form_with_another_price_or_day_is_not_lost_without_a_word(): void
    {
        $key = (string) Str::uuid();
        $first = $this->write($this->gp, 'recharge', 48, 1, ['key' => $key, 'taken' => 5000]);
        $this->assertTrue($first->is($this->write($this->gp, 'recharge', 48, 1, ['key' => $key, 'taken' => 5000])));

        foreach ([['taken' => 5500], ['taken' => null], ['taken' => 5000, 'day' => '2026-12-28']] as $more) {
            try {
                $this->write($this->gp, 'recharge', 48, 1, $more + ['key' => $key]);
                $this->fail('said to be written, though it was not');
            } catch (MfsException $e) {
                $this->assertSame('form_used', $e->reason);
            }
        }
    }
}
