<?php

namespace App\Modules\PhoneGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Access\CurrentBusiness;
use Illuminate\Validation\Rule;

/**
 * M63.01, M63.02 What a phone shop has to know of an item: changing it, or
 * putting an old item of the shop on the list (then item_id too). Generated
 * by "php artisan hisab:crud phone_goods", then hand-edited (batch 38).
 */
class PhoneGoodRequest extends FormRequest
{
    use GoodRules;

    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['warranty_months', 'replace_days'];
    }

    protected function textFields(): array
    {
        return ['brand', 'model', 'warranty_words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // An unticked box sends nothing; read it as false.
        $this->merge(['two_numbers' => $this->boolean('two_numbers')]);
    }

    public function rules(): array
    {
        return ['item_id' => $this->isMethod('POST') ? ['required', 'uuid', Rule::exists('items', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude']] + $this->goodRules();
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('phone_goods.fields'));
    }
}
