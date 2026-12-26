<?php

namespace App\Modules\Serials\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\PhoneGoods\Support\ShopSettings;
use App\Modules\Serials\Support\SerialText;
use Illuminate\Validation\Validator;

/** M63.01 One field with many numbers, one on a line. Added by hand (batch 38). */
class NumbersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route asks for the key
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['pairs' => $this->boolean('pairs'), 'anyway' => $this->boolean('anyway')]);
    }

    public function rules(): array
    {
        return ['numbers' => ['required', 'string', 'max:20000'], 'pairs' => ['boolean'], 'anyway' => ['boolean']];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $most = (int) ShopSettings::get('numbers_at_once');
            ! $v->errors()->has('numbers') && count(SerialText::all($this->input('numbers'))) > $most * 2 && $v->errors()->add('numbers', __('serials.errors.at_once', ['n' => \App\Support\Display::number($most)]));
        }];
    }

    public function messages(): array
    {
        return ['numbers.required' => __('serials.errors.none')];
    }

    public function attributes(): array
    {
        return ['numbers' => __('serials.field')];
    }

    /** @return list<array{number: string, number2: ?string, anyway: bool}> */
    public function rows(PhoneGood $good): array
    {
        return SerialText::rows($good, (string) $this->validated('numbers'), (bool) $this->validated('pairs'), (bool) $this->validated('anyway'));
    }
}
