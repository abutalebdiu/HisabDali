<?php

namespace App\Modules\Listings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Listings\Support\ListingSettings;
use App\Support\Display;

/** M15.10 The stock products ticked to be put online together. Added by hand (batch 12). */
class ListingBulkAddRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may send this form is checked on the route (permission middleware).
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:'.(int) ListingSettings::get('bulk_max')],
            'items.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => __('listing_bulk.errors.none_ticked'),
            'items.max' => __('listing_bulk.errors.too_many', ['max' => Display::number((int) ListingSettings::get('bulk_max'))]),
        ];
    }
}
