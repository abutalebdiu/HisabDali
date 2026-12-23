<?php

namespace App\Modules\AirTickets\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M44.04 Why a ticket is void or a refund is taken back; as long as the books want a reason to be. Added by hand (batch 27). */
class TicketReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.min(200, $max)], 'mistake' => ['nullable', 'boolean']];
    }

    public function attributes(): array
    {
        return ['reason' => __('air_tickets.reason')];
    }
}
