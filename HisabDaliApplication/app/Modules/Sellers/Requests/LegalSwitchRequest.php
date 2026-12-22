<?php

namespace App\Modules\Sellers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sellers\Support\SellerSettings;
use App\Support\FieldRules;

/**
 * M24.05 Opens or closes a "needs a licence" rule after the legal answer
 * (G3), with a note of where the permission is written. Added by hand
 * (batch 10).
 */
class LegalSwitchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['legal_note'];
    }

    public function rules(): array
    {
        [$min, $max] = SellerSettings::reason();

        return [
            'open' => ['required', 'boolean'],
            'legal_note' => ['required', 'min:'.$min, ...FieldRules::shortText($max)],
        ];
    }

    public function attributes(): array
    {
        return ['open' => __('moderation_rules.fields.legal_open'), 'legal_note' => __('moderation_rules.legal.note')];
    }
}
