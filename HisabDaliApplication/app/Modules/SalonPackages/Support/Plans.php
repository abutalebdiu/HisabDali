<?php

namespace App\Modules\SalonPackages\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\SalonPackages\Models\SalonCardTerm;
use App\Modules\SalonPackages\Models\SalonPackage;
use App\Modules\SalonPackages\Models\SalonPlan;
use App\Modules\SalonServices\Models\SalonService;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M42.03 What the owner offers: the only writer of salon_plans. What was sold keeps its own copy, so every field may change later. Added by hand (batch 26). */
final class Plans
{
    /** @return \Illuminate\Database\Eloquent\Collection<int, SalonPlan> */
    public static function active(Business $business, ?string $kind = null): \Illuminate\Database\Eloquent\Collection
    {
        return SalonPlan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->when($kind, fn ($q) => $q->where('kind', $kind))->with('services')->orderBy('name')->get();
    }

    /**
     * @param  array<string, mixed>  $data  kind (new ones only), name, name_en, price_paisa, months, services_bp, goods_bp, back_percent, note, status, services (id => times)
     *
     * @throws PlanException name_used, service
     */
    public static function save(Business $business, ?SalonPlan $plan, array $data, string $userId): SalonPlan
    {
        return DB::transaction(function () use ($business, $plan, $data, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = $plan === null ? new SalonPlan : SalonPlan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($plan->getKey());
            $was = $row->exists ? self::flat($row) : [];
            $same = SalonPlan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->whereRaw('lower(name) = ?', [mb_strtolower((string) $data['name'])])->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->exists();

            if ($same && ($data['status'] ?? SalonPlan::ACTIVE) === SalonPlan::ACTIVE) {
                throw new PlanException('name_used', ['name' => $data['name']], 'name');
            }

            $card = ($row->exists ? $row->kind : $data['kind']) === SalonPlan::CARD;
            $row->exists || $row->forceFill(['business_id' => $business->getKey(), 'kind' => $data['kind'], 'created_by' => $userId]);
            $row->forceFill([
                'name' => $data['name'], 'name_en' => $data['name_en'] ?? null, 'price_paisa' => (int) $data['price_paisa'], 'months' => $data['months'] ?? null, 'note' => $data['note'] ?? null,
                'services_bp' => $card ? (int) ($data['services_bp'] ?? 0) : 0, 'goods_bp' => $card ? (int) ($data['goods_bp'] ?? 0) : 0,
                'back_percent' => $card ? 100 : (int) ($data['back_percent'] ?? 100), 'status' => $data['status'] ?? SalonPlan::ACTIVE, 'updated_by' => $userId,
            ])->save();

            if (! $card) {
                $uses = array_filter((array) ($data['services'] ?? []));
                $known = SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_keys($uses))->pluck('id')->all();

                if ($uses === [] || count($known) !== count($uses)) {
                    throw new PlanException('service', [], 'services');
                }

                DB::table('salon_plan_services')->where('plan_id', $row->getKey())->delete();
                $sort = 0;
                DB::table('salon_plan_services')->insert(array_map(function ($id) use ($row, $uses, &$sort) {
                    return ['id' => (string) \Illuminate\Support\Str::uuid(), 'plan_id' => $row->getKey(), 'service_id' => $id, 'uses' => (int) $uses[$id], 'sort' => $sort++];
                }, array_keys($uses)));
            }

            $row->unsetRelation('services');
            $changes = Audit::compare($was, self::flat($row));
            Audit::record('service.salon.plan.'.($was === [] ? 'created' : 'updated'), $row, summary: __('salon_packages.audit.plan', ['name' => $row->name], 'bn'), changes: $changes, business: $business);

            return $row;
        });
    }

    public static function wasSold(SalonPlan $plan): bool
    {
        return SalonPackage::query()->withoutGlobalScope('business')->where('plan_id', $plan->getKey())->exists() || SalonCardTerm::query()->withoutGlobalScope('business')->where('plan_id', $plan->getKey())->exists();
    }

    /** Only one that was never sold; the others are switched off. @throws PlanException plan_sold */
    public static function delete(SalonPlan $plan): void
    {
        DB::transaction(function () use ($plan) {
            $row = SalonPlan::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($plan->getKey());

            if (self::wasSold($row)) {
                throw new PlanException('plan_sold');
            }

            Audit::record('service.salon.plan.deleted', $row, summary: __('salon_packages.audit.plan_deleted', ['name' => $row->name], 'bn'), business: Business::query()->findOrFail($row->business_id));
            $row->delete();
        });
    }

    /** @return array<string, mixed> */
    private static function flat(SalonPlan $plan): array
    {
        return [
            'name' => $plan->name, 'price' => Money::toTaka((int) $plan->price_paisa), 'months' => $plan->months, 'services_percent' => $plan->services_bp / 100, 'goods_percent' => $plan->goods_bp / 100, 'back_percent' => $plan->back_percent, 'status' => $plan->status,
            'services' => $plan->services()->get()->map(fn (SalonService $s) => $s->name_bn.' x '.$s->pivot->uses)->implode(', '),
        ];
    }
}
