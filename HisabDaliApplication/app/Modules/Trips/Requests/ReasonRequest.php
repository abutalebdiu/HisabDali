<?php

namespace App\Modules\Trips\Requests;

use App\Modules\Vouchers\Support\VoucherSettings;

/** M39.04 Why a trip is opened again or called off, or why a voucher is taken back. Added by hand (batch 24). */
class ReasonRequest extends TripForm
{
    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }
}
