<?php

namespace App\Modules\AdChats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdChats\Models\AdChatReport;
use App\Modules\AdChats\Support\AdChatRules;
use App\Support\FieldRules;

/** M80.06 Tell HisabDali about a talk. Added by hand (batch 20). */
class AdChatReportRequest extends FormRequest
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
        [$min, $max] = (array) AdChatRules::get('note');

        return ['reason' => ['required', ...FieldRules::oneOf(AdChatReport::REASONS)], 'note' => ['nullable', 'required_if:reason,other', 'string', 'min:'.$min, 'max:'.min(500, $max)]];
    }

    public function attributes(): array
    {
        return ['reason' => __('ad_chat.report.reason'), 'note' => __('ad_chat.report.note')];
    }
}
