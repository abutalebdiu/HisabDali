<?php

namespace App\Modules\ModuleRegistry\Support;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\HttpProvider;
use App\Modules\Billing\Support\Prices;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\Cod\Models\CodRecord;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\ModuleRegistry\Models\PlatformModule;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\Storefront\Support\ShopSellers;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Fields\CustomFields;
use App\Support\Site\BusinessGuide;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M31.03 The modules of one business (/panel/modules): which there are, what
 * comes along with a switch, and the only writer of the switches the owner
 * turns.
 *
 *  - offered(): every built module of the business's type (on from the start or
 *    optional, BusinessTypeCatalog), those of config business.owner_modules and
 *    owner_modules_by_type, and what is on here already, as far as the admin's rollout reaches the
 *    business. A part of another module (ModuleCatalog::PART_OF: shop page,
 *    orders, payment, delivery and offers of M15) has no switch of its own.
 *  - fixed(): what is on and has no switch, with the reason: the own module of
 *    the type, M41 (config business.fixed_modules).
 *  - On: what the part needs is switched on with it (FR-M31.03-R01), after the
 *    owner saw the list and said yes. When one of those cannot be on here, the
 *    part cannot either. A part with a price of its own (M32.11) goes on only
 *    after the owner saw the price.
 *  - Off: refused while another part that is on needs it (FR-M31.03-R02). The
 *    pages go away, everything written stays where it is.
 *  - Every change adds one to businesses.config_version; a page that was
 *    opened before somebody else's change is refused (FR-M31.03-07, -08).
 *
 * How off hides: the module: middleware of the routes; doors (config
 * business.module_doors) for the older modules whose pages carry only a
 * permission: Access says no to those keys, so page, link and menu line go
 * together; ModuleSwitch for reports, notices and jobs.
 *
 * Added by hand (batch 18, the whole of it batch 49).
 */
final class BusinessModules
{
    /** @return array<string, array<string, mixed>> code => state() */
    public static function offered(Business $business): array
    {
        $on = CustomFields::modulesOn($business);
        $out = [];

        foreach (self::codes($business) as $code) {
            $module = ModuleCatalog::find($code);

            if ($module !== null && $module->isBuilt() && ! $module->always_on && ModuleCatalog::reachesBusiness($code, $business)
                // The heart of the type stays on, but it may be off here: made or lost while its rollout did not reach this business.
                && (! in_array($code, $on, true) || self::whyFixed($business, $code) === null)) {
                $out[$code] = self::state($business, $code);
            }
        }

        return $out;
    }

    /** What is on and cannot be switched: code => reason (lang business_modules.fixed.<reason>). @return array<string, string> */
    public static function fixed(Business $business): array
    {
        $on = CustomFields::modulesOn($business);
        $out = [];

        foreach (self::codes($business) as $code) {
            if (in_array($code, $on, true) && ! in_array($code, ModuleCatalog::alwaysOn(), true) && ($why = self::whyFixed($business, $code)) !== null) {
                $out[$code] = $why;
            }
        }

        return $out;
    }

    /** Always on for everybody, those the owner meets by name (not the admin panel and the like). @return list<string> */
    public static function always(): array
    {
        return array_values(array_intersect(['M13', 'M10', 'M23', 'M22', 'M02', 'M32'], ModuleCatalog::alwaysOn()));
    }

