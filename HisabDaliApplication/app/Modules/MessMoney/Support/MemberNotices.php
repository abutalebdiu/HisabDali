<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Mess\Models\MessMember;
use App\Modules\MessMoney\Models\MessMonth;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M54.06 In the app: "the account of the month is ready", to each member with a login. No sum, no other name, and it costs nothing. Added by hand (batch 33). */
final class MemberNotices
{
    public const TYPE = 'mess.month_ready';

    public static function closed(Business $business, MessMonth $row): void
    {
        try {
            $members = array_merge([], ...array_column(array_filter($row->figures['people'], fn (array $p) => $p['here']), 'ids'));
            $users = Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->whereNotNull('user_id')
                ->whereIn('id', MessMember::query()->withoutGlobalScope('business')->whereIn('id', $members)->whereNotNull('membership_id')->select('membership_id'))->where('user_id', '<>', $row->closed_by)->pluck('user_id')->map(strval(...))->all();
            $users === [] || Notify::send($business, $users, self::TYPE, ['title_key' => 'mess_money.notice.title', 'body_key' => 'mess_money.notice.body', '_dedupe' => $row->getKey().':'.$row->closed_at?->timestamp], route('panel.mess_money.mine', ['month' => trim($row->month)], absolute: false));
        } catch (Throwable $e) {
            // The month is closed; a notice that does not go does not undo it.
            Log::warning('mess.month_ready failed', ['business' => (string) $business->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
