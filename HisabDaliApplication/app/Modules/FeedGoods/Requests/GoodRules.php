<?php

namespace App\Modules\FeedGoods\Requests;

use App\Modules\ExpiryWatch\Support\WatchSettings;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M60.01 The fields a feed shop adds to an item, the same on all three forms. Added by hand (batch 36). */
trait GoodRules
{
    /** @return array<string, mixed> */
    protected function goodRules(): array
    {
        return [
            'kind' => ['required', ...FieldRules::oneOf(FeedGood::KINDS)],
            'animals' => ['nullable', 'array', 'max:'.count(FeedGood::ANIMALS)],
            'animals.*' => [...FieldRules::oneOf(FeedGood::ANIMALS)],
            'company_party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())->where('status', 'active')],
            'company_name' => ['nullable', ...FieldRules::shortText(100)],
            'keep_cool' => ['required', 'boolean'],
            'after_days' => ['nullable', ...FieldRules::shortText(200)],
            'note' => ['nullable', ...FieldRules::longText(500)],
            'expiry_days' => ['nullable', ...FieldRules::count(0, (int) WatchSettings::get('days_max'))], // batch 37 (M60.04)
        ];
    }

    /** @return array<string, mixed> as Goods takes it */
    public function good(): array
    {
        return array_intersect_key($this->validated(), array_flip(['kind', 'animals', 'company_party_id', 'company_name', 'keep_cool', 'after_days', 'note', 'expiry_days']));
    }
}
