<?php

namespace App\Modules\FishDaily\Tests;

use App\Models\Voucher;
use App\Modules\FishDaily\Support\BeforeFish;
use App\Modules\FishDaily\Support\FishBook;
use App\Modules\FishDaily\Support\PondCosts;
use App\Modules\FishDaily\Support\Weighings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Records;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85.03 Medicine, lime and fertiliser, work before the fish came, sample weights, deaths and other costs. Added by hand (batch 47). */
class FishCareTest extends TestCase
{
    use FishDailySetup;
    use RefreshDatabase;

    /** @param list<string> $ponds @param array<string, mixed> $data */
    private function care(array $ponds, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.fish_daily.care.create'))->post(route('panel.fish_daily.care.store'), $data + ['form_key' => (string) Str::uuid(), 'done_on' => $this->today, 'what' => 'lime', 'name' => 'পাথুরে চুন', 'source' => 'none', 'qty' => '৯', 'unit' => 'kg', 'ponds' => $ponds, 'how' => 'size']);
    }

    public function test_medicine_and_the_days_until_the_fish_may_be_sold(): void
    {
        $big = $this->fish('বড় পুকুর', 20);
        $small = $this->fish('ছোট পুকুর', 10);
        $ponds = [(string) $big->livestock_unit_id, (string) $small->livestock_unit_id];
        $this->get(route('panel.fish_daily.care.create', ['what' => 'medicine']))->assertOk()->assertSee('উপজেলা মৎস্য কর্মকর্তা')->assertSee('ধারা ১৬');
        $this->care($ponds, ['what' => 'medicine', 'name' => ''])->assertSessionHasErrors('name');
        $this->care($ponds, ['what' => 'medicine', 'name' => 'প্যাকেটের ঔষধ', 'source' => 'bought', 'cost' => '৩০০', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'seen' => 'গায়ে দাগ', 'by_whom' => 'মৎস্য কর্মকর্তা', 'wait_days' => '৭'])->assertRedirect(route('panel.fish_daily.care'))->assertSessionHasNoErrors();

        $rows = $this->there('treatment');
        $this->assertSame([[6.0, 20000], [3.0, 10000]], [[$this->there('treatment', $big)->sole()->qty, $this->there('treatment', $big)->sole()->cost_paisa], [$this->there('treatment', $small)->sole()->qty, $this->there('treatment', $small)->sole()->cost_paisa]]);
        $this->assertSame([30000, 'গায়ে দাগ', 'মৎস্য কর্মকর্তা'], [$this->balance('5982'), $rows[0]->detail('seen'), $rows[0]->detail('by_whom')]);
        // What the page of sales asks.
        $this->assertSame('2026-12-29', Records::waiting($big->unit, $big)['fish']['until']);
        $this->assertSame([], Records::waiting($big->unit, $big, '2026-12-30'));
        $this->get(route('panel.fish_daily.care'))->assertOk()->assertSee('প্যাকেটের ঔষধ')->assertSee('৳৩০০')->assertSee('২টা পুকুর');
        $this->get(route('panel.fish_daily.index'))->assertOk()->assertSee('পর্যন্ত নয়');
        // Another farm's pond is no choice.
        $this->care([(string) Str::uuid()])->assertSessionHasErrors('ponds');
    }

