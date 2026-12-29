<?php

namespace App\Modules\EduTutor\Support;

use App\Models\Business;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M75.04 On the morning of a fee date the tutor himself is told in the app: at how many places. No name, no sum; nothing where all is paid. It costs nothing, so it is on; he can switch it off with his other notices. Added by hand (batch 44). */
final class FeeDayNotice
{
    /** @return int how many tutors were told */
    public static function run(): int
    {
        $today = Charges::today();
        $told = 0;
        $ids = DB::table('edu_charges')->where('house', Houses::TUTOR)->whereNull('voided_at')->whereNotNull('month')->where('due_on', $today)->distinct()->pluck('business_id');

        foreach (Business::query()->whereIn('id', $ids)->where('status', 'active')->orderBy('id')->get() as $business) {
            try {
                $n = in_array(Houses::TUTOR, Houses::on($business), true) ? FeeDesk::places($business, $today) : 0;
                $n > 0 && Notify::send($business, null, 'tutor.fee_day', ['title_key' => 'tutor_tuitions.notice.title', 'body_key' => 'tutor_tuitions.notice.body', 'n' => Display::number($n), '_dedupe' => $business->getKey().':'.$today], route('panel.tutor_fees.index', absolute: false)) > 0 && $told++;
            } catch (Throwable $e) {
                Log::warning('tutor.fee_day failed', ['business' => (string) $business->getKey(), 'error' => $e::class]);
            }
        }

        return $told;
    }
}
