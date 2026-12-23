<?php

namespace App\Modules\PressOutside\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * WO · press_outside (press_outside.v1, M46.05): the bill of a supplier for
 * printing work that was done outside. Dr 5965 for each job, with the job as
 * operation (meta job_id of the line; none for work without a job) / Cr the
 * money that was paid now, the rest Cr 2010 the supplier. Made through
 * Support\OutsideBills; a reversal from the general page is followed by
 * OutsideKeeper. [To confirm with the accountant.] Added by hand (batch 29).
 */
final class PressOutsideType extends BaseVoucherType
{
    public const COST = '5965';

    public const PAYABLE = '2010';

    public function key(): string
    {
        return 'press_outside';
    }

    public function auditPrefix(): string
    {
        return 'service.press.outside.voucher';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 200], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);
        $voucher->party_id ?? throw new VoucherException('press_outside_supplier', __('press_outside.errors.supplier'), ['field' => 'party_id']);
        $jobs = [];

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            if ((string) $this->account($voucher, $line->account_id)->code !== self::COST) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }

            ($job = data_get($line->meta, 'job_id')) !== null && $jobs[(string) $job] = true;
        }

        if ($jobs !== [] && PressJob::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereKey(array_keys($jobs))->count() !== count($jobs)) {
            throw new VoucherException('foreign_reference', __('vouchers.errors.foreign_reference'));
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = [];

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $job = data_get($line->meta, 'job_id');
            $rows[$job ?? '-'] ??= ['account' => $line->account_id, 'debit' => 0, 'party_id' => null, 'asset_id' => null, 'operation_id' => $job, 'description' => $line->description];
            $rows[$job ?? '-']['debit'] += (int) $line->amount_paisa;
        }

        $rows = array_values($rows);

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $pay) {
            $rows[] = ['account' => $pay->account_id, 'credit' => (int) $pay->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null];
        }

        if (($due = (int) $voucher->total_paisa - (int) $voucher->paid_paisa) > 0) {
            $rows[] = ['account' => self::PAYABLE, 'credit' => $due, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null];
        }

        return $rows;
    }
}
