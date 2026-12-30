<?php

namespace App\Modules\IdentityChecks\Support;

use App\Models\User;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\IdentityChecks\Models\IdentityPaper;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Security\SensitiveData;
use App\Support\Security\SensitiveFields;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M80.13 The verified mark: the only place that writes identity_checks and
 * their pictures.
 *
 *  - A person with a proved mobile, 18 or older, sends name, NID number,
 *    birth date and three pictures; so many tries in 30 days.
 *  - An admin who looks at the pictures types the number that stands on the
 *    NID; only when it is the same one the mark can be given. So a number is
 *    never shown, and nobody gets a mark on a made-up one. Nobody decides on
 *    their own check.
 *  - One NID, one person: a number that has the mark on another account is
 *    turned down at once, and the admins see it. An old NID of 13 digits and
 *    its form with the year of birth in front (17) are the same one; that a
 *    new card (10) belongs to the same person cannot be seen from the number.
 *  - What is not needed any more goes: after a yes the pictures and the birth
 *    date (name and number stay encrypted as long as the mark stands), after
 *    a no or the end of a mark everything but state, dates and reason.
 *  - A changed name or mobile of the account ends nothing; the admin sees it.
 *
 * Locks: the person's row, then the number (advisory), then the check.
 * Added by hand (batch 22).
 */
final class IdentityChecks
{
    /** The one that waits or has the mark. */
    public static function open(User|string $user): ?IdentityCheck
    {
        return IdentityCheck::query()->open()->where('user_id', $user instanceof User ? $user->getKey() : $user)->first();
    }

    /** What the person sees now: the open one, else the last. */
    public static function latest(User $user): ?IdentityCheck
    {
        return self::open($user) ?? IdentityCheck::query()->where('user_id', $user->getKey())->orderByDesc('sent_at')->orderByDesc('number')->first();
    }

    /** For the link on the account page: none, waiting, verified, refused or ended. */
    public static function stateOf(User $user): string
    {
        return self::latest($user)?->state ?? 'none';
    }

    /** Why this person cannot send now; null when they can. */
    public static function whyNot(User $user): ?IdentityException
    {
        if (self::open($user) !== null) {
            return new IdentityException('already');
        }

        if (! IdentitySettings::get('open')) {
            return new IdentityException('off');
        }

        if ($user->mobile_verified_at === null) {
            return new IdentityException('mobile');
        }

        $tries = IdentityCheck::query()->where('user_id', $user->getKey())->where('sent_at', '>', now()->subDays((int) IdentitySettings::get('try_days')))->orderByDesc('sent_at')->limit((int) IdentitySettings::get('tries'))->pluck('sent_at');

        if ($tries->count() < (int) IdentitySettings::get('tries')) {
            return null;
        }

        $again = Carbon::parse($tries->last())->addDays((int) IdentitySettings::get('try_days'))->timezone('Asia/Dhaka')->addDay();

        return new IdentityException('tries', ['count' => Display::number((int) IdentitySettings::get('tries')), 'date' => (string) Display::date($again)]);
    }

    /**
     * A check that waits; or, when the NID has the mark on another account, one
     * that is refused already (reason nid_used) and holds no pictures.
     *
     * @param  array{name: string, nid: string, birth_date: string}  $data
     * @param  array<string, UploadedFile>  $files  by kind, all three
     *
     * @throws IdentityException
     */
    public static function send(User $user, array $data, array $files): IdentityCheck
    {
        if (($why = self::whyNot($user)) !== null) {
            throw $why;
        }

        self::mustBeOldEnough($data['birth_date']);
        $ready = [];

        // Drawing takes a moment; nobody waits behind a lock for it.
        foreach (IdentityPaper::KINDS as $kind) {
            $ready[$kind] = IdentityPapers::prepare($files[$kind] ?? throw new IdentityException('missing', ['paper' => (string) __('identity_checks.papers.'.$kind)], 'papers.'.$kind), $kind);
        }

        $written = [];

        try {
            return DB::transaction(function () use ($user, $data, $ready, &$written) {
                $person = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

                if (($why = self::whyNot($person)) !== null) {
                    throw $why;
                }

                $key = self::key($data['nid']);
                self::lockNumber($key);
                $used = self::holder($key) !== null;
                $check = new IdentityCheck;
                $check->forceFill([
                    'number' => self::nextNumber(), 'user_id' => $person->getKey(), 'state' => $used ? IdentityCheck::REFUSED : IdentityCheck::WAITING,
                    'name' => $data['name'], 'nid' => $data['nid'], 'nid_key' => $key, 'birth_date' => $used ? null : $data['birth_date'],
                    'account_name' => $person->name, 'account_mobile_last4' => mb_substr((string) $person->mobile, -4),
                    'rules_version' => (string) IdentitySettings::get('rules_version'), 'agreed_at' => now(), 'sent_at' => now(),
                ] + ($used ? ['reason' => 'nid_used', 'decided_at' => now(), 'purge_on' => self::purgeDay('keep_refused_days')] : []))->save();

                foreach ($used ? [] : $ready as $kind => $bytes) {
                    $written[] = IdentityPapers::put($check, $kind, $bytes);
                }

                self::note($check, $used ? 'nid_used' : 'sent', 'core');
                DB::afterCommit(fn () => IdentityNotices::support($check, $used ? 'nid_used' : 'sent'));

                return $check->refresh();
            });
        } catch (Throwable $e) {
            IdentityPapers::remove($written);

            throw $e;
        }
    }

