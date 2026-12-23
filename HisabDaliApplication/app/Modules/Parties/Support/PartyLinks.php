<?php

namespace App\Modules\Parties\Support;

use App\Models\Business;
use App\Models\District;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyLink;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M10.03 Link a party to a platform account (SRS R1 Part 4a M10.03).
 * Added by hand (batch 8). Every step is online and runs in a transaction
 * with the link row locked FOR UPDATE, so an answer and the expiry job
 * never both win (AC-M10.03-05).
 *
 * Business side (core.party.party.link): request, confirm ("হ্যাঁ, ইনিই"),
 * cancel ("না" or withdraw), end, allow_statement on/off.
 * User side (own verified number only, no business key): accept, refuse,
 * end, statement.
 *
 * Privacy (FR-M10.03-02, -04, -10): a request is stored and answered the
 * same way whether or not an account has the number; a refusal is shown
 * to the business as waiting until it runs out, then as "no answer"; the
 * business learns only the account's name at confirmation.
 *
 * STAND-INS: users have no mobile_hash column, so the user's hash is
 * Mobile::hash(users.mobile) of a verified number; parties have no
 * mobile_hash either, so a party's hash is Mobile::hash(parties.mobile).
 * A changed party number (FR-M10.03-07) is caught by expireDue() and when
 * the business opens the party, not by the party form.
 *
 * The number of the account changes (batch 26): the link stays, because the
 * account is the same one, but it is paused at once (paused()): a number may
 * change because the account came into other hands. Nothing is shown until
 * the business says "the same person" (sameUser()) or writes the new number
 * on the party (then both sides name one number again), or ends the link.
 */
