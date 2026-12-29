<?php

namespace App\Modules\MillCosts\Tests;

use App\Models\Voucher;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MillCosts\Database\Seeders\MillCostsDemo;
use App\Modules\MillCosts\Support\Costs;
use App\Modules\MillRuns\Tests\MillSetup;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M61.05 Costs of the mill and the storage. The clock stands at 22 December 2026. Added by hand (batch 37). */
class MillCostsTest extends TestCase
{
    use MillSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> as the form sends it */
    private function form(string $kind, string $sum, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'kind' => $kind, 'part' => 'mill', 'sum' => $sum, 'day' => '2026-12-20', 'pay' => 'now', 'account_id' => $this->account('1010')];
    }

    private function wrote(string $kind, string $sum, array $more = []): Voucher
    {
        $data = $this->form($kind, $sum, $more);
        $this->post(route('panel.mill_costs.store'), $data)->assertSessionHasNoErrors()->assertRedirect();

        return Voucher::query()->where('client_uuid', $data['form_key'])->sole();
    }

    private function noWordMissing(string $url): void
    {
        $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/])mill_costs\.[a-z_]+/', (string) preg_replace('/(name|for|id|list)="[^"]*"/', '', (string) $this->clean($this->get($url))->getContent()));
    }

    /** Everything the ledger has on the headings of costs. */
    private function ledger(string $from, string $to): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', 'expense')->where('a.is_category', true)->whereBetween('l.entry_date', [$from, $to])->sum(DB::raw('l.debit - l.credit'));
    }

    public function test_a_cost_is_one_ordinary_expense_on_its_heading_paid_or_owed(): void
    {
        Storage::fake('local');
        $power = $this->wrote('power', '১৮,৫০০.৫০', ['photo' => UploadedFile::fake()->image('bill.jpg', 300, 200)]);
        $this->assertSame(['expense', 1850050, 1850050, ['kind' => 'power', 'part' => 'mill']], [$power->voucher_type, (int) $power->total_paisa, (int) $power->paid_paisa, $power->meta['mill_cost']]);
        $this->assertTrue(Receipts::has($power));
        $this->get(route('panel.mill_costs.photo', $power))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->wrote('sacks', '5200');
        $this->wrote('labour', '900', ['part' => 'both']);
        $this->wrote('fuel', '3600');
        $this->wrote('repair', '2800', ['part' => 'storage', 'pay' => 'owed', 'who' => 'হাসান মিস্ত্রি']);
        $this->wrote('repair', '200', ['part' => 'storage', 'pay' => 'owed', 'who' => 'হাসান  মিস্ত্রি']);
        $this->assertSame([1850050, 520000, 90000, 360000, 300000], array_map($this->net(...), ['5110', '5956', '5140', '5180', '5160']));
        // Owed to one and the same man, and seen among the dues of suppliers.
        $man = Party::query()->where('name', 'হাসান মিস্ত্রি')->sole();
        $this->assertSame(300000, \App\Modules\Purchases\Support\Suppliers::owed($this->business, (string) $man->id));

        $other = array_key_first(CategoryVouchers::categoryOptions('expense'));
        $this->wrote('other', '75', ['heading_id' => $other]);
        $this->noWordMissing(route('panel.mill_costs.index'));
        $this->get(route('panel.mill_costs.index'))->assertSee('হাসান মিস্ত্রি')->assertSee('৳১৮,৫০০.৫০')->assertSee('বিলের ছবি');
        // The common page of an expense opens it too.
        $this->get(route('panel.expenses.show', $power))->assertOk();
    }

    public function test_what_is_refused(): void
    {
        $bad = fn (array $more, string $field, string $kind = 'power') => $this->from(route('panel.mill_costs.create'))->post(route('panel.mill_costs.store'), $this->form($kind, '100', $more))->assertSessionHasErrors($field);
        $bad(['sum' => '0'], 'sum');
        $bad(['kind' => 'gold'], 'kind');
        $bad(['part' => 'farm'], 'part');
        $bad(['day' => '2026-12-30'], 'day');
        $bad(['pay' => 'owed'], 'who');
        $bad(['account_id' => null], 'account_id');
        $bad(['account_id' => (string) Str::uuid()], 'account_id');
        $bad([], 'heading_id', 'other');
        $bad(['room' => (string) Str::uuid()], 'room');
        $bad(['run' => (string) Str::uuid()], 'run');
        $bad(['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], 'photo');
        $bad(['who' => ['x']], 'who');
        $this->assertSame(0, Voucher::query()->count());

        // Who only stores has no cost of a mill.
        $this->business->forceFill(['settings' => ['rice_mill' => ['does' => ['storage']]] + (array) $this->business->settings])->save();
        $this->freshAccess();
        $this->noWordMissing(route('panel.mill_costs.create'));
        $bad([], 'part');
        $this->wrote('power', '100', ['part' => 'storage']);
    }

    public function test_the_sums_are_those_of_the_ledger_the_mill_and_the_storage_apart(): void
    {
        $this->buy('paddy', 4000, 1300, '2026-12-01');
        $this->wrote('power', '8000');
        $this->wrote('power', '2000', ['day' => '2026-11-20']);
        $this->wrote('power', '3000', ['part' => 'storage']);
        $this->wrote('labour', '500', ['part' => 'both']);
        $gone = $this->wrote('fuel', '700');
        // Written on the common page of expenses.
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-05', 'lines' => [['account_id' => $this->account('5140'), 'amount_paisa' => 120000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 120000]]], (string) $this->user->id);
        $this->mill(2000, 1300);
        Vouchers::reverse($gone, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);

        $f = Costs::figures($this->business, '2026-12-01', '2026-12-31');
        $this->assertSame(['mill' => 800000, 'storage' => 300000], $f['kinds']['power']);
        $this->assertSame([1150000, 120000, $this->ledger('2026-12-01', '2026-12-31')], [$f['written'], $f['elsewhere'], $f['all']]);
        $this->assertArrayNotHasKey('fuel', $f['kinds']);
        $this->assertSame(800000, Costs::of($this->business, 'mill', '2026-12-01', '2026-12-31'));
        $all = Costs::figures($this->business, '2026-11-01', '2026-12-31');
        $this->assertSame(['2026-12', '2026-11'], array_keys($all['months']));
        $this->assertSame($this->ledger('2026-11-01', '2026-12-31'), $all['all']);
        // ৳8,000 over 2,000 kilos of paddy.
        $this->assertSame([400, 2000000], array_slice(array_values(Costs::each($this->business, $f['parts'], '2026-12-01', '2026-12-31')), 0, 2));

        $this->get(route('panel.home')); // the word about the last entry is shown once
        $this->get(route('panel.mill_costs.index', ['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-12-22']))->assertOk()->assertSee('ধানে মিলের খরচ ৳৫')->assertSee('মাস ধরে')->assertSee('অন্য পাতায় লেখা খরচ')->assertDontSee('৳৭০০');
        $this->get(route('panel.mill_costs.index', ['part' => 'storage', 'kind' => 'power']))->assertOk()->assertSee('৳৩,০০০');
        $this->get(route('panel.mill_costs.index', ['part' => ['x'], 'kind' => ['y'], 'period' => 'custom', 'from' => 'zz']))->assertOk();

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.mill_costs.index', ['export' => $format]))->assertOk();
        }

        $this->englishNames();

        foreach (['index', 'create'] as $name) {
            $this->english(route('panel.mill_costs.'.$name));
            $this->noWordMissing(route('panel.mill_costs.'.$name));
        }
    }

    public function test_the_bill_of_last_month_is_written_again_in_one_press_and_once(): void
    {
        $old = $this->wrote('power', '8000', ['day' => '2026-11-20', 'pay' => 'owed', 'who' => 'বিদ্যুৎ অফিস', 'words' => 'মাসের বিল']);
        $this->wrote('repair', '300', ['day' => '2026-11-21']);
        $this->get(route('panel.mill_costs.index'))->assertOk()->assertSee('এ মাসেও তাই')->assertSee('বিদ্যুৎ অফিস');
        $this->assertCount(1, Costs::lastMonth($this->business));
        $key = ['form_key' => (string) Str::uuid()];
        $this->post(route('panel.mill_costs.again', $old), $key)->assertSessionHasNoErrors()->assertRedirect(route('panel.mill_costs.index'));
        $this->post(route('panel.mill_costs.again', $old), $key)->assertSessionHasNoErrors();
        $this->post(route('panel.mill_costs.again', $old), ['form_key' => (string) Str::uuid()])->assertSessionHasErrors('form');
        $new = Costs::list($this->business, '2026-12-01', '2026-12-31')->sole();
        $this->assertSame(['2026-12-22', 800000, 800000, (string) $old->party_id, ['kind' => 'power', 'part' => 'mill']], [$new->voucher_date->toDateString(), (int) $new->total_paisa, (int) $new->due_paisa, (string) $new->party_id, $new->meta['mill_cost']]);
        $this->assertCount(0, Costs::lastMonth($this->business));
        $this->get(route('panel.mill_costs.index'))->assertDontSee('এ মাসেও তাই');
    }

    public function test_taking_back_and_who_may(): void
    {
        $cost = $this->wrote('fuel', '700');
        $this->post(route('panel.mill_costs.undo', $cost), ['why' => 'nothing'])->assertSessionHasErrors('why');
        $this->post(route('panel.mill_costs.undo', $cost), ['why' => 'twice'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->net('5180'));
        $this->post(route('panel.mill_costs.undo', $cost), ['why' => 'twice'])->assertSessionHasErrors('form');
        $mine = $this->wrote('fuel', '900');

        // A helper writes, and takes back only the own entry of today.
        $this->only(['agri.rice_mill.cost.view', 'agri.rice_mill.cost.record']);
        $own = $this->wrote('sacks', '50');
        $this->post(route('panel.mill_costs.undo', $mine), ['why' => 'wrong'])->assertSessionHasErrors('form');
        $this->post(route('panel.mill_costs.undo', $own), ['why' => 'wrong'])->assertSessionHasNoErrors();
        $this->only(['agri.rice_mill.cost.view']);
        $this->get(route('panel.mill_costs.index'))->assertOk()->assertDontSee(route('panel.mill_costs.create'));
        $this->post(route('panel.mill_costs.store'), $this->form('fuel', '1'))->assertForbidden();
        $this->only(['agri.rice_mill.mill.view']);
        $this->get(route('panel.mill_costs.index'))->assertForbidden();

        // An expense that was not written here has no page here; that of another mill neither.
        [$other, $theirs] = $this->owner('ricemill');
        $this->millOn($theirs);
        $this->asMember($other, $theirs);
        $this->get(route('panel.mill_costs.photo', $mine))->assertNotFound();
        $this->post(route('panel.mill_costs.undo', $mine), ['why' => 'wrong'])->assertNotFound();
    }

    public function test_the_demo_is_filled_once(): void
    {
        MillCostsDemo::fill($this->business, (string) $this->user->id);
        MillCostsDemo::fill($this->business, (string) $this->user->id);
        $this->assertSame(6, Voucher::query()->whereNotNull('meta->mill_cost->kind')->count());
        $this->get(route('panel.mill_costs.index'))->assertOk()->assertSee('নমুনা');
    }

    /** Batch 42: a day in Bangla digits, and a cost put right on the common page of expenses keeps its button and what it is for. */
    public function test_a_day_in_bangla_and_a_cost_put_right_on_the_common_page(): void
    {
        $power = $this->wrote('power', '১০০০', ['day' => '২০২৬-১২-১৯']);
        $this->assertSame('2026-12-19', $power->voucher_date->toDateString());
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-19', 'lines' => [['account_id' => $this->account('5110'), 'amount_paisa' => 120000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 120000]]]);
        $new = \App\Modules\Vouchers\Support\Vouchers::correct($power, 'the bill said more', $header, $lines, (string) $power->created_by);
        $this->assertSame(['kind' => 'power', 'part' => 'mill'], $new->fresh()->metaValue('mill_cost'));
        $this->get(route('panel.mill_costs.index'))->assertSee('৳১,২০০.০০');
        // Another heading is another kind of cost: the button does not stay.
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-19', 'lines' => [['account_id' => $this->account('5160'), 'amount_paisa' => 120000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 120000]]]);
        $this->assertNull(\App\Modules\Vouchers\Support\Vouchers::correct($new->fresh(), 'it was a repair', $header, $lines, (string) $power->created_by)->fresh()->metaValue('mill_cost'));
    }
}
