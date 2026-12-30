<?php

namespace App\Modules\AdWriter\Requests;

use App\Http\Requests\FormRequest;
use Illuminate\Http\UploadedFile;

/** M80.17 An ad that begins with pictures. What is wrong with a single file is said by AdPhotos, the good ones are kept. Added by hand (batch 48). */
class AdPhotoStartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['photos' => ['required', 'array', 'max:20']];
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        return array_values(array_filter((array) $this->file('photos'), fn ($f) => $f instanceof UploadedFile));
    }

    public function messages(): array
    {
        return ['photos.required' => __('ad_writer.no_ai.photos')];
    }

    protected function getRedirectUrl(): string
    {
        return route('ads.create');
    }
}
