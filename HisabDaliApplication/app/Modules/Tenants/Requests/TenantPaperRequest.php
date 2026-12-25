<?php

namespace App\Modules\Tenants\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Tenants\Models\TenantPaper;
use App\Support\Display;
use App\Support\FieldRules;
use App\Support\OldInput;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** M55.01 NID, pictures and who to call of a tenant: all optional. What is secret never comes back in the session. Added by hand (batch 33). */
class TenantPaperRequest extends FormRequest
{
    /** Never written into the session when the form comes back. */
    public const SECRET = ['nid', 'emergency_mobile', 'emergency_name', 'photo', 'nid_front', 'nid_back'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['nid'];
    }

    protected function mobileFields(): array
    {
        return ['emergency_mobile'];
    }

    protected function textFields(): array
    {
        return ['emergency_name', 'emergency_relation'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['nid' => is_string($this->input('nid')) ? str_replace(['-', '.', ' '], '', $this->input('nid')) : $this->input('nid'), 'emergency_name' => People::cleanName($this->input('emergency_name'))]);
    }

    public function rules(): array
    {
        $picture = ['nullable', 'file', 'image', 'mimes:'.implode(',', (array) RentSettings::get('photo_mimes')), 'max:'.(int) RentSettings::get('photo_kb')];

        return [
            'nid' => ['nullable', 'string', 'regex:/^(?:'.implode('|', array_map(fn ($n) => '\d{'.(int) $n.'}', (array) RentSettings::get('nid_lengths'))).')$/'],
            'remove_nid' => ['nullable', 'boolean'], 'remove_emergency_mobile' => ['nullable', 'boolean'],
            'emergency_name' => ['nullable', ...FieldRules::personName()],
            'emergency_relation' => ['nullable', ...FieldRules::shortText(40)],
            'emergency_mobile' => ['nullable', ...FieldRules::mobile()],
            'photo' => $picture, 'nid_front' => $picture, 'nid_back' => $picture,
            'drop' => ['nullable', 'array'], 'drop.*' => ['string', 'in:'.implode(',', array_keys(TenantPaper::PICTURES))],
        ];
    }

    public function attributes(): array
    {
        return (array) __('rent_papers.fields');
    }

    public function messages(): array
    {
        return ['nid.regex' => __('rent_papers.errors.nid', ['lengths' => Display::digits(implode(', ', (array) RentSettings::get('nid_lengths')))])];
    }

    /** @return array<string, UploadedFile> */
    public function pictures(): array
    {
        return array_filter(array_map(fn (string $k) => $this->file($k), array_combine($k = array_keys(TenantPaper::PICTURES), $k)));
    }

    /** @return list<string> */
    public function dropped(): array
    {
        return array_values((array) ($this->validated('drop') ?? []));
    }

    protected function failedValidation(Validator $validator): void
    {
        // A list sent for a single box cannot stand in the form that comes back.
        OldInput::tidy(new ValidationException($validator), $this);

        throw new ValidationException($validator, redirect()->to($this->getRedirectUrl())->withInput($this->except(self::SECRET))->withErrors($validator->errors()));
    }
}
