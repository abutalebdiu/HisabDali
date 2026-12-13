<?php

namespace App\Modules\Farm\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Asset;
use App\Modules\Farm\Support\LeaseTerms;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M05.03 Rent terms of a leased plot (PG-A19 card "লিজের শর্ত", section
 * "খাজনা"), and with renew=true the "নবায়ন" form, which also takes the new
 * lease_from, lease_to and timing. Dates are plan dates (may be future).
 * next_due_on must be one of the period dates (MSG-M05.03-03); whole_term
 * needs lease_to (MSG-M05.03-18). Added by hand.
 */
class LeaseTermsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function plot(): Asset
    {
        return $this->route('plot');
    }

    protected function renewing(): bool
    {
        return $this->routeIs('panel.plots.lease.renew');
    }

    protected function numericFields(): array
    {
        return ['rent_amount', 'remind_before_days'];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeBanglaInput();

        foreach (['lease_from', 'lease_to', 'next_due_on'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => BanglaInput::digits(trim($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'lease_from' => $this->renewing() ? ['required', ...FieldRules::planDate()] : ['exclude'],
            'lease_to' => $this->renewing() ? ['nullable', ...FieldRules::planDate(), 'after_or_equal:lease_from'] : ['exclude'],
            'rent_timing' => $this->renewing() ? ['required', Rule::in(LeaseTerms::TIMINGS)] : ['exclude'],
            'rent_amount' => ['required', ...FieldRules::money()],
            'rent_freq' => ['required', Rule::in(LeaseTerms::FREQS)],
            'next_due_on' => ['required', ...FieldRules::planDate()],
            'remind_before_days' => ['required', ...FieldRules::count(0, (int) config('hisabdali.farm.lease.remind_max', 30))],
        ];
    }

    public function attributes(): array
    {
        return (array) __('plots.lease.fields');
    }

    /** The lease dates the period dates are worked from: the form's when renewing, else the plot's. */
    public function leaseDates(): array
    {
        $plot = $this->plot();

        return $this->renewing()
            ? [(string) $this->input('lease_from'), $this->input('lease_to') ?: null, (string) $this->input('rent_timing')]
            : [(string) $plot->typeAttribute('lease_from', ''), $plot->typeAttribute('lease_to') ?: null, (string) $plot->typeAttribute('rent_timing', 'advance')];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['lease_from', 'lease_to', 'rent_timing', 'rent_freq', 'next_due_on'])) {
                    return;
                }
                [$from, $to, $timing] = $this->leaseDates();
                if ($from === '') {
                    $validator->errors()->add('next_due_on', __('plots.lease.from_required'));

                    return;
                }
                if ($this->input('rent_freq') === 'whole_term' && ! $to) {
                    $validator->errors()->add('rent_freq', __('plots.lease.whole_term_needs_end'));

                    return;
                }
                $dates = LeaseTerms::periodDates($from, $to, (string) $this->input('rent_freq'), $timing ?: 'advance');
                if (! in_array((string) $this->input('next_due_on'), $dates, true)) {
                    $shown = array_map(fn ($d) => Display::date(CarbonImmutable::parse($d)), array_slice($dates, 0, 6));
                    $validator->errors()->add('next_due_on', __('plots.lease.due_not_period', ['dates' => implode(', ', $shown)]));
                }
            },
        ];
    }

    /** @return array<string, mixed> for LeaseTerms::save / renew */
    public function terms(): array
    {
        $data = $this->validated();
        $terms = [
            'rent_amount_paisa' => Money::toPaisa(number_format((float) $data['rent_amount'], 2, '.', '')),
            'rent_freq' => $data['rent_freq'],
            'next_due_on' => $data['next_due_on'],
            'remind_before_days' => (int) $data['remind_before_days'],
        ];

        if ($this->renewing()) {
            $terms += [
                'lease_from' => $data['lease_from'],
                'lease_to' => $data['lease_to'] ?? null,
                'rent_timing' => $data['rent_timing'],
            ];
        }

        return $terms;
    }
}
