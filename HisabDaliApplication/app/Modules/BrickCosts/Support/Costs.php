<?php

namespace App\Modules\BrickCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BrickSeasons\Models\BrickLot;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\BrickException;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EventCosts\Support\Costs as SupplierLists;
use App\Modules\EventCosts\Support\EventCostException;
use App\Modules\HomeMoney\Support\HomeMoneyException;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M72.02 What a brick kiln costs: coal, soil, trucks, power, repairs, rent of
 * land and the rest. Each is one ordinary expense (EX) through
 * CategoryVouchers with the operation of its season, paid at once or owed to a
 * supplier; vouchers.meta "brick_cost" says which button it was, for which
 * round, and how much was bought (number and unit), so that taka for one ton
 * can be shown. Coal kept in the stock is written by CoalUses instead: one of
 * the two, never both. Every sum is read from the ledger, so what is taken
 * back on another page is out of it here too. Added by hand (batch 42).
 */
final class Costs
{
    /** Button => the headings it writes on, the first one the business has. The rent of land stands on the other costs: the chart has a rent of a shop only. */
    public const KINDS = ['coal' => ['5951'], 'soil' => ['5952'], 'truck' => ['5120', '5290'], 'power' => ['5110', '5290'], 'repair' => ['5160', '5290'], 'land' => ['5290'], 'other' => ['5290']];

    /** Headings a kiln gets when it first writes such a cost. */
    private const SYSTEM = ['5951', '5952'];

    /** What a quantity is counted in; the words are lang brick_costs.units. */
    public const UNITS = ['ton', 'truck', 'cft', 'kg', 'litre'];

    /** Why something is taken back; the words are lang brick_costs.reasons. */
    public const WHY = ['wrong', 'twice', 'returned'];

    /**
     * One cost. $data: kind, paisa, day, pay (now or owed), account_id (now), party_id or who (a supplier; needed when owed), lot, qty and unit, words, form_key.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BrickException cancelled, heading, account, who, supplier, lot, unit, amount, photo|\App\Modules\Vouchers\Support\VoucherException
     */
    public static function write(Business $business, BrickSeason $season, array $data, string $userId, ?UploadedFile $photo = null): Voucher
    {
        try {
            $path = Receipts::keep($photo, (string) $business->getKey());
        } catch (HomeMoneyException) {
            throw self::no('photo', 'photo');
        }

        try {
            return DB::transaction(function () use ($business, $season, $data, $userId, $path) {
                self::lock($business);
                $voucher = self::sent($business, (string) $data['form_key']);

                if ($voucher !== null) {
                    Receipts::drop($path);

                    return $voucher;
                }

                $voucher = CategoryVouchers::record($business, 'expense', self::input($business, $season, $data), $userId);
                Receipts::attach($voucher, $path, $userId);

                return $voucher;
            });
        } catch (Throwable $e) {
            Receipts::drop($path);

            throw $e;
        }
    }

    /** A cost or coal used was written by mistake. @throws BrickException gone, not_yours|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(Voucher $voucher, string $why, string $userId): void
    {
        DB::transaction(function () use ($voucher, $why, $userId) {
            self::lock((string) $voucher->business_id);
            $row = Voucher::query()->withoutGlobalScope('business')->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();
            $row->isPosted() || throw self::no('gone');
            self::mayUndo($row, $userId) || throw self::no('not_yours');
            Vouchers::reverse($row, (string) __('brick_costs.reasons.'.$why, [], 'bn'), $userId);
        });
    }

    /** A cost was put right on the common page of expenses: button, round and quantity stay with it while season and heading are the same. Called by Vouchers::correct(). */
    public static function follow(Voucher $old, Voucher $new): void
    {
        CategoryVouchers::keepMark('brick_cost', $old, $new);
    }

    /** The own entry of today, or whoever may take back entries at all. */
    public static function mayUndo(Voucher $voucher, ?string $userId): bool
    {
        if (! $voucher->isPosted() || ! Access::allows('commerce.brick.cost.record') || (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner())) {
            return false;
        }

        return Access::allows('core.ledger.voucher.reverse') || ((string) $voucher->created_by === $userId && $voucher->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() === Seasons::today());
    }

