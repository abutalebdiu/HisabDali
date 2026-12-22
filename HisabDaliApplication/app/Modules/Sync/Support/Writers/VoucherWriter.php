<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\IncomeExpense\Requests\CategoryVoucherRequest;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Purchases\Requests\PurchaseRequest;
use App\Modules\Purchases\Requests\SupplierPaymentRequest;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sales\Requests\CollectionRequest;
use App\Modules\Sales\Requests\SaleRequest;
use App\Modules\Sales\Requests\SaleReturnRequest;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncWriteException;
use App\Modules\Vouchers\Controllers\TransferController;
use App\Modules\Vouchers\Requests\OwnerMoneyRequest;
use App\Modules\Vouchers\Requests\TransferRequest;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Model;

/**
 * Voucher (M13.12 and the modules that own each type): create and reverse
 * (FR-ID-06: a posted voucher is never updated; "ঠিক করুন" is a reverse op
 * plus a dependent create op). The payload is voucher_type and the body of
 * that type's web form (API.md: taka, Y-m-d, Bangla digits), checked by the
 * form's own request, then handed to the service the web form calls:
 *
 *   sale → SaleRequest, SalesService::createSale
 *   collection → CollectionRequest, SalesService::createCollection
 *   sale_return → SaleReturnRequest, SalesService::createReturn (plus sale_id or ref_voucher_id)
 *   expense, income → CategoryVoucherRequest, CategoryVouchers::record
 *   purchase → PurchaseRequest, PurchaseBook::purchase
 *   supplier_payment → SupplierPaymentRequest, PurchaseBook::payment
 *   account_transfer, owner_money (in, out) → TransferRequest, OwnerMoneyRequest, Vouchers::create
 *       (no token: the change's client_uuid is used)
 * All of them post on the sync channel, so a date in a closed period is
 * posted late (BR-POST-08) instead of refused, and goods really sold on the
 * phone are kept and marked as a shortage when the store holds less
 * (BR-M09.02-06), as for a bill of the offline POS. Keys the form does not know
 * (extra_meta, flags, number …) never reach a service. The web's questions
 * (below cost, more than owed, memo number seen before) never refuse an op.
 * Types SyncEntities::VOUCHER_TYPES gives no create key are refused
 * (UNSUPPORTED_ACTION): opening balances, loans, cash counts and
 * inter-business vouchers (owner_money to other_business too) are made online.
 *
 * Reverse: SalesService for sales, collections and returns, else
 * Vouchers::reverse on the sync channel. The panel's reverse rules apply
 * (VoucherAccess::reverseBlock: owner-only reversal, owner types, pairs).
 *
 * Added by hand; sale, collection, sale_return, expense and income got the
 * sync channel in batch 21 (they were refused PERIOD_LOCKED before).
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
            'sale' => SalesService::createSale($b, FormRunner::run(SaleRequest::class, $data, 'POST', [], $u)->serviceData(), $uid, 'app', Posting::SYNC)[0],
            'collection' => SalesService::createCollection($b, FormRunner::run(CollectionRequest::class, $data, 'POST', [], $u)->serviceData(), $uid, 'app', Posting::SYNC),
            'sale_return' => SalesService::createReturn($b, $this->saleOf($b, $data), FormRunner::run(SaleReturnRequest::class, $data, 'POST', [], $u)->serviceData(), $uid, 'app', Posting::SYNC),
            // One request for both types: the route's name says which.
            'expense', 'income' => CategoryVouchers::record($b, $type,
                FormRunner::run(CategoryVoucherRequest::class, $data, 'POST', [], $u, "panel.{$type}s.store")->voucherInput(), $uid, 'app', Posting::SYNC),
            'purchase' => PurchaseBook::purchase($b, FormRunner::run(PurchaseRequest::class, $data, 'POST', [], $u)->validated(), $uid, [], 'app', Posting::SYNC),
            'supplier_payment' => PurchaseBook::payment($b, FormRunner::run(SupplierPaymentRequest::class, $data, 'POST', [], $u)->validated(), $uid, 'app', Posting::SYNC),
            'account_transfer' => $this->transfer($b, $u, $data, $clientUuid),
            'owner_money' => $this->ownerMoney($b, $u, $data, $clientUuid),
            default => throw new SyncWriteException(SyncErrors::UNSUPPORTED_ACTION),
        };

        return $this->keepClientId($voucher, $clientUuid);
    }

    /** M13.08, as TransferController::store does. */
    private function transfer(Business $b, User $u, array $data, string $clientUuid): Voucher
    {
        $v = FormRunner::run(TransferRequest::class, ['token' => $clientUuid] + $data, 'POST', [], $u)->validated();
        $amount = Money::toPaisa($v['amount']);
        $charge = filled($v['charge_amount'] ?? null) ? Money::toPaisa($v['charge_amount']) : 0;

        $lines = [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $v['to_account_id'], 'amount_paisa' => $amount],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $v['from_account_id'], 'amount_paisa' => $amount],
        ];

        if ($charge > 0) {
            $account = TransferController::chargeAccount()
                ?? throw SyncWriteException::invalid(['charge_amount' => __('vouchers.errors.account_not_allowed')]);

            $lines[] = [
                'line_kind' => VoucherLine::CHARGE,
                'account_id' => $account->getKey(),
                'paid_from_account_id' => $v['charge_paid_from_account_id'] ?? $v['from_account_id'],
                'amount_paisa' => $charge,
            ];
        }

        return Vouchers::create($b, 'account_transfer', [
            'voucher_date' => $v['voucher_date'],
            'notes' => $v['notes'] ?? null,
            'client_uuid' => $clientUuid,
        ], $lines, (string) $u->getKey(), 'app', Posting::SYNC);
    }

    /** M13.09 money in or out, as OwnerMoneyController::store does; only the Owner. */
    private function ownerMoney(Business $b, User $u, array $data, string $clientUuid): Voucher
    {
        if (! VoucherAccess::isOwner()) {
            throw new SyncWriteException(SyncErrors::FORBIDDEN, __('owner_money.owner_only'));
        }

        // Sent to another business is a pair of vouchers (InterBusiness): made online.
        if (($data['direction'] ?? null) === 'other_business') {
            throw new SyncWriteException(SyncErrors::UNSUPPORTED_ACTION);
        }

        $v = FormRunner::run(OwnerMoneyRequest::class, ['token' => $clientUuid] + $data, 'POST', [], $u)->validated();

        return Vouchers::create($b, 'owner_money', [
            'voucher_date' => $v['voucher_date'],
            'notes' => $v['notes'] ?? null,
            'meta' => ['direction' => $v['direction']],
            'client_uuid' => $clientUuid,
        ], [
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $v['account_id'], 'amount_paisa' => Money::toPaisa($v['amount'])],
        ], (string) $u->getKey(), 'app', Posting::SYNC);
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
