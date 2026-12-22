<?php

namespace App\Modules\BuyerEntries\Support;

use App\Models\Membership;
use App\Models\User;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\BuyerEntries\Models\BuyerEntryReturn;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * M17.06 An online order in the buyer's own books: the checkout asks where
 * (choices, want), the seller's "delivered" brings it (arrived), a return
 * takes it out again (cameBack). Added by hand (batch 13).
 *
 * arrived() and cameBack() run inside somebody else's page or a job, so they
 * never throw: what went wrong is kept on the row in plain words for the
 * buyer, who can press "try again". One part is written once: every step
 * locks its row first and looks at the state again under the lock. Nothing
 * of this is told to the seller.
 */
final class BuyerEntries
{
    /**
     * The businesses (and family books) this person may write a purchase or
     * an expense in.
     *
     * @return array<string, array{name: string, kinds: list<string>}>
     */
    public static function choices(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $out = [];

        foreach (Membership::withoutGlobalScope('business')->where('user_id', $user->getKey())->where('status', Membership::ACTIVE)->pluck('business_id')->unique() as $businessId) {
            try {
                [$name, $kinds] = BuyerBooks::run((string) $businessId, (string) $user->getKey(), fn ($business) => [
                    (string) $business->name,
                    array_values(array_filter(BuyerEntry::KINDS, fn (string $kind) => BuyerBooks::blocked($business, $kind) === null)),
                ]);
            } catch (BuyerEntryException) {
                continue;
            }

            if ($kinds !== []) {
                $out[(string) $businessId] = ['name' => $name, 'kinds' => $kinds];
            }
        }

        uasort($out, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * Remember at placing where this part is to be written once it arrives.
     * The same call again changes nothing.
     *
     * @throws InvalidArgumentException when it is not this person's order or they may not write there
     */
    public static function want(SellerOrder $part, string $businessId, string $kind, string $userId): void
    {
        self::check($part, $businessId, $kind, $userId);

        DB::table('buyer_entries')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'seller_order_id' => $part->getKey(), 'buyer_business_id' => $businessId, 'user_id' => $userId,
            'kind' => $kind, 'state' => BuyerEntry::WANTED, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * The buyer picks it on their order page after the goods came (nothing
     * picked at checkout, or it failed and another place is wanted).
     *
     * @throws InvalidArgumentException
     */
    public static function writeNow(SellerOrder $part, string $businessId, string $kind, string $userId): ?BuyerEntry
    {
        self::check($part, $businessId, $kind, $userId);
        self::want($part, $businessId, $kind, $userId);
        BuyerEntry::query()->where('seller_order_id', $part->getKey())->whereIn('state', [BuyerEntry::WANTED, BuyerEntry::FAILED])
            ->update(['buyer_business_id' => $businessId, 'kind' => $kind, 'user_id' => $userId]);
        self::arrived($part);

        return self::of($part);
    }

    public static function of(SellerOrder $part): ?BuyerEntry
    {
        return BuyerEntry::query()->where('seller_order_id', $part->getKey())->with(['voucher', 'buyerBusiness'])->first();
    }

    /**
     * The goods are with the buyer: write what they asked for. Safe to call
     * twice, and again after a failure (the buyer's "try again").
     */
    public static function arrived(SellerOrder $part): void
    {
        self::quietly($part, function () use ($part) {
            $entry = BuyerEntry::query()->where('seller_order_id', $part->getKey())->first();

            if ($entry === null || ! in_array($entry->state, [BuyerEntry::WANTED, BuyerEntry::FAILED], true)) {
                self::takeOut($part);

                return;
            }

            try {
                self::write($entry);
            } catch (Throwable $e) {
                BuyerEntry::query()->whereKey($entry->getKey())->whereIn('state', [BuyerEntry::WANTED, BuyerEntry::FAILED])
                    ->update(['state' => BuyerEntry::FAILED, 'error' => self::plain($e, $entry)]);

                return;
            }

            self::takeOut($part);
        });
    }

    /**
     * Goods of this part went back and the money was given back. When nothing
     * is written yet the return waits, so that writing it later is right.
     *
     * @param  array<string, array{qty: int, amount_paisa: int}>  $lines  seller_order_line_id => thousandths of the line's unit, money given back
     */
    public static function cameBack(SellerOrder $part, array $lines): void
    {
        if ($part->buyer_user_id === null) {
            return;
        }

        self::quietly($part, function () use ($part, $lines) {
            $known = $part->lines()->pluck('id')->map(fn ($id) => (string) $id)->all();
            $lines = array_filter(array_intersect_key($lines, array_flip($known)), fn (array $l) => (int) $l['qty'] > 0);

            if ($lines === []) {
                return;
            }

            (new BuyerEntryReturn)->forceFill([
                'seller_order_id' => $part->getKey(),
                'lines' => array_map(fn (array $l) => ['qty' => (int) $l['qty'], 'amount_paisa' => (int) $l['amount_paisa']], $lines),
                'amount_paisa' => array_sum(array_map(fn (array $l) => (int) $l['amount_paisa'], $lines)),
            ])->save();
            self::takeOut($part);
        });
    }

    /** @return Collection<int, BuyerEntryReturn> */
    public static function returns(SellerOrder $part): Collection
    {
        return BuyerEntryReturn::query()->where('seller_order_id', $part->getKey())->with('voucher')->orderBy('created_at')->orderBy('id')->get();
    }

    // -------------------------------------------------------------- inside

    private static function write(BuyerEntry $entry): void
    {
        DB::transaction(function () use ($entry) {
            $entry = BuyerEntry::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($entry->state, [BuyerEntry::WANTED, BuyerEntry::FAILED], true)) {
                return;
            }

            $part = self::part($entry->seller_order_id);

            if (! $part->isSold()) {
                return;
            }

            // Everything came back before it was written: there is nothing to write.
            if (self::allBack($part)) {
                self::returns($part)->each(fn (BuyerEntryReturn $r) => $r->forceFill(['state' => BuyerEntryReturn::DONE, 'error' => null])->save());
                $entry->forceFill(['state' => BuyerEntry::REVERSED, 'error' => null])->save();

                return;
            }

            [$voucher, $map] = BuyerBooks::run((string) $entry->buyer_business_id, (string) $entry->user_id, function ($business) use ($entry, $part) {
                BuyerBooks::mustAllow($business, $entry->kind);

                return $entry->kind === BuyerEntry::PURCHASE
                    ? BuyerVouchers::purchase($business, $part, (string) $entry->user_id)
                    : [BuyerVouchers::expense($business, $part, (string) $entry->user_id), null];
            });

            $entry->forceFill(['state' => BuyerEntry::WRITTEN, 'voucher_id' => $voucher->getKey(), 'line_map' => $map, 'error' => null, 'written_at' => now()])->save();
        });
    }

    /** Take returns still waiting (or failed before) out of the books, oldest first. */
    private static function takeOut(SellerOrder $part): void
    {
        $ids = BuyerEntryReturn::query()->where('seller_order_id', $part->getKey())->where('state', '!=', BuyerEntryReturn::DONE)
            ->orderBy('created_at')->orderBy('id')->pluck('id');

        foreach ($ids as $id) {
            $entry = BuyerEntry::query()->where('seller_order_id', $part->getKey())->first();

            if ($entry === null || $entry->state !== BuyerEntry::WRITTEN) {
                return;
            }

            try {
                DB::transaction(function () use ($id, $entry) {
                    $entry = BuyerEntry::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();
                    $return = BuyerEntryReturn::query()->whereKey($id)->lockForUpdate()->firstOrFail();

                    if ($return->state === BuyerEntryReturn::DONE || $entry->state !== BuyerEntry::WRITTEN) {
                        return;
                    }

                    $part = self::part($entry->seller_order_id);
                    [$back, $extra] = BuyerBooks::run((string) $entry->buyer_business_id, (string) $entry->user_id,
                        fn ($business) => BuyerVouchers::back($business, $entry, $return, $part, (string) $entry->user_id));
                    $return->forceFill(['state' => BuyerEntryReturn::DONE, 'voucher_id' => $back->getKey(), 'extra_voucher_id' => $extra?->getKey(), 'error' => null])->save();

                    if (self::allBack($part, BuyerEntryReturn::DONE)) {
                        $entry->forceFill(['state' => BuyerEntry::REVERSED])->save();
                    }
                });
            } catch (Throwable $e) {
                BuyerEntryReturn::query()->whereKey($id)->update(['state' => BuyerEntryReturn::FAILED, 'error' => self::plain($e, $entry)]);
            }
        }
    }

    /** Has every line gone back in full? */
    private static function allBack(SellerOrder $part, ?string $state = null): bool
    {
        $back = [];

        foreach (BuyerEntryReturn::query()->where('seller_order_id', $part->getKey())->when($state, fn ($q) => $q->where('state', $state))->get() as $return) {
            foreach ($return->lines as $id => $line) {
                $back[$id] = ($back[$id] ?? 0) + (int) $line['qty'];
            }
        }

        return $back !== [] && $part->lines->every(fn ($l) => ($back[(string) $l->getKey()] ?? 0) >= Num::parse((string) $l->qty, Num::QTY));
    }

    /** The part as it is now, whichever business is open. */
    private static function part(string $id): SellerOrder
    {
        return SellerOrder::query()->withoutGlobalScope('business')->with(['lines.item', 'lines.unit', 'business'])->findOrFail($id);
    }

    private static function check(SellerOrder $part, string $businessId, string $kind, string $userId): void
    {
        $user = User::query()->find($userId);

        if ($user === null || (string) $part->buyer_user_id !== $userId || ! in_array($kind, BuyerEntry::KINDS, true)
            || (string) $part->business_id === $businessId || ! in_array($kind, self::choices($user)[$businessId]['kinds'] ?? [], true)) {
            throw new InvalidArgumentException('This person may not write this order there.');
        }
    }

    /** The reason for the buyer, in their language; an unexpected fault is reported and told in general words. */
    private static function plain(Throwable $e, BuyerEntry $entry): string
    {
        $text = $e instanceof BuyerEntryException ? $e->getMessage() : Vouchers::message($e);

        if ($text === null) {
            report($e);
            $text = (string) __('buyer_entries.errors.unknown', [], User::query()->whereKey($entry->user_id)->value('locale') === 'en' ? 'en' : 'bn');
        }

        return mb_substr($text, 0, 500);
    }

    /** The seller's page or the job goes on whatever happens here. */
    private static function quietly(SellerOrder $part, \Closure $do): void
    {
        try {
            $do();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