    public function test_lime_before_the_fish_belongs_to_the_pond_and_then_to_the_cycle(): void
    {
        $pond = $this->water('নতুন পুকুর', 20);
        $other = $this->fish('চালু পুকুর', 10);
        $lime = $this->feed('চুন', '100', '20');
        $day = ['done_on' => '2026-12-05'];
        // One pond without fish, one with: one paper of both, work on the water.
        $this->care([(string) $pond->id, (string) $other->livestock_unit_id], $day + ['source' => 'stock', 'item_id' => (string) $lime->id, 'qty' => '30'])->assertSessionHasNoErrors();
        $this->care([(string) $pond->id], $day + ['what' => 'medicine', 'name' => 'পানির ঔষধ', 'qty' => '', 'wait_days' => '30'])->assertSessionHasNoErrors();
        $this->assertCount(3, $this->there('water'));
        $this->assertSame([70.0, 40000, 20000], [$this->stock($lime), $this->balance('5982', (string) $pond->asset_id), $this->balance('5982', operation: (string) $other->operation_id)]);
        $this->assertSame(['lime', 'medicine'], $this->there('water')->where('livestock_unit_id', $pond->id)->whereNull('livestock_batch_id')->map(fn ($r) => $r->detail('work'))->sort()->values()->all());
        PondCosts::write($this->business, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-06', 'kind' => 'repair', 'words' => 'পাড় বাঁধা', 'cost_paisa' => 150000, 'ponds' => [(string) $pond->id], 'pay' => 'now', 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
        $this->assertSame(150000, $this->balance('5190', (string) $pond->asset_id));
        $this->get(route('panel.fish_daily.care'))->assertOk()->assertDontSee(__('fish_daily.before.title'));

        // The fish come: he says that it was for them.
        $batch = $this->cycle($pond, ['starts_on' => '2026-12-10']);
        $this->assertSame('2027-01-04', Records::waiting($pond, $batch)['fish']['until']);
        $this->get(route('panel.fish_daily.care'))->assertOk()->assertSee(__('fish_daily.before.join'))->assertSee('পাড় বাঁধা');
        $this->assertSame(0, FishBook::of($this->business, '2026-12-10', $this->today, $batch)['sum']['money']['care']);
        $this->post(route('panel.fish_daily.care.join', $batch))->assertSessionHasNoErrors();
        $this->post(route('panel.fish_daily.care.join', $batch))->assertSessionHas('success', __('fish_daily.nothing_new'));
        $this->assertSame([2, 1], [BeforeFish::of($batch)['records']->count(), BeforeFish::of($batch)['costs']->count()]);
        $this->assertSame(['feed' => 0, 'care' => 40000, 'other' => 150000], FishBook::of($this->business, '2026-12-10', $this->today, $batch)['sum']['money']);
        // By month it still stands where it was written: on the pond.
        $this->assertSame(210000, array_sum(FishBook::of($this->business, '2026-12-01', '2026-12-31')['sum']['money']));

        // A cost put right on the common page stays with the cycle.
        $old = Voucher::query()->where('voucher_type', 'expense')->sole();
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-06', 'notes' => $old->notes, 'lines' => [['account_id' => $this->account('5190'), 'amount_paisa' => 120000, 'asset_id' => (string) $pond->asset_id]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 120000]]]);
        Vouchers::correct($old, 'টাকাটা কম ছিল', $header, $lines, (string) $this->user->id);
        $this->assertSame([120000], BeforeFish::of($batch)['costs']->pluck('paisa')->all());

        $this->get(route('panel.fish_daily.care'))->assertOk()->assertSee(__('fish_daily.before.part'));
        $this->post(route('panel.fish_daily.care.part', $batch))->assertSessionHasNoErrors();
        $this->assertCount(0, BeforeFish::of($batch)['records']);
        // Not of the cycle that comes after this one.
        $this->post(route('panel.fish_daily.care.join', $batch));
        $this->clockAt('2026-12-28 12:00');
        Batches::finish($batch, '2026-12-28', 'সব ধরা হয়েছে', (string) $this->user->id);
        $next = $this->cycle($pond, ['starts_on' => '2026-12-28', 'title' => 'পরের চক্র']);
        $this->assertCount(0, BeforeFish::open($next)['records']);
        $this->post(route('panel.fish_daily.care.join', $batch))->assertSessionHasErrors('form');
    }

    public function test_sample_weights_and_growth(): void
    {
        $batch = $this->fish();
        $kinds = $batch->kinds()->get();
        $send = fn (array $data) => $this->from(route('panel.fish_daily.weights'))->post(route('panel.fish_daily.weights.store'), $data + ['form_key' => (string) Str::uuid(), 'done_on' => $this->today, 'batch' => (string) $batch->id, 'in' => 'kg']);
        $send(['pieces' => '০', 'kilos' => '1'])->assertSessionHasErrors('pieces');
        $send(['pieces' => '20', 'kilos' => ''])->assertSessionHasErrors('kilos');
        $send(['done_on' => '2026-12-12', 'pieces' => '২০', 'kilos' => '৩', 'kind_id' => (string) $kinds[0]->id])->assertSessionHasNoErrors();
        $send(['pieces' => '10', 'kilos' => '2.5', 'kind_id' => (string) $kinds[0]->id])->assertSessionHasNoErrors();
        // Small fry: 2,000 in a kilo.
        $send(['pieces' => '200', 'kilos' => '100', 'in' => 'gram', 'kind_id' => (string) $kinds[1]->id])->assertSessionHasNoErrors();
        $w = Weighings::of(collect([$batch]))[(string) $batch->id];
        $this->assertSame([0.25, 10], [$w[0]['last']['kg'], $w[0]['growth']['days']]);
        $this->assertEqualsWithDelta(10.0, $w[0]['growth']['grams'], 0.0001);
        $this->assertSame(0.0005, $w[1]['last']['kg']);
        $this->assertSame(['২৫০ গ্রাম', '০.৫ গ্রাম', '১.২৫ কেজি'], [Weighings::text(0.25), Weighings::text(0.0005), Weighings::text(1.25)]);
        $this->get(route('panel.fish_daily.weights'))->assertOk()->assertSee('২৫০ গ্রাম')->assertSee('দিনে গড়ে ১০ গ্রাম')->assertSee('০.৫ গ্রাম');
        $this->get(route('panel.fish_daily.weights', ['batch' => $batch->id]))->assertOk()->assertSee('১৫০ গ্রাম');
        if (Weighings::inWater($batch) !== null) {
            $this->assertEqualsWithDelta(300 * 0.25 + 100 * 0.0005, Weighings::inWater($batch), 0.1);
        }
        // A fish of another pond is refused.
        $other = $this->fish('ছোট পুকুর');
        $send(['pieces' => '1', 'kilos' => '1', 'kind_id' => (string) $other->kinds()->first()->id])->assertSessionHasErrors('kind_id');
        $send(['pieces' => '1', 'kilos' => '1', 'batch' => (string) Str::uuid()])->assertSessionHasErrors('batch');
    }

    public function test_deaths_with_a_reason_and_a_calm_word_when_many(): void
    {
        $batch = $this->fish();
        $send = fn (array $data) => $this->from(route('panel.fish_daily.deaths'))->post(route('panel.fish_daily.deaths.store'), $data + ['form_key' => (string) Str::uuid(), 'done_on' => $this->today, 'batch' => (string) $batch->id]);
        $send(['heads' => '৫০০'])->assertSessionHasErrors();
        $send(['heads' => '৪', 'cause' => 'জানা নেই'])->assertSessionHasNoErrors();
        $this->get(route('panel.fish_daily.deaths'))->assertOk()->assertSee('জানা নেই')->assertSee('মৎস্য অফিসে')->assertDontSee('স্বাভাবিকের চেয়ে বেশি');
        $send(['heads' => '২০', 'cause' => 'অক্সিজেনের অভাব', 'kind_id' => (string) $batch->kinds()->first()->id])->assertSessionHasNoErrors();
        $this->get(route('panel.fish_daily.deaths', ['batch' => $batch->id]))->assertOk()->assertSee('স্বাভাবিকের চেয়ে বেশি')->assertSee('মোট ২৪টা');
    }

    public function test_other_costs_are_shared_exactly_and_taken_back(): void
    {
        $batch = $this->fish('বড় পুকুর', 20);
        $empty = $this->water('খালি পুকুর', 10);
        $form = ['form_key' => (string) Str::uuid(), 'done_on' => $this->today, 'kind' => 'labour', 'words' => 'রহিম আর করিম, জাল টানা', 'cost' => '১০০০.০১', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'ponds' => [(string) $batch->livestock_unit_id, (string) $empty->id], 'how' => 'size'];
        $this->get(route('panel.fish_daily.costs.create'))->assertOk();
        $this->post(route('panel.fish_daily.costs.store'), ['kind' => 'other', 'words' => ''] + $form)->assertSessionHasErrors('words');
        $this->post(route('panel.fish_daily.costs.store'), ['pay' => 'due'] + $form)->assertSessionHasErrors('party_id');
        $this->post(route('panel.fish_daily.costs.store'), $form)->assertRedirect(route('panel.fish_daily.costs'))->assertSessionHasNoErrors();
        $this->post(route('panel.fish_daily.costs.store'), $form)->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $parts = [$this->balance('5140', operation: (string) $batch->operation_id), $this->balance('5140', (string) $empty->asset_id)];
        $this->assertSame([100001, -100001], [array_sum($parts), $this->balance('1010')]);
        $this->assertEqualsWithDelta(66667, $parts[0], 1);
        $this->assertDatabaseMissing('party_roles', ['role_key' => 'worker']);
        $this->get(route('panel.fish_daily.costs'))->assertOk()->assertSee('রহিম আর করিম')->assertSee('খালি পুকুর');

        $this->post(route('panel.fish_daily.costs.undo', $voucher), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.fish_daily.costs.undo', $voucher), ['reason' => 'ভুল করে দুইবার লেখা'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$this->balance('5140'), $this->balance('1010')]);
        $this->post(route('panel.fish_daily.costs.undo', $voucher), ['reason' => 'আবার চাপা হয়েছে ভুলে'])->assertSessionHasErrors('reason');
        $this->post(route('panel.fish_daily.costs.undo', (string) Str::uuid()), ['reason' => 'ভুল করে দুইবার লেখা'])->assertNotFound();
    }
}
