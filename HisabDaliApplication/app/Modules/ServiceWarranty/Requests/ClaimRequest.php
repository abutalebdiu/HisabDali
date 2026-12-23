<?php

namespace App\Modules\ServiceWarranty\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;

/** M81.13 "আবার আসুন": what is wrong, with pictures like those of a booking. Whose booking it is is decided in Claims. Added by hand (batch 24). */
class ClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['claim_words'];
    }

    public function rules(): array
    {
        return [
            'claim_words' => ['required', 'min:5', ...FieldRules::longText(500)],
            'claim_photos' => ['nullable', 'array', 'max:'.(int) ServiceSettings::get('photos_max')],
            'claim_photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) BookingRules::get('photo_kb')],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        return array_values(array_filter((array) $this->file('claim_photos', []), fn ($f) => $f instanceof UploadedFile));
    }

    public function attributes(): array
    {
        return ['claim_words' => __('service_warranty.fields.words'), 'claim_photos' => __('service_warranty.fields.photos'), 'claim_photos.*' => __('service_warranty.fields.photos')];
    }
}
