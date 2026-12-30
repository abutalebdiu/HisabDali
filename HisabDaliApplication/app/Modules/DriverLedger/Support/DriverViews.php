<?php

namespace App\Modules\DriverLedger\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\DriverLedger\Models\DriverNote;
use App\Modules\DriverLedger\Models\DriverView;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyLink;
use App\Modules\Parties\Support\PartyLinkException;
use App\Modules\Parties\Support\PartyLinks;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M38.06 The only writer of driver_views: a driver sees the own account.
 *
 *     business opens ─▶ the person at that number agrees ─▶ business sees the
 *     name of the account and says "yes, that is him" ─▶ open
 *
 *  - Who is who is the party link (M10.03): asked for here when there is
 *    none, used when there is one. A wrong number therefore shows nobody
 *    anything, and the business does not learn that somebody said no.
 *  - Off for every driver until the business opens it.
 *  - Every look asks blocker() again: closed by the business, the driver
 *    left, the mobile of the driver or of the account is another one, the
 *    link ended, the module off, the business closed: nothing is shown from
 *    that moment, whether or not the row is closed already (check(), run()).
 *  - The account has another number than agreed (batch 27, as party links
 *    since batch 26): nothing is shown, but the view stands, paused, until
 *    the business says "the same person" or closes it. Another number of the
 *    driver ends it, unless it is the proved one of the very same account.
 *  - What ended does not come back by itself.
 *  - No SMS.
 *
 * Locks the row of the driver first, then the view, then the link.
 * Added by hand (batch 24).
 */
final class DriverViews
{
    /** What the pages of the business say. */
    public const STATES = ['off', 'waiting', 'confirm', 'open', 'paused'];

    // ------------------------------------------------------------------ business side

    /** @return array{state: string, view: ?DriverView, name: ?string, last: ?DriverView} name = of the account that agreed; last = the last one that ended */
    public static function of(Driver $driver): array
    {
        self::check((string) $driver->getKey());
        $rows = DriverView::query()->withoutGlobalScope('business')->where('driver_id', $driver->getKey())->with(['link.user'])->orderByDesc('created_at')->orderByDesc('id')->limit(2)->get();
        $view = $rows->first(fn (DriverView $v) => ! $v->isClosed());
        $state = match (true) {
            $view === null => 'off',
            $view->link !== null && PartyLinks::paused($view->link) => 'paused',
            $view->link?->status === PartyLink::LINKED => 'open',
            $view->link?->status === PartyLink::ACCEPTED => 'confirm',
            // A no is shown as waiting, as party links do.
            default => 'waiting',
        };

        return ['state' => $state, 'view' => $view, 'name' => in_array($state, ['confirm', 'open', 'paused'], true) ? $view->link->user?->name : null, 'last' => $rows->first(fn (DriverView $v) => $v->isClosed())];
    }

    /** States of many drivers at once, for a list; only of those with a view that stands. @param list<string> $driverIds @return array<string, string> driver id => state */
    public static function states(string $businessId, array $driverIds): array
    {
        return $driverIds === [] ? [] : DriverView::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('driver_id', $driverIds)->standing()->with('link.user')->get()
            ->mapWithKeys(fn (DriverView $v) => [(string) $v->driver_id => match ($v->link?->status) {
                PartyLink::LINKED => PartyLinks::paused($v->link) ? 'paused' : 'open', PartyLink::ACCEPTED => 'confirm', default => 'waiting'
            }])->all();
    }

