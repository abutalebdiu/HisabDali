<?php

namespace App\Modules\FreeTeam\Database\Seeders;

use App\Models\Business;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Support\Earnings;
use App\Modules\FreeTeam\Support\Pays;
use App\Modules\FreeTeam\Support\People;
use App\Modules\FreeTeam\Support\Works;
use App\Modules\Labour\Support\WageBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M47.04 Demo rows for "নকশা আইটি": a member and a subcontractor, one agreed piece, one time of paying, all invented. Called by the demo seeder of the projects with the business open; safe to run again. Added by hand (batch 29). */
final class FreeTeamDemo
{
    public static function fill(Business $business): void
    {
        $projects = FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('state', FreeProject::OPEN)->orderBy('created_at')->orderBy('id')->limit(2)->get();

        if ($projects->isEmpty() || FreeTeamPerson::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $back) => $today->subDays($back)->toDateString();
        $key = fn () => (string) Str::uuid();
        $member = People::add($business, ['name' => 'নমুনা: সাদিয়া (ডেভেলপার)', 'kind' => FreeTeamPerson::MEMBER, 'skill' => 'Laravel', 'hour' => 400_00, 'note' => 'নমুনা'], $by);
        $sub = People::add($business, ['name' => 'নমুনা: পিক্সেল ডিজাইন', 'kind' => FreeTeamPerson::SUBCONTRACTOR, 'skill' => 'UI ডিজাইন', 'note' => 'নমুনা'], $by);
        $work = Works::agree($projects->first(), $sub, ['basis' => 'piece', 'what' => 'নমুনা: পাতার ডিজাইন', 'total' => 12000_00, 'day' => $day(12), 'key' => $key()], $by);
        Earnings::write($projects->first(), $sub, $work, ['basis' => 'piece', 'amount' => 7000_00, 'day' => $day(5), 'key' => $key()], $by);
        Earnings::write($projects->last(), $member, null, ['basis' => 'piece', 'amount' => 3500_00, 'what' => 'নমুনা: ফর্মের কাজ', 'day' => $day(3), 'key' => $key()], $by);
        $account = WageBook::defaultPaymentAccount(WageBook::paymentAccounts());
        $account === null || Pays::pay($business, [(string) $sub->getKey() => 5000_00], ['account_id' => $account, 'day' => $day(2), 'key' => $key(), 'note' => 'নমুনা'], $by);
    }
}
