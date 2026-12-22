<?php

namespace App\Modules\ShopReviews\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Support\ReviewSettings;
use App\Support\FieldRules;

/** M20.03 Words with a step about a review: the seller asks to look at it or an admin hides it (with one of three reasons), an admin keeps or shows it (words alone). Added by hand (batch 17). */
class ReviewNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) ReviewSettings::get('note');
        $rules = ['note' => ['required', 'string', 'min:'.$min, 'max:'.min(500, $max)]];

        return $this->routeIs('panel.reviews.report', 'admin.reviews.hide') ? ['reason' => ['required', ...FieldRules::oneOf(ShopReview::REASONS)]] + $rules : $rules;
    }

    public function attributes(): array
    {
        return ['reason' => __('shop_review.fields.reason'), 'note' => __('shop_review.fields.note')];
    }
}
