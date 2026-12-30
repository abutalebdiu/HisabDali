<?php

namespace App\Modules\FishPonds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Farm\Support\LeaseTerms;
use App\Modules\FishPonds\Support\PondSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M85.01 The lease of one or several ponds: a new one, a change, or a renewal (then the ponds and the owner stay). Added by hand (batch 47). */
class FishLeaseRequest extends FormRequest
{
    public const PARTY_KEY = 'core.party.party.create';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'remind_days'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['from_on', 'to_on', 'first_due_on'] as $f) {
            is_string($this->input($f)) && $this->merge([$f => trim((string) BanglaInput::digits($this->input($f)))]);
        }
    }

    public function rules(): array
    {
        $new = $this->routeIs('panel.fish_leases.store');
        // Of a lease with money on it only the note and the reminder can change.
        $terms = ! $this->routeIs('panel.fish_leases.update') || ! $this->boolean('only_note');
        $need = $terms ? 'required' : 'exclude';

        return [
            'form_key' => $this->isMethod('POST') ? ['required', 'uuid'] : ['exclude'],
            'only_note' => ['nullable', 'boolean'],
            'ponds' => $new ? ['required', 'array', 'max:'.(int) PondSettings::get('lease_ponds_max')] : ['exclude'],
            'ponds.*' => $new ? ['uuid'] : ['exclude'],
            'party_id' => $new ? ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude'],
            'party_name' => $new && Access::allows(self::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'from_on' => [$need, ...FieldRules::planDate()],
            'to_on' => $terms ? ['nullable', ...FieldRules::planDate()] : ['exclude'],
            'freq' => [$need, ...FieldRules::oneOf(LeaseTerms::FREQS)],
            'timing' => [$need, ...FieldRules::oneOf(LeaseTerms::TIMINGS)],
            'amount' => [$need, ...FieldRules::money()],
            'first_due_on' => $terms ? ['nullable', ...FieldRules::planDate()] : ['exclude'],
            'remind_days' => ['nullable', ...FieldRules::count(0, (int) PondSettings::get('remind_max'))],
            'note' => ['nullable', ...FieldRules::longText(500)],
        ];
    }

    /** @return array<string, mixed> as Leases takes it */
    public function details(): array
    {
        $v = $this->validated();
        $out = array_diff_key($v, ['amount' => 1, 'only_note' => 1, 'remind_days' => 1]) + ['remind_days' => blank($v['remind_days'] ?? null) ? (int) PondSettings::get('remind_days') : (int) $v['remind_days']];

        return isset($v['amount']) ? $out + ['amount_paisa' => Money::toPaisa((string) $v['amount'])] : $out;
    }

    public function attributes(): array
    {
        return (array) __('fish_leases.fields') + ['ponds.*' => __('fish_leases.fields.ponds')];
    }
}
