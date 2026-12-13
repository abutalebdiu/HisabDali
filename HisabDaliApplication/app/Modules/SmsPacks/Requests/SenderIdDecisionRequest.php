<?php

namespace App\Modules\SmsPacks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SmsPacks\Models\SmsSenderId;
use App\Modules\SmsPacks\Support\SmsPackSettings as S;
use Illuminate\Validation\Validator;

/**
 * The admin's decision on a sender ID application (§7.9 "decision",
 * "reject_reason"). Added by hand. Which decision is read from the route
 * name (approve or reject). Only a pending application can be decided; an
 * approved ID must still be free on the platform.
 */
class SenderIdDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function action(): string
    {
        return (string) str($this->route()?->getName())->afterLast('.');
    }

    protected function textFields(): array
    {
        return ['reject_reason'];
    }

    public function rules(): array
    {
        return $this->action() === 'reject'
            ? ['reject_reason' => ['required', 'string', 'min:'.S::get('reason_min'), 'max:'.S::get('reason_max')]]
            : [];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var SmsSenderId $application */
                $application = $this->route('smsSenderId');

                if (! $application->isPending()) {
                    $validator->errors()->add('status', __('sms_sender_ids.msg.not_pending'));

                    return;
                }

                if ($this->action() === 'approve' && SmsSenderId::takenByOther($application->sender_id, $application->business_id)) {
                    $validator->errors()->add('status', __('sms_sender_ids.msg.taken'));
                }
            },
        ];
    }

    public function attributes(): array
    {
        return ['reject_reason' => __('sms_sender_ids.fields.reject_reason')];
    }
}
