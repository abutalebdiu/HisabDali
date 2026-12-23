<?php

namespace App\Modules\ServiceRatings\Support;

use App\Models\User;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Models\StandingStep;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M81.12 How a provider stands: what follows from marks and from too few
 * stars, by the admin's rules (ServiceSettings); the only place that writes
 * service_standing_steps.
 *
 *  - Marks: so many a month are free. Each one over that leads one step on:
 *    a word, a pause of new bookings, a longer pause, a stop until HisabDali
 *    looked. Steps older than ladder_days are forgotten.
 *  - Stars: under the least rating, from so many ratings of the last days on,
 *    training (starts so) or a stop. Once HisabDali ended it, only newer
 *    ratings count for the next one.
 *
 * While a pause or a stop runs, nobody can book anew; what was asked for or
 * confirmed goes on. Never any money. The caller of what writes holds the
 * provider's row. Added by hand (batch 24).
 */
final class Standing
{
    // -------------------------------------------------------------- does it take new bookings

    /** Why this provider takes no new bookings now, in words; null = it does. */
    public static function stops(Provider $provider): ?string
    {
        $step = self::stopping((string) $provider->getKey());

        return $step === null ? null : self::stopWords($step);
    }

    /** The step that holds longest: a stop before a pause, the later day first. */
    public static function stopping(string $providerId): ?StandingStep
    {
        return StandingStep::query()->running()->whereIn('kind', [StandingStep::PAUSE, StandingStep::STOP])->where('service_provider_id', $providerId)->orderByRaw('until desc nulls first')->first();
    }

