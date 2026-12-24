<?php

namespace App\Modules\ClubGifts\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\ClubGifts\Models\ClubForeignPaper;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M51.02 The only writer of club_foreign_papers: what a club itself writes of
 * its registration for money from abroad, and its one bank account for it.
 * A new paper takes the place of the one before, which stays readable. Added
 * by hand (batch 31).
 */
final class ForeignPapers
{
    /**
     * @param  array{number: string, registered_on: string, valid_until: string, account_id: string}  $data
     *
     * @throws ClubException shut, future, over, bank
     */
    public static function save(Business $business, array $data, string $userId): ClubForeignPaper
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            // A lawyer has to have looked at this part before anybody writes papers for it.
            Foreign::closed($business) === 'platform' && throw self::no('shut', ['why' => Foreign::why($business)], 'form');
            $today = ClubSettings::today();
            $data['registered_on'] <= $today || throw self::no('future', [], 'registered_on');
            ($data['valid_until'] >= $today && $data['valid_until'] > $data['registered_on']) || throw self::no('over', [], 'valid_until');
            isset(self::banks($business)[$data['account_id']]) || throw self::no('bank', [], 'account_id');
            $business = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            self::current($business)?->forceFill(['ended_at' => now(), 'ended_by' => $userId])->save();
            $row = (new ClubForeignPaper)->forceFill(array_intersect_key($data, array_flip(['number', 'registered_on', 'valid_until', 'account_id'])) + ['business_id' => $business->getKey(), 'created_by' => $userId]);
            $row->save();
            Audit::record('community.club.foreign.registered', $row, summary: __('club_foreign.audit.registered', [], 'bn'), meta: ['number' => $row->number, 'registered_on' => $data['registered_on'], 'valid_until' => $data['valid_until']], business: $business);

            return $row;
        });
    }

    public static function current(Business $business): ?ClubForeignPaper
    {
        return ClubForeignPaper::query()->withoutGlobalScope('business')->running()->where('business_id', $business->getKey())->first();
    }

    /** The bank accounts of the club that are in use. @return array<string, string> */
    public static function banks(Business $business): array
    {
        return Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->where('is_payment_account', true)->where('subtype', 'bank')->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all();
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): ClubException
    {
        return new ClubException($reason, $values, $field, 'club_foreign');
    }
}
