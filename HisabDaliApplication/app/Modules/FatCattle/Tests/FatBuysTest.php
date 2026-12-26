<?php

namespace App\Modules\FatCattle\Tests;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\FatCattle\Models\FatBuy;
use App\Modules\FatCattle\Models\FatLot;
use App\Modules\FatCattle\Support\FatBuys;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCosts\Support\LabourShares;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M59.01 Buying: every animal carries its price and its part of the costs of the day, to the paisa. Added by hand (batch 36). */
class FatBuysTest extends TestCase
{
    use FatSetup;
    use RefreshDatabase;

    /** @return array<string, int> by the short name of an account, of one animal */
    private function costs(LivestockUnit $u): array
    {
        return ['price' => $this->balance('5980', $u->asset_id), 'carriage' => $this->balance('5200', $u->asset_id), 'broker' => $this->balance('5290', $u->asset_id)];
    }

    public function test_costs_of_the_day_land_on_each_animal_to_the_paisa(): void
    {
        $cash = $this->balance('1010');
        // ৳1000.01 toll, ৳500.00 broker, ৳2999.99 carriage over three prices that do not divide.
        $buy = $this->haat([70000, 80000, 95000], ['toll_paisa' => 100001, 'broker_paisa' => 50000, 'transport_paisa' => 299999]);
        $units = $this->bought($buy);
        $this->assertCount(3, $units);
        $sum = ['price' => 0, 'carriage' => 0, 'broker' => 0];

        foreach ($units as $i => $u) {
            $price = [7000000, 8000000, 9500000][$i];
            $costs = $this->costs($u);
            $this->assertSame($price, $costs['price']);
            $part = fn (int $paisa) => intdiv($paisa * $price, 24500000);
            // The rest of the whole paisa stands at the first.
            $this->assertSame($i === 0 ? 100001 - intdiv(100001 * 8000000, 24500000) - intdiv(100001 * 9500000, 24500000) + 299999 - intdiv(299999 * 8000000, 24500000) - intdiv(299999 * 9500000, 24500000) : $part(100001) + $part(299999), $costs['carriage']);
            $sum = array_combine(array_keys($sum), array_map(fn ($a, $b) => $a + $b, $sum, $costs));
            $trade = FatBuys::trades([(string) $u->id])[(string) $u->id];
            $this->assertSame($costs['carriage'], $trade->toll_paisa + $trade->transport_paisa);
            $this->assertSame($costs['broker'], $trade->broker_paisa);
            $money = UnitMoney::of($this->business, null, '2026-12-22')['u-'.$u->id];
            $this->assertSame([$price, array_sum($costs)], [$money['bought'], $money['cost']]);
        }

        $this->assertSame(['price' => 24500000, 'carriage' => 400000, 'broker' => 50000], $sum);
        $this->assertSame($cash - 24500000 - 450000, $this->balance('1010'));
        $this->assertSame(['total' => 24950000, 'n' => 3, 'price' => 24500000, 'toll' => 100001, 'broker' => 50000, 'transport' => 299999, 'due' => 0], FatBuys::sums([(string) $buy->id])[(string) $buy->id]);
        $this->assertSame(3, Voucher::query()->where('voucher_type', 'livestock_purchase')->count());
        $this->booksStand();
    }

    public function test_sharing_alike_and_many_animals_never_lose_a_paisa(): void
    {
        foreach (['alike', 'price'] as $by) {
            foreach ([[1, 1, 1], [7000001, 1, 9999999], [100, 200, 300, 400, 500, 600, 700]] as $prices) {
                $out = FatBuys::share($prices, ['toll' => 100, 'broker' => 1, 'transport' => 99999], $by);
                $this->assertSame([100, 1, 99999], [array_sum($out['toll']), array_sum($out['broker']), array_sum($out['transport'])]);
                $this->assertGreaterThanOrEqual(0, min(array_merge(...array_values($out))));
            }
        }

        $units = $this->bought($this->haat([50000, 90000], ['transport_paisa' => 100001, 'shared' => 'alike']));
        $this->assertSame([50001, 50000], [$this->costs($units[0])['carriage'], $this->costs($units[1])['carriage']]);
        $this->booksStand();
    }

