<?php

namespace App\Modules\AdChats\Requests;

use App\Modules\ShopChats\Requests\ChatMessageRequest;

/** M80.06 Words, pictures or one of the ready sentences. Sizes and kinds as in the talks with shops; whose talk it is is decided by the controller. Added by hand (batch 20). */
class AdMessageRequest extends ChatMessageRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['body'][array_search('required_without:photos', $rules['body'], true)] = 'required_without_all:photos,ready';

        return $rules + ['ready' => ['nullable', 'string', 'max:20', 'regex:/^[a-z_]+$/']];
    }

    /** A ready sentence of this side, or null. */
    public function ready(string $side): ?string
    {
        $key = $this->validated('ready');

        return is_string($key) && array_key_exists($key, (array) __('ad_chat.ready.'.$side)) ? $key : null;
    }

    public function messages(): array
    {
        return ['body.required_without_all' => __('ad_chat.errors.empty')];
    }
}