    /**
     * The owner's press.
     *
     * @param  int|null  $version  businesses.config_version the page was opened with; null: whatever it is now
     * @param  bool  $confirmed  the owner has seen what comes along
     * @param  bool  $rights  give the keys of the new parts to the roles every business starts with (ModuleRights)
     * @return array{done: bool, why: ?string, codes: list<string>} why: suspended, version, ai, blocked, held, confirm, price, needed
     */
    public static function switch(Business $business, string $code, bool $on, ?int $version = null, bool $confirmed = false, bool $rights = false, ?User $by = null): array
    {
        $result = DB::transaction(function () use ($business, $code, $on, $version, $confirmed, $rights, $by) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $refuse = fn (string $why, array $codes = []) => ['done' => false, 'why' => $why, 'codes' => $codes];

            if ($row->status !== 'active') {
                return $refuse('suspended');
            }

            ModuleSwitch::flush();
            $state = self::state($row, $code);

            // Pressed twice: it is so already, nothing is written.
            if ($state['on'] === $on) {
                return ['done' => true, 'why' => null, 'codes' => []];
            }
            if ($version !== null && $version !== (int) $row->config_version) {
                return $refuse('version');
            }
            if ($on && $state['ai_missing']) {
                return $refuse('ai');
            }
            if (($inTheWay = $on ? $state['blocked'] : $state['needed_by']) !== []) {
                return $refuse($on ? 'blocked' : 'needed', $inTheWay);
            }
            if (! $on && $state['held'] > 0) {
                return $refuse('held');
            }
            if ($on && $state['needs'] !== [] && ! $confirmed) {
                return $refuse('confirm', $state['needs']);
            }
            if ($on && $state['price'] > 0 && ! $confirmed) {
                return $refuse('price');
            }

            $codes = $on ? [...$state['needs'], $code] : [$code];

            foreach ($codes as $one) {
                $module = BusinessModule::query()->firstOrNew(['business_id' => $row->getKey(), 'module' => $one]);
                $module->forceFill(['enabled' => $on, 'off_reason' => null, 'off_at' => $on ? null : now()])->save();
            }

            self::raiseVersion($row);
            ModuleSwitch::flush();
            $given = $on && $rights ? ModuleRights::give($row, $codes) : [];

            Audit::record('core.registry.module.'.($on ? 'enabled' : 'disabled'), $row,
                summary: __('business_modules.audit.'.($on ? 'on' : 'off'), ['modules' => implode(', ', array_map(fn ($c) => ModuleCatalog::names()[$c][0] ?? $c, $codes))], 'bn'),
                changes: array_fill_keys($codes, [! $on, $on]) + $given, business: $row, actor: $by);

            return ['done' => true, 'why' => null, 'codes' => $codes];
        });

        ModuleSwitch::flush();
        Access::flush();

        // The shop on the website asks Sellers::canPublish, which asks for M15; its short memory is told at once.
        if ($result['codes'] !== [] && $result['done'] && in_array('M15', $result['codes'], true)) {
            PublicListings::forget();
            ShopSellers::forget();
        }

