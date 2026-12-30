<?php

namespace App\Modules\RentRepairs\Support;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Home\Support\HomeWords;
use App\Modules\HomeMoney\Support\HomeMoneyException;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\Parties\Models\Party;
use App\Modules\Properties\Models\RentHouse;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\RentRepairs\Models\RentRepairCost;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M55.06 What a house costs its landlord: repairs, guard, cleaner,
 * electricity of the stairs, paint and the rest. Each is an ordinary expense
 * (EX) through CategoryVouchers with the unit or the house as its asset, paid
 * at once from one account; a cost that is owed is written on the expense
 * page. Which entry belongs to which repair is kept in rent_repair_costs, of
 * which this class is the only writer. The lists read the ledger, so a cost
 * written on another page with the house on it stands there too. Added by
 * hand (batch 34).
 */
final class Costs
{
    /** Button => the headings it writes on, the first one the business has; "other" asks for the heading. */
    public const KINDS = ['repair' => ['5160', '5290'], 'guard' => ['5140', '5290'], 'cleaning' => ['5140', '5290'], 'power' => ['5110', '5290'], 'paint' => ['5160', '5290'], 'insurance' => ['5290'], 'other' => []];

    /** Holding tax and land tax: seen by who may see "ট্যাক্স ও লাইসেন্স" (home.rent.tax.view). */
    public const TAX = '5983';

    /** Why something is taken back; the words are lang rent_costs.reasons. */
    public const WHY = ['wrong', 'twice', 'returned'];

    /**
     * One cost. $data: kind, place (house or unit; with a repair its own), paisa, day, account_id, heading_id (kind other), who (name), words, form_key.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws RentException place, heading, account
     */
    public static function write(Business $business, array $data, string $userId, ?UploadedFile $photo = null, ?RentRepair $repair = null): Voucher
    {
        return self::withPhoto($business, $photo, function (?string $path) use ($business, $data, $userId, $repair) {
            RentSettings::lock($business);
            $voucher = CategoryVouchers::record($business, 'expense', self::input($business, $data, $repair) + ['client_uuid' => strtolower((string) $data['form_key'])], $userId);

            if (! $voucher->wasRecentlyCreated) {
                Receipts::drop($path);

                return $voucher;
            }

            $repair === null || self::link($voucher, (string) $repair->getKey());
            Receipts::attach($voucher, $path, $userId);

            return $voucher;
        });
    }

    /** Put right: the old entry is taken back and a new one stands in its place, on the same repair. @param array<string, mixed> $data as for write() */
    public static function correct(Business $business, Voucher $old, array $data, string $userId, ?UploadedFile $photo = null): Voucher
    {
        return self::withPhoto($business, $photo, function (?string $path) use ($business, $old, $data, $userId) {
            RentSettings::lock($business);
            $old = self::locked($old);
            [$header, $lines] = CategoryVouchers::build('expense', self::input($business, $data, self::repairOf($old)));
            // follow() takes the repair and the picture along.
            $new = Vouchers::correct($old, (string) __('rent_costs.reasons.corrected', [], 'bn'), $header, $lines, $userId);
            Receipts::attach($new, $path, $userId);

            return $new;
        });
    }

    public static function undo(Business $business, Voucher $voucher, string $why, string $userId): void
    {
        DB::transaction(function () use ($business, $voucher, $why, $userId) {
            RentSettings::lock($business);
            Vouchers::reverse(self::locked($voucher), (string) __('rent_costs.reasons.'.$why, [], 'bn'), $userId);
        });
    }

    /** Vouchers::correct, from whatever page: the repair and the picture of the receipt go along. */
    public static function follow(Voucher $old, Voucher $new): void
    {
        $row = RentRepairCost::query()->withoutGlobalScope('business')->find($old->getKey());

        if ($row !== null) {
            self::link($new, (string) $row->repair_id, $row->rent_bill_id);
            Receipts::move($old, $new);
        } elseif ($old->metaValue('rent_cost') !== null) {
            Receipts::move($old, $new);
        }
    }

    public static function repairOf(Voucher $voucher): ?RentRepair
    {
        $id = RentRepairCost::query()->withoutGlobalScope('business')->find($voucher->getKey())?->repair_id;

        return $id === null ? null : RentRepair::query()->withoutGlobalScope('business')->with(['house', 'unit.house'])->find($id);
    }

    /** May the signed-in person put this right or take it back: the own entry of today, or whoever may reverse entries at all. */
    public static function mayChange(Voucher $voucher, ?string $userId): bool
    {
        if (! $voucher->isPosted() || $voucher->voucher_type !== 'expense' || ! Access::allows('home.rent.repair.record') || (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner())) {
            return false;
        }

        return Access::allows('core.ledger.voucher.reverse') || ((string) $voucher->created_by === $userId && $voucher->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() === RentSettings::today());
    }