    /** @throws DriverLedgerException|PartyLinkException */
    public static function open(Driver $driver, string $userId): DriverView
    {
        return self::locked((string) $driver->getKey(), function (Driver $row) use ($userId) {
            $have = self::standing((string) $row->getKey());

            if ($have !== null) {
                return $have;
            }

            if ($row->isLeft()) {
                throw new DriverLedgerException('left', ['name' => $row->displayName()]);
            }

            if (Mobile::normalize($row->party?->mobile) === null || $row->party->isArchived()) {
                throw new DriverLedgerException('mobile', ['name' => $row->displayName()]);
            }

            $before = DriverView::query()->withoutGlobalScope('business')->where('driver_id', $row->getKey())->where('created_at', '>=', now()->subDays((int) LedgerSettings::get('opens_days')))->count();

            if ($before >= (int) LedgerSettings::get('opens')) {
                throw new DriverLedgerException('often', ['count' => Display::number((int) LedgerSettings::get('opens')), 'days' => Display::number((int) LedgerSettings::get('opens_days'))]);
            }

            [$link, $made] = self::linkFor($row->party, $userId);
            $view = new DriverView;
            $view->forceFill(['business_id' => $row->business_id, 'driver_id' => $row->getKey(), 'party_id' => $row->party_id, 'party_link_id' => $link->getKey(), 'made_link' => $made, 'opened_by' => $userId])->save();
            $view->setRelation('party', $row->party)->setRelation('driver', $row)->setRelation('link', $link);
            Audit::record('transport.driver_view.opened', $view, summary: __('driver_ledger.audit.opened', ['name' => $row->displayName()], 'bn'), business: (string) $row->business_id);

            // The two know each other already.
            if ($link->status === PartyLink::LINKED && ! PartyLinks::paused($link)) {
                self::tell($view, (string) $link->user_id, 'opened');
            }

            return $view;
        });
    }

    /** "Yes, that is him": the business has seen the name of the account. @throws DriverLedgerException|PartyLinkException */
    public static function confirm(Driver $driver, string $viewId, string $userId): DriverView
    {
        return self::locked((string) $driver->getKey(), function (Driver $row) use ($viewId, $userId) {
            $view = self::standing((string) $row->getKey());

            // Another opening than the one on the page, or nothing to say yes to.
            if ($view === null || (string) $view->getKey() !== $viewId || $view->link === null || $view->link->status !== PartyLink::ACCEPTED || $row->isLeft()) {
                throw new DriverLedgerException('changed');
            }

            PartyLinks::confirm($view->link, $userId);
            $view->unsetRelation('link');
            Audit::record('transport.driver_view.confirmed', $view, summary: __('driver_ledger.audit.confirmed', ['name' => $row->displayName()], 'bn'), business: (string) $row->business_id);
            self::tell($view, (string) $view->link->user_id, 'opened');

            return $view;
        });
    }

    /** "The same person": the account of this driver has a new number and the business has asked him (batch 27). @throws DriverLedgerException|PartyLinkException */
    public static function samePerson(Driver $driver, string $viewId, string $userId): DriverView
    {
        return self::locked((string) $driver->getKey(), function (Driver $row) use ($viewId, $userId) {
            $view = self::standing((string) $row->getKey());

            if ($view === null || (string) $view->getKey() !== $viewId || $view->link === null || ! PartyLinks::paused($view->link) || $row->isLeft()) {
                throw new DriverLedgerException('changed');
            }

            PartyLinks::sameUser($view->link, $userId);

            return $view->unsetRelation('link');
        });
    }

    /** Ends it at once. $why: business, not_him. */
    public static function close(Driver $driver, string $why, string $userId): void
    {
        self::locked((string) $driver->getKey(), function (Driver $row) use ($why, $userId) {
            $view = self::standing((string) $row->getKey());
            $view === null || self::end($view, $why, $userId);
        });
    }

    // ------------------------------------------------------------------ the driver's side

    /** What this person may see now. @return Collection<int, DriverView> with business, driver and party */
    public static function live(User $user): Collection
    {
        return self::ofLinks(fn ($q) => $q->where('user_id', $user->getKey())->where('status', PartyLink::LINKED))->filter(fn (DriverView $v) => self::blocker($v, $user) === null)->values();
    }

