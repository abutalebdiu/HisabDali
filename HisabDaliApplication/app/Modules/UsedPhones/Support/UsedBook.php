<?php

namespace App\Modules\UsedPhones\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Parties\Models\Party;
use App\Modules\PhoneGoods\Support\PhoneBook;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\Serials;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M63.04 The only writer of used_phones. One used phone is one ordinary item
 * with quantity 1, bought by one ordinary purchase from the person who sold
 * it, its IMEI written with Serials; so its cost and its profit are of that
 * very phone. Nothing about money or stock is kept in the row. Every step
 * holds the business first, so the same form sent twice buys once. Added by
 * hand (batch 38).
 */
final class UsedBook
{
    private const WORDS = ['brand', 'model', 'memory', 'colour', 'battery', 'grade', 'condition', 'has_box', 'has_charger', 'has_bill', 'warranty_days', 'note'];

    /**
     * Bought from a person. $data: form_key, party_id or name and mobile
     * (same_person), number, number2, anyway, known_ok, the words of the
     * phone, price and wanted (taka), paid (taka), account_id, day, neir
     * (bool), nid, told; $photo of the NID or the old bill.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PhoneShopException and those of Vouchers, Purchases and Serials
     */
    public static function buy(Business $b, array $data, string $userId, ?UploadedFile $photo = null): UsedPhone
    {
        $path = SellerPapers::keepPhoto($b, $photo);

        try {
            return DB::transaction(function () use ($b, $data, $userId, $path) {
                if (($again = self::sent($b, $data)) !== null) {
                    SellerPapers::drop($path);

                    return $again;
                }

                $phone = self::take($b, self::seller($b, $data), $data, $userId, 'bought', array_filter([['account_id' => $data['account_id'] ?? null, 'amount' => $data['paid'] ?? null]], fn (array $p) => (float) ($p['amount'] ?? 0) > 0), $path);
                Audit::record('commerce.phone_shop.used.bought', $phone, summary: (string) __('used_phones.audit.bought', ['name' => $phone->label()], 'bn'), meta: ['voucher_id' => (string) $phone->voucher_id], business: $b);

                return $phone;
            }, 2);
        } catch (\Throwable $e) {
            SellerPapers::drop($path);

            throw $e;
        }
    }

    /**
     * The item, the purchase, the IMEI and the row; inside a transaction that
     * holds the business. Exchanges takes a phone in with it too.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{account_id: ?string, amount: mixed}>  $payments
     */
    public static function take(Business $b, Party $seller, array $data, string $userId, string $came, array $payments, ?string $photoPath): UsedPhone
    {
        $number = Serials::clean($data['number'] ?? null) ?? throw new PhoneShopException('used_phones.no_number', [], 'number');
        $known = self::known($b, $number);

        if ($known !== null && $known['in_stock']) {
            throw new PhoneShopException('used_phones.stands_here', [], 'number');
        }
        if ($known !== null && ! ($data['known_ok'] ?? false)) {
            throw new PhoneShopException($known['trouble'] !== null ? 'used_phones.known_trouble' : 'used_phones.known_sold', ['words' => (string) $known['trouble'], 'day' => $known['sold_on'] === null ? '' : self::day($known['sold_on'])], 'known_ok');
        }

        $words = self::words($data);
        $day = (string) ($data['day'] ?? self::today());
        $item = ItemBook::create([
            'item_type' => 'goods', 'name' => self::itemName($words, $number), 'category_id' => (string) ProductCategory::query()->where('key', 'electronics')->value('id'),
            'base_unit_id' => (string) Unit::query()->where('key', 'piece')->value('id'), 'track_stock' => true, 'sell_price' => filled($data['wanted'] ?? null) ? (string) $data['wanted'] : null, 'brand' => $words['brand'] ?? null,
        ]);
        PhoneBook::put($b, $item, self::good($words, filled($data['number2'] ?? null)), $userId);
        $purchase = PurchaseBook::purchase($b, [
            'voucher_date' => $day, 'party_id' => (string) $seller->getKey(), 'notes' => null, 'pay_mode' => $payments === [] ? 'none' : 'part', 'payments' => $payments,
            'lines' => [['item_id' => (string) $item->getKey(), 'qty' => '1', 'unit_id' => (string) $item->base_unit_id, 'rate' => (string) $data['price']]],
        ], $userId, ['used_phone' => true]);
        Serials::add($b, $item, [['number' => $number, 'number2' => $data['number2'] ?? null, 'anyway' => (bool) ($data['anyway'] ?? false)]], $purchase, $userId);
        $phone = new UsedPhone;
        $phone->forceFill($words + [
            'business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'voucher_id' => $purchase->getKey(), 'party_id' => $seller->getKey(), 'came' => $came, 'bought_on' => $day,
            'neir_on' => ($data['neir'] ?? false) ? self::today() : null, 'neir_by' => ($data['neir'] ?? false) ? $userId : null, 'form_key' => strtolower((string) $data['form_key']), 'created_by' => $userId,
        ])->save();
        SellerPapers::write($b, $phone, ['nid' => $data['nid'] ?? null, 'told' => (bool) ($data['told'] ?? false)], $photoPath, $userId);

        return $phone;
    }

