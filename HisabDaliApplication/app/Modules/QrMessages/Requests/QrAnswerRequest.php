<?php

namespace App\Modules\QrMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrMessages\Support\QrMessageSettings;

/** M35.04 What the business answers. Added by hand (batch 23). */
class QrAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['body'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) QrMessageSettings::get('answer');

        return ['body' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function attributes(): array
    {
        return ['body' => __('qr_messages.panel.answer')];
    }
}
