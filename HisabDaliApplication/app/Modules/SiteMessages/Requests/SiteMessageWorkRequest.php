<?php

namespace App\Modules\SiteMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Support\FieldRules;

/** What an admin did with a message from the website. Added by hand (batch 20). */
class SiteMessageWorkRequest extends FormRequest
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
        return ['state' => ['required', ...FieldRules::oneOf([SiteMessage::WORKING, ...SiteMessage::CLOSED])], 'note' => ['nullable', ...FieldRules::longText(1000)]];
    }

    public function attributes(): array
    {
        return ['state' => __('site_messages.state'), 'note' => __('site_messages.note')];
    }
}
