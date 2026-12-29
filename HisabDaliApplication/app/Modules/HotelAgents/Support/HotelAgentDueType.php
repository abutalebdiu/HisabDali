<?php

namespace App\Modules\HotelAgents\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * HG · hotel_agent_due (hotel_agent_due.v1, M69.05): a guest paid the online
 * travel agent and not the hotel, so what the guest owes for the stay is owed
 * by the agent. No money moves and nothing is earned by it.
 *
 *   Dr 1100 (agent, the stay)   the sum (account line, meta.agent_id)
 *   Cr 1100 (guest, the stay)
 *
 * The header names the stay (operation_id) and the guest (party_id). What the
 * agent then pays is an ordinary collection from the agent; its commission is
 * an ordinary expense owed to it (5954, 2010), set off with party_set_off.
 * Only HotelAgents writes it. [To confirm with the accountant, G4.] Added by
 * hand (batch 41).
 */
final class HotelAgentDueType extends BaseVoucherType
{
    public const DUE = '1100';

    public function key(): string
    {
        return 'hotel_agent_due';
    }

    public function auditPrefix(): string
    {
        return 'service.hotel.agent.due';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1]]);
        $this->requirePositive($lines);
        $line = $lines->first();

        if ($this->account($voucher, $line->account_id)->code !== self::DUE) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        $agent = (string) data_get($line->meta, 'agent_id');

        if ($voucher->operation_id === null || $voucher->party_id === null || $agent === '' || $agent === (string) $voucher->party_id
            || ! Party::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereKey($agent)->exists()) {
            throw new VoucherException('agent_parts', __('hotel_agents.errors.voucher_parts'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $line = $lines->first();
        $row = fn (string $side, string $party) => ['account' => $line->account_id, $side => (int) $line->amount_paisa, 'party_id' => $party, 'asset_id' => null, 'operation_id' => $voucher->operation_id];

        return [$row('debit', (string) data_get($line->meta, 'agent_id')), $row('credit', (string) $voucher->party_id)];
    }
}
