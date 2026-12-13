<?php

namespace App\Modules\Help\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Support\HelpSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * M01.07 Status, internal note and assignment on PG-D16
 * (PATCH /admin/feedback/{id}). Added by hand. The transitions themselves
 * (item 6) and the version check are in Support/Feedbacks::change().
 */
class FeedbackStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['version'];
    }

    protected function textFields(): array
    {
        return ['internal_note'];
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
            'status' => ['nullable', ...FieldRules::oneOf(Feedback::STATUSES)],
            'internal_note' => ['nullable', 'string', 'max:'.(int) HelpSettings::get('feedback.note_max')],
            'assigned_to' => ['nullable', 'uuid', Rule::exists('platform_admins', 'user_id')],
        ];
    }

    public function attributes(): array
    {
        return [
            'status' => __('feedback.fields.status'),
            'internal_note' => __('feedback.fields.internal_note'),
            'assigned_to' => __('feedback.fields.assigned_to'),
        ];
    }
}
