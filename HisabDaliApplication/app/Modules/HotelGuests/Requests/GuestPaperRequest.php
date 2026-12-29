<?php

namespace App\Modules\HotelGuests\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Models\HotelGuestPaper;
use App\Modules\HotelGuests\Support\GuestPapers;
use App\Modules\HotelGuests\Support\GuestSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** M69.03 The identity paper of one guest. Nothing of it comes back into the session when it is refused; whether it may be kept at all is asked by GuestPapers. Added by hand (batch 41). */
class GuestPaperRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['visa'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('number')) && $this->merge(['number' => GuestPapers::clean(BanglaInput::digits($this->input('number')))]);
    }

    public function rules(): array
    {
        $picture = ['nullable', 'file', 'image', 'mimes:'.implode(',', (array) GuestSettings::get('photo_mimes')), 'max:'.(int) GuestSettings::get('photo_kb')];

        return [
            'kind' => ['required', ...FieldRules::oneOf(HotelGuest::PAPERS)],
            'number' => ['nullable', 'string', $this->input('kind') === 'nid' ? 'regex:/^(?:\d{10}|\d{13}|\d{17})$/' : 'regex:/^[A-Z0-9]{6,25}$/'],
            'valid_until' => ['nullable', ...FieldRules::planDate()],
            'visa' => ['nullable', ...FieldRules::shortText(120)],
            'front' => $picture, 'back' => $picture,
            'drop' => ['nullable', 'array'], 'drop.*' => ['string', 'in:'.implode(',', array_keys(HotelGuestPaper::PICTURES))],
        ];
    }

    public function messages(): array
    {
        return ['number.regex' => __('hotel_papers.errors.'.($this->input('kind') === 'nid' ? 'nid' : 'number'))];
    }

    public function attributes(): array
    {
        return (array) __('hotel_papers.fields');
    }

    /** @return array<string, UploadedFile> */
    public function pictures(): array
    {
        return array_filter(['front' => $this->file('front'), 'back' => $this->file('back')]);
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator, redirect()->to($this->getRedirectUrl())->withErrors($validator->errors()));
    }
}
