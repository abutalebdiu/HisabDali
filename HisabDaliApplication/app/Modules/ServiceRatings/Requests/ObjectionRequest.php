<?php

namespace App\Modules\ServiceRatings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceRatings\Support\RatingRules;

/** M81.12 "This is not how it was": the words of a provider or a buyer about a mark against them, read by HisabDali only. Added by hand (batch 24). */
class ObjectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['objection'];
    }

    public function rules(): array
    {
        [$least, $most] = (array) RatingRules::get('objection');

        return ['objection' => ['required', 'string', 'min:'.$least, 'max:'.$most]];
    }

    public function attributes(): array
    {
        return __('service_rating.fields');
    }
}
