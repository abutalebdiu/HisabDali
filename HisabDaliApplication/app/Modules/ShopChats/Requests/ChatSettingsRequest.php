<?php

namespace App\Modules\ShopChats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Support\FieldRules;

/** M20.04 The rules of the chat. Added by hand (batch 17). */
class ChatSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(ChatSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], ChatSettings::RANGES)
            + ['contacts' => ['required', ...FieldRules::oneOf(ChatSettings::CONTACTS)], 'enabled' => ['nullable', 'boolean'], 'check_words' => ['nullable', 'boolean']];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return array_map(intval(...), $this->safe()->only(array_keys(ChatSettings::RANGES)))
            + ['contacts' => (string) $this->validated('contacts'), 'enabled' => $this->boolean('enabled'), 'check_words' => $this->boolean('check_words')];
    }

    public function attributes(): array
    {
        return __('shop_chat.settings.fields');
    }
}
