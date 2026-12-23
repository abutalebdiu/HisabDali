<?php

namespace App\Modules\LaundryOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaundryPrices\Support\LaundrySettings;

/** M43.01 Pictures of the clothes of an order. Added by hand (batch 27). */
class PhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    public function rules(): array
    {
        return ['photos' => ['required', 'array', 'max:'.LaundrySettings::get('photos')], 'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240']];
    }

    public function attributes(): array
    {
        return ['photos' => __('laundry_orders.fields.photos'), 'photos.*' => __('laundry_orders.fields.photos')];
    }
}