    /** Those that wait until the business has looked at the new number of this account. @return Collection<int, DriverView> */
    public static function pausedFor(User $user): Collection
    {
        return self::ofLinks(fn ($q) => $q->where('user_id', $user->getKey())->where('status', PartyLink::LINKED))->filter(fn (DriverView $v) => self::blocker($v, $user) === 'paused')->values();
    }

    /** One of them, or null: also for another person's, another business's, and one that ended. */
    public static function find(User $user, string $viewId): ?DriverView
    {
        return Str::isUuid($viewId) ? self::live($user)->first(fn (DriverView $v) => (string) $v->getKey() === $viewId) : null;
    }

    /**
     * What waits for this person's yes, and what for the business's.
     *
     * @return array{asks: Collection<int, DriverView>, waiting: Collection<int, DriverView>}
     */
    public static function waiting(User $user): array
    {
        $hash = PartyLinks::userHash($user);

        if ($hash === null) {
            return ['asks' => collect(), 'waiting' => collect()];
        }

        $rows = self::ofLinks(fn ($q) => $q->where('mobile_hash', $hash)->whereIn('status', [PartyLink::PENDING, PartyLink::ACCEPTED])->where('expires_at', '>', now()))
            ->filter(fn (DriverView $v) => ! $v->driver->isLeft() && self::works($v->business) && PartyLinks::partyHash($v->party) === $hash);

        return [
            'asks' => $rows->filter(fn (DriverView $v) => $v->link->status === PartyLink::PENDING)->values(),
            'waiting' => $rows->filter(fn (DriverView $v) => $v->link->status === PartyLink::ACCEPTED && (string) $v->link->user_id === (string) $user->getKey())->values(),
        ];
    }

    /** Yes or no to a business that asks. @throws DriverLedgerException|PartyLinkException */
    public static function answer(User $user, string $viewId, bool $yes): void
    {
        $view = self::waiting($user)['asks']->first(fn (DriverView $v) => (string) $v->getKey() === $viewId) ?? throw new DriverLedgerException('changed');
        $yes ? PartyLinks::accept($view->link, $user) : PartyLinks::refuse($view->link, $user);
    }

    /** The driver does not want it any more. */
    public static function endByDriver(DriverView $view, User $user): void
    {
        self::locked((string) $view->driver_id, function () use ($view, $user) {
            $row = self::standing((string) $view->driver_id);

            if ($row !== null && $row->is($view)) {
                self::end($row, 'driver', (string) $user->getKey());
            }
        });
    }

    /** The account that sees the book of this driver now, for a notice to him; null when there is none. */
    public static function userOf(string $businessId, string $partyId): ?string
    {
        $view = DriverView::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->standing()->with(['business', 'driver.party', 'party', 'link.user'])->first();
        $user = $view?->link?->user;

        return $user !== null && self::blocker($view, $user) === null ? (string) $user->getKey() : null;
    }

    /** Where the business says yes to an agreement that came from here (without the host), or null for any other link. */
    public static function pageOf(PartyLink $link): ?string
    {
        $driver = DriverView::query()->withoutGlobalScope('business')->where('party_link_id', $link->getKey())->standing()->value('driver_id');

        return $driver === null ? null : route('panel.driver_ledger.show', $driver, false).'#own';
    }

    // ------------------------------------------------------------------ the one rule

    /**
     * Why this view shows nothing to this person, or null when it does.
     *
     * @return ?string closed, gone, left, ended, number, paused, off (off comes back when the module does, paused when the business says so)
     */
    public static function blocker(DriverView $view, User $user): ?string
    {
        $link = $view->link;

        return match (true) {
            $view->isClosed() => 'closed',
            $view->driver === null || $view->party === null || $view->party->isArchived() || (string) $view->driver->party_id !== (string) $view->party_id || $view->business === null || $view->business->status === 'closed' => 'gone',
            $view->driver->isLeft() => 'left',
            $link === null || $link->status !== PartyLink::LINKED || (string) $link->user_id !== (string) $user->getKey() || (string) $link->party_id !== (string) $view->party_id || (string) $link->business_id !== (string) $view->business_id => 'ended',
            // The driver's number has to be the one the two agreed on; the account's a proved one that the business has seen.
            PartyLinks::partyHash($view->party) !== $link->mobile_hash => 'number',
            PartyLinks::paused($link, $user) => 'paused',
            $user->status !== 'active' || ! self::works($view->business) => 'off',
            default => null,
        };
    }

