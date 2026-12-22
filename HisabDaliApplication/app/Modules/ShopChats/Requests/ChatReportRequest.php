<?php

namespace App\Modules\ShopChats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ShopChats\Models\ShopChatReport;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Support\FieldRules;

/** M20.04 Tell HisabDali about a talk. Added by hand (batch 17). */
class ChatReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) ChatSettings::get('note');

        return ['reason' => ['required', ...FieldRules::oneOf(ShopChatReport::REASONS)], 'note' => ['nullable', 'required_if:reason,other', 'string', 'min:'.$min, 'max:'.min(500, $max)]];
    }

    public function attributes(): array
    {
        return ['reason' => __('shop_chat.reason'), 'note' => __('shop_chat.report_note')];
    }
}