    /** The person takes back what waits, or gives the mark up: everything of theirs goes at once. @throws IdentityException none */
    public static function takeBack(User $user): IdentityCheck
    {
        $check = self::open($user) ?? throw new IdentityException('none');

        return self::under($check, function (IdentityCheck $row) {
            if (! in_array($row->state, [IdentityCheck::WAITING, IdentityCheck::VERIFIED], true)) {
                throw new IdentityException('none');
            }

            $was = $row->state;
            $row->forceFill(['state' => IdentityCheck::ENDED, 'reason' => 'taken_back', 'note' => null, 'ended_at' => now()])->save();
            self::wipe($row);
            self::note($row, 'taken_back', 'core', ['state' => [$was, IdentityCheck::ENDED]]);
        });
    }

    // ------------------------------------------------------ the admin's side

    /**
     * The mark. $nid is what the admin reads on the picture.
     *
     * @throws IdentityException self, state, papers, nid_differs, too_young, nid_used
     */
    public static function verify(IdentityCheck $check, string $nid, string $adminId): IdentityCheck
    {
        try {
            return self::under($check, function (IdentityCheck $row) use ($nid, $adminId) {
                self::mayDecide($row, $adminId, IdentityCheck::WAITING);

                if ($row->papers()->count() < count(IdentityPaper::KINDS)) {
                    throw new IdentityException('papers');
                }

                if ($row->nid_key === null || ! hash_equals($row->nid_key, self::key($nid))) {
                    throw new IdentityException('nid_differs', [], 'nid_no');
                }

                self::mustBeOldEnough((string) $row->birth_date);
                self::lockNumber($row->nid_key);

                if (self::holder($row->nid_key, $row) !== null) {
                    throw new IdentityException('nid_used_admin');
                }

                $row->forceFill(['state' => IdentityCheck::VERIFIED, 'reason' => null, 'note' => null, 'decided_at' => now(), 'decided_by' => $adminId, 'purge_on' => self::purgeDay('keep_verified_days')])->save();
                self::decided($row, 'verified', IdentityCheck::WAITING);
            });
        } catch (UniqueConstraintViolationException) {
            throw new IdentityException('nid_used_admin');
        }
    }

    /** @param string $reason one of IdentityCheck::REFUSE; $note is read by the person @throws IdentityException self, state */
    public static function refuse(IdentityCheck $check, string $reason, ?string $note, string $adminId): IdentityCheck
    {
        return self::under($check, function (IdentityCheck $row) use ($reason, $note, $adminId) {
            self::mayDecide($row, $adminId, IdentityCheck::WAITING);
            $row->forceFill(['state' => IdentityCheck::REFUSED, 'reason' => $reason, 'note' => $note, 'decided_at' => now(), 'decided_by' => $adminId, 'purge_on' => self::purgeDay('keep_refused_days')])->save();
            self::decided($row, 'refused', IdentityCheck::WAITING);
        });
    }

    /** Take a mark away. @param string $reason one of IdentityCheck::END @throws IdentityException self, state */
    public static function end(IdentityCheck $check, string $reason, ?string $note, string $adminId): IdentityCheck
    {
        return self::under($check, function (IdentityCheck $row) use ($reason, $note, $adminId) {
            self::mayDecide($row, $adminId, IdentityCheck::VERIFIED);
            $row->forceFill(['state' => IdentityCheck::ENDED, 'reason' => $reason, 'note' => $note, 'ended_at' => now(), 'decided_by' => $adminId, 'purge_on' => self::purgeDay('keep_refused_days')])->save();
            self::decided($row, 'ended', IdentityCheck::VERIFIED);
        });
    }

    /** Checks of other accounts with the same NID, while their numbers are kept. @return Collection<int, IdentityCheck> */
    public static function sameNid(IdentityCheck $check): Collection
    {
        return $check->nid_key === null ? collect() : IdentityCheck::query()->where('nid_key', $check->nid_key)->where('user_id', '!=', $check->user_id)->with('user')->orderByDesc('sent_at')->limit(20)->get();
    }

    /** What changed on the account since it was sent. @return array{name: bool, mobile: bool} */
    public static function changed(IdentityCheck $check): array
    {
        return ['name' => $check->account_name !== null && $check->account_name !== $check->user?->name, 'mobile' => $check->account_mobile_last4 !== null && $check->account_mobile_last4 !== mb_substr((string) $check->user?->mobile, -4)];
    }

    // -------------------------------------------------------- what goes away

