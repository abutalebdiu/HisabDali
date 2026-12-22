<?php

namespace App\Modules\AreaMessages\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** M22.05 A person's switch for news and offers of HisabDali. Important messages (a flood, a disease, the service) have none. Added by hand (batch 18). */
final class NewsStops
{
    /** Does this person get news? */
    public static function wants(User $user): bool
    {
        return ! DB::table('area_message_stops')->where('user_id', $user->getKey())->exists();
    }

    public static function set(User $user, bool $wants): void
    {
        if ($wants) {
            DB::table('area_message_stops')->where('user_id', $user->getKey())->delete();

            return;
        }

        DB::table('area_message_stops')->insertOrIgnore(['user_id' => $user->getKey(), 'created_at' => now()]);
    }

    /** The account was deleted (M01.05); lists of who got what hold only its number and go by themselves. */
    public static function forget(User $user): void
    {
        self::set($user, true);
    }
}
