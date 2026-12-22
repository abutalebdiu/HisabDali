<?php

namespace App\Modules\Listings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Listings\Support\ListingSettings;
use App\Modules\Listings\Support\ListingStatus;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M15.12 The admin's decision on an online product, always with a reason the seller reads. Added by hand (batch 12). */
class ListingDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may decide is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = ListingSettings::reason();

        return [
            'decision' => ['required', 'string', Rule::in(ListingStatus::DECISIONS)],
            'reason' => ['required', 'min:'.$min, ...FieldRules::shortText($max)],
        ];
    }

    public function attributes(): array
    {
        return ['decision' => __('sellers.review.decision'), 'reason' => __('sellers.review.reason')];
    }
}
