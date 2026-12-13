<?php

namespace App\Modules\Purchases\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Purchases\Support\PurchaseText;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M11.02 Supplier payment (prefix SP), posting rule supplier_payment.v1
 * (BR-M11.02-01):
 *
 *   the payment         Dr 2010 Payable with the supplier, total
 *   each money line     Cr its money account (cash, bank, bKash, Nagad)
 *   set-off line        Cr 1100 Receivable with the same party
 *
 * Lines: one `account` line on 2010 (side debit, the party) carrying the
 * total, then the `payment` lines, so that subtotal = total = paid and
 * due = 0 under the voucher CHECKs (FR-M11.02-01: total = paid_total).
 * Which purchases the money pays is kept in meta.allocations only
 * (PurchaseDues); the ledger does not depend on it.
 */
class SupplierPaymentType extends BaseVoucherType
{
    public function key(): string
    {
        return 'supplier_payment';
    }

    public function auditPrefix(): string
    {
        return 'core.purchase.supplier_payment';
    }

    public function memo(Voucher $voucher): ?string
    {
        $party = $voucher->party_id ? $voucher->party()->value('name') : '';

        return mb_substr(__('supplier_payments.memo.voucher', ['number' => (string) $voucher->number, 'party' => (string) $party], 'bn'), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [
            VoucherLine::ACCOUNT => [1, 1],
            VoucherLine::PAYMENT => [1, PHP_INT_MAX],
        ]);

        if (! $voucher->party_id) {
            throw new VoucherException('party_required', __('supplier_payments.messages.party_required'), ['field' => 'party_id']);
        }

        $payable = $this->account($voucher, $lines->firstWhere('line_kind', VoucherLine::ACCOUNT)->account_id);

        if ($payable->code !== PurchaseSettings::account('payable')) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        $this->requirePositive($lines);
        $receivable = PurchaseSettings::account('receivable');
        $paid = 0;

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $paid += (int) $line->amount_paisa;
            $account = $this->account($voucher, $line->account_id);

            if ($account->code === $receivable) {
                // Set-off (FR-M11.02-06): the same party, who is also a customer and owes the business at least this much.
                $party = Party::withoutGlobalScope('business')->find($voucher->party_id);

                if ((string) $line->party_id !== (string) $voucher->party_id || ! $party || ! Suppliers::hasRole($party, 'customer')) {
                    throw new VoucherException('set_off_party', __('supplier_payments.messages.setoff_not_customer'), ['field' => 'setoff_amount']);
                }

                $owes = Suppliers::receivable($voucher->business_id, $voucher->party_id);

                if ((int) $line->amount_paisa > $owes) {
                    throw new VoucherException('set_off_above_balance', __('supplier_payments.messages.setoff_too_much', [
                        'name' => $party->name, 'receivable' => PurchaseText::money(max(0, $owes)),
                    ]), ['field' => 'setoff_amount']);
                }
            } else {
                $this->paymentAccount($voucher, $line->account_id);
            }
        }

        if ($paid !== (int) $lines->firstWhere('line_kind', VoucherLine::ACCOUNT)->amount_paisa) {
            throw new VoucherException('total_mismatch', __('supplier_payments.messages.total_mismatch'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = [];
        $receivable = PurchaseSettings::account('receivable');

        foreach ($lines as $line) {
            if ($line->line_kind === VoucherLine::ACCOUNT) {
                $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => $voucher->party_id, 'operation_id' => null, 'asset_id' => null,
                    'description' => mb_substr(__('supplier_payments.memo.paid', ['number' => (string) $voucher->number], 'bn'), 0, 200)];
            } elseif ($line->line_kind === VoucherLine::PAYMENT) {
                $isSetOff = $this->account($voucher, $line->account_id)->code === $receivable;
                $rows[] = ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa,
                    'party_id' => $isSetOff ? $voucher->party_id : null, 'operation_id' => null, 'asset_id' => null,
                    'description' => $isSetOff ? mb_substr(__('supplier_payments.memo.setoff', ['number' => (string) $voucher->number], 'bn'), 0, 200) : null];
            }
        }

        return $rows;
    }
}
