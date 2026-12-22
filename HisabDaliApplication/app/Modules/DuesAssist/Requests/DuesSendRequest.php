<?php

namespace App\Modules\DuesAssist\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DuesAssist\Support\DuesAssistSettings;
use App\Support\FieldRules;

/** M36.05 The message as the person left it, the due it was written for and, when sending, the cost they saw. Added by hand (batch 15). */
class DuesSendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The cost page is only posted to, so "back" is the customer's page. */
    protected function getRedirectUrl(): string
    {
        return route('panel.dues_first.show', $this->route('party'));
    }

    protected function numericFields(): array
    {
        return ['due_seen', 'cost_seen'];
    }

    protected function textFields(): array
    {
        return ['message'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) DuesAssistSettings::get('chars');

        return [
            'message' => ['required', 'string', "min:{$min}", "max:{$max}"],
            'due_seen' => ['required', 'integer', 'min:1'],
            'cost_seen' => $this->routeIs('*.send') ? ['required', ...FieldRules::count(0)] : ['exclude'],
            // Reminded a few days ago already: only with a tick.
            'again' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('dues_assist.fields');
    }
}
