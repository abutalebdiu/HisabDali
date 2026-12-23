<?php

namespace App\Modules\QrMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrMessages\Models\QrMessageReport;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Support\FieldRules;

/** M35.04 What HisabDali does with a report, and the words the business reads. Added by hand (batch 23). */
class QrDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['answer'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) QrMessageSettings::get('note');

        return ['result' => ['required', ...FieldRules::oneOf(QrMessageReport::RESULTS)], 'answer' => ['required', 'string', 'min:'.$min, 'max:'.min(500, $max)]];
    }

    public function attributes(): array
    {
        return (array) __('qr_messages.fields');
    }
}
