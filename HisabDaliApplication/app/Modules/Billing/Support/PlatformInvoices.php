<?php

namespace App\Modules\Billing\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Billing\Models\BillingPlan;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Models\PlatformInvoiceLine;
use App\Modules\Notifications\Support\Notify;
use App\Support\Audit\Audit;
use App\Support\Audit\Mask;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M32.03 Platform invoices: the only place that makes or cancels them (M24.11
 * uses the same calls). Payments are in InvoicePayments, the sums in
 * InvoiceMath. Added by hand.
 *
 *  - run(): the daily job (00:50, after the status job). It bills
 *      · a trial that ends within trial_invoice_days_before days: the first
 *        period starts the day after the trial;
 *      · a paid period that is over (the business is then in grace): the
 *        next calendar month;
 *      · add-ons used in the month before (M32.02), once per month;
 *    and puts a business whose plan costs nothing on that plan at once.
 *    All businesses of one owner go on one invoice, or each on its own
 *    (invoice_mode, M32.09);
 *  - forBusiness(): the same for one business now, asked for by the owner
 *    (pay early, or after the limit) or by the admin;
 *  - choosePlan(): the owner's or the admin's plan for the next invoice; an
 *    unpaid invoice for the old plan is cancelled and made again;
 *  - cancel(): by the admin with a reason, while no payment waits.
 *
 * Fees are prepaid, so an unpaid month never piles up: while one invoice of
 * a business is open no other plan fee is billed, and a business that comes
 * back after the limit pays from that day. An issued invoice keeps its
 * prices when a plan's price changes (Plan/01 M32: a new price counts from
 * the next bill).
 *
 * Batch 11: the price comes from the price rules (Prices, M32.11), modules
 * with a price have their own line, and a business may pay several months at
 * once (FeeSettings terms).
 */
final class PlatformInvoices
{
    /** @return array{invoices: int, businesses: int, free: int} */
    public static function run(?CarbonInterface $day = null): array
    {
        $done = ['invoices' => 0, 'businesses' => 0, 'free' => 0];

        if (! FeeSettings::enabled()) {
            return $done;
        }

        $day = self::day($day);
        $byOwner = [];

        BusinessSubscription::query()
            ->with('business')
            ->whereIn('status', [BusinessSubscription::TRIAL, BusinessSubscription::ACTIVE, BusinessSubscription::GRACE])
            ->lazyById(200)
            ->each(function (BusinessSubscription $row) use ($day, &$byOwner, &$done) {
                $business = $row->business;

                if ($business === null || $business->status === 'closed') {
                    return;
                }

                $plan = Plans::billed($business, $row);
                $start = self::autoStart($row, $day);

                if ($start !== null && ($plan === null || Prices::isFree($business, $plan, $start))) {
                    // Nothing to pay for the plan: on it as soon as the trial or the paid time is over.
                    if ($plan !== null && $row->status === BusinessSubscription::GRACE) {
                        Subscriptions::activateFree($business, $plan->key);
                        $done['free']++;
                    }
                    $start = null;
                }

                if ($start !== null && (self::openFor($business) || self::billedFrom($business, $start))) {
                    $start = null;
                }

                $lines = [
                    ...($start !== null && $plan !== null ? self::feeLines($business, $plan, $start) : []),
                    ...self::meterLines($row, $plan, $day),
                ];

                if ($lines !== []) {
                    $byOwner[(string) $business->owner_id][] = ['business' => $business, 'lines' => $lines];
                }
            });

        foreach ($byOwner as $ownerId => $entries) {
            $owner = User::query()->find($ownerId);

            if ($owner === null) {
                continue;
            }

            $done['invoices'] += count(self::issue($owner, $entries, $day, 'auto', null));
            $done['businesses'] += count($entries);
        }

        return $done;
    }

