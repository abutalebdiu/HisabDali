<?php

namespace App\Modules\RentBills\Tests;

use App\Modules\Meters\Support\MeterException;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\Units;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentBills\Support\Proposal;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Support\Taking;
use App\Modules\RentCharges\Support\Charges;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\Tenants\Support\Tenancies;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.03, M55.04 The bill of a month, its charges and meters, and money laid over the bills. Added by hand (batch 34). */
class RentBillsTest extends TestCase
{
    use RefreshDatabase;
    use RentBillSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    public function test_a_bill_has_the_rent_and_the_charges_of_the_month(): void
    {
        Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => 'fixed', 'sum' => 500_00, 'from_month' => '2026-12'], $this->rentUserId);
        Charges::add($this->unit['A1'], ['kind' => 'gas', 'way' => 'self', 'from_month' => '2026-01'], $this->rentUserId);
        $p = $this->proposal('2026-12');
        $this->assertSame([12000_00, 12500_00, '2026-12-10', '2026-12-25', []], [$p['rent'], $p['total'], $p['due_on'], $p['day'], $p['needs']]);

        $bill = $this->billFor('2026-12');
        $this->assertSame(12500_00, $bill->paisa());
        $this->assertSame(['rent', 'water'], array_column($bill->content()['lines'], 'kind'));
        $this->assertSame(12500_00, RentBooks::due($this->tenancy));
        $this->refused('there', fn () => $this->billFor('2026-12'));
        $this->refused('month_later', fn () => $this->billFor('2027-01'));
        $this->refused('not_here', fn () => $this->billFor('2026-05'));
        // November had no water yet, and stands in the books in November.
        $november = $this->billFor('2026-11');
        $this->assertSame([12000_00, '2026-11-30'], [$november->paisa(), $november->voucher->voucher_date->toDateString()]);
        // Nothing of it can be read in the database or the change log.
        $this->assertStringNotContainsString('12000', (string) DB::table('rent_bills')->value('data_enc'));
        $this->assertStringNotContainsString('মালেকা', (string) DB::table('audit_logs')->where('event', 'like', 'home.rent.bill%')->pluck('summary')->implode(' '));
    }

    public function test_which_months_have_no_bill(): void
    {
        // Written here in December: what was before is in the start of the account.
        $this->assertSame(['2026-12'], RentBills::missing($this->tenancy, '2026-12-25'));
        $this->billFor('2026-10');
        $this->assertSame(['2026-11', '2026-12'], RentBills::missing($this->tenancy, '2026-12-25'));
        $this->billFor('2026-12');
        $this->assertSame(['2026-11'], RentBills::missing($this->tenancy, '2026-12-25'));
        Tenancies::leave($this->tenancy, '2026-11-20', null);
        $this->assertSame(['2026-11'], RentBills::missing($this->tenancy->fresh(), '2026-12-25'));
    }

    public function test_a_part_of_a_month_counts_by_days_and_no_agreement_asks_for_the_rent(): void
    {
        $new = Tenancies::moveIn($this->unit['A2'], ['name' => 'রফিক', 'from' => '2026-12-17'], $this->rentUserId);
        $p = $this->proposal('2026-12', $new);
        $this->assertSame([['agreement'], null], [$p['needs'], $p['rent']]);
        $this->agree($new, 9300_00, '2026-12-17');
        $p = $this->proposal('2026-12', $new);
        // 15 of 31 days, whole taka, and not to be paid before he came.
        $this->assertSame([15, 31, 9300_00, 4500_00, '2026-12-17'], [$p['days'], $p['of'], $p['rent'], $p['rent_part'], $p['due_on']]);
        $lines = Proposal::ready($p);
        $this->assertSame(['kind' => 'rent', 'paisa' => 4500_00, 'full' => 9300_00, 'days' => 15, 'of' => 31], $lines[0]);
        // The whole month after all: nothing is said of days.
        $this->assertSame([['kind' => 'rent', 'paisa' => 9300_00]], Proposal::filled($p, ['rent' => 9300_00, 'less' => 0, 'charge' => [], 'repair' => []]));
        // Lowered: a lower line, never a negative one.
        $this->assertSame([['kind' => 'rent', 'paisa' => 9000_00, 'full' => 9300_00]], Proposal::filled($p, ['rent' => 9300_00, 'less' => 300_00, 'charge' => [], 'repair' => []]));
        $this->refused('less_more', fn () => Proposal::filled($p, ['rent' => 300_00, 'less' => 300_00, 'charge' => [], 'repair' => []]));
    }

    public function test_a_sub_meter_is_charged_once_from_reading_to_reading(): void
    {
        $meter = Charges::meter($this->unit['A1'], 'power', ['name' => 'A1', 'unit_price' => '8.50', 'fixed_charge_paisa' => 40_00, 'vat_percent' => '5'], $this->rentUserId);
        Charges::add($this->unit['A1'], ['kind' => 'power', 'way' => 'meter', 'meter_id' => (string) $meter->getKey(), 'from_month' => '2026-11'], $this->rentUserId);
        $this->assertSame(['reading'], $this->proposal('2026-11')['needs']);
        MeterReadings::record($this->rent, $meter, ['reading_on' => '2026-11-02', 'reading_value' => 1000_000], $this->rentUserId);
        // The first one only says where it stood.
        $p = $this->proposal('2026-11');
        $this->assertSame([[], 'first', 12000_00], [$p['needs'], $p['lines'][0]['note'], $p['total']]);
        $this->billFor('2026-11');
        $this->assertSame(['reading'], $this->proposal('2026-12')['needs']);
        [$reading] = MeterReadings::record($this->rent, $meter, ['reading_on' => '2026-12-01', 'reading_value' => 1120_000], $this->rentUserId);
        $p = $this->proposal('2026-12');
        // 120 × 8.50 = 1020 + 40 = 1060 + 5% = 1113
        $this->assertSame([[], 1113_00, '120.000', '1000.000'], [$p['needs'], $p['lines'][0]['paisa'], $p['lines'][0]['units'], $p['lines'][0]['was']]);
        $bill = $this->billFor('2026-12');
        $this->assertSame([13113_00, [(string) $reading->getKey()]], [$bill->paisa(), $bill->readings]);
        // It stands on the bill: neither charged again nor removed.
        $this->assertSame(['reading'], $this->proposal('2026-12', null, RentBill::LAST)['needs']);
        $this->refused('reading_there', fn () => RentBills::make($this->tenancy, '2026-12', ['lines' => [['kind' => 'power', 'paisa' => 1, 'reading' => (string) $reading->getKey()]]], $this->rentUserId, RentBill::EXTRA));

        try {
            MeterReadings::delete($reading, $this->rentUserId);
            $this->fail('A reading on a bill was removed.');
        } catch (MeterException $e) {
            $this->assertSame('rent_charges.errors.reading_billed', $e->key);
        }

        RentBills::undo($bill, 'ভুল হয়েছে', $this->rentUserId);
        $this->assertSame(1113_00, $this->proposal('2026-12')['lines'][0]['paisa']);
        MeterReadings::delete($reading, $this->rentUserId);
    }

    public function test_a_shared_unit_parts_its_bills_and_the_parts_make_the_whole(): void
    {
        $room = Units::add($this->house, ['number' => 'রুম ৩', 'kind' => 'room', 'shared' => true], $this->rentUserId);
        $three = collect(['ক' => 2, 'খ' => 1, 'গ' => null])->map(fn (?int $people, string $name) => Tenancies::moveIn(RentUnit::query()->findOrFail($room->getKey()), ['name' => 'ভাড়াটিয়া '.$name, 'from' => '2026-12-01', 'people' => $people], $this->rentUserId));
        Charges::add($room, ['kind' => 'water', 'way' => 'fixed', 'sum' => 1000_00, 'split' => 'alike', 'from_month' => '2026-12'], $this->rentUserId);
        Charges::add($room, ['kind' => 'gas', 'way' => 'fixed', 'sum' => 1000_00, 'split' => 'people', 'from_month' => '2026-12'], $this->rentUserId);
        Charges::add($room, ['kind' => 'garbage', 'way' => 'fixed', 'sum' => 100_00, 'split' => 'each', 'from_month' => '2026-12'], $this->rentUserId);
        $parts = $three->map(fn ($t) => collect($this->proposal('2026-12', $t)['lines'])->pluck('paisa', 'kind')->all());
        $this->assertSame([1000_00, 1000_00, 300_00], [$parts->sum('water'), $parts->sum('gas'), $parts->sum('garbage')]);
        $this->assertSame([500_00, 250_00, 250_00], $parts->pluck('gas')->all());
    }

    public function test_a_new_sum_from_a_later_month_leaves_the_old_one(): void
    {
        $first = Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => 'fixed', 'sum' => 500_00, 'from_month' => '2026-10'], $this->rentUserId);
        Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => 'fixed', 'sum' => 600_00, 'from_month' => '2026-12'], $this->rentUserId);
        $this->assertSame('2026-11', $first->fresh()->until_month);
        $this->assertSame([500_00, 600_00], [$this->proposal('2026-11')['lines'][0]['paisa'], $this->proposal('2026-12')['lines'][0]['paisa']]);
        $this->refused('later', fn () => Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => 'fixed', 'sum' => 1_00, 'from_month' => '2026-11'], $this->rentUserId));
        $this->refused('sum', fn () => Charges::add($this->unit['A1'], ['kind' => 'gas', 'way' => 'fixed', 'sum' => 0, 'from_month' => '2026-11'], $this->rentUserId));
        $this->refused('meter_kind', fn () => Charges::add($this->unit['A1'], ['kind' => 'internet', 'way' => 'meter', 'from_month' => '2026-11'], $this->rentUserId));
        $this->assertNull($first->fresh()->meter_id);
    }

    public function test_money_pays_the_oldest_first_and_more_stands_as_paid_ahead(): void
    {
        RentEntries::start($this->tenancy, 0, 1000_00, ['day' => '2026-10-01'], $this->rentUserId);
        [$oct, $nov, $dec] = [$this->billFor('2026-10'), $this->billFor('2026-11'), $this->billFor('2026-12')];
        $account = RentBills::account($this->tenancy);
        $this->assertSame([37000_00, 1000_00, 3], [$account['due'], $account['before'], count($account['open'])]);

        $voucher = $this->pay(15000_00);
        $this->assertSame(['before', '2026-10', '2026-11'], $voucher->meta['for']);
        $open = RentBills::open($this->tenancy);
        $this->assertSame([['2026-11', 10000_00], ['2026-12', 12000_00]], array_map(fn ($o) => [$o['month'], $o['left']], $open));
        $this->assertSame([12000_00, 2000_00, 0], [RentBills::paidOn($oct), RentBills::paidOn($nov), RentBills::paidOn($dec)]);

        $ahead = $this->pay(25000_00);
        $this->assertSame(['2026-11', '2026-12', 'ahead'], $ahead->meta['for']);
        $this->assertSame([-3000_00, []], [RentBooks::due($this->tenancy), RentBills::open($this->tenancy)]);
        $this->assertSame(-3000_00, Taking::after($ahead, $this->tenancy));
        // Taken back: the bills are open again by themselves.
        RentEntries::undo($ahead, 'ভুল হয়েছে', $this->rentUserId);
        $this->assertCount(2, RentBills::open($this->tenancy));
        $this->refused('changed', fn () => Taking::take($this->tenancy, 5_00, ['day' => '2026-12-25', 'account_id' => $this->cash(), 'whole' => true], $this->rentUserId));
        $key = (string) Str::uuid();
        $this->assertSame((string) Taking::take($this->tenancy, 5_00, ['account_id' => $this->cash(), 'form_key' => $key], $this->rentUserId)->getKey(), (string) Taking::take($this->tenancy, 5_00, ['account_id' => $this->cash(), 'form_key' => $key], $this->rentUserId)->getKey());
    }

    public function test_a_bill_is_changed_in_one_step_and_follows_its_voucher(): void
    {
        $bill = $this->billFor('2026-12');
        $old = (string) $bill->voucher_id;
        $bill = RentBills::change($bill, ['lines' => [['kind' => 'rent', 'paisa' => 11000_00]]], null, $this->rentUserId);
        $this->assertSame([11000_00, 11000_00], [$bill->fresh()->paisa(), RentBooks::due($this->tenancy)]);
        $this->assertNotSame($old, (string) $bill->voucher_id);
        $this->pay(1000_00);
        $this->refused('why', fn () => RentBills::change($bill, ['lines' => [['kind' => 'rent', 'paisa' => 10000_00]]], ' ', $this->rentUserId));
        RentBills::change($bill, ['lines' => [['kind' => 'rent', 'paisa' => 10000_00]]], 'ছাদ চুইয়ে পানি পড়েছে', $this->rentUserId);
        $this->assertSame(9000_00, RentBooks::due($this->tenancy));

        // Taken back on the general page of vouchers: the bill goes with it, and the month is free again.
        Vouchers::reverse($bill->fresh()->voucher, 'ভুল হয়েছে', $this->rentUserId);
        $this->assertFalse($bill->fresh()->isLive());
        $this->assertSame(-1000_00, RentBooks::due($this->tenancy));
        $this->refused('undone', fn () => RentBills::undo($bill, 'আবার', $this->rentUserId));
        $this->billFor('2026-12');
        $this->assertSame(11000_00, RentBooks::due($this->tenancy));
    }
}
