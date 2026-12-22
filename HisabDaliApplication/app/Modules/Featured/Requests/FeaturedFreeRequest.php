<?php

namespace App\Modules\Featured\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Listings\Models\OnlineListing;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M21.03 The admin puts a product in front for nothing; the product by its address in the shop. Added by hand (batch 18). */
class FeaturedFreeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['days'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['from' => BanglaInput::digits($this->input('from'))]);
    }

    public function rules(): array
    {
        return [
            'product' => ['required', 'string', 'max:300', function ($attribute, $value, $fail) {
                if ($this->listing() === null) {
                    $fail(__('featured.errors.no_product'));
                }
            }],
            'place' => ['required', ...FieldRules::oneOf(FeaturedListing::PLACES)],
            'from' => ['required', ...FieldRules::planDate()],
            'days' => ['required', ...FieldRules::count(1, 365)],
            'note' => ['required', 'string', 'min:3', 'max:200'],
        ];
    }

    /** "https://…/shop/products/miniket-rice?x=1" or "miniket-rice". */
    public function listing(): ?OnlineListing
    {
        $typed = trim((string) $this->input('product'));
        $slug = basename((string) (parse_url($typed, PHP_URL_PATH) ?: ''));

        return $slug === '' ? null : OnlineListing::query()->withoutGlobalScope('business')->where('slug', $slug)->first();
    }

    public function attributes(): array
    {
        return __('featured.fields');
    }
}
