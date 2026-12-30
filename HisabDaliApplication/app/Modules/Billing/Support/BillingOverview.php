<?php

namespace App\Modules\Billing\Support;

use App\Modules\AdBoosts\Support\AdOrders;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Models\PlatformInvoice;
use Illuminate\Support\Facades\DB;

/**
 * M24.11 The figures on the admin's fee overview: businesses by status and
 * by plan, what came in this month, what is unpaid and overdue, who owes it,
 * and what needs a look today. Added by hand. HisabDali's own fee money
 * only, never a business's books (OI-17).
 */
final class BillingOverview
{
    /** @return array<string, mixed> */
    public static function data(): array
    {
        $today = BillingSettings::today();
        $open = fn () => PlatformInvoice::query()->where('status', PlatformInvoice::ISSUED);
        $byPlan = BusinessSubscription::query()->where('status', BusinessSubscription::ACTIVE)->whereNotNull('plan')
            ->selectRaw('plan, count(*) as n')->groupBy('plan')->pluck('n', 'plan')->map(fn ($n) => (int) $n)->all();

        return [
            'enabled' => FeeSettings::enabled(),
            'statuses' => array_map('intval', BusinessSubscription::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all()),
            'by_plan' => $byPlan,
            // What the active businesses' plans cost by their type (M32.11), before any discount and without paid modules.
            'monthly_paisa' => self::monthly(),
            // paid_at is stored in UTC; the month is Dhaka's.
            'received_paisa' => (int) PlatformInvoice::query()->where('status', PlatformInvoice::PAID)
                ->where('paid_at', '>=', $today->startOfMonth()->utc())->sum('received_paisa'),
            'open' => ['count' => $open()->count(), 'paisa' => (int) $open()->sum('total_paisa')],
            'overdue' => ['count' => $open()->overdue()->count(), 'paisa' => (int) $open()->overdue()->sum('total_paisa')],
            'payments_waiting' => InvoicePayment::query()->where('status', InvoicePayment::PENDING)->count(),
            'trials_ending' => BusinessSubscription::query()->where('status', BusinessSubscription::TRIAL)
                ->whereBetween('trial_ends_on', [$today->toDateString(), $today->addDays((int) BillingSettings::get('warn_days'))->toDateString()])->count(),
            'owing' => self::owing(),
            // M80.11 (batch 20): what people paid for lifting their ads, this month.
            'ads' => AdOrders::overview($today->startOfMonth()->utc()),
            // M80.12 (batch 22): what shops paid for packages of ads, this month.
            'adPackages' => \App\Modules\AdPackages\Support\AdPackageOrders::overview($today->startOfMonth()->utc()),
            // M81.16 (batch 48): what people paid for a membership of services, this month.
            'members' => \App\Modules\ServiceMembers\Support\MemberOrders::overview($today->startOfMonth()->utc()),
        ];
    }

    private static function monthly(): int
    {
        return (int) BusinessSubscription::query()
            ->join('businesses', 'businesses.id', '=', 'business_subscriptions.business_id')
            ->where('business_subscriptions.status', BusinessSubscription::ACTIVE)->whereNotNull('business_subscriptions.plan')
            ->selectRaw('business_subscriptions.plan as plan_key, businesses.type as business_type, count(*) as n')
            ->groupBy('business_subscriptions.plan', 'businesses.type')->toBase()->get()
            ->sum(fn ($r) => (int) $r->n * (($plan = Plans::find($r->plan_key)) ? Prices::fee($plan, $r->business_type) : 0));
    }

    /**
     * Owners with overdue invoices, the largest sum first.
     *
     * @return list<array{owner_id: string, name: string, count: int, paisa: int, oldest: string}>
     */
    public static function owing(?int $limit = null): array
    {
        return DB::table('platform_invoices')
            ->join('users', 'users.id', '=', 'platform_invoices.owner_id')
            ->where('platform_invoices.status', PlatformInvoice::ISSUED)
            ->where('platform_invoices.due_on', '<', BillingSettings::today()->toDateString())
            ->groupBy('platform_invoices.owner_id', 'users.name')
            ->selectRaw('platform_invoices.owner_id, users.name, count(*) as invoices, sum(platform_invoices.total_paisa) as paisa, min(platform_invoices.due_on) as oldest')
            ->orderByRaw('sum(platform_invoices.total_paisa) desc')
            ->limit($limit ?? (int) BillingSettings::get('overview_rows'))
            ->get()
            ->map(fn ($r) => ['owner_id' => (string) $r->owner_id, 'name' => (string) $r->name, 'count' => (int) $r->invoices, 'paisa' => (int) $r->paisa, 'oldest' => (string) $r->oldest])
            ->all();
    }
}
