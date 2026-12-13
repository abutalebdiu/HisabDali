<?php

namespace App\Modules\Help\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Support\HelpSettings;
use App\Support\FieldRules;

/**
 * M01.07 The feedback form of the panel ("মতামত পাঠান", SRS field table
 * "Feedback"). Added by hand. category chips, message 10–1,000 characters
 * after BR-TXT-01 (digits inside the text are kept as typed: the message is
 * a text field, never a number field), stars 1–5, "আমাকে ফোন করে জানাবেন",
 * "ফোনের তথ্যও পাঠান". The page and module come from the "?" link the form
 * was opened from; the business, the time and the diagnostics are filled
 * by the server (FeedbackController), never typed.
 */
class FeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function numericFields(): array
    {
        return ['rating'];
    }

    protected function textFields(): array
    {
        return ['message'];
    }

    public function rules(): array
    {
        [$min, $max] = HelpSettings::range('feedback.message');

        return [
            'category' => ['required', ...FieldRules::oneOf(Feedback::CATEGORIES)],
            'message' => ['required', 'string', "min:{$min}", "max:{$max}"],
            'rating' => ['nullable', ...FieldRules::count(1, 5)],
            'callback_requested' => ['nullable', 'boolean'],
            'include_diagnostics' => ['nullable', 'boolean'],
            'screen_key' => ['nullable', 'string', 'regex:/^PG-[AW]\d{2}$/'],
            'module_key' => ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_.]{2,59}$/'],
        ];
    }

    public function attributes(): array
    {
        return [
            'category' => __('feedback.fields.category'),
            'message' => __('feedback.fields.message'),
            'rating' => __('feedback.fields.rating'),
        ];
    }
}
