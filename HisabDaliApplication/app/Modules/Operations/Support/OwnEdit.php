<?php

namespace App\Modules\Operations\Support;

use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * "update" or "update_own" (SRS R1 role tables, MSG-M41.02-08): holders of
 * <prefix>.update may change any entry; holders of <prefix>.update_own only
 * their own entries made today (Asia/Dhaka) that posted nothing. Added by
 * hand. The route middleware takes one key, so edit routes check the
 * create key and the controller calls this.
 */
final class OwnEdit
{
    public static function allows(string $prefix, Model $record): bool
    {
        if (Access::allows($prefix.'.update')) {
            return true;
        }

        if (! Access::allows($prefix.'.update_own') || ! OperationSettings::get('own_edit_same_day')) {
            return false;
        }

        $createdOn = $record->created_at ? CarbonImmutable::parse($record->created_at)->setTimezone('Asia/Dhaka')->toDateString() : null;

        return (string) $record->getAttribute('created_by') === (string) auth()->id()
            && $createdOn === OperationSettings::today()
            && $record->getAttribute('entry_id') === null;
    }
}
