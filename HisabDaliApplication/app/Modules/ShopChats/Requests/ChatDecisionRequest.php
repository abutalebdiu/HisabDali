<?php

namespace App\Modules\ShopChats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopChats\Models\ShopChatReport;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Support\FieldRules;

/** M20.04 What HisabDali does with a report, and the words the one who reported reads. Added by hand (batch 17). */
class ChatDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['answer'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) ChatSettings::get('note');

        return ['result' => ['required', ...FieldRules::oneOf(ShopChatReport::RESULTS)], 'answer' => ['required', 'string', 'min:'.$min, 'max:'.min(500, $max)]];
    }

    public function attributes(): array
    {
        return ['result' => __('shop_chat.result'), 'answer' => __('shop_chat.answer')];
    }
}
