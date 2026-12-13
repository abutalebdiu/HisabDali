<?php

namespace App\Modules\CropUses\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\ProductCategory;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputHeadings;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\ProduceItem;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Costing;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M08.05 Other use of crop (SRS R1 Part 4a M08.05). Added by hand
 * (batch 8). One crop_other_use voucher (OU) per use: own use, seed kept,
 * landlord's share, donation or spoilage, from produce stock (lot aware).
 *
 *  - record(): checks and resolves the form (FR-M08.05-01, -02, -06, -08),
 *    costs each line at the moving average before the voucher is made
 *    (OutCosts, the same zero-out rule StockService uses), makes the seed
 *    item when seed_kept needs one (MSG-M08.05-04) and creates the voucher
 *    through Vouchers::create, all in one transaction;
 *  - correct(): "ঠিক করুন": reversal and the new voucher in one transaction,
 *    the new one with ref_voucher_id (FR-M08.05-14);
 *  - reverse(): MSG-M08.05-07 when the kept seed is already used;
 *  - share(): due, given, still to give of a borga cycle (FR-M08.05-07);
 *  - warnings(): MSG-M08.05-03 (more than the share) and -11 (a lot of
 *    another cycle); the server does not refuse them.
 * No edit (MSG-M08.05-08). The closed-operation rule does not apply
 * (FR-M08.05-13).
 */
final class CropUses
{
    private static ?bool $seedColumn = null;

    /** The produce item kinds allowed here (stand-in for item types crop / crop_variety). */
    public static function isCrop(Item $item): bool
    {
        return $item->track_stock && $item->item_type !== 'service' && StockAccounts::kindOf($item) === 'produce';
    }

    /**
     * @param  array{use_kind?: string, voucher_date?: string, operation_id?: ?string, party_id?: ?string, notes?: ?string, lines?: list<array<string, mixed>>}  $data
     */
    public static function record(Business $business, array $data, ?string $userId = null, string $channel = Posting::ONLINE, string $origin = 'web'): Voucher
    {
        $userId ??= Auth::id();
        $form = self::normalise($business, $data);

        return DB::transaction(fn () => self::write($business, $form, $userId, $channel, $origin, null));
    }

    /** "ঠিক করুন": reverse $old and post the new use in one transaction. */
    public static function correct(Voucher $old, string $reason, array $data, ?string $userId = null): Voucher
    {
        $userId ??= Auth::id();
        $business = Business::query()->findOrFail($old->business_id);

        if ($old->voucher_type !== 'crop_other_use' || ! $old->isPosted()) {
            throw new CropUseException('not_posted');
        }

        $form = self::normalise($business, $data);

        return DB::transaction(function () use ($old, $reason, $business, $form, $userId) {
            self::reverse($old, $reason, $userId);
            $new = self::write($business, $form, $userId, Posting::ONLINE, 'web', $old);

            Audit::record('agri.harvest.other_use.corrected', $new,
                summary: __('crop_uses.audit.corrected', ['number' => $old->number, 'new' => $new->number], 'bn'),
                meta: ['old_id' => $old->getKey(), 'new_id' => $new->getKey(), 'reason' => $reason], business: $business);

            return $new;
        });
    }

    /** Reverse a posted use; the kept seed already used is MSG-M08.05-07. */
    public static function reverse(Voucher $voucher, string $reason, ?string $userId = null, string $channel = Posting::ONLINE): Voucher
    {
        try {
            return Vouchers::reverse($voucher, $reason, $userId, $channel);
        } catch (StockException $e) {
            if ($e->reason === StockException::INSUFFICIENT_STOCK && $voucher->metaValue('use_kind') === 'seed_kept') {
                throw new CropUseException('seed_already_used');
            }

            throw $e;
        }
    }

