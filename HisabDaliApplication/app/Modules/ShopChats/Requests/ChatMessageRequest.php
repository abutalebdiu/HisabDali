<?php

namespace App\Modules\ShopChats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopChats\Support\ChatSettings;
use Illuminate\Http\UploadedFile;

/** M20.04 Words, up to three pictures, or both. Whose talk it is is decided by the controller. Added by hand (batch 17). */
class ChatMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['body'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) ChatSettings::get('body');

        return [
            'body' => ['nullable', 'required_without:photos', 'string', 'min:'.$min, 'max:'.$max],
            'photos' => ['nullable', 'array', 'max:'.(int) ChatSettings::get('photos')],
            'photos.*' => ['file', 'mimes:'.implode(',', (array) ChatSettings::get('photo_mimes')), 'max:'.(int) ChatSettings::get('photo_kb'), 'dimensions:max_width=12000,max_height=12000'],
        ];
    }

    public function words(): string
    {
        return trim((string) $this->validated('body'));
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        return array_values(array_filter((array) $this->file('photos', []), fn ($f) => $f instanceof UploadedFile));
    }

    public function messages(): array
    {
        return ['body.required_without' => __('shop_chat.errors.empty')];
    }

    public function attributes(): array
    {
        return ['body' => __('shop_chat.message'), 'photos' => __('shop_chat.photos'), 'photos.*' => __('shop_chat.photos')];
    }
}
