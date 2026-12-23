<?php

namespace App\Modules\IdentityChecks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\IdentityChecks\Models\IdentityPaper;
use App\Modules\IdentityChecks\Support\IdentitySettings;
use App\Support\Display;
use App\Support\FieldRules;
use App\Support\Security\SensitiveFields;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/** M80.13 What a person sends to be verified. The NID number (nid_no) is never put back into the form or the session: bootstrap/app.php, dontFlash. Added by hand (batch 22). */
class IdentitySendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // Bangla digits, dashes and spaces are only for reading; letters stay, so that the rule finds them.
        $typed = is_string($this->input('nid_no')) ? str_replace(['-', '.', ' ', "\u{00A0}"], '', (string) SensitiveFields::normalize('text', $this->input('nid_no'))) : null;
        $this->merge(['nid_no' => $typed, 'agree' => $this->boolean('agree')]);
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', ...FieldRules::personName()],
            'nid_no' => ['required', 'string', self::nidRule()],
            'birth_date' => ['required', 'date_format:Y-m-d', 'after:1920-01-01', 'before_or_equal:'.Carbon::now('Asia/Dhaka')->subYears((int) IdentitySettings::get('min_age'))->toDateString()],
            'papers' => ['nullable', 'array'],
            'agree' => ['accepted'],
        ];

        foreach (IdentityPaper::KINDS as $kind) {
            $rules['papers.'.$kind] = ['required', 'file', 'image', 'mimes:'.implode(',', (array) IdentitySettings::get('photo_mimes')), 'max:'.(int) IdentitySettings::get('photo_kb')];
        }

        return $rules;
    }

    /** 10, 13 or 17 figures. */
    public static function nidRule(): string
    {
        return 'regex:/^(?:'.implode('|', array_map(fn ($n) => '\d{'.(int) $n.'}', (array) IdentitySettings::get('nid_lengths'))).')$/';
    }

    public static function nidWords(): string
    {
        return (string) __('identity_checks.errors.nid', ['lengths' => Display::digits(implode(', ', (array) IdentitySettings::get('nid_lengths')))]);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $nid = (string) $this->input('nid_no');

            // The long form of an old NID begins with the year of birth.
            if (strlen($nid) === 17 && $validator->errors()->isEmpty() && substr($nid, 0, 4) !== substr((string) $this->input('birth_date'), 0, 4)) {
                $validator->errors()->add('nid_no', __('identity_checks.errors.nid_year'));
            }

            // The same picture twice is a slip.
            $seen = [];
            foreach (IdentityPaper::KINDS as $kind) {
                $file = $this->file('papers.'.$kind);

                if ($file instanceof UploadedFile && $file->isValid()) {
                    $hash = hash_file('sha256', $file->getRealPath());
                    in_array($hash, $seen, true) && $validator->errors()->add('papers.'.$kind, __('identity_checks.errors.same_picture'));
                    $seen[] = $hash;
                }
            }
        }];
    }

    /** @return array{name: string, nid: string, birth_date: string} */
    public function details(): array
    {
        return ['name' => (string) $this->validated('name'), 'nid' => (string) $this->validated('nid_no'), 'birth_date' => (string) $this->validated('birth_date')];
    }

    /** @return array<string, UploadedFile> */
    public function pictures(): array
    {
        return (array) $this->validated('papers');
    }

    public function messages(): array
    {
        return [
            'nid_no.regex' => self::nidWords(),
            'birth_date.before_or_equal' => __('identity_checks.errors.too_young', ['age' => Display::number((int) IdentitySettings::get('min_age'))]),
            'agree.accepted' => __('identity_checks.errors.agree'),
        ];
    }

    public function attributes(): array
    {
        return ['name' => __('identity_checks.fields.name'), 'nid_no' => __('identity_checks.fields.nid'), 'birth_date' => __('identity_checks.fields.birth_date')]
            + collect(IdentityPaper::KINDS)->mapWithKeys(fn ($k) => ['papers.'.$k => __('identity_checks.papers.'.$k)])->all();
    }
}