    /** One written on these pages, or 404. */
    public static function find(Business $business, string $id): Voucher
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($business)->with(['lines.account', 'party'])->findOrFail($id);
    }

    /** Costs and coal used of a season that stand, the newest first. @return Builder<Voucher> */
    public static function list(Business $business, BrickSeason $season, ?string $kind = null, ?string $lot = null): Builder
    {
        return self::query($business)->where('status', Voucher::POSTED)->where('operation_id', $season->operation_id)
            ->when($kind, fn ($q) => $kind === 'coal' ? $q->where(fn ($w) => $w->where('meta->brick_cost->kind', 'coal')->orWhere('voucher_type', 'brick_use')) : $q->where('meta->brick_cost->kind', $kind))
            ->when($lot, fn ($q) => $q->where('meta->brick_cost->lot', $lot))
            ->with(['lines.account', 'lines.item.baseUnit', 'lines.unit', 'party'])->orderByDesc('voucher_date')->orderByDesc('created_at')->orderBy('id');
    }

    /** Rounds of a season to choose from. @return array<string, string> lot id => words */
    public static function lots(BrickSeason $season): array
    {
        return BrickLot::query()->withoutGlobalScope('business')->where('season_id', $season->getKey())->standing()->orderByDesc('number')->get()->mapWithKeys(fn (BrickLot $l) => [(string) $l->getKey() => __('brick_seasons.round_n', ['n' => Display::quantity($l->number)])])->all();
    }

    /** Suppliers to choose from; nothing for who may not see people. @return array<string, string> */
    public static function suppliers(Business $business): array
    {
        return Access::allows('core.party.party.view') ? SupplierLists::suppliers($business) : [];
    }

    /** "১২ টন, ১ টনে ৳১৫,০০০": what was counted of a cost; null when nothing was. */
    public static function counted(Voucher $voucher): ?string
    {
        $mark = (array) $voucher->metaValue('brick_cost');
        $qty = Num::parse((string) ($mark['qty'] ?? '0'), Num::QTY);

        return $qty <= 0 || ! in_array($mark['unit'] ?? null, self::UNITS, true) ? null : (string) __('brick_costs.counted', ['qty' => Display::quantity($mark['qty']), 'unit' => __('brick_costs.units.'.$mark['unit']), 'one' => Money::show(Num::mulDiv((int) $voucher->total_paisa, 1000, $qty))]);
    }

    /** The lot is of this season, or null. @throws BrickException lot */
    public static function lot(BrickSeason $season, ?string $id): ?string
    {
        return blank($id) ? null : (isset(self::lots($season)[strtolower((string) $id)]) ? strtolower((string) $id) : throw self::no('lot', 'lot'));
    }

    /** The entry a form wrote that was sent before. */
    public static function sent(Business $business, string $formKey): ?Voucher
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower($formKey))->first();
    }

    /** The business before everything else, as every voucher does. */
    public static function lock(Business|string $business): void
    {
        Business::query()->whereKey($business instanceof Business ? $business->getKey() : $business)->lockForUpdate()->first();
    }

    /** @param array<string, mixed> $values */
    public static function no(string $reason, string $field = 'form', array $values = []): BrickException
    {
        return new BrickException($reason, $values, $field, 'brick_costs');
    }

    // ------------------------------------------------------------------ inside

    /** @return Builder<Voucher> */
    private static function query(Business $business): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where(fn ($q) => $q->where('voucher_type', 'brick_use')->orWhere(fn ($e) => $e->where('voucher_type', 'expense')->whereNotNull('meta->brick_cost->kind')));
    }

    /** What CategoryVouchers takes. @param array<string, mixed> $data @return array<string, mixed> @throws BrickException */
    private static function input(Business $business, BrickSeason $season, array $data): array
    {
        $season->state === BrickSeason::CANCELLED && throw self::no('cancelled', 'season');
        $kind = isset(self::KINDS[$data['kind'] ?? '']) ? (string) $data['kind'] : 'other';
        $heading = Headings::firstOf($business, self::KINDS[$kind], self::SYSTEM) ?? throw self::no('heading', 'kind');
        (int) $data['paisa'] > 0 || throw self::no('amount', 'sum');
        $now = $data['pay'] === 'now';
        ! $now || array_key_exists((string) ($data['account_id'] ?? ''), MoneyAccounts::options()) || throw self::no('account', 'account_id');

        try {
            $party = SupplierLists::supplier($business, $data);
        } catch (EventCostException) {
            throw self::no('supplier', 'party_id');
        }

        $now || $party !== null || throw self::no('who', 'who');
        $mark = array_filter(['kind' => $kind, 'lot' => self::lot($season, $data['lot'] ?? null)]);

        if (filled($data['qty'] ?? null)) {
            in_array($data['unit'] ?? null, self::UNITS, true) || throw self::no('unit', 'unit');
            $mark += ['qty' => Num::format(Num::parse((string) $data['qty'], Num::QTY), Num::QTY), 'unit' => $data['unit']];
        }

        return [
            'voucher_date' => $data['day'], 'party_id' => $party?->getKey(), 'operation_id' => (string) $season->operation_id, 'notes' => Str::squish((string) ($data['words'] ?? '')), 'brick_cost' => $mark, 'client_uuid' => strtolower((string) $data['form_key']),
            'lines' => [['account_id' => $heading, 'amount_paisa' => (int) $data['paisa'], 'description' => (string) __('brick_costs.kinds.'.$kind, [], 'bn')]],
            'payments' => $now ? [['account_id' => (string) $data['account_id'], 'amount_paisa' => (int) $data['paisa']]] : [],
        ];
    }
}
