<?php

namespace App\Modules\PhoneGoods\Requests;

use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\PhoneGoods\Support\PhoneBook;
use App\Modules\PhoneGoods\Support\ShopSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M63.01, M63.02 The fields a phone shop adds to an item, the same on all three forms. Added by hand (batch 38). */
trait GoodRules
{
    /** @return array<string, mixed> */
    protected function goodRules(): array
    {
        return [
            'kind' => ['required', ...FieldRules::oneOf(PhoneGood::KINDS)],
            'brand' => ['nullable', ...FieldRules::shortText(60)],
            'model' => ['nullable', ...FieldRules::shortText(100)],
            'number_kind' => ['required', ...FieldRules::oneOf(PhoneGood::NUMBERS)],
            'two_numbers' => ['required', 'boolean'],
            'warranty_by' => ['required', ...FieldRules::oneOf(PhoneGood::WARRANTY_BY)],
            'warranty_months' => ['nullable', ...FieldRules::count(0, (int) ShopSettings::get('warranty_months_max'))],
            'replace_days' => ['nullable', ...FieldRules::count(0, (int) ShopSettings::get('replace_days_max'))],
            'service_center_id' => ['nullable', 'uuid', Rule::exists('service_centers', 'id')->where('business_id', CurrentBusiness::id())],
            'warranty_words' => ['nullable', ...FieldRules::longText(500)],
        ];
    }

    /** @return array<string, mixed> as PhoneBook takes it */
    public function good(): array
    {
        $v = array_intersect_key($this->validated(), array_flip(PhoneBook::FIELDS));

        foreach (['warranty_months', 'replace_days'] as $key) {
            $v[$key] = (int) ($v[$key] ?? 0) ?: null;
        }

        return ['two_numbers' => (bool) $v['two_numbers'] && $v['number_kind'] === 'imei'] + $v;
    }
}
