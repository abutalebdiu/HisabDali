<?php

namespace App\Modules\ModuleRegistry\Support;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\ModuleRegistry\Models\ModulePilotBusiness;
use App\Modules\ModuleRegistry\Models\ModuleRolloutChange;
use App\Modules\ModuleRegistry\Models\PlatformModule;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M24.10 Who may have a module: off for everybody, a pilot (chosen districts
 * and chosen businesses), or everybody. The only writer of the rollout and of
 * the list of chosen businesses.
 *
 *  - impact(): what a change would do, for the page before the press: how many
 *    businesses could then switch it on, which ones have it on and would lose
 *    it, and which of those have another part on that needs it.
 *  - change(): the change itself. Making it wider switches nothing on; the
 *    owner does that at /panel/modules (FR-M24.10-06). Making it narrower
 *    switches it off where it no longer reaches (FR-M24.10-07): the admin has
 *    typed how many that are, the line of the business says 'rollout_removed',
 *    the owner is told in the app, and nothing that was written is deleted.
 *    One business where another part needs it stops the whole change (-08).
 *  - stop(): off everywhere at once, for a data breach.
 *  - add(), remove(): one chosen business, with the same rules for taking off.
 *
 * Added by hand (batch 49).
 */
final class Rollouts
{
    /** Why a module went off at a business, in business_modules.off_reason. */
    public const REMOVED = 'rollout_removed';

    /**
     * @param  list<string>  $districts
     * @return array{gain: int, lose: int, losers: list<string>, stuck: list<array{business: string, modules: string}>}
     */
    public static function impact(PlatformModule $module, string $rollout, array $districts): array
    {
        $losing = self::losing($module, $rollout, $districts);
        $show = (int) config('hisabdali.modules.impact_names', 20);

        return [
            'gain' => self::gaining($module, $rollout, $districts)->count(),
            'lose' => (clone $losing)->count(),
            'losers' => (clone $losing)->orderBy('name')->limit($show)->pluck('name')->all(),
            'stuck' => self::stuck($module, $losing, $show),
        ];
    }

    /**
     * @param  list<string>  $districts
     * @param  int  $confirmed  how many businesses the admin was told would lose it
     * @return int how many lost it
     */
    public static function change(PlatformModule $module, string $rollout, array $districts, string $reason, ?User $admin, int $confirmed = 0): int
    {
        $off = DB::transaction(function () use ($module, $rollout, $districts, $reason, $admin, $confirmed) {
            $row = PlatformModule::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();

            // Two admins at once: the second one looks again (FR-M24.10-10).
            if ($row->rollout !== $module->rollout || $row->pilot_districts !== $module->pilot_districts) {
                throw new RolloutException('changed_meanwhile');
            }

            $losing = self::losing($row, $rollout, $districts);
            $stuck = self::stuck($row, $losing, 5);

            if ($stuck !== []) {
                throw new RolloutException('needed_there', ['list' => self::words($stuck)]);
            }

            $businesses = $losing->get();

            if ($businesses->count() !== $confirmed) {
                throw new RolloutException('count_changed', ['count' => \App\Support\Display::number($businesses->count())]);
            }

            (new ModuleRolloutChange)->forceFill([
                'module_id' => $row->getKey(),
                'changed_by' => $admin?->getKey(),
                'from_rollout' => $row->rollout,
                'to_rollout' => $rollout,
                'districts' => $districts,
                'reason' => $reason,
                'switched_off' => $businesses->count(),
            ])->save();

            $row->forceFill(['rollout' => $rollout, 'pilot_districts' => $districts, 'rollout_changed_at' => now()])->save();
            $businesses->each(fn (Business $b) => self::switchOff($row, $b, $reason, $admin));

            return $businesses->count();
        });

        self::flush();

        return $off;
    }

    /**
     * Stop a module everywhere at once because of a data breach (M26.08): no list to confirm, and nobody can
     * switch it on again until an admin opens the rollout.
     */
    public static function stop(PlatformModule $module, string $reason, ?User $admin): int
    {
        $off = DB::transaction(function () use ($module, $reason, $admin) {
            $row = PlatformModule::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();
            $businesses = self::losing($row, PlatformModule::ROLLOUT_OFF, [])->get();
            (new ModuleRolloutChange)->forceFill([
                'module_id' => $row->getKey(), 'changed_by' => $admin?->getKey(), 'from_rollout' => $row->rollout, 'to_rollout' => PlatformModule::ROLLOUT_OFF,
                'districts' => [], 'reason' => $reason, 'switched_off' => $businesses->count(),
            ])->save();
            $row->forceFill(['rollout' => PlatformModule::ROLLOUT_OFF, 'pilot_districts' => [], 'rollout_changed_at' => now()])->save();
            $businesses->each(fn (Business $b) => self::switchOff($row, $b, $reason, $admin));

            return $businesses->count();
        });

        self::flush();

        return $off;
    }

