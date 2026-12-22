<?php

namespace App\Modules\Commission\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Commission\Models\CommissionRule;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M18.02 How much commission a seller's goods carry today, and the only
 * place that saves the rules. The most exact rule wins: this seller's, else
 * the category's, else its parent's, else everybody's; with none there is no
 * commission. SellerOrders::place keeps the answer on every line, so a later
 * change never touches an order already placed. Added by hand (batch 14).
 */
final class CommissionRules
{
    /** Hundredths of a percent for this seller's goods of a category, today; 0 while commission is off. */
    public static function percentFor(Business $business, ?string $categoryId): int
    {
        return CommissionSettings::enabled() ? (self::ruleFor((string) $business->getKey(), $categoryId)?->bp() ?? 0) : 0;
    }

    /** The rule that counts, on or off; also for the admin's "try it" box. */
    public static function ruleFor(?string $businessId, ?string $categoryId, ?string $day = null): ?CommissionRule
    {
        $rules = CommissionRule::query()->on($day ?? Carbon::now('Asia/Dhaka')->toDateString())->orderByDesc('starts_on')->orderByDesc('id')->get();
        $parent = $categoryId === null || $rules->where('scope', CommissionRule::CATEGORY)->isEmpty() ? null : ProductCategory::query()->whereKey($categoryId)->value('parent_id');

        return ($businessId === null ? null : $rules->first(fn (CommissionRule $r) => $r->scope === CommissionRule::SELLER && (string) $r->business_id === $businessId))
            ?? ($categoryId === null ? null : $rules->first(fn (CommissionRule $r) => $r->scope === CommissionRule::CATEGORY && (string) $r->category_id === $categoryId))
            ?? ($parent === null ? null : $rules->first(fn (CommissionRule $r) => $r->scope === CommissionRule::CATEGORY && (string) $r->category_id === (string) $parent))
            ?? $rules->first(fn (CommissionRule $r) => $r->scope === CommissionRule::ALL);
    }

    /** Another rule for the same place that counts on one of the same days. @param array<string, mixed> $data */
    public static function clash(array $data, ?string $exceptId = null): ?CommissionRule
    {
        return CommissionRule::query()->where('scope', $data['scope'])
            ->when($data['scope'] === CommissionRule::CATEGORY, fn ($q) => $q->where('category_id', $data['category_id']))
            ->when($data['scope'] === CommissionRule::SELLER, fn ($q) => $q->where('business_id', $data['business_id']))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $data['starts_on']))
            ->when($data['ends_on'] ?? null, fn ($q, $until) => $q->where('starts_on', '<=', $until))
            ->orderBy('starts_on')->first();
    }

    /** @param array<string, mixed> $data scope, category_id, business_id, percent, starts_on, ends_on, note */
    public static function save(?CommissionRule $rule, array $data, ?string $adminId): CommissionRule
    {
        return DB::transaction(function () use ($rule, $data, $adminId) {
            $new = $rule === null;
            $rule ??= (new CommissionRule)->forceFill(['created_by' => $adminId]);
            // What the chosen scope does not use is emptied, so an old value never lingers.
            $rule->fill(array_replace($data, [
                'category_id' => $data['scope'] === CommissionRule::CATEGORY ? $data['category_id'] : null,
                'business_id' => $data['scope'] === CommissionRule::SELLER ? $data['business_id'] : null,
            ]))->save();
            $rule->unsetRelations();

            Audit::record('platform.commission.rule_'.($new ? 'created' : 'updated'), $rule,
                summary: __('commission_rules.audit.saved', ['place' => $rule->place(), 'percent' => $rule->percent], 'bn'), changes: $new ? [] : Audit::diff($rule), business: false);

            return $rule;
        });
    }

    public static function delete(CommissionRule $rule): void
    {
        DB::transaction(function () use ($rule) {
            Audit::record('platform.commission.rule_deleted', $rule,
                summary: __('commission_rules.audit.deleted', ['place' => $rule->place(), 'percent' => $rule->percent], 'bn'),
                meta: ['scope' => $rule->scope, 'percent' => (string) $rule->percent, 'starts_on' => $rule->starts_on->toDateString()], business: false);
            $rule->delete();
        });
    }
}
