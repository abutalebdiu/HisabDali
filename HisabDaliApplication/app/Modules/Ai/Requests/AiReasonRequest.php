<?php

namespace App\Modules\Ai\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ai\Support\AiSettings;
use App\Support\FieldRules;

/**
 * A reason of 10 to 250 characters for the admin AI actions: activate or
 * retire a prompt version (M36.01 §2), revoke a limit override (M36.07
 * BR-M36.07-06). Added by hand.
 */
class AiReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = AiSettings::range('prompt.reason');

        return ['reason' => ['required', 'min:'.$min, ...FieldRules::shortText($max)]];
    }

    public function attributes(): array
    {
        return ['reason' => __('ai_limits.fields.reason')];
    }
}
