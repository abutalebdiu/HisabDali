<?php

namespace App\Modules\Quotations\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Support\FieldRules;

/**
 * M12.07 The owner's quotation settings: how many days a new quotation is
 * valid, and the terms it starts with. Added by hand.
 */
class QuotationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['valid_days'];
    }

    protected function textFields(): array
    {
        return ['terms'];
    }

    public function rules(): array
    {
        [$min, $max] = QuotationSettings::range('valid_days_range');

        return [
            'valid_days' => ['required', ...FieldRules::count($min, $max)],
            'terms' => ['nullable', ...FieldRules::longText((int) QuotationSettings::get('terms_max'))],
        ];
    }

    public function attributes(): array
    {
        return [
            'valid_days' => __('quotations.settings.valid_days'),
            'terms' => __('quotations.settings.terms'),
        ];
    }
}
