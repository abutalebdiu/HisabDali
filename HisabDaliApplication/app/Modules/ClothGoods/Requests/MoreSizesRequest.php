<?php

namespace App\Modules\ClothGoods\Requests;

use App\Http\Requests\FormRequest;

/** M62.01 More sizes, colours or designs of a good. Added by hand (batch 37). */
class MoreSizesRequest extends FormRequest
{
    use SizeRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->sizeRules();
    }

    public function after(): array
    {
        return [$this->sizeChecks()];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('cloth_goods.fields'));
    }
}
