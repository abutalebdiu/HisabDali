<?php

namespace App\Modules\ColdRents\Tests;

use App\Models\Voucher;
use App\Modules\ColdLots\Support\LotDesk;
use App\Modules\ColdLots\Tests\ColdSetup;
use App\Modules\ColdOuts\Support\OutDesk;
use App\Modules\ColdRents\Models\ColdBill;
use App\Modules\ColdRents\Models\ColdRentLine;
use App\Modules\ColdRents\Support\RentBook;
use App\Modules\ColdRents\Support\Rents;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\ColdRooms\Support\Seasons;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M61.03 A sack pays its rent once, money before the bill is no income, and the sums are those of the ledger. Added by hand (batch 37). */
class ColdRentTest extends TestCase
{
    use ColdSetup;
    use RefreshDatabase;

    private function season(?string $party = null): array
    {
        return Rents::season($this->business, $this->season, (string) Str::uuid(), '2026-12-22', (string) $this->user->id, $party);
    }

    private function advance(string $party, int $taka): Voucher
    {
        return Rents::advance($this->business, $party, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-10', 'amount_paisa' => $taka * 100, 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
    }

    public function test_rent_is_income_once_at_going_out_and_the_season_takes_the_rest(): void
    {
        $lot = $this->lot('Malek', 100);
        $this->assertSame([28000, 0, 0], [$lot->rent_paisa, $this->income(), $this->net('1010')]);
        $out = $this->letGo($lot, 40);
        $bill = $out->bills()->first();
        $this->assertSame([60, 11200, 11200, 0], [$this->left($lot), $this->income(), $this->net('1010'), $this->net('1100', (string) $lot->party_id)]);
        $this->assertSame([40, 'out'], [$bill->sacks, $bill->kind]);

        // The season: 60 that lie there, one sale; a second press finds nothing.
        $this->assertSame(['bills' => 1, 'more' => false, 'refused' => []], $this->season());
        $this->assertSame([28000, 16800], [$this->income(), $this->net('1100', (string) $lot->party_id)]);
        $this->assertSame(0, $this->season()['bills']);

        // Billed sacks go out without a new bill, but the rent is asked for first.
        $this->refused('owed_first', fn () => $this->letGo($lot, 60, ['pay_all' => false]));
        $last = $this->letGo($lot, 60, ['pay_all' => false, 'paid_paisa' => 1000000, 'owed_ok' => true, 'owed_word' => 'Pays after the market day']);
        $this->assertSame([0, 0, 28000, 6800, 'Pays after the market day'], [$last->bills()->count(), $this->left($lot), $this->income(), $this->net('1100', (string) $lot->party_id), $last->owed_word]);
        $row = RentBook::farmers($this->business, $this->season)[0];
        $this->assertSame([100, 100, 0, 100, 2800000, 2120000, 680000], [$row['in'], $row['out'], $row['left'], $row['billed_sacks'], $row['billed'], $row['paid'], $row['owed']]);
    }

    public function test_the_same_form_twice_and_the_index_behind_it(): void
    {
        $lot = $this->lot('Malek', 10);
        $form = ['form_key' => (string) Str::uuid()];
        $this->assertTrue($this->letGo($lot, 4, $form)->is($this->letGo($lot, 4, $form)));
        $this->assertSame([6, 1120], [$this->left($lot), $this->income()]);
        $line = ColdRentLine::query()->firstOrFail();
        $this->expectException(QueryException::class);
        DB::table('cold_rent_lines')->insert(['id' => (string) Str::uuid(), 'business_id' => $line->business_id, 'bill_id' => $line->bill_id, 'lot_id' => $line->lot_id, 'part' => $line->part, 'sacks' => 1, 'rent_paisa' => 28000, 'stands' => true]);
    }

    public function test_money_paid_ahead_is_no_income_and_the_bill_takes_it_by_itself(): void
    {
        $lot = $this->lot('Zarina', 50);
        $party = (string) $lot->party_id;
        $this->advance($party, 5000);
        $this->assertSame([0, -5000, 500000], [$this->income(), $this->net('1100', $party), Rents::free($this->business, $party)]);

        // 10 sacks = 2,800: all from what was paid ahead; "all of it" takes no more money.
        $this->letGo($lot, 10);
        $this->assertSame([2800, -2200, 220000, 5000], [$this->income(), $this->net('1100', $party), Rents::free($this->business, $party), $this->net('1010')]);
        // 20 more = 5,600: 2,200 ahead, 3,400 now.
        $out = $this->letGo($lot, 20);
        $this->assertSame([8400, 0, 0, 8400], [$this->income(), $this->net('1100', $party), Rents::free($this->business, $party), $this->net('1010')]);

        // Taken back: the sacks, the bill and the money of the bill; what was ahead is ahead again.
        OutDesk::undo($this->business, $out, 'Wrong slip', (string) $this->user->id);
        $this->assertSame([40, 2800, 220000, 5000], [$this->left($lot), $this->income(), Rents::free($this->business, $party), $this->net('1010')]);
        $this->refused('out_undone', fn () => OutDesk::undo($this->business, $out, 'Once more', (string) $this->user->id));

        // Given back; the collection behind it can then not be reversed, the giving back can.
        $this->assertSame(220000, Rents::giveBack($this->business, $party, ['day' => '2026-12-22', 'payment_account_id' => $this->account('1010')], (string) $this->user->id));
        $this->assertSame([0, 0, 2800], [$this->net('1100', $party), Rents::free($this->business, $party), $this->net('1010')]);
        $this->refused('no_advance', fn () => Rents::giveBack($this->business, $party, ['day' => '2026-12-22', 'payment_account_id' => $this->account('1010')], (string) $this->user->id));
        $paid = Rents::money($this->business, $party)->firstOrFail();

        try {
            Vouchers::reverse($paid, 'Written wrongly', (string) $this->user->id);
            $this->fail('The collection was given back already.');
        } catch (VoucherException) {
        }

        Vouchers::reverse(Voucher::query()->where('voucher_type', 'advance_back')->firstOrFail(), 'Written wrongly', (string) $this->user->id);
        $this->assertSame(220000, Rents::free($this->business, $party));
    }

    public function test_a_bill_undone_on_the_common_page_frees_its_sacks(): void
    {
        $lot = $this->lot('Subol', 30);
        $this->season();
        $bill = ColdBill::query()->firstOrFail();
        $this->refused('lot_billed', fn () => LotDesk::undo($this->business, $lot, 'Wrong', (string) $this->user->id));
        Vouchers::reverse($bill->voucher, 'Wrong rent', (string) $this->user->id);
        $this->assertFalse($bill->refresh()->stands());
        $this->assertSame([0, 0, [(string) $lot->id => 30]], [$this->income(), $this->net('1100'), RentBook::unbilled([$lot])]);
        // The rent can be changed again, and the next bill counts from there.
        LotDesk::change($this->business, $lot, ['rent_paisa' => 25000]);
        $this->assertSame(1, $this->season()['bills']);
        $this->assertSame(7500, $this->income());
        $this->refused('rent_billed', fn () => LotDesk::change($this->business, $lot, ['rent_paisa' => 20000]));
    }

    public function test_a_let_off_lowers_the_bill_and_too_much_money_is_refused(): void
    {
        $lot = $this->lot('Malek', 20);
        $this->letGo($lot, 10, ['discount_paisa' => 30000]);
        $this->assertSame([2500, 2500], [$this->income(), $this->net('1010')]);
        $this->refused('paid_over', fn () => $this->letGo($lot, 10, ['pay_all' => false, 'paid_paisa' => 300000]));
        $this->assertSame([10, 2500], [$this->left($lot), $this->income()]);

        // More than these sacks pays earlier rent.
        $this->letGo($lot, 5, ['pay_all' => false, 'owed_ok' => true, 'owed_word' => 'Knows us well']);
        $this->assertSame(1400, $this->net('1100', (string) $lot->party_id));
        $this->letGo($lot, 5, ['pay_all' => false, 'paid_paisa' => 280000]);
        $this->assertSame([0, 5300, 5300], [$this->net('1100', (string) $lot->party_id), $this->income(), $this->net('1010')]);
    }

    public function test_who_may_not_bill_lets_sacks_go_unbilled_only_when_rent_first_is_off(): void
    {
        $lot = $this->lot('Malek', 20);
        $this->refused('ask_rent', fn () => $this->letGo($lot, 5, [], false));
        ColdSettings::save($this->business, ['rent_first' => 0]);
        $this->letGo($lot, 5, [], false);
        $this->assertSame([15, 0, 0], [$this->left($lot), $this->income(), ColdBill::query()->count()]);
        // Rent owed needs no word now.
        $this->letGo($lot, 5, ['pay_all' => false]);
        $this->assertSame([10, 1400], [$this->left($lot), $this->net('1100')]);
        // The season takes those that went unbilled and those that lie there.
        $this->season();
        $this->assertSame(5600, $this->income());
    }

    public function test_sacks_without_a_rent_are_told_and_spoilt_ones_not_billed(): void
    {
        $lot = $this->lot('Malek', 20, ['goods' => 'Carrots']);
        $this->assertNull($lot->rent_paisa);
        $this->refused('no_rate', fn () => $this->letGo($lot, 5));
        $this->assertSame([0, 20], [$this->season()['bills'], RentBook::farmers($this->business, $this->season)[0]['no_rate']]);
        // A rent written for the season afterwards counts for slips that had none.
        Seasons::rate($this->business, $this->season, ['goods' => ' carrots ', 'rent_paisa' => 10000], (string) $this->user->id);
        LotDesk::count($this->business, $lot, ['kind' => 'spoilt', 'room_id' => (string) $this->one->id, 'sacks' => 3, 'word' => 'Wet corner', 'counted_on' => '2026-12-20'], (string) $this->user->id);
        $this->assertSame([1, 1700], [$this->season()['bills'], $this->income()]);
    }

    public function test_the_season_and_the_rooms_come_to_the_sums_of_the_ledger(): void
    {
        $a = $this->lot('Malek', 100);
        $b = $this->lot((string) $a->party_id, 40, ['room_id' => (string) $this->two->id]);
        $c = $this->lot('Zarina', 60, ['room_id' => (string) $this->two->id]);
        LotDesk::move($this->business, $a, ['from_room_id' => (string) $this->one->id, 'to_room_id' => (string) $this->two->id, 'sacks' => 30, 'over' => true, 'moved_on' => '2026-12-05'], (string) $this->user->id);
        OutDesk::letGo($this->business, ['form_key' => (string) Str::uuid(), 'party_id' => (string) $a->party_id, 'sacks' => [(string) $a->id => 80, (string) $b->id => 10], 'out_on' => '2026-12-22', 'pay_all' => false, 'paid_paisa' => 1000100, 'discount_paisa' => 3333, 'owed_ok' => true, 'owed_word' => 'Next week', 'payment_account_id' => $this->account('1010')], (string) $this->user->id, true);
        $this->advance((string) $c->party_id, 1000);
        LotDesk::count($this->business, $c, ['kind' => 'less', 'room_id' => (string) $this->two->id, 'sacks' => 2, 'word' => 'Counted twice', 'counted_on' => '2026-12-21'], (string) $this->user->id);
        $this->season((string) $c->party_id);

        $farmers = RentBook::farmers($this->business, $this->season);
        $rooms = RentBook::rooms($this->business, $this->season);
        $sum = fn (array $rows, string $k) => (int) array_sum(array_column($rows, $k));
        $this->assertSame([200, 90, 2, 108], [$sum($farmers, 'in'), $sum($farmers, 'out'), $sum($farmers, 'off'), $sum($farmers, 'left')]);
        // Carried sacks count in both rooms, so in less out is what lies there.
        $this->assertSame([230, 120, 2, 108], [$sum($rooms, 'in'), $sum($rooms, 'out'), $sum($rooms, 'off'), $sum($rooms, 'left')]);

        foreach (['billed', 'paid', 'owed'] as $k) {
            $this->assertSame($sum($farmers, $k), $sum($rooms, $k), $k);
        }

        $ledger = fn (string $code) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
        $this->assertSame(90 * 28000 - 3333 + 58 * 28000, $sum($farmers, 'billed'));
        $this->assertSame($ledger('1100'), $sum($farmers, 'owed') - $sum($farmers, 'free'));
        $this->assertSame($ledger('1010'), $sum($farmers, 'paid') + $sum($farmers, 'free'));
        $this->assertSame(intdiv($sum($farmers, 'billed'), 100), $this->income());
    }

    public function test_the_bill_of_the_season_is_not_written_in_a_closed_month(): void
    {
        $this->lot('Subol', 30);
        $this->business->forceFill(['lock_date' => '2026-12-15'])->save();
        $done = Rents::season($this->business->refresh(), $this->season, (string) Str::uuid(), '2026-12-10', (string) $this->user->id);
        $this->assertSame([0, 1, 0, 0], [$done['bills'], count($done['refused']), ColdBill::query()->count(), $this->income()]);
        $this->assertSame(1, $this->season()['bills']);
    }

    public function test_the_receipt_holds_no_more_than_the_money_given_when_vat_comes_on_top(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->business->getKey(), 'name' => '15%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $this->business->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => false]] + (array) $this->business->settings])->save();
        $lot = $this->lot('Malek', 20);
        // Ten sacks at 280 are 2,800, and VAT comes to it; he gives 2,810.
        $this->letGo($lot, 10, ['pay_all' => false, 'paid_paisa' => 281000, 'owed_ok' => true, 'owed_word' => 'Brings the rest']);
        $bill = ColdBill::query()->firstOrFail()->voucher;
        $this->assertGreaterThan(281000, (int) $bill->total_paisa);
        $this->assertSame([2810, 281000], [$this->net('1010'), (int) $bill->paid_paisa]);
    }
}
