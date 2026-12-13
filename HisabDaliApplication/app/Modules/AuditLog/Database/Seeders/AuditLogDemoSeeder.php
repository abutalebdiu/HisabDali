<?php

namespace App\Modules\AuditLog\Database\Seeders;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit\Mask;
use Illuminate\Database\Seeder;

/**
 * M02.05 Sample audit events (local only) so the admin page and রহিম
 * ট্রেডার্স's own log have something to show: staff invited and removed,
 * a role changed, a party added, the owner's business settings changed,
 * spread over the last 5 days. Needs PortalDemoSeeder first; does nothing
 * when its business is missing or already has events. Rows are only ever
 * added (the table is append-only).
 */
class AuditLogDemoSeeder extends Seeder
{
    public function run(): void
    {
        $business = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();

        if (! $business || AuditLog::query()->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $owner = $business->owner;
        $karim = User::query()->where('mobile', '+8801711000002')->first();

        $rows = [
            // days ago, hour, actor, event, subject type, label, summary, changes, meta
            [5, 10, $owner, 'core.business.member.invited', 'membership', 'করিম মিয়া', 'করিম মিয়াকে ম্যানেজার হিসেবে আমন্ত্রণ পাঠানো হয়েছে', ['mobile' => [null, Mask::mobile('+8801711000002')], 'status' => [null, 'invited']], []],
            [5, 11, $owner, 'core.business.member.invited', 'membership', 'সালমা বেগম', 'সালমা বেগমকে ডাটা এন্ট্রি হিসেবে আমন্ত্রণ পাঠানো হয়েছে', ['status' => [null, 'invited']], []],
            [4, 9, $owner, 'core.business.role.updated', 'role', 'ডাটা এন্ট্রি', 'ডাটা এন্ট্রি ভূমিকার অনুমতি বদলানো হয়েছে', ['permissions' => [['core.sales.sale.create'], ['core.sales.sale.create', 'core.party.party.create']]], []],
            [3, 16, $karim, 'core.party.party.created', 'party', 'নাসির পাইকার', 'নতুন পার্টি নাসির পাইকার যোগ হয়েছে', ['name' => [null, 'নাসির পাইকার']], []],
            [2, 12, $owner, 'core.business.member.removed', 'membership', 'জামাল হোসেন', 'জামাল হোসেনকে বাদ দেওয়া হয়েছে', ['status' => ['active', 'removed']], ['reason' => 'দোকানের কাজ ছেড়ে দিয়েছেন']],
            [1, 18, $owner, 'core.business.settings.updated', 'business', 'রহিম ট্রেডার্স', 'স্টক কমলে সতর্কবার্তা চালু করা হয়েছে', ['low_stock_alert' => [false, true]], []],
        ];

        foreach ($rows as [$days, $hour, $actor, $event, $type, $label, $summary, $changes, $meta]) {
            $subjectId = match ($type) {
                'membership' => Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', $label)->value('id'),
                'business' => $business->getKey(),
                default => null,
            };

            (new AuditLog)->forceFill([
                'created_at' => now('Asia/Dhaka')->subDays($days)->setTime($hour, 10)->timezone(config('app.timezone')),
                'business_id' => $business->getKey(),
                'actor_type' => $actor ? 'user' : 'system',
                'actor_user_id' => $actor?->getKey(),
                'actor_name' => $actor?->name,
                'event' => $event,
                'subject_type' => $type,
                'subject_id' => $subjectId,
                'subject_label' => $label,
                'summary' => $summary,
                'changes' => $changes,
                'meta' => $meta === [] ? null : $meta,
                'ip' => '103.4.145.20',
                'user_agent' => 'Mozilla/5.0 (Linux; Android 13) Chrome/120 Mobile',
            ])->save();
        }
    }
}
