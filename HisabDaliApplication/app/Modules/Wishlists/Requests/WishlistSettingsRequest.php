<?php

namespace App\Modules\Wishlists\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Wishlists\Support\WishlistSettings;
use App\Support\FieldRules;

/** M16.04 The limits of saved products. Added by hand (batch 17). */
class WishlistSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['max', 'drop_percent'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['tell_news' => $this->boolean('tell_news') ? 1 : 0]);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], WishlistSettings::RANGES);
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), $this->validated());
    }

    public function attributes(): array
    {
        return __('wishlist.admin.fields');
    }
}