    public function test_paid_in_part_the_first_animals_are_paid_first_and_the_seller_is_made_once(): void
    {
        $buy = $this->haat([60000, 70000, 80000], ['pay' => 'part', 'paid_paisa' => 10000000, 'party_name' => 'করিম বেপারী', 'toll_paisa' => 30000]);
        $party = Party::query()->where('name', 'করিম বেপারী')->sole();
        $this->assertSame((string) $party->id, $buy->party_id);
        $this->assertSame(-11000000, $this->balance('2010'));
        $this->assertSame([6000000, 4000000, 0], array_map(fn (LivestockUnit $u) => (int) FatBuys::trades([(string) $u->id])[(string) $u->id]->voucher->paid_paisa, $this->bought($buy)));
        $this->assertSame(11000000, FatBuys::sums([(string) $buy->id])[(string) $buy->id]['due']);
        $this->assertSame('party', $this->fatRefusal(fn () => $this->haat([1000], ['pay' => 'due'])));
        $this->assertSame('paid', $this->fatRefusal(fn () => $this->haat([1000], ['pay' => 'part', 'paid_paisa' => 100001, 'party_name' => 'ক খ'])));
        $this->assertSame('price', $this->fatRefusal(fn () => $this->haat([['price_paisa' => 0]])));
        // Nothing of a refused form stays.
        $this->assertSame([3, 1], [LivestockUnit::query()->count(), FatBuy::query()->count()]);
        $this->booksStand();
    }

    public function test_the_same_form_twice_buys_once(): void
    {
        $key = (string) Str::uuid();
        $a = $this->haat([50000, 60000], ['form_key' => $key]);
        $b = $this->haat([50000, 60000], ['form_key' => $key]);
        $this->assertTrue($a->is($b));
        $this->assertSame([2, 2], [LivestockUnit::query()->count(), LivestockTrade::query()->count()]);
    }

