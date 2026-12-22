<?php

namespace App\Modules\Classifieds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdText;
use App\Modules\Classifieds\Support\AdTree;
use Illuminate\Validation\Validator;

/** M80.02 The first words of an ad: what it is, and the category when the poster knows it. Added by hand (batch 19). */
class AdStartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['title'];
    }

    public function rules(): array
    {
        [$least, $most] = (array) AdSettings::get('title');

        return ['title' => ['required', 'string', 'min:'.$least, 'max:'.$most], 'category' => ['nullable', 'string', 'max:40']];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (is_string($this->input('title')) && AdText::hasContact($this->input('title'), strict: true)) {
                $validator->errors()->add('title', __('classifieds.errors.title_contact'));
            }

            if (filled($this->input('category')) && AdTree::pick($this->input('category')) === null) {
                $validator->errors()->add('category', __('classifieds.need.category_closed'));
            }
        }];
    }

    public function attributes(): array
    {
        return __('classifieds.fields');
    }
}