    /** The same as a condition of a query of service_providers, so that a list asks once for everybody (Provider::scopeBookable). */
    public static function open(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('service_standing_steps as ss')->whereColumn('ss.service_provider_id', 'service_providers.id')->whereIn('ss.kind', [StandingStep::PAUSE, StandingStep::STOP])
            ->whereNull('ss.ended_at')->where(fn ($w) => $w->whereNull('ss.until')->orWhere('ss.until', '>', now())));
    }

    public static function stopWords(StandingStep $step): string
    {
        return $step->until === null ? (string) __('service_rating.standing.stopped') : (string) __('service_rating.standing.paused', ['time' => BookingWords::time($step->until)]);
    }

    // -------------------------------------------------------------- marks

    /** Called for a mark that counts from now on. The caller holds the provider's row. */
    public static function count(ServiceMark $mark): void
    {
        $id = (string) $mark->service_provider_id;
        $then = self::after($id, Marks::used($id, $mark->created_at));

        if ($then === null) {
            return;
        }

        self::begin($id, $then['kind'], StandingStep::MARKS, ['service_mark_id' => $mark->getKey(), 'until' => $then['days'] === null ? null : now()->addDays($then['days'])]);
    }

    /**
     * What this many in a month lead to: null = nothing.
     *
     * @return array{kind: string, days: ?int}|null
     */
    private static function after(string $providerId, int $used): ?array
    {
        $do = (string) ServiceSettings::get('calloff_do');

        if ($do === 'nothing' || $used <= (int) ServiceSettings::get('calloff_free')) {
            return null;
        }

        $before = StandingStep::query()->where('service_provider_id', $providerId)->where('why', StandingStep::MARKS)->where('void', false)->where('begun_at', '>', now()->subDays((int) RatingRules::get('ladder_days')))->count();

        return match (true) {
            $do === 'warn' || $before === 0 => ['kind' => StandingStep::WARNING, 'days' => null],
            $before === 1 => ['kind' => StandingStep::PAUSE, 'days' => (int) ServiceSettings::get('calloff_pause_1')],
            $before === 2 => ['kind' => StandingStep::PAUSE, 'days' => (int) ServiceSettings::get('calloff_pause_2')],
            default => ['kind' => StandingStep::STOP, 'days' => null],
        };
    }

    /** For the page before "call off" is pressed: how many of this month, how many are free, and what one more leads to. @return array{used: int, free: int, then: string} words are lang service_rating.next */
    public static function next(Provider $provider): array
    {
        $id = (string) $provider->getKey();
        $used = Marks::used($id);
        $then = self::after($id, $used + 1);

        return ['used' => $used, 'free' => (int) ServiceSettings::get('calloff_free'), 'then' => (string) match (true) {
            $then !== null => __('service_rating.next.'.$then['kind'], ['days' => Display::number((int) $then['days'])]),
            ServiceSettings::get('calloff_do') === 'nothing' => __('service_rating.next.nothing'),
            default => __('service_rating.next.free'),
        }];
    }

    /** A mark was taken away: the step it led to ends, and so do the others of that month when there are not too many any more. The caller holds the provider's row. */
    public static function uncount(ServiceMark $mark, User $admin, string $note): void
    {
        if ($mark->side !== ServiceMark::PROVIDER || $mark->service_provider_id === null) {
            return;
        }

        $id = (string) $mark->service_provider_id;
        [$from, $to] = Marks::month($mark->created_at);
        $all = Marks::used($id, $mark->created_at) <= (int) ServiceSettings::get('calloff_free');

        StandingStep::query()->where('service_provider_id', $id)->where('why', StandingStep::MARKS)->where('void', false)
            ->when($all, fn (Builder $q) => $q->whereIn('service_mark_id', ServiceMark::query()->where('service_provider_id', $id)->where('created_at', '>=', $from)->where('created_at', '<', $to)->select('id')), fn (Builder $q) => $q->where('service_mark_id', $mark->getKey()))
            ->get()->each(fn (StandingStep $s) => $s->forceFill(['void' => true] + ($s->ended_at === null ? ['ended_at' => now(), 'ended_by' => $admin->getKey(), 'end_note' => $note] : []))->save());
    }

    // -------------------------------------------------------------- stars

    /** Too few stars of late? Called by Ratings::work under the provider's row. */
    public static function weigh(string $providerId): void
    {
        $least = self::least();
        $do = (string) ServiceSettings::get('rating_low_do');
        $last = StandingStep::query()->where('service_provider_id', $providerId)->where('why', StandingStep::RATING)->orderByDesc('begun_at')->first();

        if ($least === null || $do === 'nothing' || ($last !== null && $last->ended_at === null)) {
            return;
        }

        $now = self::recent($providerId, $last);

        if ($now['count'] >= (int) ServiceSettings::get('rating_least_from') && $now['avg'] < $least) {
            self::begin($providerId, $do === 'stop' ? StandingStep::STOP : StandingStep::TRAINING, StandingStep::RATING, ['rating_avg' => $now['avg'], 'rating_count' => $now['count']]);
        }
    }

    /** The least rating the admin asks for; null = none. */
    public static function least(): ?float
    {
        $tenths = (int) ServiceSettings::get('rating_least');

        return $tenths > 0 ? $tenths / 10 : null;
    }

    /** The stars that count for the least rating: of the last days, and after the last training or stop for them. @return array{avg: ?float, count: int} */
    public static function recent(string $providerId, ?StandingStep $last = null): array
    {
        $last ??= StandingStep::query()->where('service_provider_id', $providerId)->where('why', StandingStep::RATING)->orderByDesc('begun_at')->first();
        $from = now()->subDays((int) ServiceSettings::get('rating_least_days'));
        $from = $last?->ended_at?->gt($from) ? $last->ended_at : $from;
        $row = ServiceRating::query()->where('side', ServiceRating::BUYER)->counted()->where('service_provider_id', $providerId)->where('written_at', '>=', $from)->selectRaw('avg(stars) as avg, count(*) as n')->toBase()->first();

        // As it is shown, with one decimal: nobody is under 4.0 who reads 4.0.
        return ['avg' => $row->avg === null ? null : round((float) $row->avg, 1), 'count' => (int) $row->n];
    }

    // -------------------------------------------------------------- HisabDali

    /** Steps that run now, the newest first. @return Collection<int, StandingStep> */
    public static function running(string $providerId): Collection
    {
        return StandingStep::query()->running()->where('service_provider_id', $providerId)->orderByDesc('begun_at')->get();
    }

    /** An admin sends somebody to training, or pauses new bookings for some days or until further notice. @throws RatingException */
    public static function put(Provider $provider, string $kind, ?int $days, string $note, User $admin): StandingStep
    {
        return DB::transaction(function () use ($provider, $kind, $days, $note, $admin) {
            $row = Ratings::lockProvider((string) $provider->getKey());
            self::notOwn($row, $admin);

            if ($kind === StandingStep::TRAINING && StandingStep::query()->running()->where('service_provider_id', $row->getKey())->where('kind', $kind)->exists()) {
                throw new RatingException('in_training', [], 'kind');
            }

            return self::begin((string) $row->getKey(), $kind, StandingStep::ADMIN, ['until' => $kind === StandingStep::PAUSE ? now()->addDays(max(1, (int) $days)) : null, 'note' => $note, 'begun_by' => $admin->getKey()]);
        });
    }

    /** The training is done, or new bookings may come again. @throws RatingException */
    public static function end(StandingStep $step, string $note, User $admin): StandingStep
    {
        return DB::transaction(function () use ($step, $note, $admin) {
            $provider = Ratings::lockProvider((string) $step->service_provider_id);
            $row = StandingStep::query()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();
            $row->isRunning() || throw new RatingException('step_over', [], 'note');
            self::notOwn($provider, $admin);
            $row->forceFill(['ended_at' => now(), 'ended_by' => $admin->getKey(), 'end_note' => $note])->save();
            self::audit($provider, $row, 'ended', ['note' => $note]);
            DB::afterCommit(fn () => RatingNotices::standing($provider, $row, $row->kind === StandingStep::TRAINING ? 'trained' : 'ended'));

            return $row;
        });
    }

    /** The job: pauses whose day has come end, and the provider hears that bookings come again. */
    public static function endDue(): int
    {
        $done = 0;

        foreach (StandingStep::query()->where('kind', StandingStep::PAUSE)->whereNull('ended_at')->where('until', '<=', now())->orderBy('until')->limit(500)->get() as $step) {
            $done += DB::transaction(function () use ($step) {
                $provider = Ratings::lockProvider((string) $step->service_provider_id);
                $row = StandingStep::query()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();

                if ($row->ended_at !== null) {
                    return 0;
                }

                $row->forceFill(['ended_at' => $row->until])->save();
                // Another one may still run.
                self::stopping((string) $provider->getKey()) === null && DB::afterCommit(fn () => RatingNotices::standing($provider, $row, 'over'));

                return 1;
            });
        }

        return $done;
    }

    // -------------------------------------------------------------- inside

    /** @param array<string, mixed> $more */
    private static function begin(string $providerId, string $kind, string $why, array $more): StandingStep
    {
        $provider = Provider::query()->findOrFail($providerId);
        $row = new StandingStep;
        $row->forceFill(['service_provider_id' => $providerId, 'business_id' => $provider->business_id, 'kind' => $kind, 'why' => $why, 'begun_at' => now(), 'ended_at' => $kind === StandingStep::WARNING ? now() : null] + $more)->save();
        self::audit($provider, $row, 'begun', array_filter(['why' => $why, 'until' => $row->until?->toIso8601String(), 'stars' => $row->rating_avg, 'note' => $row->note]));
        DB::afterCommit(fn () => RatingNotices::standing($provider, $row, $why === StandingStep::ADMIN ? 'admin_'.$kind : $kind));

        // A stop waits for HisabDali, and so does training.
        if ($why !== StandingStep::ADMIN && in_array($kind, [StandingStep::STOP, StandingStep::TRAINING], true)) {
            DB::afterCommit(fn () => RatingNotices::support($kind, (string) $row->getKey(), ['provider' => (string) $provider->name], route('admin.service_ratings.provider', $providerId, absolute: false)));
        }

        return $row;
    }

    private static function notOwn(Provider $provider, User $admin): void
    {
        RatingDesk::belongs($provider->business_id, (string) $admin->getKey()) && throw new RatingException('own_business_admin', [], 'note');
    }

    /** @param array<string, mixed> $meta */
    private static function audit(Provider $provider, StandingStep $row, string $what, array $meta): void
    {
        Audit::record('commerce.service.standing.'.$what, $row, summary: __('service_rating.audit.standing_'.$what, ['number' => $provider->number, 'kind' => __('service_rating.standing.kinds.'.$row->kind, [], 'bn')], 'bn'), meta: $meta, business: (string) $provider->business_id);
    }
}
