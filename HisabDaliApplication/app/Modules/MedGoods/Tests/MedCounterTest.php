<?php

namespace App\Modules\MedGoods\Tests;

use App\Models\Voucher;
use App\Modules\Lots\Models\Lot;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\MedGoods\Support\UnitPrices;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Support\PosCatalogue;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosPrices;
use App\Modules\PriceLists\Support\PriceLists;
use App\Modules\Purchases\Support\Suppliers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M83.02, M83.03 The counter: box, strip and piece at their own prices, the batch that ends first goes first, the small receipt. Added by hand (batch 46). */
class MedCounterTest extends TestCase
{
    use MedSetup;
    use RefreshDatabase;

    private function outlet(): Outlet
    {
        return Outlet::query()->first() ?? PosOutlets::ensureDefault($this->business, $this->by());
    }

    /** @param list<array{0: MedDetail, 1: string, 2: string, 3: string}> $rows medicine, unit, quantity, taka of one */
    private function bill(array $rows, string $paid): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('panel.pos.store', $this->outlet()), ['kind' => 'retail', 'party_id' => null, 'client_uuid' => (string) Str::uuid(),
            'items' => array_map(fn ($r) => ['item_id' => (string) $r[0]->item_id, 'unit_id' => $this->unit($r[1]), 'qty' => $r[2], 'rate' => $r[3], 'discount_type' => 'amount', 'discount_value' => null], $rows),
            'bill_discount_type' => 'amount', 'bill_discount_value' => null, 'payments' => [['account_id' => (string) Suppliers::accountId($this->business, '1010'), 'amount' => $paid]], 'auto_pay' => false]);
    }

    private function left(string $lot): float
    {
        return (float) Lot::query()->where('lot_no', $lot)->value('qty_balance');
    }

    public function test_a_strip_of_fourteen_sells_for_exactly_twenty_five_taka(): void
    {
        $med = $this->med('Sample A', ['strip_pieces' => 14, 'sell_piece' => null, 'sell_strip' => '25', 'sale_unit' => 'strip']);
        $this->buy($med, '1', 'box', '200', 'B-1', '2027-06-30');
        $rate = fn (string $unit) => $this->getJson(route('panel.pos.rate', ['outlet' => $this->outlet(), 'item_id' => $med->item_id, 'unit_id' => $this->unit($unit)]))->json('rate');
        $this->assertSame(['1.79', '25.00', '250.00'], [$rate('piece'), $rate('strip'), $rate('box')]);
        // The sale form asks the price lists; it gets the price of the strip as well, not that of a piece.
        $this->assertSame('25.00', $this->getJson(route('panel.price_lists.lookup', ['item_id' => $med->item_id, 'unit_id' => $this->unit('strip')]))->json('rate'));

        $this->bill([[$med, 'strip', '3', '25'], [$med, 'piece', '4', '1.79']], '82.16')->assertSuccessful();
        $sale = Voucher::query()->where('voucher_type', 'sale')->sole();
        $this->assertSame([8216, 0, 0], [(int) $sale->total_paisa, (int) $sale->discount_paisa, (int) $sale->due_paisa]);
        $this->assertSame(94.0, $this->left('B-1'));

        // A price list for some customers still goes first.
        $list = PriceLists::save($this->business, null, ['name' => 'Retail', 'kind' => 'retail', 'valid_from' => null, 'valid_to' => null, 'is_default' => true, 'active' => true, 'notes' => null], $this->by());
        PriceLists::saveLines($this->business, $list, [['item_id' => (string) $med->item_id, 'unit_id' => $this->unit('strip'), 'rate' => '24']], $this->by());
        $this->assertSame('24.00', $rate('strip'));
    }

    /** Five of 14 are 0.357 of a strip, which is 4.998: whole tablets come back and go back, and the last strip is still sold. */
    public function test_a_part_of_a_strip_that_comes_back_is_whole_pieces(): void
    {
        $med = $this->med('Sample A', ['strip_pieces' => 14, 'sell_piece' => null, 'sell_strip' => '25']);
        $bought = $this->buy($med, '3', 'strip', '14', 'B-1', '2027-06-30');
        $this->bill([[$med, 'strip', '1', '25']], '25')->assertSuccessful();
        $sale = Voucher::query()->where('voucher_type', 'sale')->sole();
        $line = (string) $sale->lines()->where('line_kind', 'item')->sole()->id;
        $back = fn (string $qty, string $sum) => \App\Modules\Sales\Support\SalesService::createReturn($this->business, $sale, ['voucher_date' => '2026-12-28', 'return_reason' => 'ক্রেতা ফেরত দিলেন', 'lines' => [$line => ['qty' => $qty]], 'refunds' => [['account_id' => (string) Suppliers::accountId($this->business, '1010'), 'amount' => $sum]]], $this->by());
        $back('0.357', '8.93');
        $this->assertSame(33.0, $this->left('B-1'));
        $back('0.643', '16.07');
        $this->assertSame(42.0, $this->left('B-1'));

        // The same on the way to the company.
        \App\Modules\Purchases\Support\PurchaseBook::purchaseReturn($this->business, $bought, ['voucher_date' => '2026-12-28', 'reason' => 'ভাঙা পাতা ফেরত', 'lines' => [(string) $bought->lines()->where('line_kind', 'item')->sole()->id => ['qty' => '0.357']]], $this->by());
        $this->assertSame(37.0, $this->left('B-1'));
        $this->bill([[$med, 'strip', '2', '25'], [$med, 'piece', '9', '1.79']], '66.11')->assertSuccessful();
        $this->assertSame(0.0, $this->left('B-1'));
        $this->assertSame([], \App\Modules\Stock\Support\Costing::reconcile($this->business));
    }

    public function test_strips_and_pieces_over_two_batches_the_one_that_ends_first_first(): void
    {
        $med = $this->med('Sample A');
        $this->buy($med, '5', 'strip', '15', 'LATE', '2027-12-31', '2026-12-01');
        $this->buy($med, '2', 'strip', '14', 'SOON', '2027-02-28', '2026-12-05');
        $this->buy($med, '3', 'strip', '10', 'OVER', '2026-12-15', '2026-11-05');
        $this->bill([[$med, 'strip', '1', '20'], [$med, 'piece', '6', '2']], '32')->assertSuccessful();
        $this->assertSame([4.0, 50.0, 30.0], [$this->left('SOON'), $this->left('LATE'), $this->left('OVER')]);
        $this->bill([[$med, 'strip', '1', '20']], '20')->assertSuccessful(); // four of the one, six of the other
        $this->assertSame([0.0, 44.0, 30.0], [$this->left('SOON'), $this->left('LATE'), $this->left('OVER')]);
        // 44 are left that may be sold; what is out of date never is.
        $said = (string) json_encode($this->bill([[$med, 'strip', '5', '20']], '100')->assertStatus(422)->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('OVER', $said);
        $this->assertSame([44.0, 30.0], [$this->left('LATE'), $this->left('OVER')]);

        // Taken back, everything lies in its own batch again.
        $last = Voucher::query()->where('voucher_type', 'sale')->orderByDesc('number')->first();
        \App\Modules\Vouchers\Support\Vouchers::reverse($last, 'ভুল বিল হয়েছিল', $this->by());
        $this->assertSame([4.0, 50.0], [$this->left('SOON'), $this->left('LATE')]);
    }

    public function test_what_the_counter_knows_of_a_medicine(): void
    {
        $med = $this->med('Sample A', ['generic' => 'Drug X', 'company_name' => 'Moon Pharma', 'sale_unit' => 'strip', 'sell_strip' => '18', 'shelf' => 'A2']);
        $this->buy($med, '3', 'strip', '15', 'B-1', '2027-06-30');
        $info = PosCatalogue::for($this->business, $this->outlet(), $this->by())['items']->{$med->item_id};
        $this->assertSame([$this->unit('strip'), [$this->unit('strip') => 1800, $this->unit('box') => 18000], 'drug x', 10, 200], [$info['unit'], $info['prices'], $info['generic'], $info['strip'], $info['sell']]);
        foreach (['drug x', 'moon pharma', '500 mg', 'sample a'] as $word) {
            $this->assertStringContainsString($word, $info['find']);
        }
        $this->assertCount(3, $info['unit_keys']);
        $page = $this->clean($this->get(route('panel.pos.screen', $this->outlet())));
        $page->assertSee('window.HisabMeds', false)->assertSee('Moon Pharma', false);

        // Every other business: not a word of it, and no look-up either.
        [, $feed] = $this->owner('feed');
        \App\Modules\Ledger\Support\BusinessBooks::setUp($feed);
        DB::enableQueryLog();
        $this->assertSame([[], []], [UnitPrices::own($feed), \App\Modules\MedGoods\Support\CounterWords::forCounter($feed)]);
        $this->assertStringNotContainsString('med_details', (string) json_encode(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_the_receipt_says_strips_and_on_wish_the_batch(): void
    {
        $med = $this->med('Sample A');
        $this->buy($med, '1', 'strip', '14', 'SOON', '2027-02-28');
        $this->buy($med, '5', 'strip', '15', 'LATE', '2027-12-31');
        $this->bill([[$med, 'strip', '2', '20']], '40')->assertSuccessful();
        $sale = Voucher::query()->where('voucher_type', 'sale')->sole();
        $url = route('panel.pos.receipt', ['voucher' => $sale, 'paper' => 'thermal58']);
        $page = $this->clean($this->get($url));
        $page->assertSee('Sample A 500 mg')->assertSee('২ পাতা ×')->assertSee('58mm auto', false)->assertSee('paper-thermal58 paper-thermal80', false)->assertDontSee('SOON');
        $this->clean($this->get(route('panel.pos.receipt', ['voucher' => $sale, 'paper' => 'thermal80'])))->assertSee('80mm auto', false);

        $this->clean($this->get(route('panel.pos.settings')))->assertSee('name="receipt_lots"', false);
        $this->put(route('panel.pos.settings_update'), ['shift_tolerance' => '10', 'auto_print' => '1', 'offline_enabled' => '1', 'receipt_lots' => '1'])->assertSessionHasNoErrors();
        $this->business->refresh();
        $this->freshAccess();
        $this->get($url)->assertSeeInOrder(['ব্যাচ SOON', 'মেয়াদ ২৮-০২-২০২৭', 'ব্যাচ LATE']);

        // The outlet may keep the narrow roll as its own paper.
        $outlet = $this->outlet();
        $outlet->forceFill(['receipt_paper' => 'thermal58'])->save();
        $this->get(route('panel.pos.receipt', ['voucher' => $sale]))->assertSee('58mm auto', false);
        $this->clean($this->get(route('panel.outlets.edit', $outlet)))->assertSee('৫৮ মিমি থার্মাল');
    }

    public function test_the_price_of_a_box_without_strips(): void
    {
        $med = $this->med('Ampoule', ['form' => 'injection', 'strip_pieces' => null, 'box_count' => 5, 'sell_piece' => '30', 'sell_box' => '140']);
        $price = fn (string $unit) => PosPrices::itemPrice($this->business, (string) $med->item_id, $this->unit($unit), '2026-12-28')['rate'] ?? null;
        $this->assertSame(['30.00', '140.00', null], [$price('piece'), $price('box'), $price('strip')]);
    }
}