    /** Written the way the form here writes: one heading, paid at once from one account. A tax is put right on its own page. */
    public static function isPlain(Voucher $voucher): bool
    {
        return $voucher->voucher_type === 'expense' && $voucher->lines->countBy('line_kind')->all() == [VoucherLine::ACCOUNT => 1, VoucherLine::PAYMENT => 1] && (int) $voucher->paid_paisa === (int) $voucher->total_paisa && $voucher->operation_id === null
            && ! DB::table('recurring_bill_runs')->where('paid_voucher_id', $voucher->getKey())->exists() && ! DB::table('rent_tax_parts')->where('voucher_id', $voucher->getKey())->exists();
    }

    /** An expense of this business that stands on one of its houses or units; that of a tax only for who may see taxes. */
    public static function find(Business $business, string $id, bool $tax = true): ?Voucher
    {
        return Str::isUuid($id) ? Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'expense')->with(['lines.account', 'party'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('voucher_lines as vl')->whereColumn('vl.voucher_id', 'vouchers.id')->whereIn(DB::raw('COALESCE(vl.asset_id, vouchers.asset_id)'), self::assets($business)))
            ->when(! $tax, fn ($q) => $q->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rent_tax_parts as t')->whereColumn('t.voucher_id', 'vouchers.id'))->whereDoesntHave('lines.account', fn ($q) => $q->withoutGlobalScope('business')->where('code', self::TAX)))->find($id) : null;
    }

    /**
     * Costs of the houses between two days from the ledger, the newest first; an entry on two houses is a row for each. What was taken back is left out, and without $tax what was paid as a tax.
     *
     * @return list<array{id: ?string, number: ?string, day: string, asset_id: string, house_id: string, place: string, heads: string, words: ?string, who: ?string, paisa: int, repair_id: ?string, photo: bool, tax: bool, posted: bool, created_by: ?string}>
     */
    public static function rows(Business $business, string $from, string $until, ?string $houseId = null, bool $tax = true): array
    {
        $rows = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->leftJoin('rent_units as u', 'u.asset_id', '=', 'l.asset_id')
            ->leftJoin('parties as p', 'p.id', '=', 'v.party_id')->leftJoin('rent_repair_costs as c', 'c.voucher_id', '=', 'v.id')->leftJoin('home_receipts as r', 'r.voucher_id', '=', 'v.id')->leftJoin('rent_tax_parts as t', 't.voucher_id', '=', 'v.id')
            ->where('l.business_id', $business->getKey())->where('a.account_type', 'expense')->where('a.code', '<>', '5950')->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until])->whereIn('l.asset_id', self::assets($business, $houseId))
            ->when(! $tax, fn ($q) => $q->whereNull('t.id')->where('a.code', '<>', self::TAX))
            ->groupBy('v.id', 'v.number', 'v.notes', 'v.status', 'v.created_by', 'p.name', 'c.repair_id', 'r.id', 't.id', 'l.asset_id', 'u.house_id')->groupByRaw('CASE WHEN v.id IS NULL THEN e.id END')
            ->havingRaw('SUM(l.debit) <> SUM(l.credit)')->orderByDesc('day')->orderByDesc('at')
            ->selectRaw("v.id, v.number, v.notes, v.status, v.created_by, p.name as who, c.repair_id, r.id as photo, t.id as tax, l.asset_id, COALESCE(u.house_id, l.asset_id) as house_id, min(l.entry_date) as day, max(e.posted_at) as at, sum(l.debit - l.credit) as paisa, string_agg(distinct a.id::text, ',') as heads")->get();
        $names = Account::query()->withoutGlobalScope('business')->whereIn('id', $rows->pluck('heads')->flatMap(fn ($h) => explode(',', (string) $h))->unique()->all())->get()->mapWithKeys(fn ($a) => [(string) $a->getKey() => $a->label()]);
        $places = self::places($business, true);

