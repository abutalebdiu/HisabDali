<?php

namespace App\Modules\Listings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Listings\Support\ListingSettings;
use App\Support\Display;
use Illuminate\Http\UploadedFile;

/** M15.11 New photos of an online product, several at once. Added by hand (batch 12). */
class ListingPhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may add photos is checked on the route (permission middleware).
        return true;
    }

    public function rules(): array
    {
        $side = (int) ListingSettings::get('photo_max_side');

        return [
            'photos' => ['required', 'array', 'max:'.(int) ListingSettings::get('max_photos')],
            'photos.*' => ['required', 'file', 'mimes:'.implode(',', (array) ListingSettings::get('photo_mimes')),
                'max:'.(int) ListingSettings::get('photo_max_kb'), "dimensions:max_width={$side},max_height={$side}"],
        ];
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        return array_values(array_filter((array) $this->file('photos'), fn ($f) => $f instanceof UploadedFile));
    }

    public function attributes(): array
    {
        return ['photos' => __('online_listings.photos.title'), 'photos.*' => __('online_listings.photos.one')];
    }

    public function messages(): array
    {
        return [
            'photos.required' => __('online_listings.photos.pick'),
            'photos.max' => __('online_listings.errors.too_many_photos', ['max' => Display::number(ListingSettings::get('max_photos'))]),
        ];
    }
}
