<?php

namespace App\Modules\Labour\Support;

use App\Models\Voucher;
use App\Modules\ConLabour\Support\WorkerAdvances;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M07.03 A voucher of a worker's money is taken back, from whatever page: an
 * advance that was already taken off wages or came back stays until that is
 * taken back first (FR-M07.03-11); the row of a wage payment follows its
 * voucher (both lines come back at once, FR-M07.03-12). Added by hand (batch 50).
 */
final class WageKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, WageMoney::TYPES, true)) {
            return;
        }

        $id = (string) $voucher->business_id;
        BooksLock::papers([(string) $voucher->getKey()], [$id]);
        $worker = Worker::query()->withoutGlobalScope('business')->where('business_id', $id)->where('party_id', $voucher->party_id)->lockForUpdate()->first();

        if ($voucher->voucher_type === 'wage_advance' && $voucher->fresh()?->isPosted() && (int) $voucher->total_paisa > WorkerAdvances::free($id, (string) $voucher->party_id)) {
            throw new VoucherException('advance_used', __('wage_advances.errors.reverse_used', ['name' => (string) $worker?->party?->name]), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'wage_payment') {
            WagePayment::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('status', WagePayment::POSTED)
                ->update(['status' => WagePayment::REVERSED, 'reverse_reason' => $voucher->reversal_reason, 'reversed_at' => $voucher->reversed_at, 'reversed_by' => $voucher->reversed_by, 'updated_at' => now()]);
        }
    }
}
