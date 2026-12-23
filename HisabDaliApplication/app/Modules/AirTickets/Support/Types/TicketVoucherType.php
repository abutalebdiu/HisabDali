<?php

namespace App\Modules\AirTickets\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\AirTickets\Support\TicketMoney;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M44.04 What the two vouchers of air tickets share: one line on 1100 for
 * what the customer pays or gets (the total of the voucher), up to ten money
 * lines, and in meta what the supplier takes or gives back (2010 of the
 * supplier) and what the agency earns, keeps or loses. The agency sells
 * somebody else's service, so only its own part is income, never the whole
 * price. [Net and not gross: to confirm with the accountant, G4.] Added by
 * hand (batch 27).
 */
abstract class TicketVoucherType extends BaseVoucherType
{
    /** @return list<array{0: string, 1: string, 2: int}> code, side and paisa of everything beside the customer and the money, from the meta */
    abstract protected function rest(array $meta): array;

    /** Side of the customer: debit when he pays, credit when he gets something back. */
    abstract protected function customerSide(): string;

    public function auditPrefix(): string
    {
        return 'service.travel.'.$this->key();
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [0, 10]]);
        $line = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();

        if ($this->account($voucher, $line->account_id)->code !== TicketMoney::DUE || $line->side !== $this->customerSide()) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        foreach ($money = $this->ofKind($lines, VoucherLine::PAYMENT) as $pay) {
            $this->paymentAccount($voucher, $pay->account_id);
        }

        $this->requirePositive($money);

        if ($voucher->party_id === null && (int) $voucher->paid_paisa !== (int) $voucher->total_paisa) {
            throw new VoucherException('ticket_party', __('air_tickets.errors.walk_in_pays'), ['field' => 'party_id']);
        }

        $meta = (array) $voucher->meta;
        $sum = $this->customerSide() === 'debit' ? (int) $voucher->total_paisa : -(int) $voucher->total_paisa;
        $any = (int) $voucher->total_paisa > 0;

        foreach ($this->rest($meta) as [$code, $side, $paisa]) {
            if ($paisa < 0) {
                throw new VoucherException('ticket_sums', __('air_tickets.errors.voucher_sums'));
            }

            $sum += $side === 'debit' ? $paisa : -$paisa;
            $any = $any || $paisa > 0;

            if ($code === TicketMoney::PAYABLE && $paisa > 0 && ! TicketMoney::isParty((string) $voucher->business_id, (string) ($meta['supplier_id'] ?? ''))) {
                throw new VoucherException('ticket_supplier', __('air_tickets.errors.supplier'), ['field' => 'supplier_id']);
            }
        }

        if ($sum !== 0 || ! $any) {
            throw new VoucherException('ticket_sums', __('air_tickets.errors.voucher_sums'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $meta = (array) $voucher->meta;
        $side = $this->customerSide();
        $rows = [];

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $rows[] = ['account' => $line->account_id, $side => (int) $line->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null];
        }

        if (($due = (int) $voucher->total_paisa - (int) $voucher->paid_paisa) > 0) {
            $rows[] = ['account' => TicketMoney::DUE, $side => $due, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null];
        }

        foreach ($this->rest($meta) as [$code, $at, $paisa]) {
            if ($paisa > 0) {
                $owed = $code === TicketMoney::PAYABLE;
                $rows[] = ['account' => $owed ? $code : TicketMoney::accountId($voucher->business_id, $code), $at => $paisa, 'party_id' => $owed ? $meta['supplier_id'] : null, 'asset_id' => null, 'operation_id' => $owed ? null : $voucher->operation_id];
            }
        }

        return $rows;
    }
}