    /**
     * Words of the phone and the price wanted; what it was bought for stays
     * with the purchase.
     *
     * @param  array<string, mixed>  $data
     */
    public static function change(Business $b, UsedPhone $phone, array $data, string $userId): void
    {
        DB::transaction(function () use ($b, $phone, $data, $userId) {
            self::lock($b);
            $row = self::query($b)->lockForUpdate()->findOrFail($phone->getKey());
            $row->forceFill(self::words($data));
            $changed = array_keys($row->getDirty());
            $row->save();
            $item = $row->item()->firstOrFail();
            $number = (string) $row->unit()->first()?->number;
            $item->forceFill(['name' => $number === '' ? $item->name : self::itemName($row->only(['brand', 'model']), $number)] + (array_key_exists('wanted', $data) ? ['sell_price' => filled($data['wanted']) ? (string) $data['wanted'] : null] : []));

            if ($item->isDirty()) {
                $changed[] = 'price';
                $item->save();
            }

            PhoneBook::put($b, $item, self::good($row->getAttributes(), filled($row->unit()->first()?->number2)), $userId);
            $changed === [] || Audit::record('commerce.phone_shop.used.changed', $row, summary: (string) __('used_phones.audit.changed', ['name' => $row->label()], 'bn'), meta: ['fields' => $changed], business: $b);
            $phone->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** Somebody looked at NEIR; null takes the word back. */
    public static function neir(Business $b, UsedPhone $phone, ?string $day, string $userId): void
    {
        $phone->forceFill(['neir_on' => $day, 'neir_by' => $day === null ? null : $userId])->save();
        Audit::record('commerce.phone_shop.used.neir', $phone, summary: (string) __('used_phones.audit.'.($day === null ? 'neir_off' : 'neir_on'), ['name' => $phone->label()], 'bn'), business: $b);
    }

    /** "There is something with this phone": said when the same number comes again; empty takes it back. */
    public static function trouble(Business $b, UsedPhone $phone, ?string $words): void
    {
        $phone->forceFill(['trouble' => filled($words) ? mb_substr(trim((string) $words), 0, 200) : null])->save();
        Audit::record('commerce.phone_shop.used.marked', $phone, summary: (string) __('used_phones.audit.marked', ['name' => $phone->label()], 'bn'), meta: ['on' => $phone->trouble !== null], business: $b);
    }

    /**
     * What this shop knows of a number already, or null.
     *
     * @return array{in_stock: bool, sold_on: ?string, trouble: ?string}|null
     */
    public static function known(Business $b, string $number): ?array
    {
        $unit = Serials::find($b, $number);

        if ($unit === null) {
            return null;
        }

        // The number may have come more than once: a mark on any of them counts.
        $items = DB::table('serial_numbers as n')->join('serial_units as u', 'u.id', '=', 'n.serial_unit_id')->where('n.business_id', $b->getKey())->where('n.number', Serials::clean($number))->pluck('u.item_id');
        $trouble = self::query($b)->whereIn('item_id', $items)->whereNotNull('trouble')->orderByDesc('created_at')->value('trouble');
        $sold = $unit->sale_voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->whereKey($unit->sale_voucher_id)->value('voucher_date');
        $here = $unit->state === SerialUnit::IN_STOCK;

        return $here || $sold !== null || $trouble !== null ? ['in_stock' => $here, 'sold_on' => $sold === null ? null : CarbonImmutable::parse($sold)->toDateString(), 'trouble' => $trouble] : null;
    }

    /** The buying is taken back: the purchase with its stock and IMEI. An exchange is taken back whole on its own page. @throws PhoneShopException and those of Vouchers */
    public static function undo(Business $b, UsedPhone $phone, string $reason, string $userId): void
    {
        DB::transaction(function () use ($b, $phone, $reason, $userId) {
            self::lock($b);
            $purchase = $phone->voucher()->first();
            $purchase !== null && $purchase->status === SalesBook::POSTED || throw new PhoneShopException('used_phones.undone_already');
            PurchaseBook::reverse($purchase, $reason, $userId);
            Audit::record('commerce.phone_shop.used.undone', $phone, summary: (string) __('used_phones.audit.undone', ['name' => $phone->label()], 'bn'), business: $b);
        });
    }

    /**
     * A used phone that left the stock leaves the lists people sell from, and
     * is there again when it comes back. Asked after every voucher with goods.
     *
     * @param  list<string>  $itemIds
     */
    public static function follow(string $businessId, array $itemIds): void
    {
        $ids = $itemIds === [] ? [] : UsedPhone::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('item_id', $itemIds)->pluck('item_id')->all();

        if ($ids === []) {
            return;
        }

        $here = DB::table('stock_balances')->whereIn('item_id', $ids)->groupBy('item_id')->havingRaw('sum(qty_base) > 0')->pluck('item_id')->map(fn ($id) => (string) $id)->all();

        foreach (Item::query()->withoutGlobalScope('business')->whereIn('id', $ids)->get() as $item) {
            $stands = in_array((string) $item->getKey(), $here, true);
            $item->forceFill($stands ? ['status' => Item::ACTIVE, 'archived_at' => null] : ['status' => Item::ARCHIVED, 'archived_at' => $item->archived_at ?? now()]);
            $item->isDirty() && $item->save();
        }
    }

    /** @return Builder<UsedPhone> */
    public static function query(Business $b): Builder
    {
        return UsedPhone::query()->withoutGlobalScope('business')->where('used_phones.business_id', $b->getKey());
    }

    /** The row this form made already. Holds the business from here on. @param array<string, mixed> $data */
    public static function sent(Business $b, array $data): ?UsedPhone
    {
        Str::isUuid($data['form_key'] ?? null) || throw new PhoneShopException('used_phones.form');
        self::lock($b);

        return self::query($b)->where('form_key', strtolower((string) $data['form_key']))->first();
    }

    /** Who brings the phone: chosen, or new by name and mobile; a supplier of the shop. @param array<string, mixed> $data @throws PhoneShopException */
    public static function seller(Business $b, array $data, string $role = 'supplier'): Party
    {
        return self::person(fn () => Customers::of($b, $data, $role));
    }

    /** The way of the tailor's customers, with words that fit here. @param callable(): Party $of @throws PhoneShopException */
    public static function person(callable $of): Party
    {
        try {
            return $of();
        } catch (TailorException $e) {
            throw new PhoneShopException('used_phones.'.['customer' => 'person', 'name' => 'person_name', 'same_person' => 'same_person', 'same_name' => 'same_name'][$e->reason()], $e->values, $e->field);
        }
    }

    public static function lock(Business $b): void
    {
        Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
    }

    /** A day of ours in the words of the page. */
    public static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    /** "12000.0000" as it is typed: "12000" */
    public static function plain(mixed $taka): string
    {
        return blank($taka) ? '' : (str_contains((string) $taka, '.') ? rtrim(rtrim((string) $taka, '0'), '.') : (string) $taka);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** "Samsung A54 · পুরোনো · …৪৫৬৭" @param array<string, mixed> $words */
    private static function itemName(array $words, string $number): string
    {
        return mb_substr(trim(($words['brand'] ?? '').' '.$words['model']), 0, 90).' · '.__('used_phones.used', [], 'bn').' · …'.strtr(substr($number, -4), array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯')));
    }

    /** What Serials and Warranties have to know of it. @param array<string, mixed> $words @return array<string, mixed> */
    private static function good(array $words, bool $two): array
    {
        $days = (int) ($words['warranty_days'] ?? 0);

        return ['kind' => 'phone', 'brand' => $words['brand'] ?? null, 'model' => $words['model'], 'number_kind' => 'imei', 'two_numbers' => $two, 'warranty_by' => $days > 0 ? 'shop' : 'none', 'warranty_months' => null, 'replace_days' => $days ?: null];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $out = array_map(fn ($v) => $v === '' ? null : $v, array_intersect_key($data, array_flip(self::WORDS)));

        foreach (['has_box', 'has_charger', 'has_bill'] as $box) {
            $out[$box] = (bool) ($out[$box] ?? false);
        }

        return $out;
    }
}
