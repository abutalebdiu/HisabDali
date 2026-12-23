<?php

namespace App\Modules\AdRatings\Support;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Models\AdRatingAsk;
use App\Modules\AdRatings\Models\AdRatingSum;
use App\Modules\AdRatings\Models\AdRatingVersion;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdText;
use App\Modules\ShopChats\Support\ChatException;
use App\Modules\ShopChats\Support\ChatText;
use App\Modules\ShopReviews\Support\Reviews;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * M80.15 Opinions about people who post ads: the only place that writes one
 * or changes its state. The rules are those of the shop's reviews (M20.03):
 *
 *  - only who really dealt with the poster (AdRatingRight), once for each ad
 *    and person; changed for rating_edit_days, and what stood there is kept;
 *  - everybody reads it, so there is no number, e-mail or link in the words
 *    of either side, and no word that no ad may hold;
 *  - the poster answers once and may once ask HisabDali to look at it, for
 *    one of three reasons. Few stars are no reason;
 *  - it is never deleted. An admin can hide it with a reason, which stands
 *    in its place, and show it again.
 *
 * Locks: the poster (AdRatingSums::lock), then the opinion. Added by hand (batch 24).
 */
final class AdRatings
{
    public const BODY = 300;

    /** Letters of an admin's or a reporter's words (least, most). */
    public const NOTE = [5, 500];

    public const PER_PAGE = 20;

    // ------------------------------------------------------------ the writer

    /** What this person said about the ad of this talk. */
    public static function ofChat(AdChat $chat): ?AdRating
    {
        return AdRating::query()->where(fn ($q) => $q->where('ad_chat_id', $chat->getKey())
            ->when($chat->ad_id !== null, fn ($w) => $w->orWhere(fn ($o) => $o->where('ad_id', $chat->ad_id)->where('user_id', $chat->buyer_id))))->first();
    }

    public static function mayChange(AdRating $rating): bool
    {
        return (bool) AdSettings::get('ratings_on') && ! $rating->isHidden() && $rating->written_at->copy()->addDays((int) AdSettings::get('rating_edit_days'))->isFuture();
    }

    /**
     * A new opinion, or the one there changed.
     *
     * @param  array<string, bool>  $words  some of AdRating::WORDS => yes or no
     *
     * @throws AdRatingException
     */
    public static function write(AdChat $chat, User $user, int $stars, array $words, ?string $body): AdRating
    {
        $body = filled($body) ? trim((string) $body) : null;
        $words = array_intersect_key($words, array_flip(AdRating::WORDS));
        ksort($words);
        self::fit($body, 'body');

        return DB::transaction(function () use ($chat, $user, $stars, $words, $body) {
            AdRatingSums::lock((string) $chat->poster_id);
            $there = self::ofChat($chat);
            $row = $there === null ? null : AdRating::query()->whereKey($there->getKey())->lockForUpdate()->firstOrFail();
            $first = $row === null;

            if ($first && ($why = AdRatingRight::why($chat, $user)) !== null) {
                throw $why;
            }

            if (! $first && ! self::mayChange($row)) {
                throw new AdRatingException(match (true) {
                    ! AdSettings::get('ratings_on') => 'off', $row->isHidden() => 'is_hidden', default => 'change_late'
                }, ['days' => Display::number((int) AdSettings::get('rating_edit_days'))]);
            }

            if ($first) {
                $row = (new AdRating)->forceFill([
                    'poster_id' => $chat->poster_id, 'ad_id' => $chat->ad_id, 'ad_chat_id' => $chat->getKey(), 'subject' => $chat->subject, 'user_id' => $user->getKey(),
                    'shown_name' => Reviews::firstName((string) $user->name), 'district' => $user->district, 'basis' => (string) AdRatingRight::deal($chat)['basis'],
                    'stars' => $stars, 'words' => $words, 'body' => $body, 'written_at' => now(),
                ]);
            } else {
                $had = (array) $row->words;
                ksort($had);

                if ($row->stars === $stars && $had === $words && $row->body === $body) {
                    return $row;
                }

                (new AdRatingVersion)->forceFill(['ad_rating_id' => $row->getKey(), 'stars' => $row->stars, 'words' => $had, 'body' => $row->body, 'written_at' => $row->changed_at ?? $row->written_at, 'created_at' => now()])->save();
                $row->forceFill(['stars' => $stars, 'words' => $words, 'body' => $body, 'changed_at' => now()]);
            }

            $row->save();
            AdRatingSums::work((string) $row->poster_id);
            self::audit($row, $first ? 'written' : 'changed', ['stars' => $stars]);
            DB::afterCommit(fn () => AdRatingNotices::poster($row, $first ? 'written' : 'changed', $first ? '' : (string) $row->changed_at?->timestamp));

            return $row;
        });
    }

