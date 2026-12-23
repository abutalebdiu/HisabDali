<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\User;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Harvests\Requests\HarvestRequest;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Support\StockSettings;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncWriteException;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Database\Eloquent\Model;

/**
 * Harvest (M08.01): create and reverse. The payload is the harvest form
 * (HarvestRequest::serviceData); HarvestService posts the stock and the
 * voucher on the SYNC channel, so a date before the lock date is posted
 * late and flagged rather than refused (FR-M25.05-08). The web's
 * "over the plan" question only warns, so it never refuses an op. Reverse
 * takes payload reason (StockSettings harvest_reason range). A correction
 * is a reverse plus a new create from the phone.
 * Added by hand.
 */
class HarvestWriter extends BaseWriter
{
    protected function entity(): string
    {
        return 'harvest';
    }

    protected function model(): string
    {
        return Harvest::class;
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        /** @var HarvestRequest $request */
        $request = FormRunner::run(HarvestRequest::class, $data, 'POST', [], $u);

        return HarvestService::create($b, $request->serviceData(), Posting::SYNC, (string) $u->getKey(), null, $clientUuid);
    }

    protected function reverseRecord(Business $b, User $u, Model $record, string $reason, array $data): Model
    {
        /** @var Harvest $record */
        if ($record->isReversed()) {
            throw new SyncWriteException(SyncErrors::INVALID_TRANSITION);
        }

        [$min, $max] = StockSettings::range('harvest_reason');

        if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
            throw SyncWriteException::invalid(['reason' => __('validation.between.string', ['attribute' => __('harvests.actions.reason'), 'min' => $min, 'max' => $max])]);
        }

        // Only the owner takes back, where the business asks for it: on the phone as on the pages (batch 28).
        if (VoucherAccess::ownerOnlyReverse($b) && ! VoucherAccess::isOwner()) {
            throw new SyncWriteException(SyncErrors::FORBIDDEN, __('vouchers.owner_must_reverse'));
        }

        return HarvestService::reverse($record, $reason, Posting::SYNC, (string) $u->getKey());
    }
}