    /** Closes the view of a driver whose reason to be is over: after the driver leaves or has another number, on every page of his in the panel, at night. @return bool it was closed */
    public static function check(string $driverId): bool
    {
        // Nothing to lock for most drivers.
        if (! DriverView::query()->withoutGlobalScope('business')->where('driver_id', $driverId)->standing()->exists()) {
            return false;
        }

        return self::locked($driverId, function (Driver $row) {
            $view = self::standing((string) $row->getKey());

            // The new number of the driver is the proved one of the same account: the link goes on with it.
            if ($view?->link?->status === PartyLink::LINKED && $view->party !== null && PartyLinks::partyHash($view->party) !== $view->link->mobile_hash) {
                PartyLinks::follow($view->link, $view->party);
            }

            $why = $view === null ? null : self::over($view->setRelation('driver', $row));
            $why === null || self::end($view, $why, null);

            return $why !== null;
        });
    }

    /** At night: what is over is closed, and what ended long ago goes with its notes. @return array{closed: int, deleted: int} */
    public static function run(): array
    {
        $closed = 0;

        foreach (DriverView::query()->withoutGlobalScope('business')->standing()->select(['id', 'driver_id'])->lazyById(200) as $view) {
            try {
                $closed += self::check((string) $view->driver_id) ? 1 : 0;
            } catch (\Throwable $e) {
                // One that cannot be closed must not keep the others open.
                report($e);
            }
        }

        $before = \App\Support\Privacy\Retention::before('messages', now()->subMonths((int) LedgerSettings::get('keep_months')));
        $deleted = \App\Support\Privacy\Retention::free(DriverView::query()->withoutGlobalScope('business'), 'messages', 'business_id')->where('closed_at', '<', $before)->delete()
            + \App\Support\Privacy\Retention::free(DriverNote::query()->withoutGlobalScope('business'), 'messages', 'business_id', ['user_id'])->where('state', DriverNote::CLOSED)->where('closed_at', '<', $before)->delete();

        return ['closed' => $closed, 'deleted' => $deleted];
    }

    /** An account is deleted: what it could see ends, its words go, and so do the views of a business that closed with its owner. */
    public static function forget(string $userId): void
    {
        DriverNote::query()->withoutGlobalScope('business')->where('user_id', $userId)->delete();
        $links = PartyLink::query()->withoutGlobalScope('business')->where('user_id', $userId)->select('id');
        $shut = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');

        DriverView::query()->withoutGlobalScope('business')->standing()->where(fn ($q) => $q->whereIn('party_link_id', $links)->orWhereIn('business_id', $shut))->get()
            ->each(fn (DriverView $v) => self::end($v, 'gone', null, false));
    }

    // ------------------------------------------------------------------ helpers

    /** Why a view that stands has to be closed for good; a link still waiting is no reason. */
    private static function over(DriverView $view): ?string
    {
        $link = $view->link;

        if ($link !== null && $link->status === PartyLink::LINKED) {
            $why = $link->user === null ? 'gone' : self::blocker($view, $link->user);

            return in_array($why, ['off', 'paused'], true) ? null : $why;
        }

        return match (true) {
            $view->driver->isLeft() => 'left',
            $view->party === null || $view->party->isArchived() || $view->business?->status === 'closed' => 'gone',
            $link === null || in_array($link->status, [PartyLink::ENDED, PartyLink::CANCELLED], true) => 'ended',
            PartyLinks::partyHash($view->party) !== $link->mobile_hash => 'number',
            // Also for a no: the business reads "no answer" when the time is over.
            $link->isExpiredByTime() || $link->status === PartyLink::EXPIRED => 'no_answer',
            default => null,
        };
    }

