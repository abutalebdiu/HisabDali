<?php

namespace App\Modules\SalonPackages\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Models\SalonBillLine;
use App\Modules\SalonPackages\Models\SalonPackage;
use App\Modules\SalonPackages\Models\SalonPackageLine;
use App\Modules\SalonPackages\Models\SalonPackageUse;
use App\Modules\SalonPackages\Models\SalonPlan;
use App\Modules\SalonPackages\Models\SalonPlanEvent;
use App\Modules\SalonPackages\Support\Types\SalonPlanType;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M42.03 Packages paid ahead: the only writer of salon_packages, their lines
 * and uses. The price is parted over the services by their usual prices, and
 * one use is worth its part ÷ times (the last use takes what rounding
 * leaves). What is not used yet is owed in services: Σ leftPaisa() is always
 * what stands on 2160. Nothing ends by itself: past its last day a package
 * cannot be used, and a person makes it longer, gives money back or takes it
 * as income. Added by hand (batch 26).
 */
final class Packages
{
    /**
     * @param  array<string, mixed>  $data  payments, auto_pay, notes, override_reason, form_key
     * @return array{package: SalonPackage, change_paisa: int}
     *
     * @throws PlanException|\App\Modules\Sales\Support\SalesException|\Throwable
     */
    public static function sell(Business $business, SalonPlan $plan, Party $party, array $data, string $userId): array
    {
        return DB::transaction(function () use ($business, $plan, $party, $data, $userId) {
            $key = strtolower((string) $data['form_key']);
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['salon.package:'.$key]);

            if (($have = self::base($business)->where('form_key', $key)->first()) !== null) {
                return ['package' => $have, 'change_paisa' => 0];
            }

            $plan = SalonPlan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($plan->getKey());
            $services = $plan->services()->get();

            if ($plan->isCard() || ! $plan->isActive() || $services->isEmpty()) {
                throw new PlanException('plan_gone', [], 'plan_id');
            }

            [$voucher, $change] = PlanMoney::sold($business, 'salon_package', SalonPlanType::OWED, $plan->price_paisa, (string) $party->getKey(), ['notes' => $plan->name] + $data, $key, $userId);
            $today = PlanMoney::today();

            $package = new SalonPackage;
            $package->forceFill([
                'business_id' => $business->getKey(), 'plan_id' => $plan->getKey(), 'party_id' => $party->getKey(), 'voucher_id' => $voucher->getKey(),
                'name' => $plan->name, 'name_en' => $plan->name_en, 'price_paisa' => $plan->price_paisa, 'back_percent' => $plan->back_percent,
                'sold_on' => $today, 'ends_on' => self::lastDay($today, $plan->months), 'state' => SalonPackage::RUNNING, 'form_key' => $key, 'created_by' => $userId,
            ])->save();

            // By the usual prices; where one has none written, by the number of times.
            $priced = $services->every(fn ($s) => (int) $s->price_paisa > 0);
            $parts = SaleBuilder::spread($plan->price_paisa, $services->map(fn ($s) => (int) $s->pivot->uses * ($priced ? (int) $s->price_paisa : 1))->values()->all());

            foreach ($services->values() as $i => $service) {
                (new SalonPackageLine)->forceFill(['package_id' => $package->getKey(), 'service_id' => $service->getKey(), 'uses' => (int) $service->pivot->uses, 'paisa' => $parts[$i], 'sort' => $i])->save();
            }

            return ['package' => $package, 'change_paisa' => $change];
        });
    }

    /** The last day of N months from a day ("22 Dec" + 1 month = "21 Jan"); null = no end. */
    public static function lastDay(string $from, ?int $months): ?string
    {
        return $months === null ? null : Carbon::parse($from)->addMonthsNoOverflow($months)->subDay()->toDateString();
    }

    // -------------------------------------------------------- used on a bill

    /**
     * Take uses out, one for every line id given (the same id twice = two
     * uses). Called by Bills inside its transaction; write() keeps each one
     * with its bill line.
     *
     * @param  list<string>  $lineIds
     * @return list<array{line: SalonPackageLine, package: SalonPackage, paisa: int}> in the order given
     *
     * @throws PlanException package_not, package_over, package_empty
     */
    public static function take(Business $business, string $partyId, array $lineIds, string $day): array
    {
        if ($lineIds === []) {
            return [];
        }

        $ids = SalonPackageLine::query()->whereIn('id', array_unique($lineIds))->pluck('package_id')->unique()->all();
        $packages = self::base($business)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $lines = SalonPackageLine::query()->whereIn('package_id', $packages->keys())->with('service')->get()->keyBy('id');
        $out = [];

        foreach ($lineIds as $id) {
            $line = $lines->get($id);
            $package = $line === null ? null : $packages->get($line->package_id);

            if ($package === null || (string) $package->party_id !== $partyId || $package->state === SalonPackage::REVERSED) {
                throw new PlanException('package_not', [], 'services');
            }
            if ($line->left() < 1) {
                throw new PlanException('package_empty', ['name' => $package->label(), 'service' => $line->service->label()], 'services');
            }
            if (! $package->usable($day)) {
                throw new PlanException('package_over', ['name' => $package->label(), 'date' => Display::date($package->ends_on)], 'services');
            }

            $worth = $line->nextWorth();
            $line->forceFill(['used' => $line->used + 1, 'used_paisa' => $line->used_paisa + $worth])->save();
            $out[] = ['line' => $line, 'package' => $package, 'paisa' => $worth];
        }

        $packages->each(fn (SalonPackage $p) => self::settle($p));

        return $out;
    }

    /** @param array{line: SalonPackageLine, package: SalonPackage, paisa: int} $taken */
    public static function write(SalonBill $bill, SalonBillLine $line, array $taken, string $userId): void
    {
        (new SalonPackageUse)->forceFill([
            'package_id' => $taken['package']->getKey(), 'package_line_id' => $taken['line']->getKey(), 'salon_bill_line_id' => $line->getKey(),
            'day' => $bill->dayString(), 'paisa' => $taken['paisa'], 'created_by' => $userId,
        ])->save();
    }

    /** The bill is undone: its uses go back into their packages. A package that was closed since is open again with them. */
    public static function giveBack(SalonBill $bill): void
    {
        $uses = SalonPackageUse::query()->whereNull('undone_at')->whereIn('salon_bill_line_id', $bill->lines()->select('id'))->get();
        $packages = SalonPackage::query()->withoutGlobalScope('business')->whereIn('id', $uses->pluck('package_id')->unique())->orderBy('id')->lockForUpdate()->get();

        foreach ($uses as $use) {
            $line = SalonPackageLine::query()->findOrFail($use->package_line_id);
            $line->forceFill(['used' => $line->used - 1, 'used_paisa' => $line->used_paisa - $use->paisa])->save();
            $use->forceFill(['undone_at' => now()])->save();
        }

        $packages->each(fn (SalonPackage $p) => self::settle($p));
    }

    /**
     * Uses of these bill lines that a sale return is about to give back
     * (batch 27), with their packages locked. A package past its last day or
     * closed since cannot take one back: the customer could not use it.
     *
     * @param  list<string>  $billLineIds
     * @return Collection<int, SalonPackageUse>
     *
     * @throws PlanException use_over, use_closed
     */
    public static function returning(array $billLineIds, string $day): Collection
    {
        $uses = SalonPackageUse::query()->whereNull('undone_at')->whereIn('salon_bill_line_id', $billLineIds)->orderBy('id')->get();
        $packages = SalonPackage::query()->withoutGlobalScope('business')->whereIn('id', $uses->pluck('package_id')->unique())->orderBy('id')->lockForUpdate()->get();

        foreach ($packages as $package) {
            if (! in_array($package->state, [SalonPackage::RUNNING, SalonPackage::FINISHED], true)) {
                throw new PlanException('use_closed', ['name' => $package->label()], 'lines');
            }
            if ($package->isOver($day)) {
                throw new PlanException('use_over', ['name' => $package->label(), 'date' => Display::date($package->ends_on)], 'lines');
            }
        }

        // Read again under the lock: somebody may have undone one in between.
        return SalonPackageUse::query()->whereNull('undone_at')->whereKey($uses->modelKeys())->orderBy('id')->get();
    }

    /** They are back in their packages because of this return. @param Collection<int, SalonPackageUse> $uses */
    public static function returned(Collection $uses, string $returnId): void
    {
        foreach ($uses as $use) {
            $line = SalonPackageLine::query()->findOrFail($use->package_line_id);
            $line->forceFill(['used' => $line->used - 1, 'used_paisa' => $line->used_paisa - $use->paisa])->save();
            $use->forceFill(['undone_at' => now(), 'return_voucher_id' => $returnId])->save();
        }

        SalonPackage::query()->withoutGlobalScope('business')->whereIn('id', $uses->pluck('package_id')->unique())->get()->each(fn (SalonPackage $p) => self::settle($p));
    }

    /** The return is reversed: its uses are taken again, at what they were worth. @return int their worth @throws PlanException use_gone */
    public static function takeAgain(string $returnId): int
    {
        $uses = SalonPackageUse::query()->where('return_voucher_id', $returnId)->whereNotNull('undone_at')->orderBy('id')->get();
        $packages = SalonPackage::query()->withoutGlobalScope('business')->whereIn('id', $uses->pluck('package_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($uses as $use) {
            $line = SalonPackageLine::query()->findOrFail($use->package_line_id);
            $package = $packages[$use->package_id];

            if ($package->state === SalonPackage::REVERSED || $line->left() < 1 || $line->leftPaisa() < $use->paisa) {
                throw new PlanException('use_gone', ['name' => $package->label(), 'service' => $line->service->label()], 'reason');
            }

            $line->forceFill(['used' => $line->used + 1, 'used_paisa' => $line->used_paisa + $use->paisa])->save();
            $use->forceFill(['undone_at' => null, 'return_voucher_id' => null])->save();
        }

        $packages->each(fn (SalonPackage $p) => self::settle($p));

        return (int) $uses->sum('paisa');
    }

    /** running while something is left in it, else how it ended. */
    private static function settle(SalonPackage $package): void
    {
        $package->unsetRelation('lines');

        if ($package->state === SalonPackage::REVERSED) {
            return;
        }

        $last = $package->leftUses() > 0 ? null : $package->events()->whereNull('undone_at')->whereIn('kind', [SalonPlanEvent::BACK, SalonPlanEvent::INCOME])->latest()->latest('id')->value('kind');
        $state = $package->leftUses() > 0 ? SalonPackage::RUNNING : ([SalonPlanEvent::BACK => SalonPackage::RETURNED, SalonPlanEvent::INCOME => SalonPackage::ENDED][$last] ?? SalonPackage::FINISHED);
        $package->forceFill(['state' => $state])->save();
    }

    // -------------------------------------------------- what a person decides

    /** @throws PlanException closed, longer_day */
    public static function longer(SalonPackage $package, string $day, ?string $reason, string $userId): SalonPlanEvent
    {
        return DB::transaction(function () use ($package, $day, $reason, $userId) {
            $row = self::lock($package);

            if ($row->state !== SalonPackage::RUNNING || $row->ends_on === null) {
                throw new PlanException('closed');
            }
            if ($day <= $row->ends_on->toDateString() || $day < PlanMoney::today()) {
                throw new PlanException('longer_day', ['date' => Display::date($row->ends_on)], 'ends_on');
            }

            $event = self::event($row, SalonPlanEvent::LONGER, ['was_on' => $row->ends_on->toDateString(), 'ends_on' => $day, 'reason' => $reason, 'created_by' => $userId]);
            $row->forceFill(['ends_on' => $day])->save();
            Audit::record('service.salon.package.longer', $row, summary: __('salon_packages.audit.longer', ['name' => $row->name, 'date' => Display::date($row->ends_on)], 'bn'), meta: ['was' => $event->was_on->toDateString(), 'ends_on' => $day], business: Business::query()->findOrFail($row->business_id));

            return $event;
        });
    }

    /** What the owner's rule of the package proposes to give back. */
    public static function proposal(SalonPackage $package): int
    {
        return intdiv($package->leftPaisa() * $package->back_percent, 100);
    }

    /**
     * Everything that is left is given back: in money, set against what the
     * customer owes, and the rest stays with the salon (4957).
     *
     * @param  array<string, mixed>  $data  back (taka), off_due (taka), account_id, reason
     *
     * @throws PlanException closed, back_over, back_due|\Throwable
     */
    public static function back(SalonPackage $package, array $data, string $userId): SalonPlanEvent
    {
        return DB::transaction(function () use ($package, $data, $userId) {
            $row = self::lock($package);
            $business = Business::query()->findOrFail($row->business_id);
            [$back, $off] = [Money::toPaisa(SaleBuilder::taka($data['back'] ?? 0)), Money::toPaisa(SaleBuilder::taka($data['off_due'] ?? 0))];
            $worth = $row->leftPaisa();

            if ($row->leftUses() < 1) {
                throw new PlanException('closed');
            }
            if ($back + $off > $worth) {
                throw new PlanException('back_over', ['sum' => Money::show($worth)], 'back');
            }
            if ($off > PlanMoney::due($business, (string) $row->party_id)) {
                throw new PlanException('back_due', ['sum' => Money::show(PlanMoney::due($business, (string) $row->party_id))], 'off_due');
            }

            $voucher = $worth > 0 ? PlanMoney::out($business, 'salon_package_back', SalonPlanType::OWED, $worth, (string) $row->party_id, $back, $data['account_id'] ?? null, $worth - $back - $off, trim($row->name.': '.($data['reason'] ?? '')), $userId) : null;

            return self::close($row, SalonPlanEvent::BACK, ['worth_paisa' => $worth, 'back_paisa' => $back + $off, 'voucher_id' => $voucher?->getKey(), 'reason' => $data['reason'] ?? null, 'created_by' => $userId]);
        });
    }

    /** Only a package past its last day, and only when a person says so. @throws PlanException closed, not_over|\Throwable */
    public static function asIncome(SalonPackage $package, ?string $reason, string $userId): SalonPlanEvent
    {
        return DB::transaction(function () use ($package, $reason, $userId) {
            $row = self::lock($package);
            $worth = $row->leftPaisa();

            if ($row->leftUses() < 1) {
                throw new PlanException('closed');
            }
            if (! $row->isOver()) {
                throw new PlanException('not_over');
            }

            $voucher = $worth > 0 ? PlanMoney::out(Business::query()->findOrFail($row->business_id), 'salon_package_end', SalonPlanType::OWED, $worth, (string) $row->party_id, 0, null, $worth, trim($row->name.': '.$reason, ': '), $userId) : null;

            return self::close($row, SalonPlanEvent::INCOME, ['worth_paisa' => $worth, 'voucher_id' => $voucher?->getKey(), 'reason' => $reason, 'created_by' => $userId]);
        });
    }

    /** Giving back or taking as income was a mistake (its voucher is reversed): everything it took out is there again. */
    public static function reopen(SalonPlanEvent $event): void
    {
        $row = SalonPackage::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($event->package_id);

        foreach ($event->lines as $gone) {
            $line = SalonPackageLine::query()->where('package_id', $row->getKey())->findOrFail($gone['id']);
            $line->forceFill(['gone' => $line->gone - (int) $gone['uses'], 'gone_paisa' => $line->gone_paisa - (int) $gone['paisa']])->save();
        }

        $event->forceFill(['undone_at' => now()])->save();
        self::settle($row);
    }

    // ------------------------------------------------------------- reading

    /** What a customer can use today: lines with something left. @return Collection<int, SalonPackageLine> */
    public static function usable(Business $business, string $partyId, ?string $day = null): Collection
    {
        return self::base($business)->running()->where('party_id', $partyId)->with(['lines.service'])->orderByRaw('ends_on nulls last')->orderBy('sold_on')->get()
            ->filter(fn (SalonPackage $p) => $p->usable($day))
            ->flatMap(fn (SalonPackage $p) => $p->lines->filter(fn (SalonPackageLine $l) => $l->left() > 0)->each(fn (SalonPackageLine $l) => $l->setRelation('package', $p)))->values();
    }

    /** All packages of a customer, newest first. @return Collection<int, SalonPackage> */
    public static function forParty(Business $business, string $partyId): Collection
    {
        return self::base($business)->where('party_id', $partyId)->where('state', '!=', SalonPackage::REVERSED)->with(['lines.service'])->orderByDesc('sold_on')->orderByDesc('created_at')->get();
    }

    /** Owed in services by the packages; the same as ledgerOwed(). */
    public static function owed(Business $business): int
    {
        return (int) DB::table('salon_package_lines')->join('salon_packages', 'salon_packages.id', '=', 'salon_package_lines.package_id')
            ->where('salon_packages.business_id', $business->getKey())->where('salon_packages.state', '!=', SalonPackage::REVERSED)
            ->sum(DB::raw('salon_package_lines.paisa - salon_package_lines.used_paisa - salon_package_lines.gone_paisa'));
    }

    /** What the books say (2160). */
    public static function ledgerOwed(Business $business): int
    {
        $account = Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', SalonPlanType::OWED)->value('id');

        return $account === null ? 0 : (int) JournalLine::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('account_id', $account)->sum(DB::raw('credit - debit'));
    }

    // -------------------------------------------------------------- inside

    /** @param array<string, mixed> $fields */
    private static function close(SalonPackage $row, string $kind, array $fields): SalonPlanEvent
    {
        $lines = [];

        foreach ($row->lines as $line) {
            if ($line->left() > 0 || $line->leftPaisa() > 0) {
                $lines[] = ['id' => (string) $line->getKey(), 'uses' => $line->left(), 'paisa' => $line->leftPaisa()];
                $line->forceFill(['gone' => $line->gone + $line->left(), 'gone_paisa' => $line->gone_paisa + $line->leftPaisa()])->save();
            }
        }

        $event = self::event($row, $kind, $fields + ['lines' => $lines]);
        self::settle($row);

        return $event;
    }

    /** @param array<string, mixed> $fields */
    private static function event(SalonPackage $row, string $kind, array $fields): SalonPlanEvent
    {
        $event = new SalonPlanEvent;
        $event->forceFill($fields + ['business_id' => $row->business_id, 'package_id' => $row->getKey(), 'kind' => $kind, 'day' => PlanMoney::today(), 'lines' => []])->save();

        return $event;
    }

    private static function lock(SalonPackage $package): SalonPackage
    {
        return SalonPackage::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($package->getKey());
    }

    private static function base(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return SalonPackage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