    /**
     * An invoice for one business now. Throws BillingException with the
     * reason when there is nothing to bill. $months: 1, or one of the longer
     * periods the admin offers (M32.11 terms).
     */
    public static function forBusiness(Business $business, string $source, ?string $userId, ?CarbonInterface $day = null, int $months = 1): ?PlatformInvoice
    {
        $day = self::day($day);
        $row = self::mustHaveRow($business);
        $plan = Plans::billed($business, $row);

        if ($plan === null) {
            throw new BillingException('no_plan');
        }

        if (self::openFor($business)) {
            throw new BillingException('open_invoice');
        }

        $start = self::nextStart($row, $day);

        if (Prices::isFree($business, $plan, $start)) {
            if ($row->status !== BusinessSubscription::TRIAL) {
                Subscriptions::activateFree($business, $plan->key);
            }

            throw new BillingException('free_plan');
        }

        if ($months !== 1 && FeeSettings::term($months) === null) {
            throw new BillingException('term_not_offered');
        }

        // At most one period ahead, so nobody pays the same month twice by pressing the button again.
        if ($start->toDateString() > $day->addMonthNoOverflow()->endOfMonth()->toDateString() || self::billedFrom($business, $start, false)) {
            throw new BillingException('already_paid');
        }

        $entry = ['business' => $business, 'lines' => [...self::feeLines($business, $plan, $start, $months), ...self::meterLines($row, $plan, $day, false)]];

        return self::issue($business->owner()->firstOrFail(), [$entry], $day, $source, $userId)[0] ?? null;
    }

    /**
     * The plan for the next invoice (M32.01). Returns the invoice made again
     * for the new plan, or null when the change waits for the next period.
     */
    public static function choosePlan(Business $business, string $planKey, ?string $userId, string $source = 'owner', ?CarbonInterface $day = null): ?PlatformInvoice
    {
        $day = self::day($day);
        $row = self::mustHaveRow($business);
        $plan = Plans::find($planKey);

        if ($plan === null || ! $plan->isActive() || ! $plan->allowsType($business->type)) {
            throw new BillingException('plan_not_offered');
        }

        $old = $row->next_plan ?? $row->plan;
        $open = self::openFor($business);

        if ($open?->pendingPayment() || ($open !== null && \App\Modules\PlatformPay\Support\OwnPayments::inReview('invoice', (string) $open->getKey()))) {
            throw new BillingException('payment_waiting');
        }

        return DB::transaction(function () use ($business, $row, $plan, $userId, $source, $day, $old, $open) {
            $row->forceFill(['next_plan' => $plan->key === $row->plan && $row->paid_plan === null ? null : $plan->key])->save();
            Subscriptions::flush();

            Audit::record('core.billing.plan.chosen', $row,
                summary: __('billing.audit.plan_chosen', ['business' => $business->name, 'plan' => $plan->name_bn]),
                changes: ['next_plan' => [$old, $plan->key]], meta: ['source' => $source], business: $business);

            // A free plan needs no payment: at once, except while a trial or a paid period still runs.
            if (Prices::isFree($business, $plan, $day) && in_array($row->status, [BusinessSubscription::GRACE, BusinessSubscription::LIMITED], true)) {
                Subscriptions::activateFree($business, $plan->key);
            }

            // From the free plan to a paid one: its first invoice now; the free plan goes on until it is paid.
            if ($open === null && ! Prices::isFree($business, $plan, $day) && self::onFreePlan($row)) {
                return self::forBusiness($business, $source, $userId, $day);
            }

            if ($open === null || $open->lines->where('kind', PlatformInvoiceLine::PLAN)->where('business_id', $business->getKey())->every(fn ($l) => $l->item_key === $plan->key)) {
                return null;
            }

            return self::remake($open, __('platform_invoices.plan_changed', [], 'bn'), $day, $userId);
        });
    }

