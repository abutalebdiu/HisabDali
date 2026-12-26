<?php

namespace App\Modules\LivestockBooks\Tests;

use App\Models\Asset;
use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Database\Seeders\LivestockDemoSeeder;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M30.02 The pages of money of animals: forms, lists, rights, print, English. Added by hand (batch 25). */
class LivestockBooksPagesTest extends TestCase
{
    use RefreshDatabase;
    use TradeSetup;

    public function test_empty_pages_open_and_the_module_can_be_off(): void
    {
        $this->get(route('panel.livestock_books.index'))->assertOk()->assertSee('এখনো কোনো পশু');
        $this->get(route('panel.livestock_books.trades.index'))->assertOk()->assertSee('এই সময়ে কোনো কেনা-বেচা');
        $this->get(route('panel.livestock_books.trades.create'))->assertOk()->assertSee('আগে পশু বা ব্যাচ যোগ করুন');
        BusinessModule::query()->where('business_id', $this->business->id)->where('module', 'M30')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertContains($this->get(route('panel.livestock_books.index'))->status(), [302, 403, 404]);
    }

    public function test_a_sale_by_steps_with_bangla_digits_and_a_rate(): void
    {
        $hens = $this->hens(100);
        $key = Units::key($hens->unit, $hens);
        $this->get(route('panel.livestock_books.trades.create'))->assertOk()->assertSee('কী লিখবেন?')->assertSee('kind=sale', false);
        $this->get(route('panel.livestock_books.trades.create', ['kind' => 'sale']))->assertOk()->assertSee('of='.$key, false)->assertSee('আছে ১০০টি');
        $this->get(route('panel.livestock_books.trades.create', ['kind' => 'sale', 'of' => $key]))->assertOk()->assertSee('what=eggs', false)->assertDontSee('what=milk', false)->assertDontSee('name="counted"', false);

        $this->send(['of' => $key, 'lines' => [['heads' => '১২', 'qty' => '২৪.৫', 'rate' => '২০০']], 'pay' => 'part', 'paid' => '৩,০০০', 'party_name' => 'পাইকার মনু', 'commission' => '১০০'])->assertSessionHasNoErrors();
        $trade = LivestockTrade::query()->sole();
        $this->assertSame([490000, 10000, 88], [$trade->total_paisa, $trade->commission_paisa, Heads::of($hens)->alive]);
        $this->get(route('panel.livestock_books.trades.show', $trade))->assertOk()->assertSee('১২টি, ২৪.৫ কেজি')->assertSee('৳৪,৯০০.০০')->assertSee('৳৩,০০০.০০')->assertSee('৳১,৮০০.০০')->assertSee('পাইকার মনু')->assertSee('আছে ৮৮টি');
        $this->get(route('panel.livestock_books.trades.index'))->assertOk()->assertSee('পাইকার মনু')->assertSee('বাকি ৳১,৮০০.০০');
        $this->get(route('panel.livestock_books.trades.index', ['kind' => 'buy']))->assertOk()->assertDontSee('পাইকার মনু');
        $this->get(route('panel.vouchers.show', $trade->voucher))->assertOk()->assertSee(route('panel.livestock_books.trades.show', $trade), false);
        $this->get(route('panel.vouchers.index'))->assertOk()->assertSee('পশু, মাছ, দুধ বা ডিম বিক্রি');
        $this->get(route('panel.cashbook.index', ['account' => $this->account('1010'), 'date' => '2026-12-21']))->assertOk()->assertSee('পশু, মাছ, দুধ বা ডিম বিক্রি')->assertDontSee('cashbook.types.');

        $this->send(['of' => $key, 'lines' => [['heads' => '2', 'rate' => '200', 'amount' => '500']]])->assertSessionHasErrors('lines.0.amount');
        $this->send(['of' => $key, 'lines' => [['heads' => '2']]])->assertSessionHasErrors('lines.0.amount');
        $this->send(['of' => $key, 'lines' => [['qty' => '2', 'amount' => '500']]])->assertSessionHasErrors('lines.0.heads');
        $this->send(['of' => $key, 'lines' => [['heads' => '500', 'amount' => '500']]])->assertSessionHasErrors('heads');
        $this->send(['of' => $key, 'lines' => [['heads' => '1', 'amount' => '500']], 'pay' => 'due'])->assertSessionHasErrors('party_id');
        $this->send(['of' => $key, 'lines' => []])->assertSessionHasErrors('lines');
        $this->send(['of' => 'b-'.Str::uuid(), 'lines' => [['heads' => '1', 'amount' => '5']]])->assertSessionHasErrors('of');
        $this->assertSame(1, LivestockTrade::query()->count());

        $this->post(route('panel.livestock_books.trades.undo', $trade), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors()->assertRedirect(route('panel.livestock_books.trades.show', $trade));
        $this->assertSame(100, Heads::of($hens)->alive);
        $this->get(route('panel.livestock_books.trades.show', $trade))->assertOk()->assertSee('ভুল লেখা হয়েছিল')->assertDontSee('trades/'.$trade->id.'/undo', false);
    }

    public function test_the_forms_of_a_cow_a_pond_and_milk_of_all(): void
    {
        $cow = $this->cow();
        $this->cow(['name' => 'ধলি']);
        $cycle = $this->cycle();
        $pond = Units::key($cycle->unit, $cycle);
        $this->get(route('panel.livestock_books.trades.create', ['kind' => 'sale']))->assertOk()->assertSee('of=all-milk', false)->assertDontSee('of=all-eggs', false);
        $this->get(route('panel.livestock_books.trades.create', ['kind' => 'buy']))->assertOk()->assertDontSee('of=all-milk', false);
        $this->get(route('panel.livestock_books.trades.create', ['kind' => 'sale', 'of' => 'all-milk']))->assertOk()->assertSee('সব পশুর দুধ একসাথে');
        $this->get(route('panel.livestock_books.trades.create', ['kind' => 'buy', 'of' => $pond]))->assertOk()->assertSee('নতুন জাতের নাম')->assertSee('name="counted"', false);
        $this->get(route('panel.livestock_books.trades.create', ['kind' => 'home', 'of' => $pond]))->assertOk()->assertSee('রুই')->assertDontSee('name="pay"', false);
        $this->get(route('panel.livestock_books.trades.create', ['kind' => 'give', 'of' => Units::key($cow)]))->assertOk()->assertDontSee('[amount]', false);

        $rui = $cycle->kinds()->first();
        $this->send(['of' => $pond, 'lines' => [['kind_id' => $rui->id, 'qty' => '5', 'amount' => '900'], ['kind_id' => $rui->id, 'qty' => '5', 'amount' => '900']]])->assertSessionHasErrors('lines.1.kind_id');
        $this->send(['of' => $pond, 'lines' => [['kind_id' => $rui->id, 'qty' => '5', 'rate' => '180']]])->assertSessionHasNoErrors();
        $this->send(['of' => 'all-milk', 'what' => 'milk', 'lines' => [['qty' => '10', 'rate' => '80']]])->assertSessionHasNoErrors();
        $this->send(['kind' => 'home', 'of' => Units::key($cow), 'lines' => [['heads' => '1']]])->assertSessionHasNoErrors();
        $this->assertSame([-90000, -80000, Asset::RETIRED], [$this->balance('4985'), $this->balance('4986'), $cow->asset->fresh()->status]);
        $this->get(route('panel.livestock_books.trades.show', LivestockTrade::query()->whereNull('livestock_unit_id')->sole()))->assertOk()->assertSee('কারও নামে নয়');
        $this->send(['of' => 'all-milk', 'what' => 'heads', 'lines' => [['heads' => '1', 'amount' => '80']]])->assertSessionHasErrors('of');
    }

    public function test_the_warning_after_a_medicine_stands_on_the_form(): void
    {
        $cow = $this->cow();
        $this->record($cow, 'treatment', ['done_on' => '2026-12-21', 'name' => 'নমুনা ঔষধ', 'wait' => ['milk' => 3]]);
        $form = ['kind' => 'sale', 'of' => Units::key($cow), 'what' => 'milk'];
        $this->get(route('panel.livestock_books.trades.create', $form))->assertOk()->assertSee('২৪-১২-২০২৬')->assertSee('name="wait_ok"', false);
        $this->get(route('panel.livestock_books.trades.create', ['what' => 'dung'] + $form))->assertOk()->assertDontSee('name="wait_ok"', false);
        $this->send($form + ['lines' => [['qty' => '3', 'amount' => '240']]])->assertSessionHasErrors('wait_ok');
        $this->send($form + ['lines' => [['qty' => '3', 'amount' => '240']], 'wait_ok' => '1', 'wait_reason' => 'বাছুরকে খাওয়ানোর জন্য নিয়েছে'])->assertSessionHasNoErrors();
        $this->get(route('panel.livestock_books.trades.show', LivestockTrade::query()->sole()))->assertOk()->assertSee('বাছুরকে খাওয়ানোর জন্য নিয়েছে');
    }

    public function test_profit_pages_expense_button_and_copies(): void
    {
        $cow = $this->cow();
        $hens = $this->hens(100);
        $key = Units::key($hens->unit, $hens);
        $this->trade('buy', $cow, ['amount_paisa' => 5000000]);
        $this->trade('sale', $hens, ['heads' => 10, 'amount_paisa' => 350000]);

        $this->get(route('panel.livestock_books.index'))->assertOk()->assertSee('লালী')->assertSee('৳৫০,০০০.০০')->assertSee('৳৩,৫০০.০০')->assertSee('এদের কোনো দাম এখানে ধরা হয়নি');
        $this->get(route('panel.livestock_books.index', ['period' => 'last_month']))->assertOk()->assertDontSee('৳৫০,০০০.০০');
        $this->get(route('panel.livestock_books.one', $key))->assertOk()->assertSee('৳৩,৫০০.০০')->assertSee('আছে ৯০টি')->assertSee('operation='.$hens->operation_id, false);
        $this->get(route('panel.livestock_books.one', Units::key($hens->unit)))->assertOk()->assertSee('প্রথম ব্যাচ')->assertSee('৳৩,৫০০.০০');
        $this->get(route('panel.livestock_books.one', 'u-'.Str::uuid()))->assertNotFound();

        // The button leads to the expense form with the batch chosen, and the cost comes back here.
        $this->get(route('panel.expenses.create', ['operation' => $hens->operation_id]))->assertOk()->assertSee('<option value="'.$hens->operation_id.'" selected', false);
        $this->post(route('panel.expenses.store'), ['voucher_date' => '2026-12-22', 'operation_id' => $hens->operation_id, 'lines' => [['account_id' => $this->account('5140'), 'amount' => '৫০০']], 'payments' => [['account_id' => $this->account('1010'), 'amount' => '৫০০']]])->assertSessionHasNoErrors();
        $this->get(route('panel.livestock_books.one', $key))->assertOk()->assertSee('৳৫০০.০০')->assertSee('৳৩,০০০.০০');

        $this->get(route('panel.livestock_books.index', ['export' => 'pdf']))->assertOk()->assertSee('লালী')->assertSee('৫০,০০০');
        $this->get(route('panel.livestock_books.one', ['key' => $key, 'export' => 'pdf']))->assertOk()->assertSee('৩,৫০০');
        $csv = (string) $this->get(route('panel.livestock_books.index', ['export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString('লালী', $csv);
        $this->get(route('panel.livestock_books.index', ['export' => 'xlsx']))->assertOk();
    }

    public function test_finishing_a_batch_asks_where_the_rest_went(): void
    {
        $hens = $this->hens(10);
        $this->trade('sale', $hens, ['heads' => 7, 'amount_paisa' => 210000]);
        $this->get(route('panel.livestock_books.finish', $hens))->assertOk()->assertSee('হিসাবে এখনো ৩টি আছে');
        $this->post(route('panel.livestock_books.close', $hens), ['on' => '2026-12-22'])->assertSessionHasErrors('left_reason');
        $this->post(route('panel.livestock_books.close', $hens), ['on' => '২০২৬-১২-২২', 'left_reason' => 'শিয়ালে নিয়েছে'])->assertSessionHasNoErrors()->assertRedirect(route('panel.livestock_books.one', 'b-'.$hens->id));
        $this->assertSame([0, 3, 'completed'], [Heads::of($hens)->alive, Heads::of($hens)->other, $hens->operation->fresh()->status]);
        $this->get(route('panel.livestock_books.one', 'b-'.$hens->id))->assertOk()->assertSee('২২-১২-২০২৬ তারিখে শেষ')->assertDontSee('এদের কোনো দাম');
        $this->get(route('panel.livestock_books.index'))->assertOk()->assertSee('শেষ হওয়াগুলোও দেখুন')->assertDontSee('৳২,১০০.০০');
        $this->get(route('panel.livestock_books.index', ['all' => 1]))->assertOk()->assertSee('৳২,১০০.০০');
        $this->get(route('panel.livestock_books.finish', $hens))->assertRedirect();
    }

    public function test_rights_and_other_farms(): void
    {
        $hens = $this->hens(10);
        $trade = $this->trade('sale', $hens, ['heads' => 1, 'amount_paisa' => 30000]);
        [$boss, $farm] = [$this->user, $this->business];

        $this->signInStaff($farm, 'data_entry');
        foreach ([route('panel.livestock_books.index'), route('panel.livestock_books.trades.index'), route('panel.livestock_books.trades.create'), route('panel.livestock_books.trades.show', $trade), route('panel.livestock_books.finish', $hens), route('panel.vouchers.show', $trade->voucher)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('panel.livestock_books.trades.undo', $trade), ['reason' => 'চেষ্টা করে দেখি'])->assertForbidden();

        $this->signInStaff($farm, 'viewer');
        $this->get(route('panel.livestock_books.index'))->assertOk()->assertDontSee(route('panel.livestock_books.trades.create', ['kind' => 'sale']), false);
        $this->get(route('panel.livestock_books.trades.show', $trade))->assertOk()->assertDontSee('/undo', false);
        $this->get(route('panel.livestock_books.trades.create'))->assertForbidden();

        [, $other] = $this->owner('farm');
        $this->livestockOn($other);
        $this->freshAccess();
        $this->get(route('panel.livestock_books.trades.show', $trade))->assertNotFound();
        $this->get(route('panel.livestock_books.one', 'b-'.$hens->id))->assertNotFound();
        $this->get(route('panel.livestock_books.finish', $hens))->assertNotFound();
        $this->post(route('panel.livestock_books.trades.undo', $trade), ['reason' => 'অন্যের খামার'])->assertNotFound();
        $this->business = $other;
        $this->send(['of' => 'b-'.$hens->id, 'lines' => [['heads' => '1', 'amount' => '5']]])->assertSessionHasErrors('of');
        $this->asMember($boss, $farm);
        $this->assertSame([9, Voucher::POSTED], [Heads::of($hens)->alive, $trade->voucher->fresh()->status]);
    }

    public function test_every_page_in_english_without_missing_words(): void
    {
        $cow = $this->cow(['got' => 'bought']);
        $this->cow(['name' => 'Dholi']);
        $hens = $this->hens(10);
        $cycle = $this->cycle();
        $this->record($cow, 'treatment', ['name' => 'x', 'wait' => ['milk' => 9]]);
        $this->record($hens, 'eggs', ['qty' => 8]);
        $buy = $this->trade('buy', $cow, ['qty' => '100', 'amount_paisa' => 5000000], ['transport_paisa' => 5000]);
        $sale = $this->trade('sale', $hens, ['heads' => 4, 'amount_paisa' => 100000], ['commission_paisa' => 1000, 'pay' => 'due', 'party_name' => 'Buyer']);
        $home = $this->trade('home', $hens, ['heads' => 1, 'amount_paisa' => 30000]);
        $this->trade('sale', null, ['qty' => '5', 'amount_paisa' => 5000], ['what' => 'milk', 'wait_ok' => true, 'wait_reason' => 'because of this']);
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);

        $urls = [route('panel.livestock_books.index'), route('panel.livestock_books.trades.index'), route('panel.livestock_books.trades.create'), route('panel.livestock_books.finish', $hens), route('panel.livestock_books.one', Units::key($cow)), route('panel.livestock_books.one', Units::key($hens->unit, $hens)),
            route('panel.livestock_books.one', Units::key($cycle->unit)), ...array_map(fn ($t) => route('panel.livestock_books.trades.show', $t), LivestockTrade::query()->get()->all())];

        foreach (['buy', 'sale', 'home', 'give'] as $kind) {
            $urls[] = route('panel.livestock_books.trades.create', ['kind' => $kind]);
            foreach ([Units::key($cow), Units::key($hens->unit, $hens), Units::key($cycle->unit, $cycle)] as $of) {
                $urls[] = route('panel.livestock_books.trades.create', ['kind' => $kind, 'of' => $of]);
            }
            $urls[] = route('panel.livestock_books.trades.create', ['kind' => $kind, 'of' => Units::key($cow), 'what' => 'other']);
        }

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/livestock_books\.[a-z_]+/', preg_replace('#(route|href|action|src|name)="[^"]*"#', '', $html), $url);
            $this->assertStringContainsString('lang="en"', $html);
        }

        $this->assertSame([true, true, true], [$buy->exists, $sale->exists, $home->exists]);
    }

    public function test_the_copy_of_the_own_data_has_the_trades(): void
    {
        $this->trade('sale', $this->hens(10), ['heads' => 1, 'amount_paisa' => 30000]);
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertTrue($sets->has('livestock_trades') && $sets->has('livestock_trade_lines'));
    }

    public function test_the_demo_animals_come_once_and_every_page_of_them_opens(): void
    {
        LivestockDemoSeeder::fill($this->business);
        $trades = LivestockTrade::query()->count();
        LivestockDemoSeeder::fill($this->business);
        $this->assertSame([7, $trades], [$trades, LivestockTrade::query()->count()]);

        foreach (Books::rows($this->business, null, '2026-12-22') as $row) {
            $this->get(route('panel.livestock_books.one', $row->key))->assertOk();
        }

        $this->get(route('panel.livestock_books.index'))->assertOk()->assertSee('কালা মানিক')->assertSee('পূর্ব পুকুর: রুই-কাতলা');
        $this->get(route('panel.livestock_books.one', 'b-'.LivestockTrade::query()->where('kind', 'home')->value('livestock_batch_id')))->assertOk()->assertSee('এক কেজি বাড়াতে খাবার');
    }

    /** The page of heads that were counted before says so in words (batch 36, review: the words were missing). */
    public function test_the_page_of_heads_that_were_counted_before_has_its_words(): void
    {
        $trade = $this->trade('buy', $this->hens(100, ['why' => 'bought']), ['heads' => 100, 'amount_paisa' => 500000], ['counted' => true]);
        $this->get(route('panel.livestock_books.trades.show', $trade))->assertOk()->assertSee('এগুলো আগেই গোনা ছিল')->assertDontSee('livestock_books.trade.')->assertSee('কাগজ নম্বর '.$trade->voucher->number);
    }

    /** @param array<string, mixed> $data */
    private function send(array $data): TestResponse
    {
        return $this->from(route('panel.livestock_books.trades.create'))->post(route('panel.livestock_books.trades.store'), $data + ['form_key' => (string) Str::uuid(), 'kind' => 'sale', 'what' => 'heads', 'done_on' => '২০২৬-১২-২১', 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
    }
}
