<?php

namespace App\Modules\AdRatings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Support\AdRatings;
use App\Support\FieldRules;

/** M80.15 An opinion about the poster of an ad: stars, four questions with yes or no, and a few words. Who may write is decided by AdRatingRight. Added by hand (batch 24). */
class AdRatingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['stars'];
    }

    protected function textFields(): array
    {
        return ['body'];
    }

    public function rules(): array
    {
        return [
            'stars' => ['required', ...FieldRules::count(1, 5)], 'body' => ['nullable', 'string', 'max:'.AdRatings::BODY],
            'words' => ['nullable', 'array'], ...array_fill_keys(array_map(fn (string $w) => 'words.'.$w, AdRating::WORDS), ['nullable', 'in:yes,no']),
        ];
    }

    /** @return array<string, bool> only what was answered */
    public function words(): array
    {
        return array_map(fn (string $v) => $v === 'yes', array_filter(array_intersect_key((array) $this->validated('words'), array_flip(AdRating::WORDS)), filled(...)));
    }

    public function attributes(): array
    {
        return ['stars' => __('ad_rating.fields.stars'), 'body' => __('ad_rating.fields.body')];
    }
}
