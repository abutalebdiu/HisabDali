<?php

namespace App\Modules\ServiceMembers\Support;

use App\Modules\ServiceBills\Support\BillFigures;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M81.16 The discount a provider gives members, by its own will: typed, changed and taken away by its own people. It counts for bookings made after it. The only place that writes service_providers.member_bp. Added by hand (batch 48). */
final class MemberDiscounts
{
    /** Does the provider's page show the form: HisabDali asks for it, or one stands there already. */
    public static function shows(Provider $provider): bool
    {
        return (bool) MemberSettings::get('provider_off') || $provider->member_bp !== null;
    }

    /** @param int|null $bp hundredths of a percent, null for none @throws MemberException not_asked, percent */
    public static function set(Provider $provider, ?int $bp): void
    {
        DB::transaction(function () use ($provider, $bp) {
            $row = Provider::query()->whereKey($provider->getKey())->lockForUpdate()->firstOrFail();

            if ($bp !== null && ! MemberSettings::get('provider_off')) {
                throw new MemberException('not_asked', field: 'member_percent');
            }
            if ($bp !== null && ($bp < 1 || $bp > 100 * (int) MemberSettings::get('percent_max'))) {
                throw new MemberException('percent', field: 'member_percent');
            }
            if ($row->member_bp === $bp) {
                return;
            }

            $was = $row->member_bp;
            $row->forceFill(['member_bp' => $bp])->save();
            Audit::record('commerce.service.member_off', $row, summary: __('service_members.audit.provider_off', ['percent' => BillFigures::percent((int) $bp, 'bn')], 'bn'),
                changes: ['member_bp' => [$was, $bp]], business: (string) $row->business_id);
        });
    }
}
