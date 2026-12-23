<?php

namespace App\Modules\AdRatings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Support\AdRatings;
use App\Support\FieldRules;

/** M80.15 Words with a step about an opinion: the poster answers it or asks to look at it, an admin keeps, hides or shows it again. Hiding and asking need one of three reasons. Added by hand (batch 24). */
class AdRatingNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['answer', 'note'];
    }

    public function rules(): array
    {
        if ($this->routeIs('account.ad_ratings.answer')) {
            return ['answer' => ['required', 'string', 'min:2', 'max:'.AdRatings::BODY]];
        }

        $rules = ['note' => ['required', 'string', 'min:'.AdRatings::NOTE[0], 'max:'.AdRatings::NOTE[1]]];

        return $this->routeIs('account.ad_ratings.report', 'admin.ad_ratings.hide') ? ['reason' => ['required', ...FieldRules::oneOf(AdRating::REASONS)]] + $rules : $rules;
    }

    public function attributes(): array
    {
        return ['answer' => __('ad_rating.fields.answer'), 'reason' => __('ad_rating.fields.reason'), 'note' => __('ad_rating.fields.note')];
    }
}
