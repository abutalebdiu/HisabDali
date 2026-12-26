<?php

namespace App\Modules\ExpiryWatch\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConProjects\Support\OwnSites;
use App\Support\FieldRules;

/** M60.04 A lot, or a part of it, is thrown away. Added by hand (batch 37). */
class ThrowAwayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'store_id' => ['required', 'uuid', OwnSites::storeRule()],
            'qty' => ['required', ...FieldRules::quantity(), 'gt:0'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'reason' => ['required', ...FieldRules::shortText(200), 'min:3'],
        ];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('expiry_watch.fields'));
    }
}
