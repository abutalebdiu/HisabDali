<?php

namespace App\Modules\ServiceRatings\Support;

use App\Models\Membership;
use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceWarranty\Support\Visits;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.12 Ratings both ways after a job was done, and their figures: the only
 * place that writes one (the answer, a report and what an admin decides:
 * RatingDesk).
 *
 *  - once for each side of a booking that ended with work or a look, within
 *    rating_days. A free visit under warranty is not rated, nor a business
 *    by its own people;
 *  - blind: neither sees the other's before both gave one or the time is
 *    over. Until then it can be changed, for rating_edit_days;
 *  - about a buyer there are stars and ready words only, no free text; the
 *    providers that buyer asks see the average, and the buyer sees all of it;
 *  - nothing is deleted. An admin hides one with a reason everybody reads.
 *
 * Locks: the booking, then the provider's row. Added by hand (batch 24).
 */
final class Ratings
{
    // ---------------------------------------------------------------- figures

    /**
     * The stars of many providers in one query; avg null = too few of them.
     *
     * @param  list<string>  $providerIds
     * @return array<string, array{avg: ?float, count: int}>
     */
    public static function ofProviders(array $providerIds): array
    {
        $rows = $providerIds === [] ? collect() : Provider::query()->whereKey(array_values(array_unique($providerIds)))->get(['id', 'rating_avg', 'rating_count'])->keyBy(fn (Provider $p) => (string) $p->getKey());

        return collect($providerIds)->mapWithKeys(fn (string $id) => [$id => $rows->has($id) ? self::of($rows[$id]) : ['avg' => null, 'count' => 0]])->all();
    }

    /** The same for one that is read already: its row carries the figures (work()). @return array{avg: ?float, count: int} */
    public static function of(Provider $provider): array
    {
        return self::figure($provider->rating_avg, (int) $provider->rating_count);
    }

    /** By service, for the page of a provider. @return array<string, array{avg: ?float, count: int}> service id => figures */
    public static function byService(string $providerId): array
    {
        return self::grouped(ServiceRating::query()->where('service_provider_id', $providerId), 'service_item_id');
    }

    /** All providers of one service together. @return array{avg: ?float, count: int} */
    public static function ofService(string $itemId): array
    {
        return self::grouped(ServiceRating::query()->where('service_item_id', $itemId), 'service_item_id')[$itemId] ?? ['avg' => null, 'count' => 0];
    }

    /** How many gave five, four … stars. @return array<int, int> */
    public static function spread(string $providerId): array
    {
        $have = ServiceRating::query()->where('side', ServiceRating::BUYER)->counted()->where('service_provider_id', $providerId)->groupBy('stars')->selectRaw('stars, count(*) as n')->toBase()->pluck('n', 'stars');

        return collect([5, 4, 3, 2, 1])->mapWithKeys(fn (int $s) => [$s => (int) ($have[$s] ?? 0)])->all();
    }

    /** What providers think of a buyer. @return array{avg: ?float, count: int} */
    public static function ofBuyer(?string $userId): array
    {
        if ($userId === null) {
            return ['avg' => null, 'count' => 0];
        }

        $row = ServiceRating::query()->where('side', ServiceRating::PROVIDER)->counted()->where('user_id', $userId)->selectRaw('avg(stars) as avg, count(*) as n')->toBase()->first();

        return self::figure($row->avg === null ? null : (float) $row->avg, (int) $row->n);
    }

    /** What everybody reads about a provider, the newest first; hidden ones in their place. A choice of stars finds only the shown ones. */
    public static function list(string $providerId, ?int $stars = null, ?int $perPage = null): LengthAwarePaginator
    {
        return ServiceRating::query()->shown()->where('service_provider_id', $providerId)->when($stars !== null, fn (Builder $q) => $q->where('stars', $stars)->whereNull('hidden_at'))
            ->with('booking')->orderByDesc('opened_at')->orderByDesc('id')->paginate($perPage ?? (int) RatingRules::get('per_page'))->withQueryString();
    }

    // -------------------------------------------------------------- the two

    public static function on(ServiceBooking $booking, string $side): ?ServiceRating
    {
        return ServiceRating::query()->where('service_booking_id', $booking->getKey())->where('side', $side)->first();
    }