    /** Cancel an unpaid invoice with a reason. False when it is already paid or cancelled, or a payment waits. */
    public static function cancel(PlatformInvoice $invoice, string $reason, ?string $adminId, string $actorType = 'admin'): bool
    {
        return DB::transaction(function () use ($invoice, $reason, $adminId, $actorType) {
            $row = PlatformInvoice::query()->lockForUpdate()->find($invoice->getKey());

            if (! $row || ! $row->isOpen() || InvoicePayment::query()->where('invoice_id', $row->id)->where('status', InvoicePayment::PENDING)->exists()
                // M32.05: money that came online and is being looked at.
                || \App\Modules\PlatformPay\Support\OwnPayments::inReview('invoice', (string) $row->id)) {
                return false;
            }

            $row->forceFill(['status' => PlatformInvoice::CANCELLED, 'cancelled_at' => now(), 'cancelled_by' => $adminId, 'cancel_reason' => $reason])->save();

            Audit::record('platform.billing.invoice.cancelled', $row,
                summary: __('platform_invoices.audit.cancelled', ['number' => $row->number]),
                meta: ['reason' => $reason], business: $row->business_id ? (string) $row->business_id : false,
                actorType: $actorType === 'admin' ? null : $actorType);

            return true;
        });
    }

    /** The unpaid invoice that has this business's plan fee, if any. */
    public static function openFor(Business $business): ?PlatformInvoice
    {
        return PlatformInvoice::query()->with(['lines', 'payments'])
            ->where('status', PlatformInvoice::ISSUED)
            ->whereHas('lines', fn ($q) => $q->where('business_id', $business->getKey())->where('kind', PlatformInvoiceLine::PLAN))
            ->latest('issued_on')->first();
    }

    /**
     * Which paying business of its owner this is (1 = first), for the
     * multi-business discount (M32.13): the owner's open businesses with a fee,
     * oldest first. One that is limited pays nothing, so it does not make the
     * discount of the others bigger.
     */
    public static function position(Business $business): int
    {
        $position = 0;

        foreach (Business::query()->where('owner_id', $business->owner_id)->where('status', '!=', 'closed')->orderBy('created_at')->orderBy('id')->get() as $own) {
            $row = Subscriptions::for($own);
            $plan = Plans::billed($own, $row);
            $counts = $plan !== null && ! Prices::isFree($own, $plan)
                && ($own->is($business) || $row?->status !== BusinessSubscription::LIMITED);
            $position += $counts ? 1 : 0;

            if ($own->is($business)) {
                return max(1, $counts ? $position : $position + 1);
            }
        }

        return $position + 1;
    }

    /**
     * What one business pays for a period from $start: the plan fee, then a
     * line for each module with its own price (M32.11), in the shape of
     * invoice lines; the owner's page shows them before any invoice is made.
     * The plan line is always there, also when the fee is 0 and only a module
     * costs money, because paying it is what keeps the business open.
     *
     * @return list<array<string, mixed>>
     */
    public static function feeLines(Business $business, BillingPlan $plan, CarbonImmutable $start, int $months = 1): array
    {
        $period = InvoiceMath::period($start->toDateString(), (int) BillingSettings::get('short_first_days'));

        if ($months > 1) {
            // The first (part of a) month counts as one of them.
            $end = CarbonImmutable::parse($period['end'], 'Asia/Dhaka')->startOfMonth()->addMonths($months - 1)->endOfMonth()->toDateString();
            $period = ['start' => $period['start'], 'end' => $end, 'months' => InvoiceMath::months($period['start'], $end)];
        }

        $day = $start->toDateString();
        $term = $months > 1 ? FeeSettings::term($months) : null;
        $percent = (float) FeeSettings::discountFor(self::position($business));
        $items = [
            ['kind' => PlatformInvoiceLine::PLAN, 'key' => $plan->key, 'name_bn' => $plan->name_bn, 'name_en' => $plan->name_en, 'price_paisa' => Prices::fee($plan, $business->type, $day)],
            ...array_map(fn (array $m) => ['kind' => PlatformInvoiceLine::MODULE] + $m, Prices::modules($business, $plan, $day)),
        ];

        return array_map(function (array $item) use ($business, $period, $term, $months, $percent) {
            $gross = InvoiceMath::fee($item['price_paisa'], $period['start'], $period['end'], (int) BillingSettings::get('round_fee_to'));
            $off = PriceRuleMath::discounts($gross, $item['price_paisa'], $term, $percent);

            return [
                'business_id' => (string) $business->getKey(),
                'business_name' => (string) $business->name,
                'kind' => $item['kind'],
                'item_key' => $item['key'],
                'name_bn' => $item['name_bn'],
                'name_en' => $item['name_en'],
                'period_start' => $period['start'],
                'period_end' => $period['end'],
                'term_months' => $months,
                'quantity' => $period['months'],
                'unit_price_paisa' => $item['price_paisa'],
                'gross_paisa' => $gross,
                // All discounts of the line together; what they are is in "discounts".
                'discount_percent' => $gross > 0 ? round($off['discount_paisa'] * 100 / $gross, 2) : 0.0,
                'discount_paisa' => $off['discount_paisa'],
                'discounts' => $off['parts'] === [] ? null : $off['parts'],
                'amount_paisa' => $gross - $off['discount_paisa'],
            ];
        }, $items);
    }