    // ------------------------------------------------------------ the poster

    /** An opinion about this person, or 404. */
    public static function about(User $poster, string $id): AdRating
    {
        return AdRating::query()->where('poster_id', $poster->getKey())->findOrFail($id);
    }

    /** The one answer; everybody reads it under the opinion. @throws AdRatingException */
    public static function answer(AdRating $rating, string $words): AdRating
    {
        self::fit($words, 'answer');

        return self::move($rating, function (AdRating $row) use ($words) {
            if ($row->answer !== null || $row->isHidden()) {
                throw new AdRatingException($row->isHidden() ? 'is_hidden' : 'answered', [], 'answer');
            }

            $row->forceFill(['answer' => trim($words), 'answered_at' => now()])->save();
            self::audit($row, 'answered');
            DB::afterCommit(fn () => AdRatingNotices::writer($row, 'answered'));
        });
    }

    /** The poster asks HisabDali to look at it, once. @throws AdRatingException */
    public static function report(AdRating $rating, string $reason, string $note): AdRating
    {
        return self::move($rating, function (AdRating $row) use ($reason, $note) {
            if ($row->report_state !== null || $row->isHidden()) {
                throw new AdRatingException($row->isHidden() ? 'is_hidden' : 'reported', [], 'reason');
            }

            $row->forceFill(['report_state' => AdRating::ASKED, 'report_reason' => $reason, 'report_note' => $note, 'reported_at' => now()])->save();
            self::audit($row, 'reported', ['reason' => $reason]);
            DB::afterCommit(fn () => AdRatingNotices::support($row));
        });
    }

    // ------------------------------------------------------------- HisabDali

    /** Looked at, and it stays. The poster reads the words. @throws AdRatingException */
    public static function keep(AdRating $rating, string $note, string $adminId): AdRating
    {
        return self::move($rating, function (AdRating $row) use ($note, $adminId) {
            if ($row->report_state !== AdRating::ASKED) {
                throw new AdRatingException('not_reported', [], 'note');
            }

            self::notOwn($row, $adminId);
            $row->forceFill(['report_state' => AdRating::KEPT, 'decision_note' => $note, 'decided_by' => $adminId, 'decided_at' => now()])->save();
            self::audit($row, 'kept', ['note' => $note]);
            DB::afterCommit(fn () => AdRatingNotices::poster($row, 'kept'));
        });
    }

    /** Taken out of sight, with a reason that everybody reads in its place. @throws AdRatingException */
    public static function hide(AdRating $rating, string $reason, string $note, string $adminId): AdRating
    {
        return self::move($rating, function (AdRating $row) use ($reason, $note, $adminId) {
            if ($row->isHidden()) {
                throw new AdRatingException('is_hidden', [], 'note');
            }

            self::notOwn($row, $adminId);
            $row->forceFill([
                'hidden_at' => now(), 'hidden_reason' => $reason, 'decision_note' => $note, 'decided_by' => $adminId, 'decided_at' => now(),
                'report_state' => $row->report_state === null ? null : AdRating::HID,
            ])->save();
            AdRatingSums::work((string) $row->poster_id);
            self::audit($row, 'hidden', ['reason' => $reason, 'note' => $note]);
            DB::afterCommit(function () use ($row) {
                AdRatingNotices::poster($row, 'hidden', (string) $row->hidden_at->timestamp);
                AdRatingNotices::writer($row, 'hidden', (string) $row->hidden_at->timestamp);
            });
        });
    }

