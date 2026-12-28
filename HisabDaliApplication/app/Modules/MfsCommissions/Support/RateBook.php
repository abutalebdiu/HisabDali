<?php

namespace App\Modules\MfsCommissions\Support;

use App\Models\Business;
use App\Modules\MfsCommissions\Models\MfsCommissionRate;
use App\Modules\MfsCommissions\Models\MfsFloatRule;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\MfsException;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M65.03 The only writer of mfs_commission_rates and mfs_float_rules. What
 * was written at the counter keeps the commission it had; only what should
 * have come (the report) follows a rate that is changed. No figure goes into
 * the change log. Added by hand (batch 39).
 */
final class RateBook
{
    /**
     * @param  array{float_id: string, kind: string, basis: string, rate_ppm: int, starts_on: string, way: ?string}  $data
     *
     * @throws MfsException float, kind, rate_there
     */
    public static function save(Business $business, ?MfsCommissionRate $rate, array $data, string $userId): MfsCommissionRate
    {
        return self::locked($business, function () use ($business, $rate, $data, $userId) {
            $row = $rate === null ? new MfsCommissionRate : MfsCommissionRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($rate->getKey());
            $float = self::float($business, $data['float_id']);
            in_array($data['kind'], self::kindsOf($float), true) || throw self::refuse('kind', 'kind');
            MfsCommissionRate::query()->withoutGlobalScope('business')->where('float_id', $float->getKey())->where('kind', $data['kind'])->where('starts_on', $data['starts_on'])->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->exists() && throw self::refuse('rate_there', 'starts_on');
            $new = ! $row->exists;
            $row->forceFill(['business_id' => $business->getKey(), 'float_id' => $float->getKey(), 'kind' => $data['kind'], 'basis' => $data['basis'], 'rate_ppm' => $data['rate_ppm'], 'starts_on' => $data['starts_on']] + ($new ? ['created_by' => $userId] : []))->save();
            $row->setRelation('float', $float);
            blank($data['way'] ?? null) || self::rule($business, $float, $data['way']);
            self::audit($business, $row, 'rate_'.($new ? 'created' : 'updated'));

            return $row;
        });
    }

    public static function delete(MfsCommissionRate $rate): void
    {
        $business = Business::query()->findOrFail($rate->business_id);
        self::locked($business, function () use ($business, $rate) {
            self::audit($business, $rate->load('float'), 'rate_deleted');
            $rate->delete();
        });
    }

    /** How the commission of a company comes (null = as it was), and whether recharge is sold out of this float (null = as it was). @throws MfsException float */
    public static function agree(Business $business, string $floatId, ?string $way, ?bool $sells = null): MfsFloatRule
    {
        return self::locked($business, fn () => self::rule($business, self::float($business, $floatId), $way, $sells));
    }

    /** @return Collection<string, MfsFloatRule> by float */
    public static function rules(Business $business): Collection
    {
        return MfsFloatRule::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->get()->keyBy(fn (MfsFloatRule $r) => (string) $r->float_id);
    }

    /** What can be done with a float: a recharge balance is only sold. @return list<string> */
    public static function kindsOf(MfsFloat $float): array
    {
        return $float->isRecharge() ? ['recharge'] : MfsCommissionRate::KINDS;
    }

    /** One at a time for all that is agreed about commission. @template T @param Closure(): T $do @return T */
    public static function locked(Business $business, Closure $do): mixed
    {
        return DB::transaction(function () use ($business, $do) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['mfs.commission:'.$business->getKey()]);

            return $do();
        });
    }

    public static function float(Business $business, string $id): MfsFloat
    {
        return MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id) ?? throw self::refuse('float', 'float_id');
    }

    public static function refuse(string $reason, string $field = 'form', array $values = []): MfsException
    {
        return new MfsException($reason, $values, $field, 'mfs_commissions');
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    private static function rule(Business $business, MfsFloat $float, ?string $way, ?bool $sells = null): MfsFloatRule
    {
        $row = MfsFloatRule::query()->withoutGlobalScope('business')->where('float_id', $float->getKey())->first() ?? new MfsFloatRule;
        $row->forceFill(['business_id' => $business->getKey(), 'float_id' => $float->getKey()] + ($way === null ? [] : ['way' => $way]) + ($sells === null ? [] : ['sells_recharge' => $sells && ! $float->isRecharge()]));
        $changed = $row->isDirty();
        $row->save();
        $changed && self::audit($business, $row->setRelation('float', $float), 'rule');

        return $row;
    }

    private static function audit(Business $business, MfsCommissionRate|MfsFloatRule $row, string $what): void
    {
        Audit::record('commerce.mfs_agent.commission.'.$what, $row, summary: __('mfs_commissions.audit.'.$what, ['what' => $row->auditLabel()], 'bn'), business: $business);
    }
}
