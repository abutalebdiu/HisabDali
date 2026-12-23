<?php

namespace App\Modules\CityBus\Requests;

use App\Modules\Vouchers\Support\VoucherSettings;

/** M40.03 Why something of a bus is taken back. Added by hand (batch 26). */
class ReasonRequest extends BusForm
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
