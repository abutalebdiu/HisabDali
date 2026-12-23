<?php

namespace App\Modules\ServiceRatings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceProviders\Requests\ChecksPublicWords;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Support\RatingRules;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M81.12 Stars, ready words and, from the buyer only, some words of their own without a number or a link. The route says which side writes. Added by hand (batch 24). */
class RateRequest extends FormRequest
{
    use ChecksPublicWords;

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

    public function side(): string
    {
        return $this->routeIs('panel.*') ? ServiceRating::PROVIDER : ServiceRating::BUYER;
    }

    public function rules(): array
    {
        $words = ServiceRating::WORDS[$this->side()];

        return ['stars' => ['required', ...FieldRules::count(1, 5)], 'words' => ['nullable', 'array', 'max:'.count($words)], 'words.*' => ['string', Rule::in($words)]]
            + ($this->side() === ServiceRating::BUYER ? ['body' => ['nullable', 'string', 'max:'.(int) RatingRules::get('body')]] : []);
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkWords($validator, ['body' => false])];
    }

    /** @return list<string> */
    public function words(): array
    {
        return array_values((array) $this->validated('words', []));
    }

    public function attributes(): array
    {
        return __('service_rating.fields');
    }
}
