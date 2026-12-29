<?php

namespace App\Modules\FactoryCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M70.04 What production costs beside materials and wages: electricity, fuel,
 * repairs, rent, transport, packing and the rest. Each is one ordinary expense
 * (EX) through CategoryVouchers, paid at once or owed to somebody, with
 * vouchers.meta "factory_cost" saying which button it was; the operation of the
 * voucher is the production order it is for, none means the whole factory.
 * ProductCosts reads the sums from the ledger, so what is taken back on another
 * page is out of them too. Added by hand (batch 42).
 */
final class Costs
{
    /** Button => the headings it writes on, the first one the business has; "other" asks for the heading. */
    public const KINDS = ['power' => ['5110', '5290'], 'fuel' => ['5180', '5290'], 'repair' => ['5160', '5290'], 'rent' => ['5100', '5290'], 'transport' => ['5120', '5290'], 'pack' => ['5956', '5290'], 'other' => []];

    /** Headings a factory gets when it first writes such a cost. */
    private const SYSTEM = ['5956'];

    /** Why something is taken back; the words are lang factory_costs.reasons. */
    public const WHY = ['wrong', 'twice', 'returned'];

    /**
     * One cost. $data: kind, paisa, day, order (id of a production order; empty: the whole factory), pay (now or owed), account_id (now), who (name; needed
     * when owed), heading_id (kind other), words, form_key.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FactoryCostException order, heading, account, who; and those of Vouchers
     */
    public static function write(Business $business, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $kind = (string) $data['kind'];
            $order = filled($data['order'] ?? null) ? (self::pickable($business)->find($data['order']) ?? throw new FactoryCostException('order', 'order')) : null;
            $heading = $kind === 'other' ? (array_key_exists((string) ($data['heading_id'] ?? ''), CategoryVouchers::categoryOptions('expense')) ? (string) $data['heading_id'] : null) : Headings::firstOf($business, self::KINDS[$kind] ?? [], self::SYSTEM);
            $heading !== null || throw new FactoryCostException('heading', 'heading_id');
            $now = $data['pay'] === 'now';
            ! $now || array_key_exists((string) ($data['account_id'] ?? ''), MoneyAccounts::options()) || throw new FactoryCostException('account', 'account_id');
            $party = self::party($business, $data['who'] ?? null);
            $now || $party !== null || throw new FactoryCostException('who', 'who');

            return CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $data['day'], 'party_id' => $party, 'operation_id' => $order?->operation_id, 'notes' => Str::squish((string) ($data['words'] ?? '')), 'factory_cost' => ['kind' => $kind], 'client_uuid' => strtolower((string) $data['form_key']),
                'lines' => [['account_id' => $heading, 'amount_paisa' => (int) $data['paisa'], 'description' => $kind === 'other' ? null : (string) __('factory_costs.kinds.'.$kind, [], 'bn')]],
                'payments' => $now ? [['account_id' => (string) $data['account_id'], 'amount_paisa' => (int) $data['paisa']]] : [],
            ], $userId);
        });
    }

    /** @throws FactoryCostException not_yours, gone and those of Vouchers */
    public static function undo(Voucher $voucher, string $why, string $userId): void
    {
        DB::transaction(function () use ($voucher, $why, $userId) {
            $row = Voucher::query()->withoutGlobalScope('business')->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();
            $row->isPosted() || throw new FactoryCostException('gone');
            self::mayUndo($row, $userId) || throw new FactoryCostException('not_yours');
            Vouchers::reverse($row, (string) __('factory_costs.reasons.'.$why, [], 'bn'), $userId);
        });
    }

    /** The own entry of today, or whoever may take back entries at all. */
    public static function mayUndo(Voucher $voucher, ?string $userId): bool
    {
        if (! $voucher->isPosted() || ! Access::allows('commerce.factory.cost.record') || (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner())) {
            return false;
        }

        return Access::allows('core.ledger.voucher.reverse') || ((string) $voucher->created_by === $userId && $voucher->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() === self::today());
    }

    /** One written on this page, or 404. */
    public static function find(Business $business, string $id): Voucher
    {
        Str::isUuid($id) || abort(404);

        return self::query($business)->with(['lines.account', 'party'])->find($id) ?? abort(404);
    }

    /** What stands, the newest first. @return Builder<Voucher> */
    public static function list(Business $business, ?string $from = null, ?string $to = null, ?string $operationId = null): Builder
    {
        return self::query($business)->where('status', Voucher::POSTED)->when($from, fn ($q) => $q->where('voucher_date', '>=', $from))->when($to, fn ($q) => $q->where('voucher_date', '<=', $to))->when($operationId, fn ($q) => $q->where('operation_id', $operationId))
            ->with(['lines.account', 'party', 'operation'])->orderByDesc('voucher_date')->orderByDesc('created_at')->orderBy('id');
    }

    /** The button, and for "other" the heading. */
    public static function what(Voucher $v): string
    {
        $kind = (string) data_get($v->meta, 'factory_cost.kind');

        return $kind === 'other' ? (string) $v->lines->firstWhere('line_kind', VoucherLine::ACCOUNT)?->account?->label() : (string) __('factory_costs.kinds.'.$kind);
    }

    /** Production orders to choose from, open ones first: id => "FY-0001 · Bucket". @return array<string, string> */
    public static function orders(Business $business, ?string $keep = null, int $most = 60): array
    {
        $rows = self::pickable($business)->with(['operation', 'item'])->orderByRaw("state = 'done'")->orderByDesc('created_at')->orderByDesc('id')->limit($most)->get();
        $keep !== null && Str::isUuid($keep) && ! $rows->contains(fn (FactoryOrder $o) => (string) $o->getKey() === $keep) && ($one = self::pickable($business)->with(['operation', 'item'])->find($keep)) !== null && $rows->push($one);

        return $rows->mapWithKeys(fn (FactoryOrder $o) => [(string) $o->getKey() => Display::digits((string) $o->operation->code).' · '.$o->item->name])->all();
    }

    /** Names to choose from when writing whom it is paid or owed to; nothing for who may not see people. @return list<string> */
    public static function names(Business $business): array
    {
        return Access::allows('core.party.party.view') ? array_values(array_unique(Headings::suppliers($business))) : [];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // ------------------------------------------------------------------ inside

    /** @return Builder<Voucher> */
    private static function query(Business $business): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'expense')->whereNotNull('meta->factory_cost->kind');
    }

    /** A bill often comes when the work is over; nothing is written for an order that was called off. @return Builder<FactoryOrder> */
    private static function pickable(Business $business): Builder
    {
        return Orders::query($business)->where('state', '!=', FactoryOrder::CANCELLED);
    }

    /** The shop, office or workman: somebody of exactly this name is not made twice. */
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
}
