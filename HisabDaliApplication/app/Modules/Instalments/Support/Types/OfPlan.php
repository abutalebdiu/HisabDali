<?php

namespace App\Modules\Instalments\Support\Types;

use App\Models\Voucher;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Instalments\Support\InstalmentSettings;

/** The plan a voucher belongs to (meta plan_id): same business, same seller, same operation. Added by hand (batch 21). */
trait OfPlan
{
    private function plan(Voucher $voucher): InstalmentPlan
    {
        $id = ((array) $voucher->meta)['plan_id'] ?? null;
        $plan = is_string($id) ? InstalmentPlan::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->find($id) : null;

        if (! $plan || $plan->party_id !== $voucher->party_id || $plan->operation_id !== $voucher->operation_id) {
            throw InstalmentSettings::refuse('not_of_plan');
        }

        return $plan;
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.instalment.'.$this->key();
    }
}
