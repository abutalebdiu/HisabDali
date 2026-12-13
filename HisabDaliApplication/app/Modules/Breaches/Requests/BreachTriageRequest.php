<?php

namespace App\Modules\Breaches\Requests;

use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Support\MobileText;
use App\Support\FieldRules;
use Closure;
use Illuminate\Validation\Rule;

/**
 * M26.08 Triage and update (§2, workflow step 2). Added by hand: severity,
 * exposure, categories, systems, scope and estimate are needed together
 * once severity is set ("Y after triage"); every save needs a note
 * (10–2,000) and the version. "১,২৫০" reads as 1250 (numericFields).
 */
class BreachTriageRequest extends BreachFormRequest
{
    protected function textFields(): array
    {
        return ['summary', 'affected_scope', 'note'];
    }

    public function rules(): array
    {
        $triage = $this->filled('severity') ? 'required' : 'nullable';
        $noMobile = function (string $attribute, mixed $value, Closure $fail) {
            if (MobileText::has((string) $value)) {
                $fail(__('breaches.msg.no_mobile_numbers'));
            }
        };

        return [
            'version' => ['required', 'integer', 'min:1'],
            'summary' => ['required', 'string', 'min:10', 'max:500', $noMobile],
            'started_at' => ['nullable', 'date'],
            'severity' => ['nullable', ...FieldRules::oneOf(BreachIncident::SEVERITIES)],
            'exposure' => [$triage, ...FieldRules::oneOf(BreachIncident::EXPOSURES)],
            'data_categories' => [$triage, 'array'],
            'data_categories.*' => [Rule::in(BreachIncident::CATEGORIES)],
            'systems' => [$triage, 'array'],
            'systems.*' => [Rule::in(BreachIncident::SYSTEMS)],
            'estimated_subjects' => ['nullable', ...FieldRules::count(0, 10000000)],
            'affected_scope' => [$triage, 'nullable', 'string', 'min:10', 'max:2000', $noMobile],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    /** The triage fields for Breaches::update(). */
    public function triage(): array
    {
        return [
            'summary' => (string) $this->input('summary'),
            'started_at' => $this->utc('started_at'),
            'severity' => $this->input('severity') ?: null,
            'exposure' => $this->input('exposure') ?: 'possible',
            'data_categories' => array_values((array) $this->input('data_categories', [])),
            'systems' => array_values((array) $this->input('systems', [])),
            'estimated_subjects' => $this->filled('estimated_subjects') ? (int) $this->input('estimated_subjects') : null,
            'affected_scope' => $this->input('affected_scope') ?: null,
        ];
    }

    public function attributes(): array
    {
        return collect(['summary', 'started_at', 'severity', 'exposure', 'data_categories', 'systems', 'estimated_subjects', 'affected_scope', 'note'])
            ->mapWithKeys(fn ($f) => [$f => __('breaches.fields.'.$f)])->all();
    }
}