    /** Until when one can be given; null while the job is not done. */
    public static function until(ServiceBooking $booking): ?Carbon
    {
        return $booking->done_at?->copy()->addDays((int) ServiceSettings::get('rating_days'));
    }

    /** Why this side cannot give one (lang service_rating.errors), or null when it can. */
    public static function whyNot(ServiceBooking $booking, string $side): ?string
    {
        return match (true) {
            $booking->state !== ServiceBooking::DONE || $booking->done_at === null || $booking->service_provider_id === null || $booking->user_id === null => 'not_done',
            self::isFree($booking) => 'free_visit',
            self::until($booking)?->isPast() === true => 'too_late',
            self::isOwn($booking) => 'own_business',
            $side === ServiceRating::PROVIDER && $booking->business_id === null => 'not_done',
            default => null,
        };
    }

    /** Not after it was opened: nobody turns their stars into an answer to the other's. */
    public static function mayChange(ServiceRating $rating): bool
    {
        return ! $rating->isOpen() && ! $rating->isHidden() && $rating->written_at->copy()->addDays((int) ServiceSettings::get('rating_edit_days'))->isFuture();
    }

    /**
     * One side's rating of a job: a new one, or the one there changed. Whose booking it is was asked before.
     *
     * @param  list<string>  $words  ready words of this side
     *
     * @throws RatingException
     */
    public static function write(ServiceBooking $booking, string $side, int $stars, array $words, ?string $body, User $by): ServiceRating
    {
        $words = array_values(array_intersect(ServiceRating::WORDS[$side], $words));
        $body = $side === ServiceRating::BUYER && filled($body) ? trim((string) $body) : null;

        return DB::transaction(function () use ($booking, $side, $stars, $words, $body, $by) {
            $booking = Bookings::lock((string) $booking->getKey());
            $row = self::on($booking, $side);

            if ($row !== null) {
                if ($row->stars === $stars && $row->words === $words && $row->body === $body) {
                    // The button was pressed twice.
                    return $row;
                }

                self::mayChange($row) || throw new RatingException($row->isOpen() ? 'is_open' : 'change_late', ['days' => Display::number((int) ServiceSettings::get('rating_edit_days'))]);
                $row->forceFill(['earlier' => [...(array) $row->earlier, ['stars' => $row->stars, 'words' => $row->words, 'body' => $row->body, 'at' => ($row->changed_at ?? $row->written_at)->toIso8601String()]],
                    'stars' => $stars, 'words' => $words, 'body' => $body, 'changed_at' => now(), 'written_by' => $by->getKey()])->save();
                self::audit($row, $booking, 'changed');

                return $row;
            }

            if (($why = self::whyNot($booking, $side)) !== null) {
                throw new RatingException($why, ['days' => Display::number((int) ServiceSettings::get('rating_days'))]);
            }

            $provider = self::lockProvider((string) $booking->service_provider_id);
            $row = new ServiceRating;
            $row->forceFill(['service_booking_id' => $booking->getKey(), 'side' => $side, 'service_provider_id' => $provider->getKey(), 'business_id' => $booking->business_id, 'service_item_id' => $booking->service_item_id,
                'user_id' => $booking->user_id, 'written_by' => $by->getKey(), 'stars' => $stars, 'words' => $words, 'body' => $body, 'written_at' => now(),
                'shown_name' => self::shownName((string) $booking->buyer_name), 'district' => $booking->district])->save();
            self::audit($row, $booking, 'written');
            $other = self::on($booking, $side === ServiceRating::BUYER ? ServiceRating::PROVIDER : ServiceRating::BUYER);
            $other === null ? DB::afterCommit(fn () => RatingNotices::waits($row, $booking)) : self::openBoth($booking, [$row, $other]);

            return $row;
        });
    }

    // -------------------------------------------------------------- by the clock