    /**
     * Landlord share of a borga cycle (FR-M08.05-07): due = harvested main
     * crop × share % (BR-M05.03-05; null without a share %), given = Σ
     * qty_base of posted landlord_share lines with the cycle, still =
     * max(0, due − given). Null when the cycle has no landlord.
     *
     * @return array{party: string, due: ?int, given: int, still: ?int, item: ?Item}|null
     */
    public static function share(Operation $cycle): ?array
    {
        if (! $cycle->party_id) {
            return null;
        }

        $pct = $cycle->field('share_pct');
        $due = $pct !== null && (float) $pct > 0 ? Num::mulDiv(Costing::harvested((string) $cycle->getKey()), Num::parse((string) $pct, 2), 10000) : null;

        $given = Num::parse((string) (DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->where('v.business_id', $cycle->business_id)->where('v.voucher_type', 'crop_other_use')
            ->where('v.status', Voucher::POSTED)->where('v.operation_id', $cycle->getKey())
            ->whereRaw("v.meta->>'use_kind' = 'landlord_share'")
            ->sum('l.qty_base') ?? '0'), Num::QTY);

        $itemId = DB::table('harvests')->where('operation_id', $cycle->getKey())->where('line_role', 'main')->where('status', 'posted')->value('item_id');

        return [
            'party' => (string) Party::withoutGlobalScope('business')->whereKey($cycle->party_id)->value('name'),
            'due' => $due,
            'given' => $given,
            'still' => $due === null ? null : max(0, $due - $given),
            'item' => $itemId ? Item::withoutGlobalScope('business')->with(['baseUnit', 'packUnit'])->find($itemId) : null,
        ];
    }