    /** The chosen businesses of a module. */
    public static function chosen(PlatformModule $module): Builder
    {
        return ModulePilotBusiness::query()->where('module_id', $module->getKey());
    }

    /** Why this business cannot be chosen, as a key of modules.errors, or null (BR-M24.10-05). @return array{0: string, 1: array<string, string>}|null */
    public static function whyNot(PlatformModule $module, Business $business): ?array
    {
        if ($module->always_on || $module->rollout === PlatformModule::ROLLOUT_ALL) {
            return ['list_not_needed', []];
        }

        if (! $module->isBuilt()) {
            return ['not_built', []];
        }

        if ($business->status !== 'active') {
            return ['business_stopped', []];
        }

        if (! self::forType($module->key, (string) $business->type)) {
            return ['type_has_it_not', []];
        }

        $missing = array_filter((array) $module->depends_on, fn (string $code) => ! ModuleCatalog::reachesBusiness($code, $business));

        return $missing === [] ? null : ['needs_there', ['modules' => implode(', ', array_map(ModuleCatalog::label(...), $missing))]];
    }

    /** False when it was on the list already. */
    public static function add(PlatformModule $module, Business $business, ?string $note, ?User $admin): bool
    {
        if (($why = self::whyNot($module, $business)) !== null) {
            throw new RolloutException(...$why);
        }

        $new = DB::transaction(function () use ($module, $business, $note, $admin) {
            $row = PlatformModule::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();

            if (self::chosen($row)->where('business_id', $business->getKey())->exists()) {
                return false;
            }

            $before = ModuleCatalog::reachesBusiness($row->key, $business);
            (new ModulePilotBusiness)->forceFill(['module_id' => $row->getKey(), 'business_id' => $business->getKey(), 'added_by' => $admin?->getKey(), 'note' => $note])->save();
            Audit::record('admin.module.pilot_added', $row, summary: __('modules.audit.pilot_added', ['module' => $row->key, 'business' => $business->name], 'bn'), business: $business, actor: $admin);

            if ($row->rollout === PlatformModule::ROLLOUT_PILOT && ! $before) {
                self::tell($business, 'module.pilot_offered', $row);
            }

            return true;
        });

        self::flush();

        return $new;
    }

    /** @return bool the module was on there and went off */
    public static function remove(PlatformModule $module, Business $business, string $reason, ?User $admin): bool
    {
        $off = DB::transaction(function () use ($module, $business, $reason, $admin) {
            $row = PlatformModule::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();

            if (self::chosen($row)->where('business_id', $business->getKey())->delete() === 0) {
                throw new RolloutException('not_on_list');
            }

            $losing = self::losing($row, $row->rollout, (array) $row->pilot_districts)->whereKey($business->getKey());
            $stuck = self::stuck($row, $losing, 1);

            if ($stuck !== []) {
                throw new RolloutException('needed_there', ['list' => self::words($stuck)]);
            }

            $off = $losing->exists();
            Audit::record('admin.module.pilot_removed', $row, summary: __('modules.audit.pilot_removed', ['module' => $row->key, 'business' => $business->name], 'bn'), meta: ['reason' => $reason], business: $business, actor: $admin);
            $off && self::switchOff($row, $business, $reason, $admin);

            return $off;
        });

        self::flush();

        return $off;
    }

    /** May a business of this type have the module at all: on its list, or one of those every owner is offered. */
    public static function forType(string $code, string $type): bool
    {
        $extra = [...(array) config('hisabdali.business.owner_modules', []), ...(array) config('hisabdali.business.owner_modules_by_type.'.$type, [])];

        return in_array($code, $extra, true) || in_array($code, array_merge(...array_values(BusinessTypeCatalog::moduleCodes($type) ?? [[]])), true);
    }

    /** Businesses the module would reach after the change. */
    private static function reached(Builder $query, PlatformModule $module, string $rollout, array $districts): Builder
    {
        return match ($rollout) {
            PlatformModule::ROLLOUT_ALL => $query,
            PlatformModule::ROLLOUT_PILOT => $query->where(fn (Builder $q) => $q->whereIn('district', $districts)->orWhereIn('id', self::chosen($module)->select('business_id'))),
            default => $query->whereRaw('false'),
        };
    }

