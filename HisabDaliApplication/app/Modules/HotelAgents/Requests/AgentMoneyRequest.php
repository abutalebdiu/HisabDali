<?php

namespace App\Modules\HotelAgents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M69.05 Settling with an agent, another agreement for one stay, or a guest who paid the agent. Added by hand (batch 41). */
class AgentMoneyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['got', 'gave', 'agent', 'percent', 'net', 'commission'];
    }

    protected function textFields(): array
    {
        return ['note', 'word'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);
    }

    public function rules(): array
    {
        return match (true) {
            $this->routeIs('panel.hotel_agents.settle') => ['form_key' => ['required', 'string', 'uuid'], 'stays' => ['required', 'array', 'max:500'], 'stays.*' => ['string', 'uuid'], 'got' => ['nullable', ...FieldRules::money()], 'gave' => ['nullable', ...FieldRules::money()], 'account_id' => ['nullable', 'string', 'uuid'], 'day' => ['nullable', ...FieldRules::businessDate()], 'note' => ['nullable', ...FieldRules::shortText(200)]],
            $this->routeIs('panel.hotel_agents.guest_paid') => ['form_key' => ['required', 'string', 'uuid'], 'agent' => ['required', ...FieldRules::money()]],
            default => ['percent' => ['nullable', ...FieldRules::percent()], 'base' => ['required', ...FieldRules::oneOf(HotelAgent::BASES)], 'taker' => ['required', ...FieldRules::oneOf(HotelAgent::TAKERS)], 'net' => ['nullable', ...FieldRules::money()], 'commission' => ['nullable', ...FieldRules::money()], 'word' => ['nullable', 'required_with:commission', ...FieldRules::shortText(200)]],
        };
    }

    public function messages(): array
    {
        return ['stays.required' => __('hotel_agents.errors.no_stays'), 'word.required_with' => __('hotel_agents.errors.word')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('hotel_agents.fields'));
    }
}