    /** The job: ratings whose time is over are opened. @return int how many */
    public static function openDue(): int
    {
        $done = 0;

        foreach (self::due()->orderBy('written_at')->limit(1000)->pluck('service_booking_id')->unique() as $id) {
            try {
                $done += DB::transaction(function () use ($id) {
                    $booking = Bookings::lock((string) $id);
                    $rows = self::due()->where('service_booking_id', $id)->get()->all();

                    return $rows === [] ? 0 : self::openBoth($booking, $rows);
                });
            } catch (Throwable $e) {
                Log::warning('service_ratings.open failed', ['booking' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    private static function due(): Builder
    {
        return ServiceRating::query()->whereNull('opened_at')->whereHas('booking', fn (Builder $q) => $q->where('done_at', '<=', now()->subDays((int) ServiceSettings::get('rating_days'))));
    }

    /** From now on both read them. The caller holds the booking. @param list<ServiceRating> $rows */
    private static function openBoth(ServiceBooking $booking, array $rows): int
    {
        self::lockProvider((string) $rows[0]->service_provider_id);
        $opened = array_values(array_filter($rows, fn (ServiceRating $r) => ! $r->isOpen()));

        foreach ($opened as $row) {
            $row->forceFill(['opened_at' => now()])->save();
            DB::afterCommit(fn () => RatingNotices::opened($row, $booking));
        }

        self::work((string) $rows[0]->service_provider_id);

        return count($opened);
    }

    // -------------------------------------------------------------- the sums

    /** The provider's figures once more from the ratings themselves, so that they cannot drift, and what follows from them (Standing). The caller holds the provider's row. */
    public static function work(string $providerId): void
    {
        $row = ServiceRating::query()->where('side', ServiceRating::BUYER)->counted()->where('service_provider_id', $providerId)->selectRaw('round(avg(stars), 2) as avg, count(*) as n')->toBase()->first();
        Provider::query()->whereKey($providerId)->update(['rating_avg' => $row->avg, 'rating_count' => (int) $row->n]);
        Standing::weigh($providerId);
    }

    public static function lockProvider(string $id): Provider
    {
        return Provider::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    // -------------------------------------------------------------- the person

    /** M01.05: what they wrote stays without the person; what providers thought of them goes. */
    public static function forget(string $userId): void
    {
        ServiceRating::query()->where('user_id', $userId)->where('side', ServiceRating::PROVIDER)->delete();
        // Earlier texts were only kept for a dispute.
        ServiceRating::query()->where('user_id', $userId)->update(['shown_name' => '', 'district' => null, 'earlier' => '[]']);
        Marks::forget($userId);
    }

    // -------------------------------------------------------------- inside

    /** A free visit under warranty (M81.13) counts for nothing here. */
    public static function isFree(ServiceBooking $booking): bool
    {
        return Visits::isFree($booking);
    }

    private static function isOwn(ServiceBooking $booking): bool
    {
        return $booking->business_id !== null && $booking->user_id !== null && Membership::query()->withoutGlobalScope('business')->where('business_id', $booking->business_id)->where('user_id', $booking->user_id)->where('status', Membership::ACTIVE)->exists();
    }

    /** The first name alone; somebody who wrote a number for a name keeps it to themselves. */
    private static function shownName(string $name): string
    {
        $first = BookingWords::firstName($name);

        return preg_match('/\p{Nd}/u', $first) === 1 ? '' : mb_substr($first, 0, 60);
    }

    /** @return array<string, array{avg: ?float, count: int}> */
    private static function grouped(Builder $query, string $by): array
    {
        return $query->where('side', ServiceRating::BUYER)->counted()->groupBy($by)->selectRaw($by.' as id, avg(stars) as avg, count(*) as n')->toBase()->get()
            ->mapWithKeys(fn ($r) => [(string) $r->id => self::figure((float) $r->avg, (int) $r->n)])->all();
    }

    /** @return array{avg: ?float, count: int} one decimal, as it is shown; null while too few gave one */
    private static function figure(?float $avg, int $count): array
    {
        return ['avg' => $avg === null || $count < max(1, (int) ServiceSettings::get('rating_shown_from')) ? null : round($avg, 1), 'count' => $count];
    }

    /** Who wrote one, never what: the other side must not read it in the log of the business. */
    private static function audit(ServiceRating $row, ServiceBooking $booking, string $what): void
    {
        $by = $row->side === ServiceRating::PROVIDER;
        Audit::record('commerce.service.rating.'.$what, $row, summary: __('service_rating.audit.'.$what, ['number' => $booking->number], 'bn'), business: $by ? (string) $row->business_id : false);
    }
}
