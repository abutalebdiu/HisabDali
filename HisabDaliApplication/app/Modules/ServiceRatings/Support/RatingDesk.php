<?php

namespace App\Modules\ServiceRatings\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * M81.12 What happens to a buyer's rating once it is open: the provider's
 * one answer, the provider asks HisabDali to look at it (once, for one of
 * three reasons; few stars are none), an admin keeps, hides or shows it
 * again, always with words. A hidden one is never gone: its place says why.
 * Added by hand (batch 24).
 */
final class RatingDesk
{
    /** Everybody reads it under the rating. @throws RatingException */
    public static function answer(ServiceRating $rating, string $words, User $by): ServiceRating
    {
        return self::move($rating, function (ServiceRating $row) use ($words, $by) {
            self::readable($row, 'answer');
            $row->answer !== null && throw new RatingException('answered', [], 'answer');
            $row->forceFill(['answer' => $words, 'answered_by' => $by->getKey(), 'answered_at' => now()])->save();
            self::audit($row, 'answered');
            DB::afterCommit(fn () => RatingNotices::buyer($row, 'answered'));
        });
    }

    /** @throws RatingException */
    public static function report(ServiceRating $rating, string $reason, string $note, User $by): ServiceRating
    {
        return self::move($rating, function (ServiceRating $row) use ($reason, $note, $by) {
            self::readable($row, 'reason');
            $row->report_state !== null && throw new RatingException('reported', [], 'reason');
            $row->forceFill(['report_state' => ServiceRating::ASKED, 'report_reason' => $reason, 'report_note' => $note, 'reported_by' => $by->getKey(), 'reported_at' => now()])->save();
            self::audit($row, 'reported', ['reason' => $reason]);
            DB::afterCommit(fn () => RatingNotices::support('reported', (string) $row->getKey(), ['number' => (string) $row->booking?->number], route('admin.service_ratings.show', $row->getKey(), absolute: false)));
        });
    }

    /** Looked at, and it stays. @throws RatingException */
    public static function keep(ServiceRating $rating, string $note, User $admin): ServiceRating
    {
        return self::decide($rating, $admin, function (ServiceRating $row) use ($note) {
            $row->report_state !== ServiceRating::ASKED && throw new RatingException('not_reported', [], 'note');

            return ['report_state' => ServiceRating::KEPT, 'decision_note' => $note];
        }, 'kept');
    }

    /** @throws RatingException */
    public static function hide(ServiceRating $rating, string $reason, string $note, User $admin): ServiceRating
    {
        return self::decide($rating, $admin, function (ServiceRating $row) use ($reason, $note) {
            $row->isHidden() && throw new RatingException('is_hidden', [], 'note');

            return ['hidden_at' => now(), 'hidden_reason' => $reason, 'decision_note' => $note, 'report_state' => $row->report_state === null ? null : ServiceRating::HID];
        }, 'hidden', ['reason' => $reason]);
    }

    /** It was hidden wrongly. @throws RatingException */
    public static function showAgain(ServiceRating $rating, string $note, User $admin): ServiceRating
    {
        return self::decide($rating, $admin, function (ServiceRating $row) use ($note) {
            $row->isHidden() || throw new RatingException('not_hidden', [], 'note');

            return ['hidden_at' => null, 'hidden_reason' => null, 'decision_note' => $note, 'report_state' => $row->report_state === null ? null : ServiceRating::KEPT];
        }, 'shown_again');
    }

    /** Is this person the owner or one of the people of the business? */
    public static function belongs(?string $businessId, string $userId): bool
    {
        return $businessId !== null && (Business::query()->whereKey($businessId)->where('owner_id', $userId)->exists()
            || Membership::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('user_id', $userId)->where('status', Membership::ACTIVE)->exists());
    }

    // -------------------------------------------------------------- inside

    private static function readable(ServiceRating $row, string $field): void
    {
        ($row->side !== ServiceRating::BUYER || ! $row->isOpen()) && throw new RatingException('not_open', [], $field);
        $row->isHidden() && throw new RatingException('is_hidden', [], $field);
    }

    /** @param Closure(ServiceRating): array<string, mixed> $do @param array<string, mixed> $meta */
    private static function decide(ServiceRating $rating, User $admin, Closure $do, string $what, array $meta = []): ServiceRating
    {
        return self::move($rating, function (ServiceRating $row) use ($admin, $do, $what, $meta) {
            $new = $do($row);
            self::belongs($row->business_id, (string) $admin->getKey()) && throw new RatingException('own_business_admin', [], 'note');
            $row->forceFill($new + ['decided_by' => $admin->getKey(), 'decided_at' => now()])->save();
            $row->isOpen() && $what !== 'kept' && Ratings::work((string) $row->service_provider_id);
            self::audit($row, $what, $meta + ['note' => $new['decision_note']]);
            DB::afterCommit(function () use ($row, $what) {
                RatingNotices::provider($row, $what, (string) $row->decided_at->timestamp);
                $what !== 'kept' && RatingNotices::buyer($row, $what, (string) $row->decided_at->timestamp);
            });
        });
    }

    /** @param Closure(ServiceRating): mixed $do */
    private static function move(ServiceRating $rating, Closure $do): ServiceRating
    {
        return DB::transaction(function () use ($rating, $do) {
            Ratings::lockProvider((string) $rating->service_provider_id);
            $row = ServiceRating::query()->whereKey($rating->getKey())->lockForUpdate()->firstOrFail();
            $do($row);

            return $row;
        });
    }

    /** @param array<string, mixed> $meta */
    private static function audit(ServiceRating $row, string $what, array $meta = []): void
    {
        Audit::record('commerce.service.rating.'.$what, $row, summary: __('service_rating.audit.'.$what, ['number' => $row->booking?->number], 'bn'), meta: $meta, business: $row->business_id === null ? false : (string) $row->business_id);
    }
}
