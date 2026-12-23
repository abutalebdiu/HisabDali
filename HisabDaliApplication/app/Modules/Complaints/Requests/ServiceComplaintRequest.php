<?php

namespace App\Modules\Complaints\Requests;

use App\Modules\Complaints\Models\Complaint;
use App\Support\FieldRules;

/**
 * M81.15 A complaint about a service: the kinds of a buyer (with the provider
 * it is about, when more than one had said yes) or of a provider about a
 * buyer. Added by hand (batch 23).
 */
class ServiceComplaintRequest extends ComplaintMessageRequest
{
    public function rules(): array
    {
        $byProvider = $this->routeIs('panel.*');

        return ['kind' => ['required', ...FieldRules::oneOf($byProvider ? Complaint::PROVIDER_KINDS : Complaint::SERVICE_KINDS)], 'provider' => $byProvider ? ['prohibited'] : ['nullable', 'uuid']] + parent::rules();
    }
}