        return $result;
    }

    /** One more change of the modules of a business. Call inside the transaction that holds the business row. */
    public static function raiseVersion(Business $locked): void
    {
        $locked->forceFill(['config_version' => (int) $locked->config_version + 1])->save();
    }

    /**
     * Is a page behind this permission closed because its module is off here?
     * The code of the module, or null. Only for the modules of config
     * business.module_doors.
     */
    public static function closedBy(?Business $business, string $permission): ?string
    {
        if ($business === null) {
            return null;
        }

        foreach ((array) config('hisabdali.business.module_doors', []) as $code => $prefixes) {
            if (Str::startsWith($permission, $prefixes)) {
                // Batch 51: old dues and papers stay reachable (OldPapers).
                return self::closed($business, (string) $code) && ! OldPapers::stays($business, (string) $code, $permission) ? (string) $code : null;
            }
        }

        return null;
    }

    /**
     * The module is off, and no part that is on works through its pages. Without
     * a row (the list of the type never named it) those of config
     * business.module_open_without_row stay open, as before batch 49.
     */
    public static function closed(Business $business, string $code): bool
    {
        // Stopped for everybody by an admin: shut, whatever the business has.
        if (self::stopped($code)) {
            return true;
        }

        $rows = ModuleSwitch::rows($business);

        return ! ($rows[$code] ?? in_array($code, (array) config('hisabdali.business.module_open_without_row', []), true))
            && self::alsoNeededBy($code, array_keys(array_filter($rows))) === [];
    }

    /** Stopped for everybody by an admin. */
    public static function stopped(string $code): bool
    {
        return ModuleCatalog::rollout($code) === PlatformModule::ROLLOUT_OFF;
    }

    /** The made-up AI answers on a real site, or none is set up: nothing real would happen. */
    public static function aiMissing(): bool
    {
        return ! AiSettings::enabled() || match ((string) AiSettings::get('provider')) {
            'fake' => ! app()->environment(['local', 'testing']),
            'http' => ! HttpProvider::configured(),
            default => true,
        };
    }

    /** @return list<string> in the order of the catalogue */
    private static function codes(Business $business): array
    {
        $type = BusinessTypeCatalog::moduleCodes((string) $business->type) ?? ['own' => [], 'signup' => [], 'optional' => []];
        $codes = array_unique([...$type['own'], ...$type['signup'], ...$type['optional'],
            ...(array) config('hisabdali.business.owner_modules', []), ...(array) config('hisabdali.business.owner_modules_by_type.'.$business->type, []),
            // What is on here keeps its switch when an admin takes it off the list of the type later: that list is for new businesses.
            ...array_map(strval(...), array_keys(array_filter(ModuleSwitch::rows($business))))]);
        $codes = array_values(array_filter($codes, fn (string $c) => ! isset(ModuleCatalog::PART_OF[$c])));
        sort($codes);

        return $codes;
    }

    private static function whyFixed(Business $business, string $code): ?string
    {
        if (($why = config('hisabdali.business.fixed_modules.'.$code)) !== null) {
            return (string) $why;
        }

        $own = [...BusinessTypeCatalog::moduleCodes((string) $business->type)['own'] ?? [], ...BusinessGuide::moduleCodes((string) $business->type)['own'] ?? []];

        return in_array($code, $own, true) && ! in_array($code, (array) config('hisabdali.business.own_modules_can_go.'.$business->type, []), true) ? 'own' : null;
    }

    /** Parts that are on and whose own pages work through this one. @param list<string> $on @return list<string> */
    private static function alsoNeededBy(string $code, array $on): array
    {
        return array_values(array_filter(array_keys((array) config('hisabdali.business.modules_also_need', [])),
            fn (string $one) => in_array($one, $on, true) && in_array($code, (array) config('hisabdali.business.modules_also_need.'.$one), true)));
    }

    /**
     * needs: what is off and comes along; blocked: those of them that cannot be
     * on here; needed_by: what is on and stands on this one; part_open: off, but
     * some of its pages are used by a part that is on; held: how many
     * things are not settled with others through the part (it cannot go off then);
     * price: what a month costs with it and with what comes along, in paisa.
     *
     * @return array{code: string, on: bool, needs: list<string>, blocked: list<string>, needed_by: list<string>, ai_missing: bool, held: int, part_open: list<string>, off_reason: ?string, price: int}
     */
    public static function state(Business $business, string $code): array
    {
        $on = CustomFields::modulesOn($business);
        $isOn = in_array($code, $on, true);
        $needs = [];
        $queue = [$code];

        // Everything it stands on that is off now, and what those stand on.
        while ($queue !== []) {
            $one = array_shift($queue);

            foreach ((array) ModuleCatalog::find($one)?->depends_on as $dep) {
                if (! in_array($dep, $on, true) && ! in_array($dep, $needs, true) && ! self::doesWithout($one, $dep)) {
                    $needs[] = $dep;
                    $queue[] = $dep;
                }
            }
        }

        $dependants = array_filter(ModuleCatalog::dependants($code)->keys()->all(), fn (string $one) => ! self::doesWithout($one, $code));
        $also = self::alsoNeededBy($code, $on);

        return [
            'code' => $code, 'on' => $isOn, 'needs' => $needs,
            'blocked' => array_values(array_filter($needs, fn ($dep) => ! ModuleCatalog::find($dep)?->isBuilt() || ! ModuleCatalog::reachesBusiness($dep, $business))),
            'needed_by' => array_values(array_unique([...array_intersect($dependants, $on), ...$also])),
            'ai_missing' => in_array('M36', [$code, ...$needs], true) && self::aiMissing(),
            'part_open' => $isOn ? [] : $also,
            'held' => $isOn ? self::held($business, $code) : 0,
            'off_reason' => $isOn ? null : ModuleSwitch::offReason($business, $code),
            'price' => Prices::ofCodes($business, [$code, ...$needs]),
        ];
    }

    /**
     * What is not settled yet with other people through the part: orders, returns, disputes and bookings that are open,
     * money of buyers a courier or HisabDali still has, fees owed to HisabDali. With the pages gone nobody could finish it.
     */
    private static function held(Business $business, string $code): int
    {
        $id = (string) $business->getKey();

        return match ($code) {
            'M15' => SellerOrder::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('state', [...SellerOrder::OPEN, SellerOrder::HANDED_OVER])->count()
                + OrderReturn::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('state', OrderReturn::OPEN)->count()
                + Dispute::query()->withoutGlobalScopes()->where('business_id', $id)->whereNotIn('state', Dispute::OVER)->count()
                + CodRecord::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('state', [CodRecord::CARRIED, CodRecord::OWED])->count()
                + self::unsettled($business, 'M81'),
            'M81' => BookingAsk::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('result', BookingAsk::OPEN)->count()
                + self::unsettled($business, 'M15'),
            default => 0,
        };
    }

    /** Money paid online that HisabDali has not sent on, and fees owed to it. Their pages open with M15 or M81 (DuesDoor), so none while the other one stays on. */
    private static function unsettled(Business $business, string $other): int
    {
        return ModuleSwitch::on($business, $other) ? 0
            : PaymentHold::query()->withoutGlobalScopes()->where('business_id', $business->getKey())->where('state', PaymentHold::HELD)->count()
                + (SellerLedger::account($business)->balance_paisa > 0 ? 1 : 0);
    }

    private static function doesWithout(string $module, string $dep): bool
    {
        return in_array($dep, (array) config('hisabdali.business.modules_can_do_without.'.$module, []), true);
    }
}
