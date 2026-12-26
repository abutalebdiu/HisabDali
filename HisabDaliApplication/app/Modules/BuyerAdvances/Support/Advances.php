<?php

namespace App\Modules\BuyerAdvances\Support;

use App\Models\Business;
use App\Modules\BuyerAdvances\Models\BuyerAdvance;
use App\Modules\BuyerAdvances\Models\BuyerAdvanceMove;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M59.04 Booking money of buyers, and the only writer of buyer_advances and
 * buyer_advance_moves.
 *
 *  - The money is an ordinary collection set against nothing: 1100 of the
 *    buyer stands below zero. It is no income until a sale uses it (the sale
 *    is on credit for that part, FatSales) or he keeps it (an income on the
 *    buyer's account, heading 4090).
 *  - What is left is read from the vouchers and sales that stand: taken -
 *    given back - kept - used. A paper that is taken back on any page changes
 *    it at once; AdvanceKeeper sets the state right.
 *  - One standing booking for an animal: its unit is locked, and a unique
 *    index stands behind it.
 *  - Lock order: the business, the unit, then the booking.
 *
 * Added by hand (batch 36).
 */
final class Advances
{
    /** Heading of money that was kept. */
    public const KEPT = '4090';

    /** The booking that stands on this animal. */
    public static function standing(Business $b, string $unitId): ?BuyerAdvance
    {
        return Str::isUuid($unitId) ? self::query($b)->where('livestock_unit_id', $unitId)->where('state', BuyerAdvance::OPEN)->with('party')->first() : null;
    }

    /** Standing bookings by animal, for lists. @return Collection<string, BuyerAdvance> unit id => booking, with party and moves */
    public static function onUnits(Business $b): Collection
    {
        return self::query($b)->where('state', BuyerAdvance::OPEN)->whereNotNull('livestock_unit_id')->with(['party', 'moves.voucher', 'moves.trade'])->get()->keyBy(fn (BuyerAdvance $a) => (string) $a->livestock_unit_id);
    }

    /** One of this farm, or 404. */
    public static function find(Business $b, string $id): BuyerAdvance
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with(['party', 'unitRow.asset', 'moves.voucher', 'moves.trade'])->find($id) ?? abort(404);
    }

    /** Taken, given back, kept and used, of papers that stand. @return array{taken: int, back: int, kept: int, used: int, left: int} */
    public static function sums(BuyerAdvance $a): array
    {
        $sums = ['taken' => 0, 'back' => 0, 'kept' => 0, 'used' => 0];

        foreach ($a->moves as $move) {
            $move->stands() && $sums[$move->kind] += $move->paisa();
        }

        return $sums + ['left' => $sums['taken'] - $sums['back'] - $sums['kept'] - $sums['used']];
    }

    /** What of the money is neither used, given back nor kept, in paisa. */
    public static function left(BuyerAdvance $a): int
    {
        return self::sums($a)['left'];
    }

    /**
     * Why a booking has to be looked at: 'off' (called off or sold, and money is left), 'gone' (the animal is not on the farm any
     * more and this buyer did not get it); null when all is well.
     */
    public static function unsettled(BuyerAdvance $a): ?string
    {
        return match (true) {
            $a->state !== BuyerAdvance::OPEN => self::left($a) > 0 ? 'off' : null,
            $a->livestock_unit_id !== null && ! ($a->unitRow?->asset?->isActive() ?? false) => 'gone',
            default => null,
        };
    }

    /**
     * "Booking money taken".
     *
     * $data: form_key, party_id or party_name, unit_id, agreed_paisa, take_on, taken_on, amount_paisa, payment_account_id, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdvanceException party, animal, booked, gone, amount, over_price
     */
    public static function take(Business $b, array $data, ?string $userId): BuyerAdvance
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $again = self::query($b)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $unit = filled($data['unit_id'] ?? null) ? self::free($b, (string) $data['unit_id']) : null;
            $party = self::party($b, $data);
            $a = new BuyerAdvance;
            $a->forceFill([
                'business_id' => $b->getKey(), 'form_key' => $data['form_key'], 'party_id' => $party->getKey(), 'livestock_unit_id' => $unit?->getKey(), 'agreed_paisa' => ((int) ($data['agreed_paisa'] ?? 0)) ?: null,
                'take_on' => ($data['take_on'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null, 'created_by' => $userId,
            ])->save();
            $a->setRelation('party', $party)->setRelation('unitRow', $unit);
            self::money($b, $a, $data, $userId);
            Audit::record('agri.livestock.advance.created', $a, summary: (string) __('buyer_advances.audit.created', ['name' => $party->name, 'animal' => $unit?->asset->name ?? __('buyer_advances.no_animal', [], 'bn')], 'bn'), meta: ['take_on' => $a->take_on?->toDateString()], business: $b);

            return $a;
        });
    }

    /** More money for the same booking. @param array<string, mixed> $data form_key, taken_on, amount_paisa, payment_account_id, note @throws AdvanceException not_open, amount, over_price */
    public static function more(Business $b, BuyerAdvance $a, array $data, ?string $userId): void
    {
        self::held($b, $a, function (BuyerAdvance $row) use ($b, $data, $userId) {
            if ($row->moves()->where('kind', 'taken')->where('form_key', $data['form_key'])->exists()) {
                return;
            }

            $row->state === BuyerAdvance::OPEN || throw new AdvanceException('not_open');
            self::money($b, $row, $data, $userId);
        });
    }

    /** Price, day and note; an animal may be chosen as long as there is none. @param array<string, mixed> $data @throws AdvanceException not_open, over_price, animal, booked, gone */
    public static function change(Business $b, BuyerAdvance $a, array $data): void
    {
        DB::transaction(function () use ($b, $a, $data) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $unit = $a->livestock_unit_id === null && filled($data['unit_id'] ?? null) ? self::free($b, (string) $data['unit_id']) : null;
            $row = self::query($b)->whereKey($a->getKey())->lockForUpdate()->firstOrFail();
            $row->state === BuyerAdvance::OPEN || throw new AdvanceException('not_open');
            $agreed = ((int) ($data['agreed_paisa'] ?? 0)) ?: null;

            if ($agreed !== null && self::sums($row)['taken'] - self::sums($row)['back'] > $agreed) {
                throw new AdvanceException('over_price', ['price' => Money::show($agreed)], 'agreed');
            }

            $row->forceFill(['agreed_paisa' => $agreed, 'take_on' => ($data['take_on'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null] + ($unit === null ? [] : ['livestock_unit_id' => $unit->getKey()]));
            $changed = array_keys($row->getDirty());
            $row->save();
            $changed === [] || Audit::record('agri.livestock.advance.updated', $row, summary: (string) __('buyer_advances.audit.updated', ['name' => $a->party->name], 'bn'), meta: ['fields' => $changed], business: $b);
        });
        $a->refresh();
    }

    /**
     * It is called off, or what is left after a sale is settled: money goes back, and the rest is kept or given later.
     *
     * $data: form_key, done_on, back_paisa, rest (keep|later), payment_account_id, reason.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdvanceException nothing_left, back_over, account
     */
    public static function settle(Business $b, BuyerAdvance $a, array $data, ?string $userId): void
    {
        self::held($b, $a, function (BuyerAdvance $row) use ($b, $data, $userId) {
            if ($row->moves()->whereIn('kind', ['back', 'kept'])->where('form_key', $data['form_key'])->exists()) {
                return;
            }

            $left = self::left($row);
            $back = (int) ($data['back_paisa'] ?? 0);
            $row->state !== BuyerAdvance::OPEN && $left <= 0 && throw new AdvanceException('nothing_left');
            $back > max(0, $left) && throw new AdvanceException('back_over', ['left' => Money::show(max(0, $left))], 'back');
            $kept = ($data['rest'] ?? 'later') === 'keep' ? max(0, $left) - $back : 0;
            $name = (string) $row->party->name;

            if ($back > 0) {
                filled($data['payment_account_id'] ?? null) || throw new AdvanceException('account', [], 'payment_account_id');
                $voucher = Vouchers::create($b, 'advance_back', ['voucher_date' => $data['done_on'], 'party_id' => (string) $row->party_id, 'notes' => (string) __('buyer_advances.papers.back', ['name' => $name], 'bn'), 'meta' => ['buyer_advance_id' => (string) $row->getKey()]], [
                    ['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $b->getKey(), AdvanceBackType::DUE), 'amount_paisa' => $back],
                    ['line_kind' => 'payment', 'account_id' => $data['payment_account_id'], 'amount_paisa' => $back],
                ], $userId);
                self::note($row, 'back', $data['form_key'], ['voucher_id' => $voucher->getKey()], $userId);
            }
            if ($kept > 0) {
                // An income that the buyer "owes": it takes the advance that stood on his account, and no money moves.
                $voucher = CategoryVouchers::record($b, 'income', ['voucher_date' => $data['done_on'], 'party_id' => (string) $row->party_id, 'notes' => (string) __('buyer_advances.papers.kept', ['name' => $name], 'bn'),
                    'lines' => [['account_id' => SalesBook::accountId((string) $b->getKey(), self::KEPT), 'amount_paisa' => $kept, 'description' => (string) __('buyer_advances.papers.kept_line', [], 'bn')]]], $userId);
                self::note($row, 'kept', $data['form_key'], ['voucher_id' => $voucher->getKey()], $userId);
            }
            if ($row->state === BuyerAdvance::OPEN) {
                $row->forceFill(['state' => BuyerAdvance::CALLED_OFF, 'reason' => ($data['reason'] ?? null) ?: null])->save();
                Audit::record('agri.livestock.advance.called_off', $row, summary: (string) __('buyer_advances.audit.called_off', ['name' => $name], 'bn'), meta: ['kept' => $kept > 0, 'later' => $left - $back - $kept > 0], business: $b);
            }
        });
    }

    // ------------------------------------------------------------------ for FatSales, inside its transaction

    /**
     * Money of this buyer that a sale of this animal may use: the booking of the animal first, then those for no animal.
     *
     * @return Collection<int, BuyerAdvance> locked, with moves
     */
    public static function usable(Business $b, string $partyId, string $unitId): Collection
    {
        return self::query($b)->where('party_id', $partyId)->where('state', BuyerAdvance::OPEN)->where(fn ($q) => $q->where('livestock_unit_id', $unitId)->orWhereNull('livestock_unit_id'))
            ->orderByRaw('livestock_unit_id is null')->orderBy('created_at')->lockForUpdate()->get()->load(['moves.voucher', 'moves.trade']);
    }

    /** The sale used so much of the booking. One for this animal is done with it; one for none stays while money is left. */
    public static function used(BuyerAdvance $a, LivestockTrade $trade, int $paisa, ?string $userId): void
    {
        self::note($a, 'used', null, ['livestock_trade_id' => $trade->getKey(), 'used_paisa' => $paisa], $userId);

        if ($a->livestock_unit_id !== null || self::left($a) <= 0) {
            $a->forceFill(['state' => BuyerAdvance::USED])->save();
        }
    }

    // ------------------------------------------------------------------ steps

    private static function query(Business $b): Builder
    {
        return BuyerAdvance::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    private static function held(Business $b, BuyerAdvance $a, \Closure $do): void
    {
        DB::transaction(function () use ($b, $a, $do) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $do(self::query($b)->whereKey($a->getKey())->with('party')->lockForUpdate()->firstOrFail());
        });
        $a->refresh();
    }

    /** The animal, locked: alive and not booked. @throws AdvanceException animal, gone, booked */
    private static function free(Business $b, string $unitId): LivestockUnit
    {
        $unit = Str::isUuid($unitId) ? LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form', LivestockUnit::ANIMAL)->find($unitId) : null;
        $unit = $unit === null ? throw new AdvanceException('animal', [], 'unit_id') : Heads::lock($unit)->load('asset');

        if (! $unit->asset->isActive()) {
            throw new AdvanceException('gone', ['name' => $unit->asset->name], 'unit_id');
        }
        if (($there = self::standing($b, $unitId)) !== null) {
            throw new AdvanceException('booked', ['name' => $unit->asset->name, 'who' => $there->party->name], 'unit_id');
        }

        return $unit;
    }

    /** The collection behind a booking. @param array<string, mixed> $data @throws AdvanceException amount, over_price, account */
    private static function money(Business $b, BuyerAdvance $a, array $data, ?string $userId): void
    {
        $paisa = (int) ($data['amount_paisa'] ?? 0);
        $paisa > 0 || throw new AdvanceException('amount', [], 'amount');
        filled($data['payment_account_id'] ?? null) || throw new AdvanceException('account', [], 'payment_account_id');
        $a->load(['moves.voucher', 'moves.trade']);

        if ($a->agreed_paisa !== null && self::left($a) + $paisa > $a->agreed_paisa) {
            throw new AdvanceException('over_price', ['price' => Money::show($a->agreed_paisa)], 'amount');
        }

        $voucher = SalesService::createCollection($b, [
            'party_id' => (string) $a->party_id, 'voucher_date' => $data['taken_on'], 'payments' => [['account_id' => $data['payment_account_id'], 'amount' => Money::toTaka($paisa)]], 'allocate' => false, 'meta' => ['advance' => true, 'buyer_advance_id' => (string) $a->getKey()],
            'notes' => mb_substr((string) __('buyer_advances.papers.taken', ['animal' => $a->unitRow?->asset?->name ?? __('buyer_advances.no_animal', [], 'bn')], 'bn'), 0, 300),
        ], $userId);
        self::note($a, 'taken', $data['form_key'], ['voucher_id' => $voucher->getKey()], $userId);
    }

    /** @param array<string, mixed> $of */
    private static function note(BuyerAdvance $a, string $kind, ?string $key, array $of, ?string $userId): void
    {
        (new BuyerAdvanceMove)->forceFill($of + ['business_id' => $a->business_id, 'buyer_advance_id' => $a->getKey(), 'kind' => $kind, 'form_key' => $key, 'created_by' => $userId])->save();
        $a->load(['moves.voucher', 'moves.trade']);
    }

    /** The buyer: chosen, or a new name; one of exactly this name is not made twice. @param array<string, mixed> $data @throws AdvanceException party */
    private static function party(Business $b, array $data): Party
    {
        $mine = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);
        $party = filled($data['party_id'] ?? null) ? ($mine->find($data['party_id']) ?? throw new AdvanceException('party', [], 'party_id')) : null;

        if ($party === null) {
            $name = trim((string) ($data['party_name'] ?? ''));
            $name === '' && throw new AdvanceException('party', [], 'party_id');
            $party = $mine->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

            if ($party === null) {
                $party = new Party(['name' => $name]);
                $party->forceFill(['business_id' => $b->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: (string) __('livestock_books.audit.party', ['name' => $name], 'bn'), meta: ['source' => 'buyer_advances'], business: $b);
            }
        }

        CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

        return $party;
    }
}