    /** Businesses that have it on and that it would no longer reach. */
    private static function losing(PlatformModule $module, string $rollout, array $districts): Builder
    {
        return Business::query()
            ->whereIn('id', BusinessModule::query()->where('module', $module->key)->where('enabled', true)->select('business_id'))
            ->whereNotIn('id', self::reached(Business::query()->select('id'), $module, $rollout, $districts));
    }

    /** Active businesses of a type that lists it, which could not have it before and could now. */
    private static function gaining(PlatformModule $module, string $rollout, array $districts): Builder
    {
        $types = array_values(array_filter(BusinessTypeCatalog::keys(), fn (string $type) => self::forType($module->key, $type)));

        return self::reached(Business::query()->where('status', 'active')->whereIn('type', $types), $module, $rollout, $districts)
            ->whereNotIn('id', self::reached(Business::query()->select('id'), $module, $module->rollout, (array) $module->pilot_districts));
    }

    /**
     * Those that would lose it while another part that is on there needs it, or while buyers still wait for something.
     *
     * @return list<array{business: string, modules: string}>
     */
    private static function stuck(PlatformModule $module, Builder $losing, int $limit): array
    {
        $without = (array) config('hisabdali.business.modules_can_do_without', []);
        $needs = ModuleCatalog::dependants($module->key)
            ->reject(fn (PlatformModule $m) => $m->always_on || in_array($module->key, (array) ($without[$m->key] ?? []), true))->keys()->all();

        // Orders or bookings that are not over: with the pages gone nobody could finish them (BusinessModules::state).
        $held = in_array($module->key, ['M15', 'M81'], true)
            ? (clone $losing)->orderBy('name')->get()->map(fn (Business $b) => ['business' => $b->name, 'modules' => BusinessModules::state($b, $module->key)['held']])
                ->filter(fn (array $r) => $r['modules'] > 0)->take($limit)
                ->map(fn (array $r) => ['modules' => (string) __('modules.impact.held', ['count' => \App\Support\Display::number($r['modules'])])] + $r)->values()->all()
            : [];

        if ($needs === [] || $held !== []) {
            return $held;
        }

        return (clone $losing)
            ->whereIn('id', BusinessModule::query()->whereIn('module', $needs)->where('enabled', true)->select('business_id'))
            ->with(['modules' => fn ($q) => $q->whereIn('module', $needs)->where('enabled', true)])
            ->orderBy('name')->limit($limit)->get()
            ->map(fn (Business $b) => ['business' => $b->name, 'modules' => $b->modules->pluck('module')->map(ModuleCatalog::name(...))->implode(', ')])->all();
    }

    /** @param list<array{business: string, modules: string}> $stuck */
    private static function words(array $stuck): string
    {
        return implode('; ', array_map(fn (array $s) => $s['business'].' ('.$s['modules'].')', $stuck));
    }

    private static function switchOff(PlatformModule $module, Business $business, string $reason, ?User $admin): void
    {
        BusinessModule::query()->where('business_id', $business->getKey())->where('module', $module->key)
            ->update(['enabled' => false, 'off_reason' => self::REMOVED, 'off_at' => now(), 'updated_at' => now()]);

        BusinessModules::raiseVersion(Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail());

        Audit::record('core.registry.module.disabled', $business,
            summary: __('modules.audit.switched_off', ['module' => $module->name_bn], 'bn'),
            changes: [$module->key => [true, false]], meta: ['why' => self::REMOVED, 'reason' => $reason], business: $business, actor: $admin);

        self::tell($business, 'module.rollout_removed', $module);
    }

    /** In the app, to the owner, once the change is safe in the database. */
    private static function tell(Business $business, string $type, PlatformModule $module): void
    {
        $name = $module->only(['name_bn', 'name_en']);
        $key = \Illuminate\Support\Str::after($type, '.');

        DB::afterCommit(fn () => rescue(fn () => Notify::send($business, [(string) $business->owner_id], $type, [
            'title' => ['bn' => __('modules.notice.'.$key.'.title', ['module' => $name['name_bn']], 'bn'), 'en' => __('modules.notice.'.$key.'.title', ['module' => $name['name_en']], 'en')],
            'body' => ['bn' => __('modules.notice.'.$key.'.body', ['module' => $name['name_bn'], 'business' => $business->name], 'bn'), 'en' => __('modules.notice.'.$key.'.body', ['module' => $name['name_en'], 'business' => $business->name], 'en')],
        ], route('panel.modules.index', absolute: false))));
    }

    private static function flush(): void
    {
        ModuleCatalog::flush();
        ModuleSwitch::flush();
        Access::flush();
    }
}