final class PartyLinks
{
    /** Statuses that keep a party busy: no second request (FR-M10.03-01). */
    public const OPEN = [PartyLink::PENDING, PartyLink::ACCEPTED, PartyLink::LINKED];

    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('party_links');
    }

    /** The party's lookup hash, or null when it has no usable number (MSG-M10.03-02). */
    public static function partyHash(Party $party): ?string
    {
        $mobile = Mobile::normalize($party->mobile);

        return $mobile === null ? null : Mobile::hash($mobile);
    }

    /** The user's lookup hash, only for a verified number (FR-M10.03-03). */
    public static function userHash(User $user): ?string
    {
        if ($user->mobile_verified_at === null || Mobile::normalize($user->mobile) === null) {
            return null;
        }

        return Mobile::hash((string) $user->mobile);
    }

    /** The newest link row of a party (any status). */
    public static function latest(Party $party): ?PartyLink
    {
        return PartyLink::withoutGlobalScope('business')->where('business_id', $party->business_id)->where('party_id', $party->getKey())
            ->orderByDesc('created_at')->first();
    }

    /**
     * What the business sees (BR-M10.03-01): none, pending (also a refusal
     * before it runs out), accepted, linked or no_answer.
     *
     * @return array{state: string, link: ?PartyLink, user_name: ?string, paused: bool} paused: the number of the account is another one than agreed
     */
    public static function state(Party $party): array
    {
        $link = self::ready() ? self::latest($party) : null;

        if ($link && $link->status === PartyLink::LINKED && self::partyHash($party) !== $link->mobile_hash) {
            self::follow($link, $party) || self::end($link, 'number_changed', null);
            $link = $link->fresh();
        }

        $state = match (true) {
            $link === null => 'none',
            $link->status === PartyLink::LINKED => 'linked',
            $link->status === PartyLink::ACCEPTED && ! $link->isExpiredByTime() => 'accepted',
            in_array($link->status, [PartyLink::PENDING, PartyLink::REFUSED], true) && ! $link->isExpiredByTime() => 'pending',
            in_array($link->status, [PartyLink::PENDING, PartyLink::ACCEPTED, PartyLink::REFUSED, PartyLink::EXPIRED], true) => 'no_answer',
            default => 'none',
        };

        return [
            'state' => $state,
            'link' => $link,
            'user_name' => in_array($state, ['accepted', 'linked'], true) && $link?->user_id ? (string) User::query()->whereKey($link->user_id)->value('name') : null,
            'paused' => $state === 'linked' && self::paused($link),
        ];
    }

    /** A link whose account has another number than the one agreed on: nothing is shown until the business has looked (batch 26). */
    public static function paused(PartyLink $link, ?User $user = null): bool
    {
        $user ??= $link->user;

        return $link->status === PartyLink::LINKED && $user !== null && self::userHash($user) !== ($link->user_hash ?? $link->mobile_hash);
    }

    // ------------------------------------------------------------------ business side

    /** "অনুরোধ পাঠান" (FR-M10.03-01, -02). The answer is the same whether or not an account exists. */
    public static function request(Party $party, bool $allowStatement, ?string $userId): PartyLink
    {
        $business = Business::query()->findOrFail($party->business_id);
        $hash = self::partyHash($party);

        if ($hash === null) {
            throw new PartyLinkException('needs_mobile', ['name' => $party->name]);
        }

        return DB::transaction(function () use ($party, $business, $hash, $allowStatement, $userId) {
            // One request at a time per party; a refusal still counts while it is shown as waiting.
            Party::withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->first();

            $busy = PartyLink::withoutGlobalScope('business')->where('party_id', $party->getKey())
                ->where(fn ($q) => $q->whereIn('status', self::OPEN)
                    ->orWhere(fn ($r) => $r->where('status', PartyLink::REFUSED)->where('expires_at', '>', now())))
                ->exists();

            if ($busy) {
                throw new PartyLinkException('link_pending', [], 'link_pending');
            }

            $dayStart = CarbonImmutable::now('Asia/Dhaka')->startOfDay()->utc();
            $today = PartyLink::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('created_at', '>=', $dayStart)->count();

            if ($today >= (int) PartyLinkSettings::get('requests_per_day')) {
                throw new PartyLinkException('daily_limit', [], 'rate_limited');
            }

            $link = new PartyLink;
            $link->forceFill([
                'business_id' => $business->getKey(),
                'party_id' => $party->getKey(),
                'mobile_hash' => $hash,
                'status' => PartyLink::PENDING,
                'allow_statement' => $allowStatement,
                'expires_at' => now()->addDays((int) PartyLinkSettings::get('request_days')),
                'created_by' => $userId,
            ])->save();

            Audit::record('core.party.link.requested', $link, summary: __('party_links.audit.requested', ['name' => $party->name], 'bn'), business: $business);

            // NTF-23 to the account with this number, if there is one; the business is not told either way.
            $target = self::userByMobile((string) Mobile::normalize($party->mobile));
            if ($target) {
                Notify::send($business, [(string) $target->getKey()], 'party.link_request', [
                    'title_key' => 'party_links.ntf.request_title',
                    'body_key' => 'party_links.ntf.request_body',
                    'business' => $business->name,
                    'district' => self::districtName($business),
                    'party_name' => $party->name,
                    '_dedupe' => ['party_link', (string) $link->getKey()],
                    '_subject_type' => 'party_link',
                    '_subject_id' => (string) $link->getKey(),
                ], route('account.party_links.index', [], false));
            }

            return $link;
        });
    }

    /** "হ্যাঁ, ইনিই" (FR-M10.03-05): linked, and parties.linked_user_id, in one transaction. */
    public static function confirm(PartyLink $link, ?string $userId): PartyLink
    {
        return DB::transaction(function () use ($link, $userId) {
            $row = self::lock($link);

            if ($row->status !== PartyLink::ACCEPTED || $row->isExpiredByTime() || ! $row->user_id || ! $row->party_id) {
                throw new PartyLinkException('invalid_transition', [], 'invalid_transition');
            }

            $other = PartyLink::withoutGlobalScope('business')->where('business_id', $row->business_id)->where('user_id', $row->user_id)
                ->where('status', PartyLink::LINKED)->whereKeyNot($row->getKey())->first();

            if ($other) {
                throw new PartyLinkException('user_already_linked', ['other' => (string) Party::withoutGlobalScope('business')->whereKey($other->party_id)->value('name')]);
            }

            $row->forceFill(['status' => PartyLink::LINKED, 'linked_at' => now()])->save();
            DB::table('parties')->where('id', $row->party_id)->update(['linked_user_id' => $row->user_id]);

            Audit::record('core.party.link.confirmed', $row, summary: __('party_links.audit.confirmed', ['name' => self::partyName($row)], 'bn'), business: $row->business_id);

            return $row;
        });
    }

    /** "The same person": the business knows that this account has a new number; the link shows again (batch 26). */
    public static function sameUser(PartyLink $link, ?string $userId): PartyLink
    {
        return DB::transaction(function () use ($link) {
            $row = self::lock($link);

            if ($row->status !== PartyLink::LINKED || $row->user === null) {
                throw new PartyLinkException('invalid_transition', [], 'invalid_transition');
            }

            $hash = self::userHash($row->user) ?? throw new PartyLinkException('number_unproved', ['party_name' => self::partyName($row)]);
            $row->forceFill(['user_hash' => $hash === $row->mobile_hash ? null : $hash])->save();
            Audit::record('core.party.link.number_seen', $row, summary: __('party_links.audit.number_seen', ['name' => self::partyName($row)], 'bn'), business: $row->business_id);

            return $row;
        });
    }

    /** "না" on an accepted request, or withdraw a waiting one (pending, accepted, or a refusal still shown as waiting). */
    public static function cancel(PartyLink $link, ?string $userId): PartyLink
    {
        return DB::transaction(function () use ($link, $userId) {
            $row = self::lock($link);

            if (! in_array($row->status, [PartyLink::PENDING, PartyLink::ACCEPTED, PartyLink::REFUSED], true)) {
                throw new PartyLinkException('invalid_transition', [], 'invalid_transition');
            }

            // A refusal stays a refusal (the business must not learn it); it only stops counting as waiting.
            $row->forceFill($row->status === PartyLink::REFUSED
                ? ['expires_at' => now()]
                : ['status' => PartyLink::CANCELLED, 'decided_by' => $userId])->save();

            Audit::record('core.party.link.cancelled', $row, summary: __('party_links.audit.cancelled', ['name' => self::partyName($row)], 'bn'), business: $row->business_id);

            return $row;
        });
    }

    /** The switch "হিসাব দেখতে দিন" (any time while waiting or linked). */
    public static function allowStatement(PartyLink $link, bool $allow): PartyLink
    {
        $link->forceFill(['allow_statement' => $allow])->save();
        Audit::record('core.party.link.statement_switched', $link, summary: $allow ? 'on' : 'off', business: $link->business_id);

        return $link;
    }

    /**
     * End a link (FR-M10.03-07): by the business, the user or the system
     * (number_changed, party_erased, account_deleted).
     */
    public static function end(PartyLink $link, string $reason, ?string $userId): PartyLink
    {
        return DB::transaction(function () use ($link, $reason, $userId) {
            $row = self::lock($link);

            if ($row->status !== PartyLink::LINKED) {
                throw new PartyLinkException('invalid_transition', [], 'invalid_transition');
            }

            $row->forceFill(['status' => PartyLink::ENDED, 'user_hash' => null, 'ended_at' => now(), 'end_reason' => mb_substr($reason, 0, 40), 'decided_by' => $userId])->save();

            if ($row->party_id) {
                DB::table('parties')->where('id', $row->party_id)->where('linked_user_id', $row->user_id)->update(['linked_user_id' => null]);
            }

            Audit::record('core.party.link.ended', $row, summary: __('party_links.audit.ended', ['name' => self::partyName($row), 'reason' => $reason], 'bn'),
                meta: ['reason' => $reason], business: $row->business_id);

            return $row;
        });
    }

    // ------------------------------------------------------------------ user side

    /**
     * The person's own requests and links (FR-M10.03-03): waiting ones for
     * their verified number, accepted ones waiting for the business, and
     * links. Newest first.
     *
     * @return array{requests: Collection, waiting: Collection, linked: Collection}
     */
    public static function forUser(User $user): array
    {
        $hash = self::userHash($user);
        $limit = (int) PartyLinkSettings::get('user_page_size');
        $base = fn () => PartyLink::withoutGlobalScope('business')->with(['business:id,name,district,status', 'party:id,name']);

        return [
            'requests' => $hash === null ? collect() : $base()->where('mobile_hash', $hash)->where('status', PartyLink::PENDING)
                ->where('expires_at', '>', now())->whereNotNull('party_id')->orderByDesc('created_at')->limit($limit)->get(),
            'waiting' => $base()->where('user_id', $user->getKey())->where('status', PartyLink::ACCEPTED)->where('expires_at', '>', now())
                ->orderByDesc('decided_at')->limit($limit)->get(),
            'linked' => $base()->where('user_id', $user->getKey())->where('status', PartyLink::LINKED)->orderByDesc('linked_at')->limit($limit)->get(),
        ];
    }

    /** "রাজি" (FR-M10.03-04): accepted, user_id, decided_at; NTF-23 to the requester. */
    public static function accept(PartyLink $link, User $user): PartyLink
    {
        return DB::transaction(function () use ($link, $user) {
            $row = self::lock($link);
            self::assertMine($row, $user);

            $row->forceFill(['status' => PartyLink::ACCEPTED, 'user_id' => $user->getKey(), 'decided_at' => now()])->save();

            $business = Business::query()->find($row->business_id);
            Audit::record('core.party.link.accepted', $row, summary: __('party_links.audit.accepted', ['name' => self::partyName($row)], 'bn'), business: $business ?? false, actor: $user);

            if ($business && $row->created_by) {
                Notify::send($business, [(string) $row->created_by], 'party.link_accepted', [
                    'title_key' => 'party_links.ntf.accepted_title',
                    'body_key' => 'party_links.ntf.accepted_body',
                    'party_name' => self::partyName($row),
                    '_dedupe' => ['party_link_accepted', (string) $row->getKey()],
                    '_subject_type' => 'party_link',
                    '_subject_id' => (string) $row->getKey(),
                ], \App\Modules\DriverLedger\Support\DriverViews::pageOf($row) ?? ($row->party_id && \Illuminate\Support\Facades\Route::has('panel.parties.show') ? route('panel.parties.show', $row->party_id, false) : null));
            }

            return $row;
        });
    }

    /** "রাজি নই": refused; nothing is raised and the business keeps seeing "waiting" (FR-M10.03-04). */
    public static function refuse(PartyLink $link, User $user): PartyLink
    {
        return DB::transaction(function () use ($link, $user) {
            $row = self::lock($link);
            self::assertMine($row, $user);

            $row->forceFill(['status' => PartyLink::REFUSED, 'decided_at' => now()])->save();

            // Written in the business log, but the business is never shown refusals (FR-M10.03-04).
            Audit::record('core.party.link.refused', $row, summary: 'refused', business: $row->business_id, actor: $user);

            return $row;
        });
    }

    /** The user ends one of their links. */
    public static function endByUser(PartyLink $link, User $user): PartyLink
    {
        if ((string) $link->user_id !== (string) $user->getKey()) {
            throw new PartyLinkException('invalid_transition', [], 'not_found');
        }

        return self::end($link, 'user', (string) $user->getKey());
    }

    /**
     * The linked person's view of their account with the business
     * (FR-M10.03-08): only the party's lines on statement_codes, no notes,
     * only while linked, allowed and the business active (MSG-M10.03-12).
     * Positive = the person owes the business ("আপনার দেনা").
     *
     * @return array{business: Business, opening: int, net: int, rows: list<array{date: string, number: ?string, description: ?string, debit: int, credit: int, running: int}>, from: string, to: string}
     */
    public static function statement(PartyLink $link, User $user, ?string $from = null, ?string $to = null): array
    {
        if ((string) $link->user_id !== (string) $user->getKey()) {
            throw new PartyLinkException('invalid_transition', [], 'not_found');
        }

        $business = Business::query()->find($link->business_id);

        if (self::paused($link, $user)) {
            throw new PartyLinkException('number_paused', ['business' => $business?->name ?? '']);
        }

        if ($link->status !== PartyLink::LINKED || ! $link->allow_statement || ! $business || $business->status !== 'active' || ! $link->party_id) {
            throw new PartyLinkException('statement_off', ['business' => $business?->name ?? '']);
        }

        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $to = self::day($to) ?? $today;
        $from = self::day($from) ?? CarbonImmutable::parse($to)->subDays((int) PartyLinkSettings::get('statement_days'))->toDateString();
        $codes = array_map('strval', (array) PartyLinkSettings::get('statement_codes'));

        $base = fn () => DB::table('ledger_lines as l')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $business->getKey())
            ->where('l.party_id', $link->party_id)
            ->whereIn('a.code', $codes);

        $opening = (int) (clone $base())->where('l.entry_date', '<', $from)->selectRaw('COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS n')->value('n');

        $lines = $base()->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->whereBetween('l.entry_date', [$from, $to])
            ->orderBy('l.entry_date')->orderBy('e.posted_at')->orderBy('l.line_no')
            ->limit((int) PartyLinkSettings::get('statement_rows'))
            ->get(['l.entry_date', 'v.number', 'v.voucher_type', 'e.entry_kind', 'l.debit', 'l.credit']);

        $running = $opening;
        $rows = [];
        foreach ($lines as $l) {
            $running += (int) $l->debit - (int) $l->credit;
            $rows[] = [
                'date' => (string) $l->entry_date,
                'number' => $l->number,
                // The kind of paper only; voucher notes are never shown (FR-M10.03-08).
                'description' => $l->voucher_type ? (string) __('party_links.paper.'.($l->entry_kind === 'reversal' ? 'reversal' : 'entry'), ['type' => \App\Modules\Vouchers\Support\Vouchers::label((string) $l->voucher_type)]) : null,
                'debit' => (int) $l->debit,
                'credit' => (int) $l->credit,
                'running' => $running,
            ];
        }

        $link->forceFill(['statement_viewed_at' => now()])->save();
        Audit::record('core.party.link.statement_viewed', $link, summary: $from.' – '.$to, meta: ['from' => $from, 'to' => $to], business: $business, actor: $user);

        return ['business' => $business, 'opening' => $opening, 'net' => $running, 'rows' => $rows, 'from' => $from, 'to' => $to];
    }

    // ------------------------------------------------------------------ system

    /**
     * The daily job (FR-M10.03-06, 01:00 Asia/Dhaka): pending and accepted
     * requests past expires_at become expired; links whose party was
     * deleted or whose number changed are ended (FR-M10.03-07); a business
     * whose linked person has a new number is told, once for each number.
     *
     * @return array{expired: int, ended: int}
     */
    public static function expireDue(): array
    {
        if (! self::ready()) {
            return ['expired' => 0, 'ended' => 0];
        }

        $expired = 0;
        PartyLink::withoutGlobalScope('business')->whereIn('status', [PartyLink::PENDING, PartyLink::ACCEPTED])->where('expires_at', '<=', now())
            ->orderBy('expires_at')->chunkById(200, function ($rows) use (&$expired) {
                foreach ($rows as $link) {
                    DB::transaction(function () use ($link, &$expired) {
                        $row = PartyLink::withoutGlobalScope('business')->whereKey($link->getKey())->lockForUpdate()->first();
                        if ($row && in_array($row->status, [PartyLink::PENDING, PartyLink::ACCEPTED], true) && $row->isExpiredByTime()) {
                            $row->forceFill(['status' => PartyLink::EXPIRED])->save();
                            Audit::record('core.party.link.expired', $row, summary: 'expired', business: $row->business_id, actorType: 'system');
                            $expired++;
                        }
                    });
                }
            });

        $ended = 0;
        PartyLink::withoutGlobalScope('business')->where('status', PartyLink::LINKED)->with(['user', 'business'])->orderBy('id')
            ->chunkById(200, function ($rows) use (&$ended) {
                foreach ($rows as $link) {
                    $party = $link->party_id ? Party::withoutGlobalScope('business')->find($link->party_id) : null;
                    $reason = match (true) {
                        $party === null => 'party_erased',
                        self::partyHash($party) !== $link->mobile_hash && ! self::follow($link, $party) => 'number_changed',
                        $link->user_id === null => 'account_deleted',
                        default => null,
                    };
                    if ($reason !== null) {
                        self::end($link, $reason, null);
                        $ended++;
                    } elseif (self::paused($link)) {
                        self::tellNumber($link, $party);
                    }
                }
            });

        return ['expired' => $expired, 'ended' => $ended];
    }

    /** The number of an account changed: the businesses it is linked to are asked to look (after the change is written). */
    public static function numberChanged(User $user): void
    {
        if (! self::ready()) {
            return;
        }

        PartyLink::withoutGlobalScope('business')->where('user_id', $user->getKey())->where('status', PartyLink::LINKED)->with(['party', 'business'])->get()
            ->filter(fn (PartyLink $link) => $link->party !== null && self::paused($link, $user))
            ->each(fn (PartyLink $link) => self::tellNumber($link->setRelation('user', $user), $link->party));
    }

    // ------------------------------------------------------------------ helpers

    /** The party has a new number and it is the proved number of the linked account: one person, one number, so the link goes on (batch 26; DriverViews asks too, batch 27). */
    public static function follow(PartyLink $link, Party $party): bool
    {
        $hash = self::partyHash($party);

        if ($hash === null || $link->user === null || self::userHash($link->user) !== $hash) {
            return false;
        }

        $link->forceFill(['mobile_hash' => $hash, 'user_hash' => null])->save();
        Audit::record('core.party.link.number_seen', $link, summary: __('party_links.audit.number_seen', ['name' => $party->name], 'bn'), business: $link->business_id);

        return true;
    }

    /** In the app, once for each new number, to those who may link; no number in the text. */
    private static function tellNumber(PartyLink $link, Party $party): void
    {
        if ($link->business === null) {
            return;
        }

        Notify::send($link->business, null, 'party.link_number', [
            'title_key' => 'party_links.ntf.number_title',
            'body_key' => 'party_links.ntf.number_body',
            'party_name' => $party->name,
            '_dedupe' => $link->getKey().':'.substr((string) ($link->user ? self::userHash($link->user) : ''), 0, 8),
            '_subject_type' => 'party_link',
            '_subject_id' => (string) $link->getKey(),
        ], route('panel.parties.show', $party, false));
    }

    public static function districtName(Business $business): string
    {
        $district = class_exists(District::class) && method_exists(District::class, 'byKey') ? District::byKey($business->district) : null;

        return $district ? (app()->getLocale() === 'en' ? (string) $district->name_en : (string) $district->name_bn) : (string) $business->district;
    }

    /** The active account with this verified number; users.mobile is kept normalised (+8801…), so this equals a hash match. */
    private static function userByMobile(string $mobile): ?User
    {
        $user = User::query()->where('mobile', $mobile)->whereNotNull('mobile_verified_at')->where('status', 'active')->first();

        return $user && self::userHash($user) !== null ? $user : null;
    }

    private static function lock(PartyLink $link): PartyLink
    {
        $row = PartyLink::withoutGlobalScope('business')->whereKey($link->getKey())->lockForUpdate()->first();

        if (! $row) {
            throw new PartyLinkException('invalid_transition', [], 'not_found');
        }

        return $row;
    }

    /** A request on the user's own verified number, still waiting and not run out. */
    private static function assertMine(PartyLink $row, User $user): void
    {
        $hash = self::userHash($user);

        if ($hash === null || ! hash_equals($row->mobile_hash, $hash)) {
            throw new PartyLinkException('invalid_transition', [], 'not_found');
        }

        if ($row->status !== PartyLink::PENDING || $row->isExpiredByTime() || ! $row->party_id) {
            throw new PartyLinkException('invalid_transition', [], 'invalid_transition');
        }
    }

    private static function partyName(PartyLink $link): string
    {
        return (string) ($link->party_id ? Party::withoutGlobalScope('business')->whereKey($link->party_id)->value('name') : '');
    }

    private static function day(?string $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
