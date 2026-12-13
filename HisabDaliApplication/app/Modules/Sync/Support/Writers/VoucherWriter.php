<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncWriteException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Model;

/**
 * Voucher (M13.12 and the modules that own each type): create and reverse
 * (FR-ID-06: a posted voucher is never updated; "ঠিক করুন" is a reverse op
 * plus a dependent create op with ref_voucher_id). Each type goes through
 * its owning module's service, the same one the web form calls:
 *
 *   sale → SalesService::createSale     collection → SalesService::createCollection
 *   sale_return → SalesService::createReturn (payload sale_id or ref_voucher_id)
 *   expense, income → CategoryVouchers::record
 *   purchase, supplier_payment, account_transfer, owner_money → Vouchers::create
 *       (payload: the header keys of Vouchers::HEADER and lines[], amounts in paisa),
 *       posted on the sync channel, so a date in a closed period is posted late
 *       (BR-POST-08) instead of refused.
 * Types SyncEntities::VOUCHER_TYPES gives no create key are refused
 * (UNSUPPORTED_ACTION): opening balances, loans, cash counts and
 * inter-business vouchers are made online.
 *
 * Reverse: SalesService for sales, collections and returns, else
 * Vouchers::reverse on the sync channel. The panel's reverse rules apply
 * (VoucherAccess::reverseBlock: owner-only reversal, owner types, pairs).
 *
 * Known gap: SalesService and CategoryVouchers post on the online channel
 * only, so a sale, collection, expense or income dated in a closed period
 * is refused PERIOD_LOCKED instead of posted late (needs a channel argument
 * in those services). Added by hand.
 */
class VoucherWriter extends BaseWriter
{
    protected function entity(): string
    {
        return 'voucher';
    }

    protected function model(): string
    {
        return Voucher::class;
    }

    protected function typeFields(): array
    {
        return ['voucher_type'];
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        $type = (string) ($data['voucher_type'] ?? '');

        if (! Vouchers::hasType($type)) {
            throw SyncWriteException::invalid(['voucher_type' => __('sync.errors.voucher_type')]);
        }

        if (SyncEntities::voucherKey($type, 'create') === false) {
            throw new SyncWriteException(SyncErrors::UNSUPPORTED_ACTION);
        }

        $uid = (string) $u->getKey();
        unset($data['voucher_type'], $data['id']);

        $voucher = match ($type) {
            'sale' => SalesService::createSale($b, $data, $uid, 'app')[0],
            'collection' => SalesService::createCollection($b, $data, $uid, 'app'),
            'sale_return' => SalesService::createReturn($b, $this->saleOf($b, $data), $data, $uid, 'app'),
            'expense', 'income' => CategoryVouchers::record($b, $type, $data, $uid, 'app'),
            default => Vouchers::create($b, $type,
                ['client_uuid' => $clientUuid] + array_intersect_key($data, array_flip(Vouchers::HEADER)),
                array_values((array) ($data['lines'] ?? [])), $uid, 'app', Posting::SYNC),
        };

        return $this->keepClientId($voucher, $clientUuid);
    }

    protected function reverseRecord(Business $b, User $u, Model $record, string $reason, array $data): Model
    {
        /** @var Voucher $record */
        if (! $record->isPosted()) {
            throw new SyncWriteException(SyncErrors::INVALID_TRANSITION, __('vouchers.errors.already_reversed', ['number' => $record->number]));
        }

        if ($block = VoucherAccess::reverseBlock($record)) {
            throw new SyncWriteException(SyncErrors::FORBIDDEN, $block);
        }

        $uid = (string) $u->getKey();

        return match ($record->voucher_type) {
            'sale' => SalesService::reverseSale($record, $reason, $uid),
            'collection' => SalesService::reverseCollection($record, $reason, $uid),
            'sale_return' => SalesService::reverseReturn($record, $reason, $uid),
            default => Vouchers::reverse($record, $reason, $uid, Posting::SYNC),
        };
    }

    /** The sale a return points to (payload sale_id or ref_voucher_id), in this business. */
    private function saleOf(Business $b, array $data): Voucher
    {
        $sale = $this->find($b, (string) ($data['sale_id'] ?? $data['ref_voucher_id'] ?? ''));

        if (! $sale instanceof Voucher || $sale->voucher_type !== 'sale') {
            throw SyncWriteException::invalid(['sale_id' => __('sync.errors.sale_missing')]);
        }

        return $sale;
    }
}
