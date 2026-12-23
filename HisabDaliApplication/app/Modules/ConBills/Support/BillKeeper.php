<?php

namespace App\Modules\ConBills\Support;

use App\Models\Voucher;
use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Models\ConDeduction;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Facades\DB;

/**
 * M45.05 A voucher of a contractor's bills that is taken back, from
 * whatever page: the other way round of the writing. A bill only when it is
 * the last one passed and nothing was paid on it; an advance only while the
 * bills did not take it off; money that was kept back or given as security
 * only while it is all still there. Added by hand (batch 28).
 */
final class BillKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, ConBooks::TYPES, true)) {
            return;
        }

        match ($voucher->voucher_type) {
            'con_bill' => self::bill($voucher),
            'con_receipt' => self::receipt($voucher),
            'con_security' => self::security($voucher),
            default => self::settle($voucher),
        };
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'con_bill' && ($bill = self::billOf($voucher)) !== null) {
            Bills::uncertify($bill);
        }

        if ($voucher->voucher_type === 'con_settle' && ($entry = ClientMoney::entryOf($voucher)) !== null) {
            ConDeduction::query()->withoutGlobalScope('business')->where('settled_entry_id', $entry->getKey())->update(['settled_entry_id' => null, 'updated_at' => now()]);
        }
    }

    public static function billOf(Voucher $voucher): ?ConBill
    {
        return $voucher->voucher_type === 'con_bill' ? ConBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    public static function securityOf(Voucher $voucher): ?ConSecurity
    {
        return $voucher->voucher_type === 'con_security' ? ConSecurity::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    private static function bill(Voucher $voucher): void
    {
        if (($bill = self::billOf($voucher)) === null) {
            return;
        }

        $project = Projects::lock($bill->project);
        $bill->refresh();
        ConBill::query()->withoutGlobalScope('business')->where('project_id', $project->getKey())->where('state', ConBill::CERTIFIED)->where('no', '>', $bill->no)->exists() && self::refuse('later_bill_first');
        $bill->payments()->whereHas('entry', fn ($q) => $q->standing())->exists() && self::refuse('payment_first');
        ConBooks::balance($project, ConBooks::RETENTION) < $bill->retention_paisa && self::refuse('retention_first');
    }

    private static function receipt(Voucher $voucher): void
    {
        if (($entry = ClientMoney::entryOf($voucher)) === null) {
            return;
        }

        $project = Projects::lock($entry->project);
        $entry->deductions()->whereNotNull('settled_entry_id')->exists() && self::refuse('settled_first');
        $entry->kind === 'advance' && -ConBooks::balance($project, ConBooks::ADVANCE) < $entry->amount_paisa && self::refuse('advance_used');
        $entry->retention_paisa > 0 && ConBooks::balance($project, ConBooks::RETENTION) < $entry->retention_paisa && self::refuse('retention_first');
    }

    private static function security(Voucher $voucher): void
    {
        if (($security = self::securityOf($voucher)) === null) {
            return;
        }

        Projects::lock($security->project);
        $security->steps()->standing()->exists() && self::refuse('security_first');
    }

    private static function settle(Voucher $voucher): void
    {
        $entry = ClientMoney::entryOf($voucher);

        if ($entry instanceof ConMoneyEntry) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['con.settle:'.$entry->business_id]);
            $ids = array_filter([$entry->project_id, ...ConDeduction::query()->withoutGlobalScope('business')->where('settled_entry_id', $entry->getKey())->pluck('project_id')->all()]);
            ConProject::query()->withoutGlobalScope('business')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
        }
    }

    private static function refuse(string $reason): never
    {
        throw new VoucherException('con_'.$reason, __('con_bills.errors.'.$reason), ['field' => 'reason']);
    }
}