    private static function end(DriverView $view, string $why, ?string $userId, bool $tell = true): void
    {
        $link = $view->link()->first();
        $linked = $link?->status === PartyLink::LINKED;
        $known = $linked && ! PartyLinks::paused($link);
        $view->forceFill(['closed_at' => now(), 'closed_by' => $userId, 'closed_why' => $why])->save();

        // The link was only for this, unless the business has let him see the ordinary account since.
        if ($link !== null && $view->made_link) {
            if ($linked && ! $link->allow_statement) {
                PartyLinks::end($link, match ($why) {
                    'number' => 'number_changed', 'driver' => 'user', 'gone' => 'account_deleted', default => 'business'
                }, $userId);
            } elseif (in_array($link->status, [PartyLink::PENDING, PartyLink::ACCEPTED, PartyLink::REFUSED], true)) {
                PartyLinks::cancel($link, $userId);
            }
        }

        Audit::record('transport.driver_view.closed', $view, summary: __('driver_ledger.audit.closed', ['name' => $view->party?->name, 'why' => __('driver_ledger.why.'.$why, [], 'bn')], 'bn'), meta: ['why' => $why], business: (string) $view->business_id, actorType: $userId === null ? 'system' : null);

        // Only somebody who saw it hears that it ended; never at a number that is another one now.
        if ($tell && $known && in_array($why, ['business', 'left'], true)) {
            self::tell($view, (string) $link->user_id, 'closed');
        }
    }

    private static function tell(DriverView $view, string $userId, string $what): void
    {
        $what === 'opened' && $view->forceFill(['told_at' => now()])->save();
        LedgerNotices::driver($view, $userId, $what, $what.':'.$view->getKey());
    }

    /** The link there is, or a new request. @return array{0: PartyLink, 1: bool} */
    private static function linkFor(Party $party, string $userId): array
    {
        // Ends a link of another number of the party by itself.
        ['state' => $state, 'link' => $link] = PartyLinks::state($party);

        // One whose account has a new number stays, paused, until the business has looked.
        if ($state === 'linked' && $link->user === null) {
            PartyLinks::end($link, 'account_deleted', null);
            $state = 'none';
        }

        // One asked for at another number of this driver is of no use.
        if (in_array($state, ['pending', 'accepted'], true) && $link->mobile_hash !== PartyLinks::partyHash($party)) {
            PartyLinks::cancel($link, $userId);
            $state = 'none';
        }

        return in_array($state, ['linked', 'accepted', 'pending'], true) ? [$link, false] : [PartyLinks::request($party, false, $userId), true];
    }

    /** @param callable(Builder): mixed $which @return Collection<int, DriverView> */
    private static function ofLinks(callable $which): Collection
    {
        $links = PartyLink::query()->withoutGlobalScope('business');
        $which($links);

        return DriverView::query()->withoutGlobalScope('business')->standing()->whereIn('party_link_id', $links->select('id'))->with(['business', 'driver.party', 'party', 'link.user'])->orderBy('created_at')->get()
            ->filter(fn (DriverView $v) => $v->business !== null && $v->driver !== null && $v->party !== null && $v->link !== null)->values();
    }

    private static function standing(string $driverId): ?DriverView
    {
        return DriverView::query()->withoutGlobalScope('business')->where('driver_id', $driverId)->standing()->with(['business', 'party', 'link.user'])->lockForUpdate()->first();
    }

    /** The business works and has the daily deposit on. */
    private static function works(Business $business): bool
    {
        return $business->status === 'active' && ModuleSwitch::on($business, 'M38');
    }

    private static function locked(string $driverId, Closure $do): mixed
    {
        return DB::transaction(function () use ($driverId, $do) {
            $row = Driver::query()->withoutGlobalScope('business')->whereKey($driverId)->with('party')->lockForUpdate()->firstOrFail();

            return $do($row);
        });
    }
}
