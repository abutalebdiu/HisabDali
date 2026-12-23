<?php

namespace App\Modules\QrMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrMessages\Models\QrMessageReport;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Support\FieldRules;

/** M35.04 Tell HisabDali about a message. Added by hand (batch 23). */
class QrReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) QrMessageSettings::get('note');

        return ['reason' => ['required', ...FieldRules::oneOf(QrMessageReport::REASONS)], 'note' => ['nullable', 'required_if:reason,other', 'string', 'min:'.$min, 'max:'.min(500, $max)]];
    }

    public function attributes(): array
    {
        return (array) __('qr_messages.fields');
    }
}
