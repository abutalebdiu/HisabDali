<?php

namespace App\Modules\Profile\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Profile\Support\ProfileLocation;
use App\Modules\Profile\Support\ProfileSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M01.03 Profile form on the website (/account/profile). Added by hand.
 * Fields from SRS M01.03 §2: name (BR-TXT-06, 2–100 letters), locale (bn or
 * en), the area picker (one id per level, the lowest kept) and the house
 * address (≤ 250 after BR-TXT-01; digits in it are kept as typed, §9 Mixed
 * digits). The mobile number is not here (M01.06).
 */
class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function textFields(): array
    {
        return ['name', 'address_line'];
    }

    /** Rules shared with the JSON API (PATCH /account/api/me). */
    public static function fieldRules(bool $partial = false): array
    {
        // PATCH: a key left out is not changed; a key sent empty is refused (§9 "Name cleared").
        $need = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$need, ...FieldRules::personName()],
            'locale' => [...$need, ...FieldRules::oneOf(['bn', 'en'])],
            'address_line' => ['nullable', ...FieldRules::longText((int) ProfileSettings::get('address_max'))],
        ];
    }

    public function rules(): array
    {
        $rules = self::fieldRules();

        foreach (ProfileLocation::levels() as $level) {
            $rules[ProfileLocation::field($level)] = ['nullable', 'uuid'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                [, , $errors] = ProfileLocation::fromPicker($this->all(), $this->user());

                foreach ($errors as $field => $key) {
                    $validator->errors()->add($field, __($key));
                }
            },
        ];
    }

    public function attributes(): array
    {
        $levels = [];

        foreach (ProfileLocation::levels() as $level) {
            $levels[ProfileLocation::field($level)] = __('locations.levels.'.$level);
        }

        return __('profile.fields') + $levels;
    }

    /** Values for Profile::update(). */
    public function profile(): array
    {
        [$level, $id] = ProfileLocation::fromPicker($this->all(), $this->user());

        return [
            'name' => (string) $this->validated('name'),
            'locale' => (string) $this->validated('locale'),
            'location_level' => $level,
            'location_id' => $id,
            'address_line' => $this->validated('address_line'),
        ];
    }
}
