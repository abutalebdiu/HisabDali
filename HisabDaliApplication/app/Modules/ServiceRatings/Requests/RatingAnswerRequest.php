<?php

namespace App\Modules\ServiceRatings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceProviders\Requests\ChecksPublicWords;
use App\Modules\ServiceRatings\Support\RatingRules;
use Illuminate\Validation\Validator;

/** M81.12 The provider's one answer to a rating; everybody reads it, so no number and no link. Added by hand (batch 24). */
class RatingAnswerRequest extends FormRequest
{
    use ChecksPublicWords;

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['answer'];
    }

    public function rules(): array
    {
        return ['answer' => ['required', 'string', 'min:2', 'max:'.(int) RatingRules::get('answer')]];
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkWords($validator, ['answer' => false])];
    }

    public function attributes(): array
    {
        return __('service_rating.fields');
    }
}