    /** First day of the next period of a business: after its trial or paid time, or today after the limit. */
    public static function nextStart(BusinessSubscription $row, CarbonImmutable $day): CarbonImmutable
    {
        if ($row->status === BusinessSubscription::LIMITED || self::onFreePlan($row)) {
            return $day;
        }

        return self::unpaidFrom($row) ?? $day;
    }

    /** The first day after the trial or the paid time; null when the row says nothing. */
    public static function unpaidFrom(BusinessSubscription $row): ?CarbonImmutable
    {
        $end = collect([$row->trial_ends_on, $row->paid_until])->filter()->map(fn ($d) => $d->toDateString())->max();

        if ($end !== null) {
            return CarbonImmutable::parse($end, 'Asia/Dhaka')->addDay();
        }

        // No trial (a second business of the same type): the first day of its grace time, the same day on every run.
        // Batch 11 keeps that day itself, so more time from the admin does not move it.
        return match (true) {
            $row->grace_starts_on !== null => CarbonImmutable::parse($row->grace_starts_on->toDateString(), 'Asia/Dhaka'),
            $row->grace_ends_on !== null => CarbonImmutable::parse($row->grace_ends_on->toDateString(), 'Asia/Dhaka')->subDays(FeeSettings::graceDays()),
            default => null,
        };
    }

    /** Active without a paid-until day: on a plan that costs nothing. */
    private static function onFreePlan(BusinessSubscription $row): bool
    {
        return $row->status === BusinessSubscription::ACTIVE && $row->paid_until === null;
    }

    /** The day a period must start for the daily job to bill it today, or null when it is not time yet. */
    private static function autoStart(BusinessSubscription $row, CarbonImmutable $day): ?CarbonImmutable
    {
        return match ($row->status) {
            BusinessSubscription::TRIAL => $row->trial_ends_on !== null
                && $row->trial_ends_on->toDateString() <= $day->addDays((int) BillingSettings::get('trial_invoice_days_before'))->toDateString()
                ? self::nextStart($row, $day) : null,
            BusinessSubscription::GRACE => self::nextStart($row, $day),
            default => null,
        };
    }

    /** Has a plan fee from this day been billed already? The job counts cancelled ones too, so it never brings back what the admin cancelled. */
    private static function billedFrom(Business $business, CarbonImmutable $start, bool $withCancelled = true): bool
    {
        return PlatformInvoiceLine::query()
            ->where('business_id', $business->getKey())
            ->where('kind', PlatformInvoiceLine::PLAN)
            ->where('period_start', $start->toDateString())
            ->when(! $withCancelled, fn ($q) => $q->whereHas('invoice', fn ($i) => $i->where('status', '!=', PlatformInvoice::CANCELLED)))
            ->exists();
    }

