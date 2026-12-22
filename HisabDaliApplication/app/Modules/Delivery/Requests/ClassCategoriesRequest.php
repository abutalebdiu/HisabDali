<?php

namespace App\Modules\Delivery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Delivery\Models\DeliveryClass;
use App\Support\FieldRules;
use App\Support\Site\ShopCategories;

/** M19.01 Which kind of goods each shop category is; empty = as its parent, else normal. Added by hand (batch 14). */
class ClassCategoriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $kinds = FieldRules::oneOf(DeliveryClass::query()->pluck('id')->map(strval(...))->all());
        $rules = ['class' => ['required', 'array']];

        foreach (array_keys(ShopCategories::options()) as $id) {
            $rules['class.'.$id] = ['nullable', ...$kinds];
        }

        return $rules;
    }

    /** @return array<string, ?string> only shop categories that were on the form */
    public function choice(): array
    {
        return array_map(fn ($v) => filled($v) ? (string) $v : null, array_intersect_key((array) $this->input('class'), ShopCategories::options()));
    }

    public function attributes(): array
    {
        return array_combine(array_map(fn ($id) => 'class.'.$id, array_keys(ShopCategories::options())), array_values(ShopCategories::options()));
    }
}
