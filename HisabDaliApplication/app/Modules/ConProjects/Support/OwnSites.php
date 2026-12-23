<?php

namespace App\Modules\ConProjects\Support;

use App\Models\Operation;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * M45.01 With the setting "own sites only", a member does not meet the names
 * of other sites in the pickers of the shared pages either: their stores
 * (purchases, stock) and their operations (expenses, income). Everybody else,
 * other kinds of business and jobs without a person: nothing changes. What a
 * record holds already ($keep) stays in its own form. Added by hand (batch 29).
 */
final class OwnSites
{
    /** Is the signed in member one of those who see only their own sites? */
    public static function only(string $businessId): bool
    {
        $member = CurrentBusiness::membership();
        $business = CurrentBusiness::get();

        return $member !== null && $business !== null && (string) $business->getKey() === $businessId && (string) $member->business_id === $businessId && ! $member->isOwner() && ProjectSettings::of($business)['own_sites'];
    }

    /** @param Builder<StockLocation> $query @param list<string> $keep ids that stay */
    public static function stores(Builder $query, string $businessId, array $keep = []): Builder
    {
        return self::only($businessId) ? $query->where(fn (Builder $q) => $q->where('kind', '!=', StockLocation::SITE)
            ->orWhereIn('id', Projects::seen(CurrentBusiness::get())->whereNotNull('con_projects.store_id')->select('con_projects.store_id'))->when($keep !== [], fn (Builder $k) => $k->orWhereIn('id', $keep))) : $query;
    }

    /** @param Builder<Operation> $query */
    public static function operations(Builder $query, string $businessId, ?string $keep = null): Builder
    {
        return self::only($businessId) ? $query->where(fn (Builder $q) => $q->where('operation_type', '!=', Operation::PROJECT)
            ->orWhereIn('id', Projects::seen(CurrentBusiness::get())->select('con_projects.operation_id'))->when($keep, fn (Builder $k) => $k->orWhere('id', $keep))) : $query;
    }

    /** A store sent with a form of a shared page has to be one of the picker too. @param iterable<mixed> $keep ids the record stands on already */
    public static function storeRule(iterable $keep = []): Closure
    {
        return self::rule($keep, fn (string $business, string $id) => self::stores(StockLocation::query(), $business)->whereKey($id)->exists());
    }

    /** The same for an operation. @param iterable<mixed> $keep */
    public static function operationRule(iterable $keep = []): Closure
    {
        return self::rule($keep, fn (string $business, string $id) => self::operations(Operation::query(), $business)->whereKey($id)->exists());
    }

    /** @param Closure(string, string): bool $met */
    private static function rule(iterable $keep, Closure $met): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($keep, $met): void {
            $business = (string) CurrentBusiness::id();

            if (is_string($value) && Str::isUuid($value) && self::only($business) && ! collect($keep)->contains(fn ($id) => (string) $id === $value) && ! $met($business, $value)) {
                $fail('validation.exists')->translate();
            }
        };
    }
}