    /** Add-ons used in the month before $day that are not on any invoice yet (M32.02). @return list<array<string, mixed>> */
    private static function meterLines(BusinessSubscription $row, ?BillingPlan $plan, CarbonImmutable $day, bool $withCancelled = true): array
    {
        $month = $day->startOfMonth()->subMonth();
        // The free units are those of the plan it had in that month, not of the one just chosen.
        $plan = self::planIn($row, $month) ?? Plans::find($row->plan) ?? $plan;

        // Still in the trial at the end of that month: nothing to charge.
        if ($row->trial_ends_on !== null && $row->trial_ends_on->toDateString() >= $month->endOfMonth()->toDateString()) {
            return [];
        }

        $lines = [];

        foreach (Meters::enabled() as $meter) {
            if (! $meter->countsFor($row->business?->type) || $meter->price_paisa <= 0) {
                continue;
            }

            $billed = PlatformInvoiceLine::query()
                ->where('business_id', $row->business_id)->where('kind', PlatformInvoiceLine::METER)
                ->where('item_key', $meter->key)->where('period_start', $month->toDateString())
                ->when(! $withCancelled, fn ($q) => $q->whereHas('invoice', fn ($i) => $i->where('status', '!=', PlatformInvoice::CANCELLED)))->exists();
            $units = $billed ? 0.0 : Meters::usage($row, $meter, $plan, $month);

            if ($units <= 0) {
                continue;
            }

            $gross = (int) round($units * $meter->price_paisa);
            $lines[] = [
                'business_id' => (string) $row->business_id,
                'business_name' => (string) $row->business?->name,
                'kind' => PlatformInvoiceLine::METER,
                'item_key' => $meter->key,
                'name_bn' => $meter->name_bn,
                'name_en' => $meter->name_en,
                'period_start' => $month->toDateString(),
                'period_end' => $month->endOfMonth()->toDateString(),
                'quantity' => $units,
                'unit_price_paisa' => (int) $meter->price_paisa,
                'gross_paisa' => $gross,
                'discount_percent' => 0.0,
                'discount_paisa' => 0,
                'amount_paisa' => $gross,
            ];
        }

        return $lines;
    }

    /** The plan a business had paid for at the end of a month. */
    private static function planIn(BusinessSubscription $row, CarbonImmutable $month): ?BillingPlan
    {
        $end = $month->endOfMonth()->toDateString();

        return Plans::find(PlatformInvoiceLine::query()
            ->where('business_id', $row->business_id)->where('kind', PlatformInvoiceLine::PLAN)
            ->where('period_start', '<=', $end)->where('period_end', '>=', $end)
            ->whereHas('invoice', fn ($i) => $i->where('status', PlatformInvoice::PAID))
            ->orderByDesc('period_start')->value('item_key'));
    }

    /**
     * Save the invoices of one owner.
     *
     * @param  list<array{business: Business, lines: list<array<string, mixed>>}>  $entries
     * @return list<PlatformInvoice>
     */
    private static function issue(User $owner, array $entries, CarbonImmutable $day, string $source, ?string $userId): array
    {
        $perBusiness = FeeSettings::get('invoice_mode') === 'per_business';
        $groups = $perBusiness ? array_map(fn ($e) => [$e], $entries) : [$entries];
        $made = [];

        foreach ($groups as $group) {
            $invoice = DB::transaction(function () use ($owner, $group, $perBusiness, $day, $source, $userId) {
                $group = self::notBilledYet($group);

                return $group === [] ? null : self::store($owner, $group, $perBusiness, $day, $source, $userId);
            });

            if ($invoice !== null) {
                $made[] = $invoice;
            }
        }

        foreach ($made as $invoice) {
            self::tell($invoice);
        }

        return $made;
    }

