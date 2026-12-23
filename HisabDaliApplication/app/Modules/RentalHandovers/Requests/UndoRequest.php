<?php

namespace App\Modules\RentalHandovers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M39.02 Why a handover is undone. Added by hand (batch 24). */
class UndoRequest extends FormRequest
{
    /** Each side has its own form on the same page. */
    public function authorize(): bool
    {
        $this->errorBag = 'undo_'.$this->route('handover')->side;

        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.min(200, $max)]];
    }

    public function attributes(): array
    {
        return (array) __('rental_handovers.fields');
    }
}
