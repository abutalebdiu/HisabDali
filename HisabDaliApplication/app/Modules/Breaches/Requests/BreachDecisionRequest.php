<?php

namespace App\Modules\Breaches\Requests;

use Illuminate\Validation\Rule;

/**
 * M26.08 Decision with the lawyer (workflow step 6, §2). Added by hand:
 * both lawyer fields together; reason 20–2,000 when either answer is "no"
 * (the service also refuses a "no" without the lawyer review, MSG-M26.08-04).
 */
class BreachDecisionRequest extends BreachFormRequest
{
    protected function textFields(): array
    {
        return ['decision_reason', 'lawyer_reference'];
    }

    public function rules(): array
    {
        $no = $this->input('report_needed') === 'no' || $this->input('notify_needed') === 'no';

        return [
            'version' => ['required', 'integer', 'min:1'],
            'report_needed' => ['required', Rule::in(['yes', 'no'])],
            'notify_needed' => ['required', Rule::in(['yes', 'no'])],
            'decision_reason' => [$no ? 'required' : 'nullable', 'string', 'min:20', 'max:2000'],
            'lawyer_reviewed_at' => ['nullable', 'required_with:lawyer_reference', 'date', 'before_or_equal:'.$this->nowDhaka()],
            'lawyer_reference' => ['nullable', 'required_with:lawyer_reviewed_at', 'string', 'min:3', 'max:200'],
        ];
    }

    public function decision(): array
    {
        return [
            'report_needed' => (string) $this->input('report_needed'),
            'notify_needed' => (string) $this->input('notify_needed'),
            'decision_reason' => $this->input('decision_reason') ?: null,
            'lawyer_reviewed_at' => $this->utc('lawyer_reviewed_at'),
            'lawyer_reference' => $this->input('lawyer_reference') ?: null,
        ];
    }

    public function attributes(): array
    {
        return collect(['report_needed', 'notify_needed', 'decision_reason', 'lawyer_reviewed_at', 'lawyer_reference'])
            ->mapWithKeys(fn ($f) => [$f => __('breaches.fields.'.$f)])->all();
    }
}