    /**
     * Warnings to confirm before saving: MSG-M08.05-03 when the share
     * given would pass the due, MSG-M08.05-11 for a lot of another cycle.
     *
     * @return list<string>
     */
    public static function warnings(Business $business, array $data): array
    {
        if (($data['use_kind'] ?? null) !== 'landlord_share' || blank($data['operation_id'] ?? null)) {
            return [];
        }

        try {
            $form = self::normalise($business, $data);
        } catch (CropUseException) {
            return [];
        }

        $cycle = $form['operation'];
        $out = [];
        $share = self::share($cycle);
        $qty = array_sum(array_column($form['lines'], 'qty_base'));
        $item = $share['item'] ?? Item::withoutGlobalScope('business')->find($form['lines'][0]['item_id']);

        if ($share && $share['due'] !== null && $share['given'] + $qty > $share['due'] && $item) {
            $text = fn (int $q) => StockQty::text($item, Num::format($q, Num::QTY), $business);
            $out[] = (string) __('crop_uses.msg.share_over_due', [
                'due' => $text($share['due']), 'given' => $text($share['given']), 'qty' => $text($qty),
                'extra' => $text($share['given'] + $qty - $share['due']),
            ]);
        }

        foreach ($form['lines'] as $line) {
            if ($line['lot_id'] && class_exists(Lot::class)) {
                $lotCycle = Lot::withoutGlobalScope('business')->whereKey($line['lot_id'])->value('operation_id');
                if ($lotCycle && (string) $lotCycle !== (string) $cycle->getKey()) {
                    $out[] = (string) __('crop_uses.msg.lot_other_cycle', ['cycle' => (string) Operation::withoutGlobalScope('business')->withTrashed()->whereKey($lotCycle)->value('title')]);
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Other uses of a cycle's crop by kind (FR-M08.05-15): uses with the
     * cycle as their voucher cycle, or from a lot of the cycle.
     *
     * @return array<string, array{qty: string, amount: int, count: int}>
     */
    public static function forCycle(Operation $cycle): array
    {
        $lotIds = class_exists(Lot::class) && LotTracker::ready()
            ? Lot::withoutGlobalScope('business')->where('operation_id', $cycle->getKey())->pluck('id')->map(fn ($id) => (string) $id)->all()
            : [];

        $rows = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->where('v.business_id', $cycle->business_id)->where('v.voucher_type', 'crop_other_use')->where('v.status', Voucher::POSTED)
            ->where(function ($q) use ($cycle, $lotIds) {
                $q->where('v.operation_id', $cycle->getKey());
                if ($lotIds !== []) {
                    $q->orWhereIn(DB::raw("l.meta->>'lot_id'"), $lotIds);
                }
            })
            ->groupBy(DB::raw("v.meta->>'use_kind'"))
            ->selectRaw("v.meta->>'use_kind' AS kind, SUM(l.qty_base) AS qty, SUM(l.amount_paisa) AS amount, COUNT(DISTINCT v.id) AS n")
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row->kind] = ['qty' => (string) $row->qty, 'amount' => (int) $row->amount, 'count' => (int) $row->n];
        }

        return $out;
    }

    /** The active seed item kept from $crop (seed_of_item_id), or null. */
    public static function seedItemFor(Business $business, Item $crop): ?Item
    {
        $query = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->where('item_type', 'input');

        if (self::seedColumn()) {
            $found = (clone $query)->where('seed_of_item_id', $crop->getKey())->orderBy('created_at')->first();
            if ($found) {
                return $found;
            }
        }

        $name = Item::normalizeName(self::seedName($crop));

        return $query->get()->first(fn (Item $i) => Item::normalizeName($i->name) === $name && InputHeadings::rootKey($i) === CropUseSettings::get('seed_category'));
    }

    /** Seed items the user may pick for $crop: the linked ones and other active seed items. id => name. */
    public static function seedOptions(Business $business): array
    {
        return Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)
            ->where('item_type', 'input')->where('track_stock', true)->orderBy('name')->get()
            ->filter(fn (Item $i) => InputHeadings::rootKey($i) === CropUseSettings::get('seed_category'))
            ->mapWithKeys(fn (Item $i) => [(string) $i->id => $i->name])->all();
    }

    public static function seedName(Item $crop): string
    {
        return mb_substr($crop->name.CropUseSettings::get('seed_suffix'), 0, 120);
    }

    public static function seedColumn(): bool
    {
        return self::$seedColumn ??= Schema::hasColumn('items', 'seed_of_item_id');
    }

    // ------------------------------------------------------------------ steps

    /**
     * @return array{kind: string, date: string, operation: ?Operation, party_id: ?string, notes: ?string, lines: list<array<string, mixed>>}
     */
    private static function normalise(Business $business, array $data): array
    {
        $kind = (string) ($data['use_kind'] ?? '');

        if (! in_array($kind, CropUseSettings::kinds(), true)) {
            throw new CropUseException('kind_required', [], 'use_kind');
        }

        $date = (string) ($data['voucher_date'] ?? '');
        try {
            $day = CarbonImmutable::parse($date, 'Asia/Dhaka')->startOfDay();
        } catch (\Throwable) {
            throw new CropUseException('date_required', [], 'voucher_date');
        }

        if ($day->greaterThan(CarbonImmutable::now('Asia/Dhaka')->startOfDay())) {
            throw new CropUseException('date_future', [], 'voucher_date');
        }

        $operation = blank($data['operation_id'] ?? null) ? null
            : Operation::withoutGlobalScope('business')->withTrashed()->where('business_id', $business->getKey())
                ->where('operation_type', Operation::CROP_CYCLE)->find($data['operation_id']);

        if (filled($data['operation_id'] ?? null) && ! $operation) {
            throw new CropUseException('cycle_not_found', [], 'operation_id');
        }

        $partyId = null;

        if ($kind === 'landlord_share') {
            if (! $operation || ! $operation->party_id) {
                throw new CropUseException('no_landlord', [], 'operation_id');
            }
            $partyId = (string) $operation->party_id;
        } elseif ($kind === 'donation' && filled($data['party_id'] ?? null)) {
            $party = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['party_id']);
            if (! $party) {
                throw new CropUseException('party_not_found', [], 'party_id');
            }
            $partyId = (string) $party->id;
        }

        $notes = trim((string) ($data['notes'] ?? ''));
        if ($kind === 'spoilage') {
            [$min, $max] = CropUseSettings::range('spoilage_reason');
            if (mb_strlen($notes) < $min || mb_strlen($notes) > $max) {
                throw new CropUseException('spoilage_reason', ['min' => $min, 'max' => $max], 'notes');
            }
        } elseif (mb_strlen($notes) > (int) CropUseSettings::get('notes_max')) {
            throw new CropUseException('notes_long', ['max' => (int) CropUseSettings::get('notes_max')], 'notes');
        }

        $rows = array_values(array_filter((array) ($data['lines'] ?? []), fn ($r) => is_array($r) && (filled($r['item_id'] ?? null) || filled($r['qty'] ?? null))));

        if ($rows === []) {
            throw new CropUseException('line_required', [], 'lines');
        }

        if (count($rows) > (int) CropUseSettings::get('max_lines')) {
            throw new CropUseException('too_many_lines', ['max' => (int) CropUseSettings::get('max_lines')], 'lines');
        }

        $lines = [];
        foreach ($rows as $i => $row) {
            $lines[] = self::line($business, $kind, $operation, $row, 'lines.'.$i, $day->toDateString());
        }

        return ['kind' => $kind, 'date' => $day->toDateString(), 'operation' => $operation, 'party_id' => $partyId, 'notes' => $notes === '' ? null : $notes, 'lines' => $lines];
    }

