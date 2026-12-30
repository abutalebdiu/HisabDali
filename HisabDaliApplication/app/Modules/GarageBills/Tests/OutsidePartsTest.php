<?php

namespace App\Modules\GarageBills\Tests;

use App\Models\Voucher;
use App\Modules\GarageBills\Models\GarageOutsidePart;
use App\Modules\GarageBills\Support\OutsideParts;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84.03 Parts that were bought at another shop for a job. Added by hand (batch 47). */
class OutsidePartsTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    public function test_one_shop_several_jobs_one_voucher_for_each_job(): void
    {
        [$one, $two] = [$this->job(), $this->job()];
        $key = (string) Str::uuid();
        $rows = [['job_id' => (string) $one->getKey(), 'name' => 'ক্লাচ তার', 'qty' => '2', 'cost_paisa' => 30000, 'price_paisa' => 20000], ['job_id' => (string) $two->getKey(), 'name' => 'টায়ার', 'cost_paisa' => 180000], ['job_id' => (string) $one->getKey(), 'name' => 'বাল্ব', 'cost_paisa' => 5050, 'price_paisa' => 8000]];
        $parts = $this->buy($rows, ['form_key' => $key, 'owed' => true, 'shop_name' => 'মায়ের দোয়া অটো (নমুনা)', 'shop_mobile' => '+8801811000999']);
        $again = $this->buy($rows, ['form_key' => $key, 'owed' => true, 'shop_name' => 'মায়ের দোয়া অটো (নমুনা)']);

        $this->assertSame($parts->pluck('id')->all(), $again->pluck('id')->all());
        $this->assertSame(2, Voucher::query()->where('voucher_type', 'expense')->count());
        $this->assertSame([35050, 180000], [$this->balance('5944', (string) $one->getKey()), $this->balance('5944', (string) $two->getKey())]);
        $shop = Party::query()->where('name', 'মায়ের দোয়া অটো (নমুনা)')->firstOrFail();
        $this->assertSame(215050, Suppliers::owed($this->garage, (string) $shop->getKey()));
        $this->assertTrue(Suppliers::hasRole($shop));
        // The lines stand on the card with the price of the bill, without what they cost.
        $this->assertSame([['ক্লাচ তার', 20000], ['বাল্ব', 8000]], Lines::of($one)->map(fn ($l) => [$l->name, $l->price_paisa])->all());
        $this->assertSame([35050, 180000], array_values(array_intersect_key(OutsideParts::costs([(string) $one->getKey(), (string) $two->getKey()]), [(string) $one->getKey() => 1]) + OutsideParts::costs([(string) $two->getKey()])));
    }

    /** BN-61: some of it is paid when the parts are fetched, the rest is owed (batch 51). */
    public function test_a_part_is_paid_and_the_rest_is_owed_to_the_shop(): void
    {
        [$one, $two] = [$this->job(), $this->job()];
        $before = $this->balance('1010');
        $form = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-26', 'pay' => 'part', 'paid' => '৫০০', 'shop_name' => 'মায়ের দোয়া অটো (নমুনা)', 'rows' => [['job_id' => (string) $one->getKey(), 'name' => 'ক্লাচ তার', 'cost' => '৩০০'], ['job_id' => (string) $two->getKey(), 'name' => 'টায়ার', 'cost' => '১৮০০']]];
        $this->post(route('panel.garage_outside.store'), ['paid' => ''] + $form)->assertSessionHasErrors('paid');
        $this->post(route('panel.garage_outside.store'), ['paid' => '2100'] + $form)->assertSessionHasErrors('paid');
        $this->post(route('panel.garage_outside.store'), ['shop_name' => ''] + $form)->assertSessionHasErrors('party_id');
        $this->post(route('panel.garage_outside.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.garage_outside.store'), $form)->assertSessionHasNoErrors();
        $shop = Party::query()->where('name', 'মায়ের দোয়া অটো (নমুনা)')->firstOrFail();
        $this->assertSame([$before - 50000, 160000], [$this->balance('1010'), Suppliers::owed($this->garage, (string) $shop->getKey())]);
        $this->assertSame([30000, 180000], [$this->balance('5944', (string) $one->getKey()), $this->balance('5944', (string) $two->getKey())]);
        $this->assertSame(['paid', 'part'], [OutsideParts::of($one)->first()->payWord(), OutsideParts::of($two)->first()->payWord()]);
        $this->clean($this->get(route('panel.garage_outside.index', ['owed' => 1])))->assertSee('টায়ার')->assertDontSee('ক্লাচ তার')->assertSee('কিছু টাকা দেওয়া, কিছু বাকি');
        $this->clean($this->get(route('panel.garage_outside.create')))->assertSee('কিছু দিয়েছি, কিছু বাকি');
        // The money reached the first job only: nothing of the second is paid.
        $this->post(route('panel.garage_outside.store'), ['form_key' => (string) Str::uuid(), 'paid' => '300'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['paid', 'owed'], [OutsideParts::of($one)->last()->payWord(), OutsideParts::of($two)->last()->payWord()]);
        OutsideParts::undo(OutsideParts::of($one)->last(), 'দুবার লেখা', true, $this->by);
        OutsideParts::undo(OutsideParts::of($two)->last(), 'দুবার লেখা', true, $this->by);
        // Another sum by the shop: what was paid stays what was paid.
        OutsideParts::change(OutsideParts::of($two)->first(), '1', 170000, 'দাম কমিয়েছে', $this->by);
        $this->assertSame([$before - 50000, 150000], [$this->balance('1010'), Suppliers::owed($this->garage, (string) $shop->getKey())]);
    }

    public function test_paid_at_once_with_only_a_name_or_none(): void
    {
        $before = $this->balance('1010');
        $part = $this->buy([['job_id' => (string) $this->job()->getKey(), 'name' => 'গ্যাসকেট', 'cost_paisa' => 12000]], ['shop_name' => 'রাস্তার দোকান'])->first();
        $this->assertSame([$before - 12000, null, 'রাস্তার দোকান'], [$this->balance('1010'), $part->party_id, $part->shopName()]);
        $this->assertSame(0, Party::query()->where('name', 'রাস্তার দোকান')->count());
        $this->refused('shop', fn () => $this->buy([['job_id' => (string) $this->job()->getKey(), 'name' => 'গ্যাসকেট', 'cost_paisa' => 100]], ['owed' => true]));
        $this->refused('cost', fn () => $this->buy([['job_id' => (string) $this->job()->getKey(), 'name' => 'গ্যাসকেট', 'cost_paisa' => 0]]));
        $this->refused('name', fn () => $this->buy([['job_id' => (string) $this->job()->getKey(), 'cost_paisa' => 100]]));
        $this->refused('job', fn () => $this->buy([['job_id' => (string) Str::uuid(), 'name' => 'গ্যাসকেট', 'cost_paisa' => 100]]));
        $this->refused('day_ahead', fn () => $this->buy([['job_id' => (string) $this->job()->getKey(), 'name' => 'গ্যাসকেট', 'cost_paisa' => 100]], ['day' => '2026-12-27']));
    }

    public function test_a_part_that_stood_on_the_card_gets_its_cost_and_price(): void
    {
        $job = $this->job();
        $line = Lines::add($job, ['kind' => 'outside', 'name' => 'লুকিং গ্লাস', 'qty' => '2'], $this->by);
        $this->assertSame([(string) $line->getKey()], OutsideParts::waiting($this->garage)->pluck('id')->all());
        $part = $this->buy([['line_id' => (string) $line->getKey(), 'cost_paisa' => 30000, 'price_paisa' => 22500]])->first();
        $this->assertSame(['2.000', 22500], [$part->qty, $line->refresh()->price_paisa]);
        $this->assertCount(1, Lines::of($job));
        $this->assertCount(0, OutsideParts::waiting($this->garage));

        // After the bill a cost may still come for a part on it, a new part may not.
        $late = Lines::add($job, ['kind' => 'outside', 'name' => 'হর্ন', 'price_paisa' => 40000], $this->by);
        $this->bill($this->ready($job));
        $this->buy([['line_id' => (string) $late->getKey(), 'cost_paisa' => 28000, 'price_paisa' => 1]]);
        $this->assertSame(40000, $late->refresh()->price_paisa);
        $this->assertSame(58000, $this->balance('5944', (string) $job->getKey()));
        $this->refused('billed_line', fn () => $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'বাল্ব', 'cost_paisa' => 100]]));
    }

    public function test_taken_back_and_exchanged_in_one_press(): void
    {
        $job = $this->job();
        $parts = $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'ক্লাচ তার', 'cost_paisa' => 15000], ['job_id' => (string) $job->getKey(), 'name' => 'বাল্ব', 'cost_paisa' => 5000]]);
        $cash = $this->balance('1010');
        OutsideParts::change($parts[0], '2', 26000, 'বদলে এনেছি', $this->by);
        $this->assertSame([31000, $cash - 11000], [$this->balance('5944', (string) $job->getKey()), $this->balance('1010')]);
        $this->assertSame(['2.000', 26000, 'stands'], [$parts[0]->refresh()->qty, $parts[0]->cost_paisa, $parts[0]->state]);
        $this->assertSame([5000, 'stands'], [$parts[1]->refresh()->cost_paisa, $parts[1]->state]);

        OutsideParts::undo($parts[0], 'ফেরত দিয়েছি', true, $this->by);
        $this->assertSame([5000, 'undone', GarageJobLine::DROPPED], [$this->balance('5944', (string) $job->getKey()), $parts[0]->refresh()->state, $parts[0]->line->state]);
        $this->refused('gone', fn () => OutsideParts::undo($parts[0], 'ফেরত দিয়েছি', false, $this->by));
        OutsideParts::undo($parts[1]->refresh(), 'লাগেনি', false, $this->by);
        $this->assertSame([0, $cash + 20000], [$this->balance('5944'), $this->balance('1010')]);
        $this->assertSame(GarageJobLine::STANDS, $parts[1]->line->refresh()->state);
        $this->assertSame(0, GarageOutsidePart::query()->where('state', 'stands')->count());
    }

    public function test_the_voucher_is_taken_back_or_put_right_on_the_common_page(): void
    {
        $job = $this->job();
        $parts = $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'ক্লাচ তার', 'cost_paisa' => 10000], ['job_id' => (string) $job->getKey(), 'name' => 'বাল্ব', 'cost_paisa' => 5000]]);
        $heading = SalesBook::accountId((string) $this->garage->getKey(), OutsideParts::HEADING);
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-25', 'operation_id' => (string) $job->getKey(), 'lines' => [['account_id' => $heading, 'amount_paisa' => 18000]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 18000]]]);
        $new = Vouchers::correct($parts[0]->voucher, 'দাম ভুল লেখা হয়েছিল', $header, $lines, $this->by);
        $this->assertSame([[12000, 'stands'], [6000, 'stands']], $parts->map(fn ($p) => [$p->refresh()->cost_paisa, $p->state])->all());
        $this->assertSame('2026-12-25', $parts[0]->day->toDateString());

        Vouchers::reverse($new, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame(['undone', 'undone'], $parts->map(fn ($p) => $p->refresh()->state)->all());
        $this->assertSame([], OutsideParts::costs([(string) $job->getKey()]));
    }
}