    /** The nightly job. @return int how many were cleaned */
    public static function run(): int
    {
        $done = 0;
        $today = Carbon::now('Asia/Dhaka')->toDateString();

        foreach (\App\Support\Privacy\Retention::free(IdentityCheck::query(), 'mobile_numbers', people: ['user_id'])->whereNotNull('purge_on')->where('purge_on', '<=', $today)->orderBy('purge_on')->limit((int) IdentitySettings::get('batch'))->get() as $check) {
            self::under($check, function (IdentityCheck $row) use ($today, &$done) {
                if ($row->purge_on === null || $row->purge_on->toDateString() > $today) {
                    return;
                }

                if ($row->state === IdentityCheck::VERIFIED) {
                    IdentityPapers::purge($row);
                    $row->forceFill(['birth_date' => null, 'purge_on' => null])->save();
                } else {
                    self::wipe($row);
                }

                self::note($row, 'cleaned', 'core');
                $done++;
            });
        }

        return $done;
    }

    /** The account is deleted. Inside AccountDeletion's transaction. */
    public static function forget(string $userId): void
    {
        foreach (IdentityCheck::query()->where('user_id', $userId)->lockForUpdate()->get() as $row) {
            if (in_array($row->state, [IdentityCheck::WAITING, IdentityCheck::VERIFIED], true)) {
                $row->forceFill(['state' => IdentityCheck::ENDED, 'reason' => 'deleted', 'ended_at' => now()]);
            }

            $row->forceFill(['note' => null])->save();
            self::wipe($row);
        }
    }

    // -------------------------------------------------------------- inside

    private static function mayDecide(IdentityCheck $row, string $adminId, string $from): void
    {
        if ((string) $row->user_id === $adminId) {
            throw new IdentityException('self');
        }

        if ($row->state !== $from) {
            throw new IdentityException('state', ['state' => $row->stateLabel()]);
        }
    }

    private static function mustBeOldEnough(string $birthDate): void
    {
        $least = (int) IdentitySettings::get('min_age');

        if ($birthDate === '' || Carbon::parse($birthDate, 'Asia/Dhaka')->addYears($least)->gt(Carbon::now('Asia/Dhaka'))) {
            throw new IdentityException('too_young', ['age' => Display::number($least)], 'birth_date');
        }
    }

    /** One number for both forms of an old NID. */
    private static function key(string $nid): string
    {
        $digits = (string) SensitiveFields::normalize('nid', $nid);

        return (string) SensitiveData::lookupHash('nid', strlen($digits) === 17 ? substr($digits, 4) : $digits);
    }

    private static function lockNumber(string $key): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['identity_checks.nid.'.$key]);
    }

    /** Who has the mark with this number. */
    private static function holder(string $key, ?IdentityCheck $but = null): ?IdentityCheck
    {
        return IdentityCheck::query()->where('state', IdentityCheck::VERIFIED)->where('nid_key', $key)->when($but !== null, fn ($q) => $q->whereKeyNot($but->getKey()))->first();
    }

    private static function purgeDay(string $key): string
    {
        return Carbon::now('Asia/Dhaka')->addDays((int) IdentitySettings::get($key))->toDateString();
    }

    /** Pictures, name, number, birth date and what the account was: only state, dates and reason stay. */
    private static function wipe(IdentityCheck $row): void
    {
        IdentityPapers::purge($row);
        $row->forceFill(['name' => null, 'nid' => null, 'nid_key' => null, 'birth_date' => null, 'account_name' => null, 'account_mobile_last4' => null, 'purge_on' => null])->save();
    }

    private static function decided(IdentityCheck $row, string $what, string $was): void
    {
        self::note($row, $what, 'admin', ['state' => [$was, $row->state]], array_filter(['reason' => $row->reason]));
        DB::afterCommit(fn () => IdentityNotices::person($row, $what));
    }

    /** @param Closure(IdentityCheck): mixed $do */
    private static function under(IdentityCheck $check, Closure $do): IdentityCheck
    {
        return DB::transaction(function () use ($check, $do) {
            User::query()->whereKey($check->user_id)->lockForUpdate()->first();
            $row = IdentityCheck::query()->whereKey($check->getKey())->lockForUpdate()->firstOrFail();
            $do($row);

            return $row->refresh();
        });
    }

    /** Never a name, a number or a birth date: the change log is no second copy of the NID. @param array<string, array{0: mixed, 1: mixed}> $changes @param array<string, string> $meta */
    private static function note(IdentityCheck $check, string $what, string $side, array $changes = [], array $meta = []): void
    {
        Audit::record($side.'.identity_check.'.$what, $check, summary: __('identity_checks.audit.'.$what, ['number' => $check->number], 'bn'), changes: $changes, meta: $meta, business: false, actorType: $what === 'cleaned' ? 'system' : null);
    }

    /** IC-000001. */
    private static function nextNumber(): string
    {
        $stem = IdentitySettings::get('number_prefix').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('identity_checks.number'))");
        $last = DB::table('identity_checks')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) IdentitySettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
