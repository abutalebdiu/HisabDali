<?php

namespace App\Modules\Help\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Help\Support\Feedbacks;
use App\Modules\Help\Support\HelpSettings;
use Illuminate\Validation\Validator;

/**
 * M01.07 Support reply on PG-D16 ("উত্তর দিন"; POST /admin/feedback/{id}/reply).
 * Added by hand: reply 2–1,000 characters after BR-TXT-01, no full mobile
 * number (MSG-M01.07-18, keeps numbers out of push previews), the version
 * the admin opened (FR-ID-05), and "close" to reply and close in one save.
 */
class FeedbackReplyRequest extends FormRequest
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
        return ['reply_text'];
    }

    public function rules(): array
    {
        [$min, $max] = HelpSettings::range('feedback.reply');

        return [
            'reply_text' => ['required', 'string', "min:{$min}", "max:{$max}"],
            'version' => ['required', 'integer'],
            'close' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (Feedbacks::hasFullMobile($this->input('reply_text'))) {
                    $validator->errors()->add('reply_text', __('feedback.no_full_number_in_reply'));
                }
            },
        ];
    }

    public function attributes(): array
    {
        return ['reply_text' => __('feedback.fields.reply_text')];
    }
}
