<?php

namespace App\Modules\Agents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\SellerOrders\Models\SellerOrder;

/** M19.06 At the door: the buyer's code, or a picture and why there is none. Added by hand (batch 17). */
class AgentDeliveredRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['proof_code'];
    }

    protected function textFields(): array
    {
        return ['proof_why'];
    }

    public function rules(): array
    {
        $job = AgentJob::query()->withoutGlobalScope('business')->findOrFail((string) $this->route('job'));
        $order = SellerOrder::query()->withoutGlobalScope('business')->findOrFail($job->seller_order_id);

        return DoorCodes::rules($order) + [
            'photo' => ['nullable', 'required_without:proof_code', 'file', 'image', 'mimes:'.implode(',', (array) AgentSettings::get('photo_mimes')), 'max:'.(int) AgentSettings::get('photo_kb')],
        ];
    }

    public function messages(): array
    {
        return ['photo.required_without' => __('agents.errors.photo_needed')];
    }

    public function attributes(): array
    {
        return DoorCodes::attributes() + ['photo' => __('agent_jobs.photo')];
    }
}