    public function test_the_whole_purchase_goes_back_while_nothing_else_is_written(): void
    {
        $cash = $this->balance('1010');
        $buy = $this->haat([50000, 60000], ['toll_paisa' => 100000, 'broker_paisa' => 5000]);
        [$one, $two] = $this->bought($buy);
        $this->weigh($two, 200, '2026-12-15');
        $this->assertSame('busy', $this->fatRefusal(fn () => FatBuys::undo($buy, 'ভুল করে লেখা হয়েছে', (string) $this->user->id)));
        $this->assertSame(2, FatCattle::all($this->business)->count());
        $two->records()->where('kind', 'weight')->first()->forceFill(['cancelled_at' => now()])->save();
        FatBuys::undo($buy, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([$cash, 0, 0, 0], [$this->balance('1010'), $this->balance('5980'), $this->balance('5200'), $this->balance('5290')]);
        $this->assertSame(0, FatCattle::all($this->business)->count());
        $this->assertNotNull($buy->fresh()->undone_at);
        $this->assertSame(0, FatBuys::sums([(string) $buy->id])[(string) $buy->id]['total']);
        $this->assertSame('undone', $this->fatRefusal(fn () => FatBuys::undo($buy->fresh(), 'আবার বাতিল করছি', (string) $this->user->id)));
        // The name is free again.
        $this->haat([50000]);
        $this->booksStand();
    }

    public function test_the_money_of_one_animal_goes_back_on_its_own_and_the_sums_follow(): void
    {
        $buy = $this->haat([50000, 60000], ['toll_paisa' => 110000]);
        [$one] = $this->bought($buy);
        // From the general page of vouchers.
        Vouchers::reverse(FatBuys::trades([(string) $one->id])[(string) $one->id]->voucher, 'দাম ভুল লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame(['n' => 1, 'price' => 6000000, 'toll' => 60000], array_intersect_key(FatBuys::sums([(string) $buy->id])[(string) $buy->id], ['n' => 1, 'price' => 1, 'toll' => 1]));
        $this->assertSame(0, $this->costs($one)['price']);
        $this->clean($this->get(route('panel.fat_buys.show', $buy)))->assertSee(__('fat_buys.no_price'));
        FatBuys::undo($buy, 'সব ভুল লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([0, 0], [$this->balance('5980'), $this->balance('5200')]);
        $this->booksStand();
    }

    public function test_an_animal_that_was_there_costs_what_it_had_cost_without_touching_the_cash(): void
    {
        $cash = $this->balance('1010');
        $u = $this->bull('পুরান', ['price_paisa' => 8000000, 'price_words' => 'প্রায় ৮০ হাজার']);
        $this->assertSame([$cash, 8000000, -8000000], [$this->balance('1010'), $this->balance('5980', $u->asset_id), $this->balance('3030')]);
        $this->clean($this->get(route('panel.livestock_books.trades.show', LivestockTrade::query()->sole())))->assertSee(__('livestock_books.fields.before'));
        // Costs of today do not go with it.
        $this->assertSame('before_charges', $this->refusal(fn () => Trades::write($this->business, $this->bull('আরেক'), ['form_key' => (string) Str::uuid(), 'kind' => 'buy', 'what' => 'heads', 'done_on' => '2026-12-20', 'lines' => [['amount_paisa' => 100]], 'pay' => 'before', 'toll_paisa' => 5], (string) $this->user->id)));
        // Only a price in words: nothing in the books.
        $this->bull('কথার', ['price_words' => 'মনে নেই']);
        $this->assertSame(8000000, $this->balance('5980'));
        $this->booksStand();
    }

    public function test_a_sale_carries_toll_and_broker_too(): void
    {
        $u = $this->bull();
        $cash = $this->balance('1010');
        $this->trade('sale', $u, ['amount_paisa' => 15000000], ['toll_paisa' => 50000, 'broker_paisa' => 20000, 'transport_paisa' => 30000]);
        $this->assertSame([80000, 20000, $cash + 14900000], [$this->balance('5200', $u->asset_id), $this->balance('5290', $u->asset_id), $this->balance('1010')]);
        $this->booksStand();
    }

    public function test_the_form_in_bangla_digits_buys_two_animals_into_a_new_lot(): void
    {
        $this->clean($this->get(route('panel.fat_buys.create')));
        $post = ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-20', 'place' => 'haat', 'place_name' => 'আফতাবনগর', 'lot_name' => 'ঈদের ব্যাচ', 'pay' => 'part', 'paid' => '১,০০,০০০', 'party_name' => 'হাশেম', 'payment_account_id' => $this->account('1010'),
            'toll' => '৩০০০', 'broker' => '', 'transport' => '২৫০০.৫০', 'shared' => 'price', 'unit' => 'inch', 'rows' => [
                0 => ['name' => 'কালু', 'kind' => 'cow', 'sort' => 'bull', 'price' => '৭৫,০০০', 'kg' => '', 'girth' => '৬০', 'length' => '৪৮', 'colour' => 'কালো', 'age_months' => '১৮'],
                1 => ['name' => '', 'kind' => 'goat', 'sort' => 'ox', 'price' => '৫০০০০', 'kg' => '২২.৫', 'how' => 'scale'],
                // An empty row of the form.
                2 => ['name' => '', 'kind' => 'cow', 'sort' => 'bull', 'price' => '', 'kg' => ''],
            ]];
        $this->post(route('panel.fat_buys.store'), $post)->assertSessionHasNoErrors()->assertRedirect(route('panel.fat_buys.show', FatBuy::query()->sole()));
        [$cow, $goat] = $this->bought(FatBuy::query()->sole());
        $this->assertSame(['কালু', 'bull', 261.8, 'tape', 60.0, 48.0], [$cow->asset->name, FatCattle::sort($cow), $cow->fat->bought_kg, $cow->fat->bought_how, $cow->fat->girth_in, $cow->fat->length_in]);
        $this->assertSame(['ছাগল ১', 'ox', 22.5, 'scale'], [$goat->asset->name, FatCattle::sort($goat), $goat->fat->bought_kg, $goat->fat->bought_how]);
        $this->assertSame('ঈদের ব্যাচ', FatLot::query()->sole()->name);
        $this->assertSame((string) FatLot::query()->sole()->id, $goat->fat->fat_lot_id);
        $this->assertSame([12500000, 550050, -2500000], [$this->balance('5980'), $this->balance('5200'), $this->balance('2010')]);
        $this->clean($this->get(route('panel.fat_buys.show', FatBuy::query()->sole())))->assertSee('কালু')->assertSee('৳৭৫,০০০');
        $this->clean($this->get(route('panel.fat_buys.index')))->assertSee('হাশেম');
        $this->clean($this->get(route('panel.fat_buys.print')))->assertSee('আফতাবনগর');
        $this->assertStringContainsString('spreadsheet', (string) $this->get(route('panel.fat_buys.export'))->assertOk()->headers->get('content-type'));
        $this->language('en');
        foreach (['panel.fat_buys.index', 'panel.fat_buys.create'] as $page) {
            $this->clean($this->get(route($page)));
        }
    }

    public function test_the_form_refuses_what_cannot_be(): void
    {
        $row = ['name' => 'এক', 'kind' => 'cow', 'sort' => 'bull', 'price' => '100'];
        $post = fn (array $rows, array $more = []) => $this->from(route('panel.fat_buys.create'))->post(route('panel.fat_buys.store'), $more + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-20', 'place' => 'haat', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'rows' => $rows]);
        $post([])->assertSessionHasErrors('rows');
        $post([['price' => ''] + $row])->assertSessionHasErrors('rows.0.price');
        $post([$row, $row])->assertSessionHasErrors('rows.1.name');
        $post([['girth' => '60'] + $row])->assertSessionHasErrors('rows.0.length');
        $post([['kind' => 'goat', 'girth' => '30', 'length' => '25'] + $row])->assertSessionHasErrors('rows.0.kg');
        $post([$row], ['done_on' => '2026-12-23'])->assertSessionHasErrors('done_on');
        $post([$row], ['pay' => 'due', 'toll' => '50', 'payment_account_id' => '', 'party_name' => 'কেউ'])->assertSessionHasErrors('payment_account_id');
        $post([$row], ['pay' => 'due'])->assertSessionHasErrors('party_id');
        $this->bull('এক');
        // A name that is on the farm: the message stands at its row, and the page opens with it.
        $post([['name' => 'দুই'] + $row, $row])->assertSessionHasErrors('rows.1.name');
        $this->clean($this->get(route('panel.fat_buys.create')));
        $this->assertSame([1, 0], [LivestockUnit::query()->count(), FatBuy::query()->count()]);
    }

    public function test_others_and_helpers_do_not_see_or_buy(): void
    {
        $buy = $this->haat([50000]);
        $this->only(['agri.livestock.unit.view', 'agri.livestock.unit.manage']);
        $this->get(route('panel.fat_buys.index'))->assertForbidden();
        $this->get(route('panel.fat_buys.show', $buy))->assertForbidden();
        $this->post(route('panel.fat_buys.store'), [])->assertForbidden();
        $this->only(['agri.livestock.profit.view']);
        $this->clean($this->get(route('panel.fat_buys.show', $buy)))->assertDontSee(__('fat_buys.undo'));
        $this->get(route('panel.fat_buys.create'))->assertForbidden();
        $this->post(route('panel.fat_buys.undo', $buy), ['reason' => 'ভুল লেখা'])->assertForbidden();
        // Another farm.
        $this->signInOwner('cattle');
        DB::table('business_modules')->updateOrInsert(['business_id' => Business::query()->latest('created_at')->value('id'), 'module' => 'M59'], ['id' => (string) Str::uuid(), 'enabled' => true]);
        $this->freshAccess();
        $this->get(route('panel.fat_buys.show', $buy))->assertNotFound();
    }

    /** Every entry balances. */
    private function booksStand(): void
    {
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->business->id)->selectRaw('sum(debit) - sum(credit) as net')->value('net'));
    }

    public function test_a_purchase_with_dung_sold_or_a_wage_on_its_animals_does_not_go_back(): void
    {
        $by = (string) $this->user->id;
        $undo = fn (FatBuy $buy) => $this->fatRefusal(fn () => FatBuys::undo($buy, 'ভুল করে লেখা হয়েছে', $by));
        $buy = $this->haat([50000, 60000]);
        [$one] = $this->bought($buy);
        // Dung sold in its name: money that came for something else.
        $dung = $this->trade('sale', $one, ['qty' => '10', 'amount_paisa' => 9000], ['what' => 'dung']);
        $this->assertSame(['busy', -9000], [$undo($buy), $this->balance('4986')]);
        Trades::undo($dung, 'ভুল করে লেখা হয়েছে', $by);
        // A wage shared over the animals would stay on animals that are not there.
        $wage = LabourShares::write($this->business, ['form_key' => (string) Str::uuid(), 'account_id' => $this->account('5140'), 'amount_paisa' => 70001, 'from' => '2026-12-10', 'to' => '2026-12-20', 'done_on' => '2026-12-20', 'payment_account_id' => $this->account('1010')], $by);
        $this->assertSame(['busy', 2], [$undo($buy), FatBuys::busy($buy)->count()]);
        Vouchers::reverse($wage, 'ভুল মাসের বেতন', $by);
        $this->assertSame([null, 0, 0], [$undo($buy), $this->balance('5980'), $this->balance('5140')]);
        $this->booksStand();
    }
}