    private static function line(Business $business, string $kind, ?Operation $operation, array $row, string $field, string $date): array
    {
        $item = blank($row['item_id'] ?? null) ? null
            : Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($row['item_id']);

        if (! $item) {
            throw new CropUseException('item_required', [], $field.'.item_id');
        }

        if (! self::isCrop($item)) {
            throw new CropUseException('not_crop', [], $field.'.item_id');
        }

        if ($kind === 'landlord_share' && $operation) {
            $cropId = ProduceItem::withoutGlobalScope('business')->where('item_id', $item->getKey())->value('crop_id');
            if ($operation->crop_id && $cropId && (string) $cropId !== (string) $operation->crop_id) {
                throw new CropUseException('share_item', ['item' => $item->name], $field.'.item_id');
            }
        }

        $store = blank($row['stock_location_id'] ?? null) ? null
            : StockLocation::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($row['stock_location_id']);

        if (! $store) {
            throw new CropUseException('store_required', [], $field.'.stock_location_id');
        }

        try {
            $qty = Num::parse((string) ($row['qty'] ?? ''), Num::QTY);
        } catch (\InvalidArgumentException) {
            $qty = 0;
        }

        if ($qty <= 0) {
            throw new CropUseException('qty_required', [], $field.'.qty');
        }

        $unitId = filled($row['unit_id'] ?? null) ? (string) $row['unit_id'] : ($item->base_unit_id ? (string) $item->base_unit_id : null);
        $factor = $unitId === null ? 1000000 : ItemUnits::factor($item, $business, $unitId, $date);

        if ($factor === null || $factor <= 0) {
            throw new CropUseException('bad_unit', ['item' => $item->name], $field.'.unit_id');
        }

        $qtyBase = Num::toBase($qty, $factor);
        if ($qtyBase <= 0) {
            throw new CropUseException('qty_required', [], $field.'.qty');
        }

        $lotId = filled($row['lot_id'] ?? null) ? (string) $row['lot_id'] : null;
        if ($lotId !== null && (! class_exists(Lot::class)
            || ! Lot::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_id', $item->getKey())->whereKey($lotId)->exists())) {
            throw new CropUseException('lot_not_found', [], $field.'.lot_id');
        }

        $seed = null;
        if ($kind === 'seed_kept') {
            $seedId = (string) ($row['seed_item_id'] ?? '');
            if ($seedId !== '' && $seedId !== 'new') {
                $seed = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->find($seedId);
                if (! $seed || $seed->item_type !== 'input' || ! $seed->track_stock || InputHeadings::rootKey($seed) !== CropUseSettings::get('seed_category')) {
                    throw new CropUseException('seed_item_bad', [], $field.'.seed_item_id');
                }
            } else {
                $seed = self::seedItemFor($business, $item);
            }
        }

        return [
            'item' => $item,
            'item_id' => (string) $item->getKey(),
            'stock_location_id' => (string) $store->getKey(),
            'qty' => $qty,
            'unit_id' => $unitId,
            'factor' => $factor,
            'qty_base' => $qtyBase,
            'lot_id' => $lotId,
            'confirm_expired' => (bool) ($row['confirm_expired'] ?? false),
            'seed' => $seed,
        ];
    }

    /** Inside the transaction: the reversal (for correct), the seed items, the costs, the voucher. */
    private static function write(Business $business, array $form, ?string $userId, string $channel, string $origin, ?Voucher $replaces): Voucher
    {
        $kind = $form['kind'];
        $operation = $form['operation'];
        $created = [];

        foreach ($form['lines'] as $i => $line) {
            if ($kind === 'seed_kept' && $line['seed'] === null) {
                $form['lines'][$i]['seed'] = $created[$line['item_id']] ??= self::makeSeedItem($business, $line['item']);
            }
        }

        $costs = OutCosts::preview($business, array_map(fn ($l) => ['item_id' => $l['item_id'], 'qty_base' => $l['qty_base']], $form['lines']));
        $voucherLines = [];

        foreach ($form['lines'] as $i => $l) {
            $voucherLines[] = [
                'line_kind' => VoucherLine::ITEM,
                'item_id' => $l['item_id'],
                'stock_location_id' => $l['stock_location_id'],
                'qty' => Num::format($l['qty'], Num::QTY),
                'unit_id' => $l['unit_id'],
                'factor' => Num::format($l['factor'], Num::FACTOR),
                'qty_base' => Num::format($l['qty_base'], Num::QTY),
                'amount_paisa' => $costs[$i],
                'rate_paisa' => OutCosts::rate($costs[$i], $l['qty']),
                'meta' => array_filter([
                    'use_kind' => $kind,
                    'lot_id' => $l['lot_id'],
                    'confirm_expired' => $l['confirm_expired'] ?: null,
                    'seed_item_id' => $l['seed'] ? (string) $l['seed']->getKey() : null,
                ], fn ($v) => $v !== null),
            ];
        }

        $header = [
            'voucher_date' => $form['date'],
            'operation_id' => $operation?->getKey(),
            'asset_id' => $operation?->asset_id,
            'party_id' => $form['party_id'],
            'notes' => $form['notes'],
            'meta' => array_filter(['use_kind' => $kind, 'seed_items_created' => array_values(array_map(fn (Item $s) => (string) $s->getKey(), $created)) ?: null]),
        ];

        if ($replaces) {
            $header['ref_voucher_id'] = $replaces->getKey();
        }

        $voucher = Vouchers::create($business, 'crop_other_use', $header, $voucherLines, $userId, $origin, $channel);

        $movements = collect($voucher->getRelation('movements') ?? []);
        $flags = (array) $voucher->flags;

        if ($movements->contains(fn ($m) => (bool) $m->shortage)) {
            $flags[] = 'shortage';
        }
        if (class_exists(LotTracker::class) && LotTracker::ready() && $movements->isNotEmpty()
            && LotTracker::allocationsOf($movements->pluck('id')->all())->flatten()->contains(fn ($a) => (bool) $a->repicked)) {
            $flags[] = 'lot_repicked';
        }
        if ($flags !== (array) $voucher->flags) {
            $voucher->forceFill(['flags' => array_values(array_unique($flags))])->save();
        }

        return $voucher;
    }

    /** "{item} (বীজ)": input, category seed, the crop's base unit, stocked, no lots (FR-M08.05-08). */
    private static function makeSeedItem(Business $business, Item $crop): Item
    {
        $seed = new Item;
        $fill = [
            'business_id' => $business->getKey(),
            'item_type' => 'input',
            'name' => self::seedName($crop),
            'name_en' => $crop->name_en ? mb_substr($crop->name_en.' (seed)', 0, 120) : null,
            'category_id' => ProductCategory::where('key', CropUseSettings::get('seed_category'))->value('id') ?? $crop->category_id,
            'base_unit_id' => $crop->base_unit_id,
            'track_stock' => true,
            'status' => Item::ACTIVE,
        ];

        if (Schema::hasColumn('items', 'track_lots')) {
            $fill['track_lots'] = false;
            $fill['track_expiry'] = false;
        }
        if (self::seedColumn()) {
            $fill['seed_of_item_id'] = $crop->getKey();
        }

        $seed->forceFill($fill)->save();
        StockAccounts::forget((string) $seed->getKey());
        InputHeadings::forget();

        Audit::record('agri.harvest.other_use.seed_item_created', $seed,
            summary: __('crop_uses.audit.seed_item', ['name' => $seed->name], 'bn'), business: $business);

        return $seed;
    }
}
