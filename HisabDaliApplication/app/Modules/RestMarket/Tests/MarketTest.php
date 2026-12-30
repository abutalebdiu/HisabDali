<?php

namespace App\Modules\RestMarket\Tests;

use App\Models\Account;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Models\Item;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\RestMarket\Support\MarketException;
use App\Modules\RestMarket\Support\Markets;
use App\Modules\RestMarket\Support\Things;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatRates;
use App\Modules\Vat\Support\VatSettings;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82.04 The writer of the market: exact sums, one press or nothing, both vouchers together, what is owed. Added by hand (batch 46). */
class MarketTest extends TestCase
{
    use MarketSetup;
    use RefreshDatabase;

    public function test_a_market_goes_into_the_stock_and_the_small_things_into_costs_to_the_paisa(): void
    {
        $this->assertFalse(ModuleSwitch::on($this->business, 'M11'));
        $m = $this->market([['Beef', '12.5', 9375_00], ['Eggs', '30', 341_33, 'piece'], ['Cardamom', '৫০০ গ্রাম', 1500_01], ['Oil', '৭৫০', 131_00, 'ml'], ['Lemon', '333', 1000_00, 'piece']], ['loose' => [['words' => 'Leaves', 'paisa' => 120_50], ['words' => '', 'paisa' => 0], ['words' => null, 'paisa' => 30_00]], 'bought_by' => 'Karim', 'who' => 'Bazar']);

        $goods = 9375_00 + 341_33 + 1500_01 + 131_00 + 1000_00;
        $this->assertSame($goods + 150_50, $m->fresh()->total());
        $this->assertSame(0, $m->fresh()->owed());
        $this->assertSame($goods, $this->on('1200'));
        $this->assertSame(150_50, $this->on('5130'));
        $this->assertSame(50000_00 - $goods - 150_50, $this->on('1010'));
        // Bought in grams and ml, kept in kilos and litres.
        $this->assertSame([12500, 30000, 500, 750, 333000], array_map($this->held(...), ['Beef', 'Eggs', 'Cardamom', 'Oil', 'Lemon']));
        $this->assertSame(['kg', 'litre'], [$this->item('Cardamom')->baseUnit->key, $this->item('Oil')->baseUnit->key]);
        // Paid in full: the name is only words, nobody became a supplier.
        $this->assertSame(['Bazar', 'Karim', null], [$m->seller, $m->bought_by, $m->purchase->party_id]);
        $this->assertSame(750_00, Things::last($this->business)[(string) $this->item('Beef')->id]['paisa']);
        $this->assertSame($m->total(), Markets::sum($this->business, '2027-01-20', '2027-01-20'));
        $this->booksEven();
    }

