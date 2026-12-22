<?php

namespace App\Modules\Pos\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Requests\PosSaleRequest;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Sync\Support\SyncWriteException;
use App\Support\FieldRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * M14.06 The writer of the sync entity "pos_bill" (app/Modules/Pos/sync.php):
 * a POS bill made without internet, sent by the counter page's own queue or
 * by the phone app with POST /panel/api/sync/push. Create only; a wrong
 * bill is reversed like any sale. Written by hand (batch 10).
 *
 * The body is the counter's form (PosSaleRequest) plus outlet_id,
 * device_time (ISO 8601), device_total (taka) and slip_no; see OFFLINE.md.
 *
 * This is a plain object with a create() method, which SyncInbox calls as
 * create($business, $user, $data, $clientUuid) and wraps in one
 * transaction; the client id is the bill's id on the device.
 */
final class PosBillWriter
{
    public function create(Business $b, User $u, array $data, string $clientUuid): Voucher
    {
        $device = Validator::make($data, [
            'outlet_id' => ['required', 'uuid'],
            'device_time' => ['required', 'date'],
            'device_total' => ['nullable', ...FieldRules::moneyOrZero()],
            'slip_no' => ['nullable', 'string', 'max:20'],
        ], [], [
            'outlet_id' => __('pos.outlet'),
            'device_time' => __('pos.offline.device_time'),
            'device_total' => __('pos.total'),
            'slip_no' => __('pos.offline.slip_no'),
        ])->validate();

        $outlet = Outlet::withoutGlobalScope('business')->where('business_id', $b->getKey())->find(Str::lower($device['outlet_id']));

        if (! $outlet) {
            throw SyncWriteException::invalid(['outlet_id' => __('pos.errors.no_outlet')]);
        }

        $form = FormRunner::run(PosSaleRequest::class, ['client_uuid' => $clientUuid] + $data, 'POST', [], $u);

        try {
            return PosOfflineBill::create($b, $outlet, $form->serviceData(), $device, $clientUuid, (string) $u->getKey());
        } catch (PosException $e) {
            throw SyncWriteException::invalid([$e->field() => $e->userMessage()]);
        } catch (SalesException $e) {
            throw SyncWriteException::invalid([$e->field => $e->userMessage()]);
        }
    }
}
