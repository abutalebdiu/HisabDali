<?php

namespace App\Modules\FatSales\Tests;

use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BuyerAdvances\Models\BuyerAdvance;
use App\Modules\BuyerAdvances\Support\Advances;
use App\Modules\BuyerAdvances\Support\BookingNews;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatSales\Database\Seeders\FatSalesDemo;
use App\Modules\FatSales\Models\FatSale;
use App\Modules\FatSales\Support\FatSales;
use App\Modules\FatSales\Support\FatSaleWords;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M59.04 Selling fattened animals: the sums, booking money, never twice, and back again. Added by hand (batch 36). */
class FatSaleTest extends TestCase
{
    use RefreshDatabase;
    use TradeSetup;

    protected function farmType(): string
    {
        return 'cattle';
    }

    private function bull(string $name): LivestockUnit
    {
        return FatCattle::add($this->business, ['form_key' => (string) Str::uuid(), 'kind' => 'cow', 'sort' => 'bull', 'name' => $name, 'got' => 'had', 'got_on' => '2026-12-01'], (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    private function book(array $data): BuyerAdvance
    {
        return Advances::take($this->business, $data + ['form_key' => (string) Str::uuid(), 'party_name' => 'জাহিদ', 'taken_on' => '2026-12-20', 'amount_paisa' => 2000000, 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
    }

    /** @param array<string, string> $prices unit id => taka @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $prices, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'rows' => array_map(fn (string $p) => ['price' => $p, 'kg' => ''], $prices), 'place' => 'haat', 'place_words' => 'গাবতলী', 'party_name' => 'সেলিম', 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
    }

    public function test_two_animals_to_one_buyer_with_bangla_digits_and_costs(): void
    {
        [$a, $b] = [$this->bull('রাজা'), $this->bull('বাদশা')];
        $form = $this->form([$a->id => '১,২০,০০০', $b->id => '৮০,০০০'], ['toll' => '১০০০.০১', 'transport' => '২,০০০', 'pay' => 'part', 'paid' => '১,৫০,০০০', 'keep_until' => '2027-05-16', 'keep_words' => 'খাবার আমরা দেব']);
        $form['rows'][$a->id]['kg'] = '৩০০';
        $this->post(route('panel.fat_sales.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.fat_sales.show', $form['form_key']));
        $this->post(route('panel.fat_sales.store'), $form)->assertSessionHasNoErrors();
        $sales = FatSales::of($this->business, $form['form_key']);
        $this->assertSame([2, 2, 1], [$sales->count(), LivestockTrade::query()->count(), Party::query()->where('name', 'সেলিম')->count()]);
        $this->assertSame(['price' => 20000000, 'advance' => 0, 'paid' => 15000000, 'due' => 5000000, 'toll' => 100001, 'broker' => 0, 'transport' => 200000, 'costs' => 300001], FatSaleWords::sums($sales));
        // The first animal is paid first, the costs go by price, and each stands on its animal in the books.
        $this->assertSame([12000000, 3000000], $sales->map(fn (FatSale $s) => (int) $s->trade->voucher->paid_paisa)->all());
        $this->assertSame([-12000000, -8000000], [$this->balance('4985', $a->asset_id), $this->balance('4985', $b->asset_id)]);
        $this->assertSame([5000000, 300001], [$this->balance('1100'), $this->balance('5200')]);
        $this->assertStringContainsString('৳', FatSaleWords::kilos($sales[0]));
        $this->assertFalse($a->fresh('asset')->asset->isActive());

        $this->get(route('panel.fat_sales.show', $form['form_key']))->assertOk()->assertSee('খাবার আমরা দেব');
        $this->get(route('panel.fat_sales.index'))->assertOk()->assertSee('বিক্রি হয়েছে, এখনো খামারে');
        $this->get(route('panel.fat_cattle.show', $a))->assertOk()->assertSee('সেলিম');
        $this->post(route('panel.fat_sales.hand', $sales[0]), ['handed_on' => '২০২৬-১২-২১'])->assertSessionHasErrors('handed_on');
        $this->post(route('panel.fat_sales.hand', $sales[0]), ['handed_on' => '২০২৬-১২-২২'])->assertSessionHasNoErrors();
        $this->assertFalse($sales[0]->refresh()->stays());
    }

    public function test_an_animal_is_never_sold_twice(): void
    {
        $a = $this->bull('রাজা');
        $this->post(route('panel.fat_sales.store'), $this->form([$a->id => '100000']))->assertSessionHasNoErrors();
        $this->post(route('panel.fat_sales.store'), $this->form([$a->id => '100000'], ['party_name' => 'অন্য জন']))->assertSessionHas('error');
        $this->post(route('panel.fat_sales.store'), $this->form([$this->bull('দুই')->id => '50000', $a->id => '100000']))->assertSessionHas('error');
        // Nothing of the refused form stays, not even its first animal.
        $this->assertSame([1, 1, -10000000], [LivestockTrade::query()->count(), FatSale::query()->count(), $this->balance('4985')]);
        $this->post(route('panel.fat_sales.store'), $this->form([]))->assertSessionHasErrors('rows');
        $this->post(route('panel.fat_sales.store'), $this->form([$this->bull('তিন')->id => '50000'], ['pay' => 'due', 'party_name' => '']))->assertSessionHasErrors('party_id');
    }

    public function test_booking_money_is_no_income_and_is_taken_off_by_itself(): void
    {
        $a = $this->bull('রাজা');
        $booking = $this->book(['unit_id' => $a->id, 'agreed_paisa' => 10000000]);
        $party = (string) $booking->party_id;
        // It stands on the account of the buyer, below zero; nothing is income.
        $this->assertSame([-2000000, 2000000, 0], [$this->balance('1100'), $this->balance('1010'), $this->income()]);

        $form = $this->form([$a->id => '100000'], ['party_id' => $party, 'party_name' => '']);
        $this->get(route('panel.fat_sales.create', ['animal' => $a->id]))->assertOk()->assertSee('value="১', false)->assertSee('বায়না দিয়েছেন জাহিদ');
        $this->post(route('panel.fat_sales.store'), $form)->assertSessionHasNoErrors();
        // 1,00,000 less 20,000: only 80,000 came now, and nobody owes anything.
        $this->assertSame([0, 10000000, -10000000], [$this->balance('1100'), $this->balance('1010'), $this->income()]);
        $booking->refresh();
        $this->assertSame([BuyerAdvance::USED, 0, null], [$booking->state, Advances::left($booking), Advances::unsettled($booking)]);
        $sums = FatSaleWords::sums(FatSales::of($this->business, $form['form_key']));
        $this->assertSame([2000000, 8000000, 0], [$sums['advance'], $sums['paid'], $sums['due']]);

        // The money of a booking that was used cannot be taken back under the sale.
        $collection = Voucher::query()->where('voucher_type', 'collection')->sole();

        try {
            Vouchers::reverse($collection, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
            $this->fail();
        } catch (VoucherException $e) {
            $this->assertSame(__('buyer_advances.errors.used_already'), $e->getMessage());
        }

        // The sale goes back from its own voucher page: the booking stands again, whole.
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'livestock_sale')->sole(), 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $booking->refresh();
        $this->assertSame([BuyerAdvance::OPEN, 2000000, -2000000, 0], [$booking->state, Advances::left($booking), $this->balance('1100'), $this->income()]);
        $this->assertTrue($a->fresh('asset')->asset->isActive());

        // And it can be sold again, to the same buyer.
        $this->post(route('panel.fat_sales.store'), $this->form([$a->id => '90000'], ['party_id' => $party, 'party_name' => '', 'pay' => 'due']))->assertSessionHasNoErrors();
        $this->assertSame(7000000, $this->balance('1100'));
    }

    public function test_a_booked_animal_goes_to_somebody_else_only_with_a_tick(): void
    {
        $a = $this->bull('রাজা');
        $booking = $this->book(['unit_id' => $a->id]);
        $this->post(route('panel.fat_sales.store'), $this->form([$a->id => '100000']))->assertSessionHasErrors('booked_ok');
        // The common page of the engine does not sell it at all.
        $this->assertSame('booked', $this->refusal(fn () => $this->trade('sale', $a, ['amount_paisa' => 9000000], ['party_name' => 'সেলিম'])));
        $this->assertSame(0, LivestockTrade::query()->count());
        $this->post(route('panel.fat_sales.store'), $this->form([$a->id => '100000'], ['booked_ok' => '1']))->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame([BuyerAdvance::OPEN, 'gone', 2000000], [$booking->state, Advances::unsettled($booking), Advances::left($booking)]);
        $this->get(route('panel.buyer_advances.index'))->assertOk()->assertSee(__('buyer_advances.to_settle'));

        $settle = ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'back' => '২০,০০০', 'rest' => 'later', 'payment_account_id' => $this->account('1010')];
        $this->post(route('panel.buyer_advances.settle', $booking), $settle)->assertSessionHasNoErrors();
        $this->assertSame([0, BuyerAdvance::CALLED_OFF], [Advances::left($booking->refresh()), $booking->state]);
        $this->assertSame(0, $this->balance('1100'));
    }

    public function test_money_for_no_animal_serves_the_animals_he_takes(): void
    {
        [$a, $b] = [$this->bull('রাজা'), $this->bull('বাদশা')];
        $booking = $this->book(['amount_paisa' => 5000000]);
        $form = $this->form([$a->id => '30000', $b->id => '40000'], ['party_id' => $booking->party_id, 'party_name' => '', 'pay' => 'part', 'paid' => '5000']);
        $this->post(route('panel.fat_sales.store'), ['paid' => '30000', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('paid');
        $this->post(route('panel.fat_sales.store'), $form)->assertSessionHasNoErrors();
        $sales = FatSales::of($this->business, $form['form_key']);
        $this->assertSame([3000000, 2000000], array_map(fn ($s) => FatSales::used(collect([$s]))[(string) $s->livestock_trade_id], $sales->all()));
        $this->assertSame([1500000, 0, BuyerAdvance::USED], [$this->balance('1100'), Advances::left($booking->refresh()), $booking->state]);

        // One undo takes both animals and the money back.
        $this->post(route('panel.fat_sales.undo', $form['form_key']), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame([-5000000, 5000000, BuyerAdvance::OPEN, 0], [$this->balance('1100'), Advances::left($booking->refresh()), $booking->state, $this->balance('4985')]);
        $this->assertTrue($b->fresh('asset')->asset->isActive());
        $this->post(route('panel.fat_sales.undo', $form['form_key']), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasErrors('reason');
    }

    public function test_days_after_a_medicine_stop_the_sale(): void
    {
        $a = $this->bull('রাজা');
        $this->record($a, 'treatment', ['name' => 'নমুনা ওষুধ', 'wait' => ['meat' => 10], 'wait_meat' => 10]);
        $this->assertNotSame([], Records::waitingMany([(string) $a->id]));
        $this->get(route('panel.fat_sales.create'))->assertOk()->assertSee('অপেক্ষার দিন চলছে');
        $this->post(route('panel.fat_sales.store'), $this->form([$a->id => '100000']))->assertSessionHasErrors('wait_ok');
        $this->post(route('panel.fat_sales.store'), $this->form([$a->id => '100000'], ['wait_ok' => '1', 'wait_reason' => 'ক্রেতা জেনে নিয়েছেন']))->assertSessionHasNoErrors();
    }

    public function test_every_page_in_both_languages_other_farms_and_the_ad(): void
    {
        $a = $this->bull('Raja');
        $b = $this->bull('Badsha');
        $booking = $this->book(['unit_id' => $b->id, 'party_name' => 'Zahid', 'agreed_paisa' => 10000000, 'take_on' => '2026-12-23']);
        $booking->party->forceFill(['mobile' => '+8801712345678'])->save();
        $form = $this->form([$a->id => '100000'], ['party_name' => 'Selim', 'place_words' => 'Gabtoli', 'keep_until' => '2027-01-01', 'pay' => 'due']);
        $this->post(route('panel.fat_sales.store'), $form)->assertSessionHasNoErrors();

        foreach (['bn', 'en'] as $locale) {
            $this->user->forceFill(['locale' => $locale])->save();
            $this->withSession(['locale' => $locale]);

            foreach ([route('panel.fat_sales.index'), route('panel.fat_sales.create'), route('panel.fat_sales.create', ['animal' => $b->id]), route('panel.fat_sales.show', $form['form_key']), route('panel.fat_sales.receipt', $form['form_key']), route('panel.buyer_advances.index'), route('panel.buyer_advances.index', ['show' => 'done']), route('panel.buyer_advances.create', ['animal' => $b->id]), route('panel.buyer_advances.show', $booking), route('panel.buyer_advances.edit', $booking), route('panel.fat_cattle.show', $a), route('panel.fat_cattle.show', $b)] as $page) {
                $html = $this->get($page)->assertOk()->assertDontSee('1712345678')->getContent();
                $this->assertDoesNotMatchRegularExpression('/(fat_sales|buyer_advances)\.[a-z_]+/', preg_replace('#(route|href|action|src|name)="[^"]*"#', '', $html), $locale.' '.$page);
            }
        }

        foreach (['csv', 'pdf'] as $format) {
            $this->get(route('panel.fat_sales.index', ['export' => $format]))->assertOk();
        }

        // The button opens the ad form with a category and a title; nothing is posted.
        $this->get(route('panel.fat_cattle.show', $b))->assertSee('category=cows', false);

        [, $other] = $this->owner('cattle');
        $this->livestockOn($other);
        $this->freshAccess();
        $this->get(route('panel.fat_sales.index'))->assertOk()->assertDontSee('Selim');
        $this->get(route('panel.fat_sales.show', $form['form_key']))->assertNotFound();
        $this->post(route('panel.fat_sales.undo', $form['form_key']), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertNotFound();
        $this->post(route('panel.fat_sales.hand', FatSale::withoutGlobalScope('business')->first()), ['handed_on' => '2026-12-22'])->assertNotFound();
        $this->get(route('panel.buyer_advances.show', $booking))->assertNotFound();
        $this->post(route('panel.buyer_advances.settle', $booking), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'rest' => 'later'])->assertNotFound();
        $this->post(route('panel.fat_sales.store'), $this->form([$b->id => '5'], ['pay' => 'due', 'payment_account_id' => '']))->assertNotFound();
    }

    public function test_the_notice_the_day_before_and_the_demo(): void
    {
        foreach (['এক', 'দুই', 'তিন'] as $name) {
            $this->bull($name);
        }

        FatSalesDemo::fill($this->business, (string) $this->user->id);
        FatSalesDemo::fill($this->business, (string) $this->user->id);
        $this->assertSame([1, 1], [FatSale::query()->count(), BuyerAdvance::query()->count()]);
        $this->assertSame(0, BookingNews::run());
        $this->clockAt('2027-01-10 18:10');
        BookingNews::run();
        BookingNews::run();
        $told = DB::table('notifications')->where('type', 'cattle.booking')->where('channel', 'in_app')->get();
        $this->assertCount(1, $told);
        $this->assertStringNotContainsString('জাহিদ', $told[0]->body.$told[0]->payload);
    }

    private function income(): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', 'income')->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as net')->value('net');
    }

    public function test_a_helper_without_the_money_key_sees_no_price(): void
    {
        [$a, $b] = [$this->bull('রাজা'), $this->bull('বাদশা')];
        $this->book(['unit_id' => $b->id]);
        $form = $this->form([$a->id => '123456']);
        $this->post(route('panel.fat_sales.store'), $form)->assertSessionHasNoErrors();
        $this->helperOf(['agri.livestock.unit.view', 'agri.livestock.record.create']);
        $this->get(route('panel.fat_cattle.show', $a))->assertOk()->assertDontSee('১,২৩,৪৫৬')->assertDontSee('সেলিম');
        $this->get(route('panel.fat_cattle.show', $b))->assertOk()->assertSee(__('buyer_advances.is_booked'))->assertDontSee('জাহিদ');

        foreach (['fat_sales.index' => [], 'fat_sales.create' => [], 'fat_sales.show' => [$form['form_key']], 'fat_sales.receipt' => [$form['form_key']], 'buyer_advances.index' => []] as $page => $with) {
            $this->get(route('panel.'.$page, $with))->assertForbidden();
        }

        // Who sells may not take a sale back without that right.
        $this->helperOf(['agri.livestock.unit.view', 'agri.livestock.money.create', 'agri.livestock.record.create']);
        $this->get(route('panel.fat_sales.show', $form['form_key']))->assertOk()->assertDontSee(__('fat_sales.undo'));
        $this->post(route('panel.fat_sales.undo', $form['form_key']), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertForbidden();
    }

    /** Another login of the business with these rights only. @param list<string> $keys */
    private function helperOf(array $keys): void
    {
        $role = new Role(['name_bn' => 'সহকারী '.count($keys), 'name_en' => 'Helper '.count($keys)]);
        $role->forceFill(['business_id' => $this->business->getKey()])->save();
        $role->syncPermissions(['core.business.profile.view', ...$keys]);
        $user = User::factory()->create();
        (new Membership(['name' => $user->name, 'mobile' => $user->mobile, 'role_id' => $role->getKey()]))->forceFill(['business_id' => $this->business->getKey(), 'user_id' => $user->getKey(), 'status' => Membership::ACTIVE, 'joined_at' => now()])->save();
        $this->asMember($user, $this->business);
    }
}