    public function test_the_same_form_twice_is_one_market_and_a_refused_row_writes_nothing(): void
    {
        $key = (string) Str::uuid();
        $one = $this->market([['Rice', '50', 3500_00]], ['form_key' => $key]);
        $two = $this->market([['Rice', '50', 3500_00]], ['form_key' => $key]);
        $this->assertSame((string) $one->id, (string) $two->id);
        $this->assertSame(1, $this->posted('purchase'));

        // The second row is wrong: neither the first, nor the new thing, nor the small things stay.
        $n = Item::query()->count();
        $this->refuses('qty', 'goods.1.qty', fn () => $this->market([['Potato', '10', 300_00], ['Onion', 'some', 100_00]], ['loose' => [['words' => 'Leaves', 'paisa' => 10_00]]]));
        $this->assertSame([$n, 1, 0], [Item::query()->count(), $this->posted('purchase'), $this->posted('expense')]);

        $this->refuses('empty', 'goods', fn () => $this->market([]));
        $this->refuses('sum', 'goods.0.sum', fn () => $this->market([['Potato', '10', 0]]));
        $this->refuses('unit', 'goods.0.unit_id', fn () => $this->market([['Rice', '10', 100_00, 'litre']]));
        $this->refuses('sum', 'loose.0.sum', fn () => $this->market([], ['loose' => [['words' => 'Leaves', 'paisa' => 0]]]));
        $this->refuses('paid_from', 'account_id', fn () => $this->market([['Rice', '1', 70_00]], ['account_id' => null]));
        $this->refuses('paid_more', 'paid_now', fn () => $this->market([['Rice', '1', 70_00]], ['paid_paisa' => 71_00]));
        $this->refuses('unknown', 'goods.0.name', fn () => Markets::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash, 'goods' => [['name' => 'Ryce', 'qty' => '1', 'paisa' => 70_00]]], $this->by));
        $this->refuses('unit_needed', 'goods.0.unit_id', fn () => Markets::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash, 'goods' => [['name' => 'Ghee', 'qty' => '1', 'paisa' => 70_00, 'new' => true]]], $this->by));
        // A known thing by its name in any case, in its own unit, without saying which.
        $m = Markets::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash, 'goods' => [['name' => '  rice ', 'qty' => '২', 'paisa' => 140_00]]], $this->by);
        $this->assertSame(52000, $this->held('Rice'));
        $this->assertNull($m->expense_id);
    }

    public function test_what_is_owed_stands_with_a_supplier_and_small_things_are_paid_first(): void
    {
        $this->refuses('owed_whom', 'who', fn () => $this->market([['Fish', '4', 1600_00]], ['paid_paisa' => 0]));
        $m = $this->market([['Fish', '4', 1600_00]], ['loose' => [['words' => 'Ice', 'paisa' => 60_00]], 'paid_paisa' => 500_00, 'who' => 'Fish shop']);
        $party = (string) $m->purchase->party_id;
        $this->assertSame([440_00, 60_00], [(int) $m->purchase->paid_paisa, (int) $m->expense->paid_paisa]);
        $this->assertSame([1160_00, 1160_00, null], [$m->owed(), Suppliers::owed($this->business, $party), $m->seller]);

        // The same name again is the same supplier; he is paid by the common payment, without the module of purchases.
        $again = $this->market([['Fish', '1', 400_00]], ['paid_paisa' => 0, 'who' => 'fish SHOP']);
        $this->assertSame($party, (string) $again->purchase->party_id);
        PurchaseBook::payment($this->business, ['party_id' => $party, 'voucher_date' => '2027-01-20', 'payments' => [['account_id' => $this->cash, 'amount' => '1560']]], $this->by);
        $this->assertSame(0, Suppliers::owed($this->business, $party));
        $this->booksEven();
    }

    public function test_a_market_is_taken_back_as_one_from_every_page(): void
    {
        foreach (['here', 'purchase', 'expense'] as $from) {
            $m = $this->market([['Fish', '4', 1600_33]], ['loose' => [['words' => 'Ice', 'paisa' => 60_00]]]);
            match ($from) {
                'here' => Markets::undo($m, 'Written wrongly', $this->by),
                'purchase' => PurchaseBook::reverse($m->purchase, 'Written wrongly', $this->by),
                'expense' => Vouchers::reverse($m->expense, 'Written wrongly', $this->by),
            };
            $m = $m->fresh();
            $this->assertSame([false, false, false], [$m->stands(), $m->purchase->isPosted(), $m->expense->isPosted()], $from);
            $this->assertSame([0, 0, 50000_00, 0], [$this->on('1200'), $this->on('5130'), $this->on('1010'), $this->held('Fish')], $from);
        }

        $this->assertSame(0, Markets::sum($this->business, '2027-01-01', '2027-01-31'));
        $this->assertSame(0, Markets::query($this->business)->standing()->count());

        // Some of it was eaten already: neither half goes.
        $m = $this->market([['Fish', '4', 1600_00]], ['loose' => [['words' => 'Ice', 'paisa' => 60_00]]]);
        Adjustments::create($this->business, 'damage', ['item_id' => (string) $this->item('Fish')->id, 'store_id' => Stores::ensureDefault($this->business)->id, 'qty' => '1', 'unit_id' => $this->unit('kg'), 'reason' => 'Went bad', 'date' => '2027-01-20'], userId: $this->by);

        try {
            Vouchers::reverse($m->expense, 'Written wrongly', $this->by);
            $this->fail('The expense went alone.');
        } catch (\Throwable $e) {
            $this->assertNotNull(Vouchers::message($e), $e::class);
        }

        $this->assertTrue($m->fresh()->stands() && $m->fresh()->expense->isPosted());
        $this->booksEven();
    }

    public function test_a_half_that_is_put_right_takes_the_place_of_the_old_one(): void
    {
        $m = $this->market([['Fish', '4', 1600_00]], ['loose' => [['words' => 'Ice', 'paisa' => 60_00]]]);
        [$old, $new] = PurchaseBook::correct($this->business, $m->purchase, ['voucher_date' => '2027-01-19', 'pay_mode' => 'full', 'payments' => [['account_id' => $this->cash]], 'lines' => [['item_id' => (string) $this->item('Fish')->id, 'qty' => '5', 'unit_id' => $this->unit('kg'), 'rate' => '400']]], 'It was five', $this->by);
        $m = $m->fresh();
        $this->assertSame([(string) $new->id, '2027-01-19', true, true], [(string) $m->purchase_id, $m->day->toDateString(), $m->stands(), $m->expense->isPosted()]);
        $this->assertSame([5000, 2000_00], [$this->held('Fish'), $this->on('1200')]);

        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2027-01-20', 'lines' => [['account_id' => $this->account('5130'), 'amount_paisa' => 80_00]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 80_00]]]);
        $ice = Vouchers::correct($m->expense, 'It was eighty', $header, $lines, $this->by);
        $m = $m->fresh();
        $this->assertSame([(string) $ice->id, true, 2080_00], [(string) $m->expense_id, $m->purchase->isPosted(), $m->total()]);

        // And the new pair still goes as one.
        Markets::undo($m, 'All of it wrong', $this->by);
        $this->assertSame([0, 0, 50000_00], [$this->on('1200'), $this->on('5130'), $this->on('1010')]);
    }

    public function test_vat_settings_and_a_heading_that_is_put_away_do_not_stop_a_market(): void
    {
        Account::query()->where('business_id', $this->business->id)->where('code', '5130')->update(['is_hidden' => true]);
        $this->market([['Fish', '4', 1600_00]], ['loose' => [['words' => 'Ice', 'paisa' => 60_00]]]);
        $this->assertSame([0, 60_00], [$this->on('5130'), $this->on('5290')]);
        Account::query()->where('business_id', $this->business->id)->where('code', '5290')->update(['is_hidden' => true]);
        $this->refuses('heading', 'loose', fn () => $this->market([], ['loose' => [['words' => 'Ice', 'paisa' => 60_00]]]));

        // With VAT on and VAT of purchases kept, what was paid at the market is still what it is worth.
        VatSettings::store($this->business, ['enabled' => true, 'registration' => 'registered', 'prices_include_vat' => true, 'purchase_vat' => true], '1234567890123', fn () => VatRates::ensureDefaults($this->business, $this->by));
        $this->business->refresh();
        $this->assertTrue(VatBook::onPurchases($this->business));
        $before = $this->on('1200');
        $this->market([['Fish', '4', 1600_00]]);
        $this->assertSame([1600_00, 0], [$this->on('1200') - $before, $this->on('1150')]);
        // A day in the future is refused by the books, not half written.
        $this->expectException(\Throwable::class);
        $this->market([['Fish', '4', 1600_00]], ['day' => '2027-03-20']);
    }

    private function refuses(string $reason, string $field, Closure $do): void
    {
        try {
            $do();
        } catch (MarketException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());
            $this->assertSame([$reason, $field], [$e->reason, $e->field]);

            return;
        }

        $this->fail('Nothing was refused: '.$reason);
    }
}