    /**
     * Two requests at once (a double click, or the job and the owner) must
     * not bill the same period twice: with the subscription rows locked, the
     * second one leaves out what the first has just put on an invoice.
     *
     * @param  list<array{business: Business, lines: list<array<string, mixed>>}>  $group
     * @return list<array{business: Business, lines: list<array<string, mixed>>}>
     */
    private static function notBilledYet(array $group): array
    {
        BusinessSubscription::query()
            ->whereIn('business_id', array_map(fn ($e) => (string) $e['business']->getKey(), $group))
            ->orderBy('id')->lockForUpdate()->get();

        return array_values(array_filter($group, function (array $entry) {
            foreach ($entry['lines'] as $line) {
                if ($line['kind'] === PlatformInvoiceLine::PLAN && (self::openFor($entry['business'])
                    || self::billedFrom($entry['business'], CarbonImmutable::parse($line['period_start'], 'Asia/Dhaka'), false))) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** @param  list<array{business: Business, lines: list<array<string, mixed>>}>  $group */
    private static function store(User $owner, array $group, bool $perBusiness, CarbonImmutable $day, string $source, ?string $userId): ?PlatformInvoice
    {
        $lines = array_merge(...array_map(fn ($e) => $e['lines'], $group));
        $vat = (float) FeeSettings::get('vat_percent');
        $totals = InvoiceMath::totals($lines, $vat);

        // A 100% discount leaves nothing to pay: the period starts without an invoice.
        if ($totals['total_paisa'] <= 0) {
            foreach ($group as $entry) {
                foreach ($entry['lines'] as $line) {
                    if ($line['kind'] === PlatformInvoiceLine::PLAN) {
                        Subscriptions::activate($entry['business'], CarbonImmutable::parse($line['period_end'], 'Asia/Dhaka'), $line['item_key'], ['why' => 'nothing_to_pay'], CarbonImmutable::parse($line['period_start'], 'Asia/Dhaka'));
                    }
                }
            }

            return null;
        }

        $invoice = new PlatformInvoice;
        $invoice->forceFill($totals + [
            'number' => self::nextNumber(),
            'owner_id' => $owner->getKey(),
            'business_id' => $perBusiness ? $group[0]['business']->getKey() : null,
            'mode' => $perBusiness ? 'per_business' : 'per_owner',
            'issued_on' => $day->toDateString(),
            'due_on' => self::dueOn($lines, $day),
            'vat_percent' => $vat,
            'status' => PlatformInvoice::ISSUED,
            'seller' => ['name' => FeeSettings::get('issuer_name'), 'address' => FeeSettings::get('issuer_address'), 'bin' => FeeSettings::get('issuer_bin')],
            'buyer' => ['name' => $owner->name, 'mobile' => Mask::mobile($owner->mobile)],
            'source' => $source,
            'created_by' => $userId,
        ])->save();

        foreach ($lines as $i => $line) {
            (new PlatformInvoiceLine)->forceFill($line + ['invoice_id' => $invoice->getKey(), 'sort' => $i])->save();
        }

        Audit::record('platform.billing.invoice.issued', $invoice,
            summary: __('platform_invoices.audit.issued', ['number' => $invoice->number, 'total' => $invoice->totalText()]),
            meta: ['source' => $source, 'businesses' => array_map(fn ($e) => (string) $e['business']->getKey(), $group), 'total_paisa' => $totals['total_paisa']],
            business: $perBusiness ? $group[0]['business'] : false,
            actorType: $source === 'auto' ? 'system' : null);

        return $invoice->load(['lines', 'payments']);
    }

    /**
     * Cancel an open invoice and make it again from the same first days, with
     * the plans and trials as they are now (another plan was chosen, or a
     * trial was made longer: that business is left out and billed later).
     */
    public static function remake(PlatformInvoice $old, string $reason, ?CarbonImmutable $day = null, ?string $userId = null): ?PlatformInvoice
    {
        $day ??= BillingSettings::today();

        if (! self::cancel($old, $reason, null, 'system')) {
            throw new BillingException('payment_waiting');
        }

        $entries = [];

        foreach ($old->lines->groupBy('business_id') as $businessId => $lines) {
            $business = Business::query()->find($businessId);

            if ($business === null || $business->status === 'closed') {
                continue;
            }

            $new = [];
            $row = BusinessSubscription::query()->where('business_id', $businessId)->first();

            foreach ($lines as $line) {
                if ($line->isModule()) {
                    // Made again with the plan below, at today's rules.
                    continue;
                }

                if (! $line->isPlan()) {
                    $new[] = array_diff_key($line->getAttributes(), array_flip(['id', 'invoice_id', 'sort', 'expense_voucher_id', 'created_at', 'updated_at']));

                    continue;
                }

                $plan = Plans::billed($business, $row);
                $inTrial = $row?->status === BusinessSubscription::TRIAL && $row->trial_ends_on?->toDateString() >= $line->period_start->toDateString();

                $start = CarbonImmutable::parse($line->period_start->toDateString(), 'Asia/Dhaka');

                if ($plan !== null && ! $inTrial && ! Prices::isFree($business, $plan, $start)) {
                    array_push($new, ...self::feeLines($business, $plan, $start, FeeSettings::term((int) $line->term_months) ? (int) $line->term_months : 1));
                }
            }

            if ($new !== []) {
                $entries[] = ['business' => $business, 'lines' => $new];
            }
        }

        return $entries === [] ? null : (self::issue($old->owner()->firstOrFail(), $entries, $day, $old->source, $userId)[0] ?? null);
    }

    /**
     * Last day to pay: the end of the grace time of the first period on the
     * invoice, and never less than the grace days from today for a period
     * that has already begun after a limit.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private static function dueOn(array $lines, CarbonImmutable $day): string
    {
        $grace = FeeSettings::graceDays();
        $starts = array_column(array_filter($lines, fn ($l) => $l['kind'] === PlatformInvoiceLine::PLAN), 'period_start');
        $first = $starts === [] ? $day : CarbonImmutable::parse(min($starts), 'Asia/Dhaka');

        // Grace starts on the first day of the period, so its last day is start + grace - 1.
        return max($first->addDays(max(0, $grace - 1))->toDateString(), $day->toDateString());
    }

    /**
     * Next HI-<YY>-<SEQ> from one platform sequence. Call inside the
     * transaction that saves the invoice: on PostgreSQL an advisory lock keeps
     * two from getting the same number; the unique index is the last guard.
     */
    private static function nextNumber(): string
    {
        $stem = BillingSettings::get('invoice_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';

        if (DB::getDriverName() === 'pgsql') {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('platform_invoices.number'))");
        }

        $max = 0;
        foreach (DB::table('platform_invoices')->where('number', 'like', $stem.'%')->pluck('number') as $number) {
            if (preg_match('/-(\d+)$/', (string) $number, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $stem.str_pad((string) ($max + 1), (int) BillingSettings::get('invoice_pad'), '0', STR_PAD_LEFT);
    }

    /** Tell the owner about a new invoice, in the app and by push. */
    private static function tell(PlatformInvoice $invoice): void
    {
        $business = $invoice->lines->first()?->business_id;

        Notify::send(null, [(string) $invoice->owner_id], 'billing.invoice_issued', [
            'title_key' => 'platform_invoices.notify.issued_title',
            'body_key' => 'platform_invoices.notify.issued_body',
            'number' => $invoice->number,
            // Render writes both in each person's own language and digits.
            'total' => (int) $invoice->total_paisa / 100 + 0.0,
            'due' => $invoice->due_on,
            '_dedupe' => (string) $invoice->getKey(),
        ], route('panel.subscription.invoices.show', ['platformInvoice' => $invoice, 'business' => $business], false));
    }

    private static function mustHaveRow(Business $business): BusinessSubscription
    {
        if (! FeeSettings::enabled()) {
            throw new BillingException('fees_off');
        }

        $row = BusinessSubscription::query()->where('business_id', $business->getKey())->first();

        if ($row === null || $row->status === BusinessSubscription::CLOSED || $business->status === 'closed') {
            throw new BillingException('no_row');
        }

        return $row;
    }

    private static function day(?CarbonInterface $day): CarbonImmutable
    {
        return $day === null ? BillingSettings::today() : CarbonImmutable::parse($day->toDateString(), 'Asia/Dhaka')->startOfDay();
    }
}
