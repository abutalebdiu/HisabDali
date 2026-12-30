<?php

namespace App\Modules\Classifieds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdBoosts\Support\AdPrices;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\Classifieds\Support\AdSettingGroups;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M80.02, M80.14 The rules and limits of personal ads: one group of the page at a time, or everything when none is named. What is sold needs a price that counts everywhere. Added by hand (batch 19, 20). */
class AdSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(AdSettings::RANGES);
    }

    protected function textFields(): array
    {
        return AdSettings::WORDS;
    }

    public function group(): ?string
    {
        return is_string($this->input('group')) && isset(AdSettingGroups::ALL[$this->input('group')]) ? $this->input('group') : null;
    }

    /** @param list<string> $keys @return list<string> those on this form */
    private function here(array $keys): array
    {
        return array_values(array_intersect($keys, AdSettingGroups::keys($this->group())));
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach ($this->here(AdSettings::SWITCHES) as $key) {
            $this->merge([$key => $this->boolean($key)]);
        }
    }

    public function rules(): array
    {
        $rules = ['group' => ['nullable', 'string', 'in:'.implode(',', array_keys(AdSettingGroups::ALL))]];

        foreach ($this->here(array_keys(AdSettings::RANGES)) as $key) {
            $rules[$key] = ['required', ...FieldRules::count(...AdSettings::RANGES[$key])];
        }

        return $rules + array_fill_keys($this->here(AdSettings::SWITCHES), ['required', 'boolean']) + array_fill_keys($this->here(AdSettings::WORDS), ['nullable', 'string', 'max:5000']);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (AdSettings::SELLING as $feature) {
                if ($this->boolean($feature.'_on') && ! AdPrices::hasGeneral($feature)) {
                    $validator->errors()->add($feature.'_on', __('classifieds.settings.no_price', ['what' => __('ad_prices.options.feature.'.$feature)]));
                }
            }

            // M80.12: every package has a price, so one that is on is enough.
            if ($this->boolean('packages_on') && ! AdPackages::hasOne()) {
                $validator->errors()->add('packages_on', __('ad_package.admin_errors.none_on'));
            }

            // M80.17 (batch 48): HisabDali pays only up to numbers the admin typed.
            foreach (['ai_person_month', 'ai_all_day'] as $key) {
                if ($this->boolean('ai_free_on') && (int) $this->input($key) < 1) {
                    $validator->errors()->add($key, __('ad_writer.no_number'));
                }
            }

            if ($this->has('package_lift_to') && (int) $this->input('package_lift_to') <= (int) $this->input('package_lift_from')) {
                $validator->errors()->add('package_lift_to', __('ad_package.admin_errors.hours'));
            }
        }];
    }

    /** @return array<string, int|string> */
    public function values(): array
    {
        $words = array_flip(AdSettings::WORDS);
        $data = array_diff_key($this->validated(), ['group' => 1]);

        return array_map(intval(...), array_diff_key($data, $words)) + array_map(strval(...), array_intersect_key($data, $words));
    }

    public function attributes(): array
    {
        return __('classifieds.settings.fields');
    }
}
