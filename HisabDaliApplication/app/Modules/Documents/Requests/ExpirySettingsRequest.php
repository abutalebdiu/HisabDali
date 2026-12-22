<?php

namespace App\Modules\Documents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Documents\Support\DocumentSettings;
use App\Modules\Documents\Support\ExpiryMath;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M34.02 The owner's expiry-reminder choices (businesses.settings
 * "document_expiry"). Added by hand (batch 11). The days are typed as
 * "৩০, ৭, ১"; an empty box keeps each paper type's own days.
 */
class ExpirySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (core.business.settings.update).
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['enabled', 'ended', 'sms', 'email'] as $field) {
            $this->merge([$field => $this->boolean($field)]);
        }
        if (is_string($this->input('days'))) {
            $this->merge(['days' => BanglaInput::digits(trim($this->input('days')))]);
        }
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'ended' => ['required', 'boolean'],
            'sms' => ['required', 'boolean'],
            'email' => ['required', 'boolean'],
            'days' => ['nullable', ...FieldRules::shortText(60)],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->has('days') && ($error = self::daysError((string) $this->input('days'))) !== null) {
                    $validator->errors()->add('days', $error);
                }
            },
        ];
    }

    /** The message when a list of reminder days cannot be used, or null. Shared with the type form (M34.03). */
    public static function daysError(string $text): ?string
    {
        $max = (int) DocumentSettings::get('max_days');
        $steps = (int) DocumentSettings::get('max_steps');
        $days = ExpiryMath::parseDays($text, $max);

        return match (true) {
            $days === null => __('documents.expiry.errors.days', ['max' => Display::number($max)]),
            count($days) > $steps => __('documents.expiry.errors.steps', ['max' => Display::number($steps)]),
            default => null,
        };
    }

    /** @return array{enabled: bool, ended: bool, sms: bool, email: bool, days: list<int>} */
    public function choices(): array
    {
        return [
            'enabled' => $this->boolean('enabled'),
            'ended' => $this->boolean('ended'),
            'sms' => $this->boolean('sms'),
            'email' => $this->boolean('email'),
            'days' => ExpiryMath::parseDays((string) $this->input('days'), (int) DocumentSettings::get('max_days')) ?? [],
        ];
    }

    public function attributes(): array
    {
        return __('documents.expiry.settings.fields');
    }
}
