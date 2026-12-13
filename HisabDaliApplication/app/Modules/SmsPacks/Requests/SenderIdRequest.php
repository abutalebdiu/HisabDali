<?php

namespace App\Modules\SmsPacks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SmsPacks\Models\SmsSenderId;
use App\Modules\SmsPacks\Support\SmsPackSettings as S;
use App\Support\Access\CurrentBusiness;
use Illuminate\Validation\Validator;

/**
 * M24.12 Sender ID application from the business panel. Added by hand.
 *
 *  - sender_id: 3 to 11 characters, English letters, digits and space,
 *    at least one letter (OI-181); spaces at the ends dropped and runs of
 *    spaces made one; not already approved for another business;
 *  - documents[]: 1 to 5 files, JPEG, PNG, WebP or PDF, up to 10 MB each
 *    (§3.0.16), the trade licence and the provider's form;
 *  - the business has no pending or approved application.
 */
class SenderIdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (is_string($this->input('sender_id'))) {
            $this->merge(['sender_id' => preg_replace('/\s+/', ' ', trim($this->input('sender_id')))]);
        }
    }

    public function rules(): array
    {
        return [
            'sender_id' => ['required', 'string', 'min:'.S::get('sender_id_min'), 'max:'.S::get('sender_id_max'), 'regex:'.S::get('sender_id_regex')],
            'documents' => ['required', 'array', 'min:'.S::get('files_min'), 'max:'.S::get('files_max')],
            'documents.*' => ['file', 'mimes:'.implode(',', (array) S::get('file_mimes')), 'max:'.S::get('file_max_kb')],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $businessId = (string) CurrentBusiness::id();

                if (SmsSenderId::openFor($businessId) !== null) {
                    $validator->errors()->add('sender_id', __('sms_sender_ids.msg.already_open'));

                    return;
                }

                if (! $validator->errors()->has('sender_id') && SmsSenderId::takenByOther((string) $this->input('sender_id'), $businessId)) {
                    $validator->errors()->add('sender_id', __('sms_sender_ids.msg.taken'));
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'sender_id.regex' => __('sms_sender_ids.msg.format'),
        ];
    }

    public function attributes(): array
    {
        return [
            'sender_id' => __('sms_sender_ids.fields.sender_id'),
            'documents' => __('sms_sender_ids.fields.documents'),
            'documents.*' => __('sms_sender_ids.fields.documents'),
        ];
    }
}
