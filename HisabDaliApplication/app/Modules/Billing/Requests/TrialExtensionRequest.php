<?php

namespace App\Modules\Billing\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Support\BillingSettings as S;
use App\Modules\Billing\Support\Subscriptions;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/**
 * M32.10 The admin's trial extension (SRS R1 Part 7 §7.14 admin fields).
 * Added by hand: new_trial_ends_on after the current trial end and at most
 * today + 365 days; only while the status is trial or grace; reason 3 to
 * 200 characters. Bangla digits in the date are accepted.
 */
class TrialExtensionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge(['new_trial_ends_on' => \App\Support\BanglaInput::digits((string) $this->input('new_trial_ends_on'))]);
    }

    public function rules(): array
    {
        [$rMin, $rMax] = S::range('reason');

        return [
            'new_trial_ends_on' => ['required', ...FieldRules::planDate()],
            'reason' => ['required', ...FieldRules::shortText($rMax), 'min:'.$rMin],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $row = $this->subscription();

                if (! Subscriptions::canExtend($row)) {
                    $validator->errors()->add('new_trial_ends_on', __('business_subscriptions.errors.not_extendable', [
                        'status' => $row->statusLabel(),
                    ]));

                    return;
                }

                if ($validator->errors()->has('new_trial_ends_on')) {
                    return;
                }

                $date = $this->newEnd();
                $min = Subscriptions::minExtendDate($row);
                $max = Subscriptions::maxExtendDate();

                if ($date->lt($min)) {
                    $validator->errors()->add('new_trial_ends_on', __('business_subscriptions.errors.not_after', ['date' => \App\Support\Display::date($min->subDay())]));
                } elseif ($date->gt($max)) {
                    $validator->errors()->add('new_trial_ends_on', __('business_subscriptions.errors.too_far', ['date' => \App\Support\Display::date($max)]));
                }
            },
        ];
    }

    public function subscription(): BusinessSubscription
    {
        return $this->route('businessSubscription');
    }

    public function newEnd(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', (string) $this->input('new_trial_ends_on'), 'Asia/Dhaka')->startOfDay();
    }

    public function attributes(): array
    {
        return [
            'new_trial_ends_on' => __('business_subscriptions.fields.new_trial_ends_on'),
            'reason' => __('business_subscriptions.fields.reason'),
        ];
    }
}
