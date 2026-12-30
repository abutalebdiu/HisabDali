<?php

namespace App\Modules\ServicePlans\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\PriceLimits;
use App\Modules\ServicePlans\Models\ServicePlan;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M81.16 What providers offer as yearly contracts: the only writer of
 * service_plans. The provider types every figure; nothing is proposed. A
 * contract keeps its own copy of the terms, so a package may change at any
 * time. Only a provider that can be booked may have one on, and the admin's
 * limits of prices count for the price of one visit. An admin takes one down
 * with a reason; only an admin lets it go again. Added by hand (batch 48).
 */
final class Plans
{
    /**
     * @param  array<string, mixed>  $data  service_item_id, service_option_id, name, work, not_included, months, visits, price_paisa, tier_from, tier_paisa, pay_parts, callouts, labour_bp, parts_bp, state
     *
     * @throws ContractException
     */
    public static function save(Business $business, ?ServicePlan $plan, array $data, string $userId): ServicePlan
    {
        return DB::transaction(function () use ($business, $plan, $data, $userId) {
            $provider = Providers::of($business) ?? throw new ContractException('no_provider', field: 'service');
            Provider::query()->whereKey($provider->getKey())->lockForUpdate()->first();
            $row = $plan === null ? new ServicePlan : self::lock((string) $plan->getKey(), (string) $business->getKey());
            $was = $row->exists ? self::flat($row) : [];
            [$item, $option] = self::service($provider, $data['service_item_id'], $data['service_option_id'] ?? null);

            if ($data['visits'] > $data['months'] * 5) {
                throw new ContractException('many_visits', field: 'visits');
            }
            if ($data['state'] === ServicePlan::ON) {
                $row->isStopped() && throw new ContractException('stopped', field: 'state');
                self::mayBeOn($provider, $item);
                self::limits($item, $option, $data);
            }

            $row->exists || $row->forceFill(['business_id' => $business->getKey(), 'service_provider_id' => $provider->getKey(), 'created_by' => $userId]);
            $row->forceFill($data + ['updated_by' => $userId])->save();
            $row->unsetRelations();
            $changes = Audit::compare($was, self::flat($row));
            ($was === [] || $changes !== []) && Audit::record('commerce.service.plan.'.($was === [] ? 'created' : 'updated'), $row, summary: __('service_contracts.audit.plan', ['name' => $row->name], 'bn'), changes: $changes, business: $business);

            return $row;
        });
    }

    /** Only one nobody ever asked for; the others are switched off. @throws ContractException */
    public static function delete(ServicePlan $plan): void
    {
        DB::transaction(function () use ($plan) {
            $row = self::lock((string) $plan->getKey());
            self::wasAsked($row) && throw new ContractException('plan_used');
            Audit::record('commerce.service.plan.deleted', $row, summary: __('service_contracts.audit.plan_deleted', ['name' => $row->name], 'bn'), business: (string) $row->business_id);
            $row->delete();
        });
    }

    public static function wasAsked(ServicePlan $plan): bool
    {
        return $plan->contracts()->exists();
    }

    /** An admin takes it down with a reason, or ($why null) lets it go again: then it is off until the provider switches it on. */
    public static function stop(string $planId, ?string $why, string $adminId): ServicePlan
    {
        return DB::transaction(function () use ($planId, $why, $adminId) {
            $row = self::lock($planId);

            if (($why === null) === ! $row->isStopped()) {
                return $row;
            }

            $row->forceFill($why === null ? ['stopped_at' => null, 'stopped_why' => null, 'state' => ServicePlan::OFF] : ['stopped_at' => now(), 'stopped_why' => $why])->save();
            Audit::record('commerce.service.plan.'.($why === null ? 'let_go' : 'stopped'), $row, summary: __('service_contracts.audit.'.($why === null ? 'let_go' : 'stopped'), ['name' => $row->name], 'bn'), meta: ['admin' => $adminId, 'reason' => $why], business: (string) $row->business_id);
            DB::afterCommit(fn () => ContractNotices::plan($row, $why === null ? 'let_go' : 'stopped'));

            return $row;
        });
    }

    // ------------------------------------------------------------- reading

