<?php

namespace App\Modules\AdWriter\Requests;

use App\Http\Requests\FormRequest;

/** M80.17 "উত্তর লিখে দাও" in a talk about an ad: who pays, and the key of the page that makes two presses one. Added by hand (batch 48). */
class AdReplyDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['ai_key' => ['required', 'uuid'], 'ai_payer' => ['nullable', 'string', 'max:40']];
    }

    protected function getRedirectUrl(): string
    {
        return route('account.ad_chats.show', $this->route('chat'));
    }
}