        return $rows->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'day' => substr((string) $r->day, 0, 10), 'asset_id' => (string) $r->asset_id, 'house_id' => (string) $r->house_id, 'place' => $places[(string) $r->asset_id] ?? '', 'heads' => implode(', ', array_map(fn ($h) => $names[$h] ?? '', explode(',', (string) $r->heads))),
            'words' => HomeWords::show($r->notes), 'who' => $r->who, 'paisa' => (int) $r->paisa, 'repair_id' => $r->repair_id, 'photo' => $r->photo !== null, 'tax' => $r->tax !== null, 'posted' => $r->status === 'posted', 'created_by' => $r->created_by])->all();
    }

    /** Houses, each followed by its units, for a picker. @return array<string, string> asset id => "শাপলা ভবন, A1" */
    public static function places(Business $business, bool $away = false): array
    {
        $houses = RentHouse::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when(! $away, fn ($q) => $q->active())
            ->with(['units' => fn ($q) => $away ? $q : $q->active()])->get()->sort(fn (RentHouse $a, RentHouse $b) => strnatcasecmp((string) $a->name, (string) $b->name));
        $out = [];

        foreach ($houses as $house) {
            $out[(string) $house->getKey()] = $house->label().', '.__('rent_repairs.common');

            foreach ($house->units->sort(fn (RentUnit $a, RentUnit $b) => ($a->floor ?? 999) <=> ($b->floor ?? 999) ?: strnatcasecmp((string) $a->number, (string) $b->number)) as $unit) {
                $out[(string) $unit->getKey()] = $house->label().', '.$unit->label();
            }
        }

        return $out;
    }

    /** Names to choose from when writing whom it was paid to; nothing for who may not see the people of M10. @return list<string> */
    public static function names(Business $business): array
    {
        return Access::allows('core.party.party.view') ? array_values(array_unique(Headings::suppliers($business))) : [];
    }

    /** Ids of the houses and units, those put away too, as a query. */
    public static function assets(Business $business, ?string $houseId = null): Builder
    {
        return DB::table('rent_houses')->where('business_id', $business->getKey())->when($houseId !== null, fn ($q) => $q->where('asset_id', $houseId))->select('asset_id')
            ->union(DB::table('rent_units')->where('business_id', $business->getKey())->when($houseId !== null, fn ($q) => $q->where('house_id', $houseId))->select('asset_id'));
    }

    // ------------------------------------------------------------------ inside

    /** What CategoryVouchers takes. @param array<string, mixed> $data @return array<string, mixed> */
    private static function input(Business $business, array $data, ?RentRepair $repair): array
    {
        $kind = $repair !== null ? 'repair' : (string) $data['kind'];
        $place = $repair !== null ? (string) ($repair->unit_id ?? $repair->house_id) : (string) ($data['place'] ?? '');
        $repair !== null || Repairs::place($business, $place) !== null || throw self::no('place', 'place');
        $heading = $kind === 'other' ? (array_key_exists((string) ($data['heading_id'] ?? ''), CategoryVouchers::categoryOptions('expense')) ? (string) $data['heading_id'] : null) : Headings::firstOf($business, self::KINDS[$kind] ?? self::KINDS['repair'], []);
        $heading !== null || throw self::no('heading', 'heading_id');
        array_key_exists((string) $data['account_id'], MoneyAccounts::options()) || throw self::no('account', 'account_id');
        $paisa = (int) $data['paisa'];

        return [
            'voucher_date' => $data['day'], 'asset_id' => $place, 'party_id' => self::party($business, $data['who'] ?? null), 'notes' => Str::squish((string) ($data['words'] ?? '')), 'rent_cost' => $kind,
            'lines' => [['account_id' => $heading, 'amount_paisa' => $paisa, 'asset_id' => $place, 'description' => $kind === 'other' ? null : (string) __('rent_costs.kinds.'.$kind, [], 'bn')]],
            'payments' => [['account_id' => (string) $data['account_id'], 'amount_paisa' => $paisa]],
        ];
    }

    /** The workman or shop: somebody of exactly this name is not made twice. */
    private static function party(Business $business, ?string $name): ?string
    {
        $name = Str::squish((string) $name);

        if ($name === '') {
            return null;
        }

        $same = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->with('roles')->orderBy('created_at')->get()
            ->first(fn (Party $p) => in_array(Suppliers::ROLE, $p->roleKeys(), true));

        return (string) ($same ?? Suppliers::quickAdd($business, $name))->getKey();
    }

    private static function link(Voucher $voucher, string $repairId, ?string $billId = null): void
    {
        (new RentRepairCost)->forceFill(['voucher_id' => $voucher->getKey(), 'business_id' => $voucher->business_id, 'repair_id' => $repairId, 'rent_bill_id' => $billId, 'created_at' => now()])->save();
    }

    /** @throws RentException gone, not_plain */
    private static function locked(Voucher $voucher): Voucher
    {
        $row = Voucher::query()->withoutGlobalScope('business')->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();
        $row->isPosted() || throw self::no('gone');
        self::isPlain($row) || throw self::no('not_plain');

        return $row;
    }

    /** @template T @param callable(?string): T $do @return T */
    private static function withPhoto(Business $business, ?UploadedFile $photo, callable $do): mixed
    {
        try {
            $path = Receipts::keep($photo, (string) $business->getKey());
        } catch (HomeMoneyException) {
            throw self::no('photo', 'photo');
        }

        try {
            return DB::transaction(fn () => $do($path));
        } catch (Throwable $e) {
            Receipts::drop($path);

            throw $e;
        }
    }

    private static function no(string $reason, string $field = 'form'): RentException
    {
        return new RentException($reason, [], $field, 'rent_costs');
    }
}
