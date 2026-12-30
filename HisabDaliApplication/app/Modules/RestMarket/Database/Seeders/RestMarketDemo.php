<?php

namespace App\Modules\RestMarket\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\RestMarket\Models\RestBuyRow;
use App\Modules\RestMarket\Support\BuyRows;
use App\Modules\RestMarket\Support\Markets;
use App\Modules\RestMarket\Support\MarketSettings;
use App\Modules\RestMarket\Support\Things;
use App\Modules\RestWaste\Models\RestWaste;
use App\Modules\RestWaste\Support\Waste;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M82.04, called by RestBills' RestDemoSeeder inside the open
 * business once menu, raw material and recipes are there, and before the
 * orders of the week, so that the stock has what they use: three markets out
 * of whatever raw material there is (one with something owed), the list for
 * the next one, and some wasted food. Names are marked নমুনা, every sum is
 * invented. Safe to run again, also after a rollback of these tables. Added by
 * hand (batch 46).
 */
final class RestMarketDemo
{
    private const NOTE = 'নমুনা বাজার';

    /** Invented taka for one kilo, litre or piece where the name says nothing. */
    private const RATES = ['kg' => 90, 'litre' => 170, 'piece' => 11];

    /** Words in a name => invented taka for one. */
    private const NAMED = ['গরু' => 740, 'খাসি' => 1050, 'মুরগ' => 210, 'মাছ' => 320, 'চাল' => 72, 'ডাল' => 130, 'তেল' => 175, 'মসলা' => 600, 'ঘি' => 1200];

    public static function fill(Business $b, string $userId): void
    {
        DB::transaction(function () use ($b, $userId) {
            self::markets($b, $userId);
            self::waste($b, $userId);

            if (! RestBuyRow::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists()) {
                BuyRows::save($b, [], [['words' => 'কাঁচামরিচ (নমুনা)', 'qty' => '১ কেজি'], ['words' => 'লেবু (নমুনা)', 'qty' => '২০ পিস'], ['words' => 'টিস্যু (নমুনা)', 'qty' => '৫ প্যাকেট']], [], $userId);
            }
        });
    }

    private static function markets(Business $b, string $userId): void
    {
        if (Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('notes', self::NOTE)->exists()) {
            return;
        }

        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('code', '1010')->value('id');
        $today = CarbonImmutable::parse(MarketSettings::today());
        $things = Things::all($b)->take(12);
        // The owner puts something into the till, so that the market can be paid.
        Vouchers::create($b, 'owner_money', ['voucher_date' => $today->subDays(8)->toDateString(), 'meta' => ['direction' => 'in'], 'notes' => self::NOTE], [['line_kind' => VoucherLine::PAYMENT, 'account_id' => $cash, 'amount_paisa' => 40000_00]], $userId);

        foreach ([[7, 100, 10], [3, 106, 5], [0, 103, 5]] as $n => [$ago, $percent, $much]) {
            $goods = $things->map(function (Item $i) use ($percent, $much) {
                $rate = collect(self::NAMED)->first(fn (int $r, string $word) => str_contains($i->name, $word)) ?? self::RATES[$i->baseUnit?->key] ?? 50;
                $qty = $i->baseUnit?->key === 'piece' ? $much * 5 : $much;

                return ['item_id' => (string) $i->getKey(), 'qty' => (string) $qty, 'unit_id' => (string) $i->base_unit_id, 'paisa' => $qty * $rate * $percent];
            })->values()->all();
            $goods[] = ['name' => 'শসা (নমুনা)', 'qty' => (string) ($much / 5), 'unit_id' => (string) Unit::query()->where('key', 'kg')->value('id'), 'paisa' => intdiv($much, 5) * 55 * $percent, 'new' => true];

            Markets::write($b, ['day' => $today->subDays($ago)->toDateString(), 'form_key' => (string) Str::uuid(), 'goods' => $goods, 'loose' => [['words' => 'পাতা ও টুকিটাকি (নমুনা)', 'paisa' => 180_00]], 'account_id' => $cash, 'bought_by' => 'করিম (নমুনা)', 'note' => self::NOTE]
                + ($n === 1 ? ['paid_paisa' => 180_00 + intdiv((int) array_sum(array_column($goods, 'paisa')), 2), 'who' => 'বাজারের দোকান (নমুনা)'] : []), $userId);
        }
    }

    private static function waste(Business $b, string $userId): void
    {
        if (RestWaste::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists() || StockEntry::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('kind', 'damage')->exists()) {
            return;
        }

        $dishes = array_keys(Waste::cooked($b));
        $cucumber = Things::all($b)->firstWhere('name', 'শসা (নমুনা)');
        $today = CarbonImmutable::parse(MarketSettings::today());

        foreach ([[2, 'left', $dishes[0] ?? null, 3], [1, 'left', $dishes[0] ?? null, 2], [1, Waste::STAFF, $dishes[1] ?? $dishes[0] ?? null, 4]] as [$ago, $reason, $dish, $plates]) {
            $dish === null || Waste::write($b, ['day' => $today->subDays($ago)->toDateString(), 'form_key' => (string) Str::uuid(), 'reason' => $reason, 'reason_words' => 'নমুনা', 'dishes' => [['item_id' => $dish, 'qty' => (string) $plates]]], $userId);
        }

        $cucumber === null || Waste::write($b, ['day' => $today->toDateString(), 'form_key' => (string) Str::uuid(), 'reason' => 'spoilt', 'reason_words' => 'নমুনা', 'goods' => [['item_id' => (string) $cucumber->getKey(), 'qty' => '1', 'unit_id' => (string) $cucumber->base_unit_id]]], $userId);
    }
}
