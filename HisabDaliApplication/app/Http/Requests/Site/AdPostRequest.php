<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use App\Support\Site\MarketCategories;
use App\Support\Site\SampleAds;
use Illuminate\Validation\Validator;

/**
 * Post an ad (PG-P27, M80.02, M80.03; field rules in SRS Part 8 §8.3).
 * Anyone with an account can post, no business needed (owner, 13 December
 * 2026). Bangla and English digits are both accepted in the price and the
 * mobile number. MS1a sample: checked, not saved.
 */
class AdPostRequest extends FormRequest
{
    /** Highest ad price in taka (M80.02). */
    public const MAX_PRICE = 999999999;

    /** Photo limits (M80.03; the admin can raise the highest to 20). */
    public const MAX_PHOTOS = 10;

    public const MAX_PHOTO_KB = 5120;

    /** Categories that need at least three photos. */
    public const THREE_PHOTOS = ['vehicles', 'property'];

    /** Categories whose price may be per month. */
    public const MONTHLY = ['property', 'tuition'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['title', 'description', 'area', 'name'];
    }

    public function rules(): array
    {
        $category = MarketCategories::find($this->input('category'));
        $conditions = $category ? SampleAds::conditionsFor($category['slug']) : [];

        return [
            'category' => ['required', ...FieldRules::oneOf(array_column(MarketCategories::in('ads'), 'slug'))],
            'title' => ['required', 'string', 'min:10', 'max:70'],
            'condition' => $conditions ? ['required', ...FieldRules::oneOf($conditions)] : ['prohibited'],
            'price' => ['required', 'integer', 'min:1', 'max:'.self::MAX_PRICE],
            'price_type' => ['required', ...FieldRules::oneOf(SampleAds::PRICE_TYPES)],
            'negotiable' => ['nullable', 'boolean'],
            'description' => ['required', 'string', 'min:20', 'max:4000'],
            'photos' => ['required', 'array', 'min:'.($category && in_array($category['slug'], self::THREE_PHOTOS, true) ? 3 : 1), 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_PHOTO_KB],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'area' => ['required', ...FieldRules::shortText(60)],
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['required', ...FieldRules::mobile()],
            'contact' => ['required', ...FieldRules::oneOf(['phone_chat', 'chat'])],
            'rules' => ['accepted'],
        ];
    }

    /** Price type must fit the category; no phone numbers or links in the title (M80.07). */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $category = MarketCategories::find($this->input('category'));
            $type = $this->input('price_type');
            if ($category && $type === 'per_month' && ! in_array($category['slug'], self::MONTHLY, true)) {
                $v->errors()->add('price_type', __('market.post.errors.per_month'));
            }
            if ($category && $type === 'from' && $category['group'] !== 'service') {
                $v->errors()->add('price_type', __('market.post.errors.from'));
            }
            $title = (string) BanglaInput::digits((string) $this->input('title'));
            if (preg_match('/\d{6,}|https?:|www\./i', $title)) {
                $v->errors()->add('title', __('market.post.errors.title_contact'));
            }
        });
    }

    public function attributes(): array
    {
        return __('market.post.fields');
    }
}