    /** What this provider can make a contract for: "service" or "service:option" => words. @return array<string, string> */
    public static function choices(Provider $provider): array
    {
        $out = [];

        foreach (Offers::shown($provider, all: true) as $offer) {
            /** @var ServiceOffer $offer */
            $out[(string) $offer->service_item_id] = $offer->item->label();
            $have = $offer->prices->pluck('service_option_id')->map(strval(...))->all();

            foreach ($offer->item->isQuoted() ? [] : $offer->item->options as $option) {
                if (in_array((string) $option->getKey(), $have, true)) {
                    $out[$offer->service_item_id.':'.$option->getKey()] = $offer->item->label().', '.$option->label();
                }
            }
        }

        return $out;
    }

    /** What buyers can take for a service, the lowest price of one visit first. @return Collection<int, ServicePlan> */
    public static function forItem(ServiceItem $item, int $most = 20): Collection
    {
        return self::open()->where('service_plans.service_item_id', $item->getKey())->get()->sortBy([fn (ServicePlan $a, ServicePlan $b) => [$a->perVisit(), $a->name] <=> [$b->perVisit(), $b->name]])->take($most)->values();
    }

    /** @return Collection<int, ServicePlan> */
    public static function ofProvider(Provider $provider): Collection
    {
        return self::open()->where('service_plans.service_provider_id', $provider->getKey())->orderBy('service_plans.name')->get();
    }

    public static function find(string $id): ?ServicePlan
    {
        return self::open()->whereKey($id)->first();
    }

    private static function open(): Builder
    {
        return ServicePlan::query()->withoutGlobalScope('business')->open()->with(['provider.areas', 'item.category', 'option']);
    }

    // -------------------------------------------------------------- inside

    private static function lock(string $id, ?string $businessId = null): ServicePlan
    {
        return ServicePlan::query()->withoutGlobalScope('business')->when($businessId, fn ($q) => $q->where('business_id', $businessId))->lockForUpdate()->findOrFail($id);
    }

    /** @return array{0: ServiceItem, 1: ?ServiceOption} */
    private static function service(Provider $provider, string $itemId, ?string $optionId): array
    {
        array_key_exists($itemId.($optionId === null ? '' : ':'.$optionId), self::choices($provider)) || throw new ContractException('service', field: 'service');

        return [ServiceItem::query()->with('category')->findOrFail($itemId), $optionId === null ? null : ServiceOption::query()->findOrFail($optionId)];
    }

    /** @throws ContractException */
    private static function mayBeOn(Provider $provider, ServiceItem $item): void
    {
        $provider->isBookable() || throw new ContractException('not_bookable', field: 'state');
        ServiceOffer::query()->open()->where('service_provider_id', $provider->getKey())->where('service_item_id', $item->getKey())->exists() || throw new ContractException('not_checked', field: 'state');
    }

    /** The admin's limits for this work count for one visit to one unit. @param array<string, mixed> $data @throws ContractException */
    private static function limits(ServiceItem $item, ?ServiceOption $option, array $data): void
    {
        if ($item->isQuoted()) {
            return;
        }

        foreach (array_filter(['price' => $data['price_paisa'], 'tier_price' => $data['tier_paisa'] ?? null]) as $field => $paisa) {
            $why = PriceLimits::refuse($item, $option, intdiv((int) $paisa, (int) $data['visits']));
            $why === null || throw new ContractException('limit', ['why' => $why], $field);
        }
    }

    /** @return array<string, mixed> */
    private static function flat(ServicePlan $plan): array
    {
        return ['name' => $plan->name, 'service' => $plan->serviceLabel(), 'work' => $plan->work, 'not_included' => $plan->not_included, 'months' => $plan->months, 'visits' => $plan->visits, 'price' => Money::toTaka($plan->price_paisa), 'tier_from' => $plan->tier_from,
            'tier_price' => $plan->tier_paisa === null ? null : Money::toTaka($plan->tier_paisa), 'pay_parts' => $plan->pay_parts, 'callouts' => $plan->callouts, 'labour_percent' => $plan->labour_bp / 100, 'parts_percent' => $plan->parts_bp / 100, 'state' => $plan->state];
    }
}
