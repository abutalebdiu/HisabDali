<?php

namespace App\Modules\GarageMechanics\Support;

use App\Models\Business;
use App\Modules\GarageMechanics\Models\GarageCommission;
use App\Modules\GarageMechanics\Models\GarageCommissionRule;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M84.04 The only writer of garage_commission_rules: from a day on, a percent
 * of the labour or a fixed sum for one work, for everybody or for one
 * mechanic (what is written for him counts before what holds for all). The
 * owner types the figure, none is proposed. A rule that counted for a bill is
 * never changed or taken off: a new one begins on a later day. Work that
 * waited for a rule gets its worth. Added by hand (batch 47).
 */
final class Rules
{
    /** @return Collection<int, GarageCommissionRule> newest first */
    public static function all(Business|string $business): Collection
    {
        return GarageCommissionRule::query()->withoutGlobalScope('business')->where('business_id', $business instanceof Business ? $business->getKey() : $business)->with('mechanic:id,name')->orderByDesc('starts_on')->orderByDesc('created_at')->orderBy('id')->get();
    }

    /** @param Collection<int, GarageCommissionRule> $rules of all() */
    public static function pick(Collection $rules, string $mechanicId, string $day): ?GarageCommissionRule
    {
        $begun = $rules->filter(fn (GarageCommissionRule $r) => $r->starts_on->toDateString() <= $day);

        return $begun->first(fn (GarageCommissionRule $r) => (string) $r->mechanic_id === $mechanicId) ?? $begun->first(fn (GarageCommissionRule $r) => $r->mechanic_id === null);
    }

    /**
     * @param  array{mechanic_id?: ?string, basis: string, percent?: ?string, each?: ?string, free_counts?: bool, starts_on: string}  $data
     *
     * @throws MechanicException mechanic, figure, rule_there, counted
     */
    public static function add(Business $business, array $data, string $userId): GarageCommissionRule
    {
        try {
            return DB::transaction(function () use ($business, $data, $userId) {
                Commission::lock($business);
                $who = ($data['mechanic_id'] ?? null) ?: null;
                $who === null || Mechanics::query($business)->whereKey($who)->exists() || throw new MechanicException('mechanic', [], 'mechanic_id');
                $percent = $data['basis'] === GarageCommissionRule::PERCENT ? (int) round((float) ($data['percent'] ?? 0) * 100) : null;
                $each = $data['basis'] === GarageCommissionRule::FIXED ? Money::toPaisa((string) ($data['each'] ?? '0')) : null;
                $percent !== null && ($percent < 1 || $percent > 10000) && throw new MechanicException('figure', [], 'percent');
                $each !== null && $each < 1 && throw new MechanicException('figure', [], 'each');
                $row = new GarageCommissionRule;
                $row->forceFill(['business_id' => $business->getKey(), 'mechanic_id' => $who, 'basis' => $data['basis'], 'permyriad' => $percent, 'each_paisa' => $each, 'free_counts' => $each !== null && ($data['free_counts'] ?? false), 'starts_on' => $data['starts_on'], 'created_by' => $userId])->save();

                // Bills that counted with another rule stay as they are: this one has to begin after them.
                $rules = self::all($business);
                $last = GarageCommission::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereNotNull('rule_id')->where('bill_on', '>=', $data['starts_on'])->when($who !== null, fn ($q) => $q->where('mechanic_id', $who))->orderByDesc('bill_on')->orderBy('id')->get(['id', 'mechanic_id', 'bill_on', 'rule_id'])
                    ->first(fn (GarageCommission $c) => (string) self::pick($rules, (string) $c->mechanic_id, $c->bill_on->toDateString())?->getKey() !== (string) $c->rule_id);
                $last === null || throw new MechanicException('counted', ['day' => Display::date($last->bill_on)], 'starts_on');

                Commission::price($business, $rules, $userId);
                Audit::record('service.garage.mechanic.rule_added', $row, summary: (string) __('garage_commission.audit.rule_added', ['who' => $row->auditLabel()], 'bn'), business: $business);

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw new MechanicException('rule_there', [], 'starts_on');
        }
    }

    /** Only one no bill has counted with. @throws MechanicException rule_used */
    public static function remove(Business $business, GarageCommissionRule $rule): void
    {
        DB::transaction(function () use ($business, $rule) {
            Commission::lock($business);
            isset(self::used($business)[(string) $rule->getKey()]) && throw new MechanicException('rule_used');
            Audit::record('service.garage.mechanic.rule_removed', $rule, summary: (string) __('garage_commission.audit.rule_removed', ['who' => $rule->auditLabel()], 'bn'), business: $business);
            // Bills that were taken back do not hold it.
            GarageCommission::query()->withoutGlobalScope('business')->where('rule_id', $rule->getKey())->whereNotNull('gone_at')->update(['rule_id' => null, 'amount_paisa' => null]);
            $rule->delete();
        });
    }

    /** Rules a bill that stands has counted with. @return array<string, true> rule id => true */
    public static function used(Business $business): array
    {
        return GarageCommission::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereNotNull('rule_id')->distinct()->pluck('rule_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** What counts today: for everybody, and for each who has his own. @return array{all: ?GarageCommissionRule, own: array<string, GarageCommissionRule>} own: mechanic id => rule */
    public static function today(Business $business, string $day): array
    {
        $rules = self::all($business)->filter(fn (GarageCommissionRule $r) => $r->starts_on->toDateString() <= $day);

        return ['all' => $rules->first(fn (GarageCommissionRule $r) => $r->mechanic_id === null), 'own' => $rules->whereNotNull('mechanic_id')->groupBy(fn (GarageCommissionRule $r) => (string) $r->mechanic_id)->map(fn (Collection $some) => $some->first())->all()];
    }
}
