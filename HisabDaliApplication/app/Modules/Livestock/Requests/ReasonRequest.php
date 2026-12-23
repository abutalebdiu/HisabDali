<?php

namespace App\Modules\Livestock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M30.02 Why something is taken back; where a voucher goes with it, as long as the reason of a voucher has to be. Added by hand (batch 25). */
class ReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public static function least(?LivestockRecord $record): int
    {
        return $record?->voucher_id !== null || $record === null ? VoucherSettings::range('reason')[0] : (int) LivestockSettings::get('reason')[0];
    }

    public function rules(): array
    {
        $record = $this->route('record');

        return ['reason' => ['required', 'string', 'min:'.self::least($record instanceof LivestockRecord ? $record : null), 'max:200']];
    }

    public function attributes(): array
    {
        return ['reason' => __('livestock.fields.reason')];
    }
}
