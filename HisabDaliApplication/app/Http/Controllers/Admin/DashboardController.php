<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Membership;
use App\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\View\View;

/**
 * Admin dashboard (W-ADMIN home). Counts of people, businesses and admins
 * are real. No business's books are shown (FR-M24.02-09); the income figures are HisabDali's own fees. SMS balance and the
 * review queues are samples until those modules are built.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $today = now('Asia/Dhaka')->startOfDay();

        return view('admin.home', [
            'counts' => [
                'users' => User::query()->count(),
                'users_today' => User::query()->where('created_at', '>=', $today->copy()->utc())->count(),
                'businesses' => Business::query()->where('status', 'active')->count(),
                'trial' => Business::query()->where('trial_ends_on', '>=', $today->toDateString())->count(),
                'staff' => Membership::withoutGlobalScope('business')->where('status', Membership::ACTIVE)->count(),
                'admins' => PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->count(),
                'supers' => PlatformAdmin::activeSupers(),
            ],
            'types' => Business::query()->selectRaw('type, count(*) as total')->groupBy('type')->orderByDesc('total')->limit(5)->pluck('total', 'type'),
            'sample' => self::sample(),
        ]);
    }

    /**
     * Figures that are samples until billing, signup tracking, SMS and the
     * review queues are built; the page marks each one "নমুনা".
     * Amounts are HisabDali's own subscription income, never a business's books (OI-17).
     */
    private static function sample(): array
    {
        return [
            // Last 12 months, oldest first.
            'signups' => [38, 45, 41, 52, 60, 58, 71, 76, 84, 90, 102, 118],
            'revenue' => [21500, 24800, 26100, 29900, 33400, 35200, 39800, 43600, 47900, 52300, 58700, 64900],
            'kpis' => [
                'revenue' => ['now' => 64900, 'before' => 58700],
                'signups' => ['now' => 118, 'before' => 102],
                'paying' => ['now' => 316, 'before' => 291],
            ],
            'sms' => ['balance' => 18450, 'used' => 31550, 'today' => 1240],
            'plans' => [
                ['key' => 'free', 'count' => 96, 'color' => '#cbd5e1'],
                ['key' => 'basic', 'count' => 168, 'color' => '#818cf8'],
                ['key' => 'standard', 'count' => 112, 'color' => '#4f46e5'],
                ['key' => 'pro', 'count' => 36, 'color' => '#1e1b4b'],
            ],
            'queues' => [
                ['key' => 'listings', 'count' => 12, 'icon' => 'bag'],
                ['key' => 'ads', 'count' => 7, 'icon' => 'tag'],
                ['key' => 'villages', 'count' => 3, 'icon' => 'pin'],
                ['key' => 'reports', 'count' => 2, 'icon' => 'shield'],
            ],
            'recent' => [
                ['name' => 'মায়ের দোয়া ফার্মেসি', 'type' => 'pharmacy', 'district' => 'চট্টগ্রাম', 'plan' => 'standard', 'status' => 'paid', 'ago' => 12],
                ['name' => 'নিউ সোনালী পোল্ট্রি', 'type' => 'poultry', 'district' => 'গাজীপুর', 'plan' => 'free', 'status' => 'trial', 'ago' => 38],
                ['name' => 'বিসমিল্লাহ ক্লথ স্টোর', 'type' => 'clothing', 'district' => 'সিলেট', 'plan' => 'basic', 'status' => 'paid', 'ago' => 64],
                ['name' => 'রূপসা মাছ খামার', 'type' => 'fish', 'district' => 'খুলনা', 'plan' => 'free', 'status' => 'trial', 'ago' => 95],
                ['name' => 'আল-মদিনা হার্ডওয়্যার', 'type' => 'hardware', 'district' => 'রাজশাহী', 'plan' => 'basic', 'status' => 'due', 'ago' => 140],
            ],
            // M26.03: live status from SystemHealth; the sample rows stay only if that module is missing.
            'health' => class_exists(\App\Modules\SystemHealth\Support\SystemStatus::class)
                ? \App\Modules\SystemHealth\Support\SystemStatus::dashboard()
                : [
                    ['key' => 'sms_gateway', 'state' => 'ok'],
                    ['key' => 'payments', 'state' => 'ok'],
                    ['key' => 'queue', 'state' => 'warn'],
                    ['key' => 'backup', 'state' => 'ok'],
                ],
            'tickets' => ['open' => 9, 'urgent' => 2],
        ];
    }
}
