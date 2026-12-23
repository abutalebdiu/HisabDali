<?php

namespace App\Modules\SalonCommission\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\SalonCommission\Models\CommissionRule;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\Services;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M42.04 The only writer of salon_commission_rules, and which rule counts.
 *
 * For one service of one person on a day the first of these that is written
 * counts, and of the same one the latest that has begun:
 *   1. this person, this service   2. this person, this kind   3. this person, every service
 *   4. everybody, this service     5. everybody, this kind     6. everybody, every service
 * What was agreed with a person goes before what holds for all. Goods sold
 * have a percent of their own (this person, then everybody). Without a rule
 * there is no commission; there is none at the start.
 *
 * A package (bridal) with a rule for itself counts as one service. Without
 * one its price is shared among the services in it by their usual prices
 * (Services::parts), and each part has its own rule.
 *
 * Added by hand (batch 26).
 */
final class Rules
{
    /** @return Collection<int, CommissionRule> newest first */
    public static function all(Business $business): Collection
    {
        return CommissionRule::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->orderByDesc('starts_on')->orderByDesc('created_at')->get();
    }

    /**
     * @param  array{scope: string, service_id?: ?string, kind?: ?string, staff_id?: ?string, way: string, value: int, starts_on: string}  $data
     *
     * @throws CommissionException same_day, own, service, staff
     */
    public static function add(Business $business, array $data, string $userId): CommissionRule
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            Commission::lock($business);
            $id = (string) $business->getKey();
            $scope = $data['scope'];
            $service = $scope === 'service' ? SalonService::query()->withoutGlobalScope('business')->where('business_id', $id)->whereKey($data['service_id'] ?? null)->first() : null;
            $staff = filled($data['staff_id'] ?? null) ? SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $id)->whereKey($data['staff_id'])->first() : null;

            if ($scope === 'service' && $service === null) {
                throw new CommissionException('service', [], 'service_id');
            }
            if (filled($data['staff_id'] ?? null) && $staff === null) {
                throw new CommissionException('staff', [], 'staff_id');
            }

            $staff === null || Commission::notOwn($business, $staff, $userId, 'staff_id');
            $kind = $scope === 'kind' ? (string) $data['kind'] : null;

            $same = CommissionRule::query()->withoutGlobalScope('business')->where('business_id', $id)->standing()->where('scope', $scope)->where('service_id', $service?->getKey())->where('kind', $kind)->where('staff_id', $staff?->getKey())->where('starts_on', $data['starts_on'])->exists();

            if ($same) {
                throw new CommissionException('same_day', ['day' => Display::date(Carbon::parse($data['starts_on']))], 'starts_on');
            }

            $rule = new CommissionRule;
            $rule->forceFill([
                'business_id' => $id, 'starts_on' => $data['starts_on'], 'scope' => $scope, 'service_id' => $service?->getKey(), 'kind' => $kind, 'staff_id' => $staff?->getKey(),
                'way' => $scope === 'goods' ? 'percent' : $data['way'], 'value' => $data['value'], 'created_by' => $userId,
            ])->save();
            // Which rule, not how much: more people read the change log than may see what somebody earns.
            Audit::record('service.salon.commission.rule_added', $rule, summary: __('salon_commission.audit.rule_added', ['what' => self::what($rule, 'bn'), 'who' => $staff?->name ?? __('salon_commission.everybody', [], 'bn')], 'bn'), meta: ['from' => $data['starts_on'], 'scope' => $scope, 'way' => $rule->way], business: $id);

            return $rule;
        });
    }

    /** Written by mistake: as if it had never been there. A closed month keeps its figures. @throws CommissionException own, taken_back */
    public static function takeBack(CommissionRule $rule, string $userId): void
    {
        DB::transaction(function () use ($rule, $userId) {
            $business = Business::query()->findOrFail($rule->business_id);
            Commission::lock($business);
            $row = CommissionRule::query()->withoutGlobalScope('business')->whereKey($rule->getKey())->lockForUpdate()->firstOrFail();

            if ($row->taken_back_at !== null) {
                throw new CommissionException('taken_back');
            }

            $row->staff === null || Commission::notOwn($business, $row->staff, $userId);
            $row->forceFill(['taken_back_at' => now(), 'taken_back_by' => $userId])->save();
            Audit::record('service.salon.commission.rule_taken_back', $row, summary: __('salon_commission.audit.rule_taken_back', ['what' => self::what($row, 'bn'), 'who' => $row->staff?->name ?? __('salon_commission.everybody', [], 'bn')], 'bn'), meta: ['from' => $row->starts_on->toDateString()], business: (string) $row->business_id);
        });
    }

    // ------------------------------------------------------------------ which one counts

    /** @param Collection<int, CommissionRule> $rules */
    public static function pick(Collection $rules, string $staffId, ?SalonService $service, string $day): ?CommissionRule
    {
        $keys = $service === null
            ? ['goods||'.$staffId, 'goods||']
            : array_merge(...array_map(fn (string $who) => ['service|'.$service->getKey().'|'.$who, 'kind|'.$service->kind.'|'.$who, 'all||'.$who], [$staffId, '']));

        foreach ($keys as $key) {
            // Newest first, so the first that has begun is the one in force.
            $found = $rules->first(fn (CommissionRule $r) => $r->key() === $key && $r->starts_on->toDateString() <= $day);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The commission of one line of a bill.
     *
     * @param  Collection<int, CommissionRule>  $rules
     * @param  SalonService|null  $service  null = goods
     * @param  int  $net  what the customer paid for it, without VAT
     * @param  int  $qty  thousandths
     * @return array{amount: int, rules: list<array{rule: string, scope: string, way: string, value: int, own: bool, net: int, amount: int, name: ?string}>}
     */
    public static function price(Collection $rules, string $staffId, ?SalonService $service, int $net, int $qty, string $day): array
    {
        $rule = self::pick($rules, $staffId, $service, $day);
        $parts = $service !== null && $service->is_package && $rule?->scope !== 'service' ? Services::parts($service) : [];
        $out = [];

        if (count($parts) > 1) {
            $rest = $net;

            foreach ($parts as $i => $part) {
                $share = $i === array_key_last($parts) ? $rest : intdiv($net * $part['share_bp'], 10000);
                $rest -= $share;
                $of = self::pick($rules, $staffId, $part['service'], $day);
                $of === null || $out[] = self::one($of, $share, $qty, $part['share_bp'], $part['service']->name_bn);
            }
        } elseif ($rule !== null) {
            $out[] = self::one($rule, $net, $qty, 10000, null);
        }

        return ['amount' => array_sum(array_column($out, 'amount')), 'rules' => $out];
    }

    /** @return array{rule: string, scope: string, way: string, value: int, own: bool, net: int, amount: int, name: ?string} */
    private static function one(CommissionRule $rule, int $net, int $qty, int $shareBp, ?string $name): array
    {
        // A fixed sum that holds for every service is paid once for a package, not once for each part of it.
        $amount = $rule->way === 'percent' ? self::share($net, $rule->value, 10000) : self::share(self::share($rule->value, $qty, 1000), $rule->scope === 'all' ? $shareBp : 10000, 10000);

        return ['rule' => (string) $rule->getKey(), 'scope' => $rule->scope, 'way' => $rule->way, 'value' => $rule->value, 'own' => $rule->staff_id !== null, 'net' => $net, 'amount' => $amount, 'name' => $name];
    }

    /** amount × n ÷ d to the nearest paisa, half up. */
    public static function share(int $amount, int $n, int $d): int
    {
        return $d <= 0 ? 0 : intdiv(2 * $amount * $n + $d, 2 * $d);
    }

    // ------------------------------------------------------------------ words

    /** "Hair cut", "every service of the kind Hair", "every service", "goods sold". */
    public static function what(CommissionRule $rule, ?string $locale = null): string
    {
        return match ($rule->scope) {
            'service' => (string) $rule->service?->label($locale),
            'kind' => (string) __('salon_commission.scope_kind', ['kind' => __('salon_services.kinds.'.$rule->kind, [], $locale)], $locale),
            default => (string) __('salon_commission.scopes.'.$rule->scope, [], $locale),
        };
    }

    /** "40%", "৳50 each". */
    public static function howMuch(string $way, int $value): string
    {
        return $value === 0 ? (string) __('salon_commission.nothing') : ($way === 'percent' ? Display::digits(rtrim(rtrim(number_format($value / 100, 2, '.', ''), '0'), '.')).'%' : (string) __('salon_commission.each', ['sum' => Money::show($value)]));
    }

    /** What stands behind a line: "40% of ৳200.00", for a package one after the other. @param list<array<string, mixed>> $rules */
    public static function why(array $rules): string
    {
        return $rules === [] ? (string) __('salon_commission.no_rule') : implode('; ', array_map(fn (array $r) => ($r['name'] ? $r['name'].': ' : '').self::howMuch((string) $r['way'], (int) $r['value']).($r['way'] === 'percent' && $r['name'] ? ' ('.Money::show((int) $r['net']).')' : ''), $rules));
    }
}
