<?php

namespace App\Modules\ShopReviews\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopReviews\Support\ReviewSettings;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;

/** M20.03 A buyer's review of one line: stars, and words and pictures if they like. Whose order it is is decided by OrderAccess. Added by hand (batch 17). */
class ReviewRequest extends FormRequest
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
            'stars' => ['required', ...FieldRules::count(1, 5)],
            'body' => ['nullable', 'string', 'max:'.(int) ReviewSettings::get('body')],
            'photos' => ['nullable', 'array', 'max:'.(int) ReviewSettings::get('photos')],
            'photos.*' => ['file', 'mimes:'.implode(',', (array) ReviewSettings::get('photo_mimes')), 'max:'.(int) ReviewSettings::get('photo_kb'), 'dimensions:max_width=12000,max_height=12000'],
            'drop' => ['nullable', 'array', 'max:10'],
            'drop.*' => ['uuid'],
        ];
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        return array_values(array_filter((array) $this->file('photos', []), fn ($f) => $f instanceof UploadedFile));
    }

    public function attributes(): array
    {
        return ['stars' => __('shop_review.fields.stars'), 'body' => __('shop_review.fields.body'), 'photos' => __('shop_review.fields.photos'), 'photos.*' => __('shop_review.fields.photos')];
    }
}
