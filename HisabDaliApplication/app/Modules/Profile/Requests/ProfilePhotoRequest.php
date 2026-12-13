<?php

namespace App\Modules\Profile\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Profile\Support\ProfileSettings;

/**
 * M01.03 Profile photo upload (web form and POST /account/api/me/attachments).
 * Added by hand. JPEG, PNG or WebP (SRS M01.03 §2), at most
 * profile.photo_max_kb (10 MB, MSG-M01.03-02).
 */
class ProfilePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return self::fieldRules();
    }

    public static function fieldRules(): array
    {
        $mimes = (array) ProfileSettings::get('photo_mimes');

        return [
            'photo' => ['required', 'file', 'mimetypes:'.implode(',', $mimes), 'max:'.(int) ProfileSettings::get('photo_max_kb')],
        ];
    }

    public static function fieldMessages(): array
    {
        return [
            'photo.max' => __('profile.msg.photo_too_large'),
            'photo.mimetypes' => __('profile.msg.photo_kind'),
            'photo.uploaded' => __('profile.msg.photo_too_large'),
        ];
    }

    public function messages(): array
    {
        return self::fieldMessages();
    }

    public function attributes(): array
    {
        return ['photo' => __('profile.fields.photo')];
    }
}
