<?php

namespace App\Modules\ShopReviews\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopReviews\Support\ReviewSettings;

/** M20.03 The seller's one answer to a review. Added by hand (batch 17). */
class ReviewAnswerRequest extends FormRequest
{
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
        return ['answer' => ['required', 'string', 'min:2', 'max:'.(int) ReviewSettings::get('body')]];
    }

    public function attributes(): array
    {
        return ['answer' => __('shop_review.fields.answer')];
    }
}
