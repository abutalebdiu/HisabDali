<?php

namespace App\Modules\Listings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Listings\Support\ListingSettings;
use App\Support\Display;
use App\Support\FieldRules;

/** M15.10 Many online products switched on or off from their list. Added by hand (batch 12). */
class ListingBulkStateRequest extends FormRequest
{
    public const ACTIONS = ['live', 'pause'];

    public function authorize(): bool
    {
        // Who may send this form is checked on the route (permission middleware).
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', ...FieldRules::oneOf(self::ACTIONS)],
            'ids' => ['required', 'array', 'max:'.(int) ListingSettings::get('bulk_max')],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'ids.required' => __('listing_bulk.errors.none_ticked'),
            'ids.max' => __('listing_bulk.errors.too_many', ['max' => Display::number((int) ListingSettings::get('bulk_max'))]),
        ];
    }
}
