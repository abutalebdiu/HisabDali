<?php

namespace App\Modules\ServiceProviders\Support;

use App\Modules\IdentityChecks\Support\Identity;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;

/**
 * M81.10 The checks as conditions of a query, so that a list asks once for
 * everybody: a provider whose owner has no verified mark cannot be booked, and
 * an offer cannot whose kind of service has not passed its skill check or
 * needs a police clearance that is not there or too old. Until
 * service_providers.grace_until none of it stops who was let in before.
 * ProviderChecks says the same in words. Added by hand (batch 23).
 */
final class ProviderGate
{
    /** On a query of service_providers. */
    public static function providers(Builder $query): Builder
    {
        return ! ServiceSettings::get('nid_needed') ? $query : $query->where(fn (Builder $q) => $q->where('service_providers.grace_until', '>=', self::today())
            ->orWhereHas('business', fn (Builder $b) => $b->whereExists(Identity::verifiedQuery('businesses.owner_id'))));
    }

    /** On a query of service_offers, or of a join in which it has the name $o. */
    public static function offers(Builder|Rows $query, string $o = 'service_offers'): Builder|Rows
    {
        $grace = "exists (select 1 from service_providers gp where gp.id = {$o}.service_provider_id and gp.grace_until >= ?)";

        if (ServiceSettings::get('skill_needed')) {
            $query->whereRaw("exists (select 1 from service_provider_skills gs join service_items gi on gi.service_category_id = gs.service_category_id
                where gi.id = {$o}.service_item_id and gs.service_provider_id = {$o}.service_provider_id and (gs.state = 'passed' or (gs.state = 'old' and {$grace})))", [self::today()]);
        }

        $rule = ProviderChecks::policeRule() ? 'true' : 'false';

        return $query->whereRaw("(not (select coalesce(gc.police_required, {$rule}) from service_categories gc join service_items gi on gi.service_category_id = gc.id where gi.id = {$o}.service_item_id)
            or {$grace} or exists (select 1 from service_provider_papers gd where gd.service_provider_id = {$o}.service_provider_id and gd.kind = 'police' and gd.state = 'passed' and gd.issued_on >= ?))", [self::today(), self::policeFrom()]);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** A police clearance of this day or later is new enough. */
    public static function policeFrom(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->subMonthsNoOverflow((int) ProviderRules::get('police_months'))->toDateString();
    }
}