    /** It was hidden wrongly: everybody sees it again. @throws AdRatingException */
    public static function showAgain(AdRating $rating, string $note, string $adminId): AdRating
    {
        return self::move($rating, function (AdRating $row) use ($note, $adminId) {
            if (! $row->isHidden()) {
                throw new AdRatingException('not_hidden', [], 'note');
            }

            self::notOwn($row, $adminId);
            $row->forceFill([
                'hidden_at' => null, 'hidden_reason' => null, 'decision_note' => $note, 'decided_by' => $adminId, 'decided_at' => now(),
                'report_state' => $row->report_state === null ? null : AdRating::KEPT,
            ])->save();
            AdRatingSums::work((string) $row->poster_id);
            self::audit($row, 'shown_again', ['note' => $note]);
            DB::afterCommit(function () use ($row) {
                AdRatingNotices::poster($row, 'shown_again', (string) $row->decided_at->timestamp);
                AdRatingNotices::writer($row, 'shown_again', (string) $row->decided_at->timestamp);
            });
        });
    }

    // -------------------------------------------------------------- everybody

    /** What everybody reads about one person, hidden ones in their place. */
    public static function ofPerson(string $posterId, ?int $perPage = null): LengthAwarePaginator
    {
        return AdRating::query()->where('poster_id', $posterId)->orderByDesc('written_at')->orderByDesc('id')->paginate($perPage ?? self::PER_PAGE)->withQueryString();
    }

    /** The name to show for a poster whose opinions are read: that of their newest ad on show, else the first name alone; null when there is nobody to see. */
    public static function nameOf(string $posterId): ?string
    {
        $user = User::query()->find($posterId);

        if ($user === null || $user->status !== 'active' || AdSanction::query()->running()->where('user_id', $posterId)->whereIn('kind', [AdSanction::HIDDEN, AdSanction::BANNED])->exists()) {
            return null;
        }

        $name = (string) Ad::query()->shown()->where('ads.user_id', $posterId)->orderByDesc('ads.live_at')->value('contact_name');

        return $name !== '' ? $name : (Reviews::firstName((string) $user->name) ?: (string) __('ad_rating.poster'));
    }

    /** M01.05 The account is deleted: what others said about this person goes; what they said about others stays without them. */
    public static function forget(string $userId): void
    {
        $chats = AdChat::query()->where('buyer_id', $userId)->orWhere('poster_id', $userId)->select('id');
        AdRatingAsk::query()->where(fn ($q) => $q->where('buyer_id', $userId)->orWhereIn('ad_chat_id', $chats))->delete();
        AdRating::query()->where('poster_id', $userId)->delete();
        AdRatingSum::query()->whereKey($userId)->delete();
        AdRatingVersion::query()->whereIn('ad_rating_id', AdRating::query()->where('user_id', $userId)->select('id'))->delete();
        AdRating::query()->where('user_id', $userId)->toBase()->update(['user_id' => null, 'shown_name' => '', 'district' => null]);
    }

    // -------------------------------------------------------------- inside

    /** @throws AdRatingException contact, word */
    private static function fit(?string $words, string $field): void
    {
        if ($words === null) {
            return;
        }

        if (AdText::hasContact($words)) {
            throw new AdRatingException('contact', [], $field);
        }

        try {
            ChatText::words($words);
        } catch (ChatException $e) {
            throw new AdRatingException('word', $e->values, $field);
        }
    }

    /** An admin does not decide about an opinion they wrote or that is about them. @throws AdRatingException */
    private static function notOwn(AdRating $row, string $adminId): void
    {
        if (in_array($adminId, [(string) $row->poster_id, (string) $row->user_id], true)) {
            throw new AdRatingException('own_matter', [], 'note');
        }
    }

    private static function move(AdRating $rating, Closure $do): AdRating
    {
        return DB::transaction(function () use ($rating, $do) {
            AdRatingSums::lock((string) $rating->poster_id);
            $row = AdRating::query()->whereKey($rating->getKey())->lockForUpdate()->firstOrFail();
            $do($row);

            return $row->refresh();
        });
    }

    /** Never the words of an opinion. @param array<string, mixed> $meta */
    private static function audit(AdRating $row, string $what, array $meta = []): void
    {
        Audit::record('market.ad_rating.'.$what, $row, summary: __('ad_rating.audit.'.$what, ['number' => $row->auditLabel()], 'bn'), meta: $meta, business: false);
    }
}
