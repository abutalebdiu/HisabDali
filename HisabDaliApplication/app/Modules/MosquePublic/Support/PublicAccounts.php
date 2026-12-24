<?php

namespace App\Modules\MosquePublic\Support;

use App\Models\Business;
use App\Modules\Breaches\Support\MobileText;
use App\Modules\Committees\Support\Committees;
use App\Modules\Committees\Support\Posts;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\MosquePublic\Models\MosquePublicAccount;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M48.06 The only writer of the public accounts: prepare a month, write down
 * the word of the committee and publish, take back.
 *
 * One draft and one published version of a month at a time. The published one
 * stays on the page while a new draft is made, and is replaced by it when
 * that is approved. Nothing is ever changed in a published version, and no
 * version is deleted. Sums and names of donors are never in the change log.
 *
 * Added by hand (batch 30).
 */
final class PublicAccounts
{
    /**
     * Read the books and write (or write anew) the draft of a month.
     *
     * @param  array<string, mixed>  $data  words, show_donors, show_sums
     *
     * @throws CommunityException month, empty, mobile
     */
    public static function prepare(Business $business, string $ym, array $data, string $userId): MosquePublicAccount
    {
        return self::under($business, function () use ($business, $ym, $data, $userId) {
            in_array($ym, Months::offered($business), true) || throw self::no('month', [], 'month');
            MobileText::has($data['words'] ?? null) && throw self::no('mobile', [], 'words');
            $figures = Figures::read($business, $ym);
            Figures::isEmpty($figures) && throw self::no('empty', ['month' => Months::label($ym)], 'month');
            [$donors, $sums] = [(bool) ($data['show_donors'] ?? false), (bool) ($data['show_donors'] ?? false) && (bool) ($data['show_sums'] ?? false)];
            $row = self::query($business)->where('month', Months::first($ym))->where('state', MosquePublicAccount::DRAFT)->lockForUpdate()->first();
            $new = $row === null;
            $row ??= (new MosquePublicAccount)->forceFill(['business_id' => $business->getKey(), 'month' => Months::first($ym), 'state' => MosquePublicAccount::DRAFT,
                'version' => 1 + (int) self::query($business)->where('month', Months::first($ym))->max('version')]);
            $row->forceFill(['figures' => $figures, 'donors' => $donors ? DonorList::read($business, $ym, $sums) : null, 'show_donors' => $donors, 'show_sums' => $sums,
                'words' => filled($data['words'] ?? null) ? $data['words'] : null, 'prepared_by' => $userId, 'prepared_at' => now()])->save();
            self::log($new ? 'prepared' : 'prepared_again', $row);

            return $row;
        });
    }

    /**
     * The committee said yes: this very draft goes on the page.
     *
     * @param  array<string, mixed>  $data  decided_on, posts (keys or own words), post_words, seen (what the approver had before the eyes), self (yes, I prepared it myself)
     *
     * @throws CommunityException not_draft, not_over, day, posts, mobile, other_draft, changed, self
     */
    public static function approve(MosquePublicAccount $account, array $data, string $userId): MosquePublicAccount
    {
        $business = Business::query()->findOrFail($account->business_id);

        return self::under($business, function () use ($business, $account, $data, $userId) {
            $row = self::fresh($account);
            $row->isDraft() || throw self::no('not_draft');
            $ym = $row->ym();
            Months::isOver($ym) || throw self::no('not_over', ['month' => $row->monthLabel(), 'date' => Months::lastDay($ym)]);
            $day = (string) ($data['decided_on'] ?? '');
            ($day >= Months::last($ym) && $day <= CommunitySettings::today()) || throw self::no('day', ['date' => Months::lastDay($ym)], 'decided_on');
            MobileText::has($data['post_words'] ?? null) && throw self::no('mobile', [], 'post_words');
            $posts = self::postsFrom($business, (array) ($data['posts'] ?? []), $data['post_words'] ?? null);
            $posts === [] && throw self::no('posts', [], 'posts');
            // Somebody prepared it anew while this page was open, or the books moved since.
            ($data['seen'] ?? null) === self::seal($row) || throw self::no('other_draft');
            self::matches($business, $row) || throw self::no('changed', ['month' => $row->monthLabel()]);
            (string) $row->prepared_by === $userId && ! ($data['self'] ?? false) && throw self::no('self', [], 'self');

            $old = self::query($business)->where('month', Months::first($ym))->where('state', MosquePublicAccount::PUBLISHED)->lockForUpdate()->first();
            $old?->forceFill(['state' => MosquePublicAccount::REPLACED, 'closed_by' => $userId, 'closed_at' => now()])->save();
            $row->forceFill(['state' => MosquePublicAccount::PUBLISHED, 'decided_on' => $day, 'posts' => $posts, 'approved_by' => $userId, 'published_at' => now()])->save();
            self::log('published', $row, ['decided_on' => $day, 'posts' => $posts, 'replaced' => $old?->version, 'self' => (string) $row->prepared_by === $userId]);

            return $row;
        });
    }

    /** Off the page at once. @throws CommunityException not_published, reason */
    public static function withdraw(MosquePublicAccount $account, string $reason, string $userId): MosquePublicAccount
    {
        return self::close($account, MosquePublicAccount::PUBLISHED, MosquePublicAccount::WITHDRAWN, 'withdrawn', 'not_published', $reason, $userId);
    }

    /** A draft nobody wants; it is kept like every version. @throws CommunityException not_draft */
    public static function drop(MosquePublicAccount $account, string $userId): MosquePublicAccount
    {
        return self::close($account, MosquePublicAccount::DRAFT, MosquePublicAccount::DROPPED, 'dropped', 'not_draft', null, $userId);
    }

    // ------------------------------------------------------------- reading

    public static function query(Business $business): Builder
    {
        return MosquePublicAccount::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /** What the approver looks at, as one word: sums, list of donors, words and choices. */
    public static function seal(MosquePublicAccount $row): string
    {
        return hash('sha256', (string) json_encode([$row->getKey(), $row->prepared_at?->getTimestamp(), self::sorted((array) $row->figures), self::sorted((array) $row->donors), $row->show_donors, $row->show_sums, $row->words], JSON_UNESCAPED_UNICODE));
    }

    /** Do the books still say what this version says? */
    public static function matches(Business $business, MosquePublicAccount $row): bool
    {
        return Figures::same((array) $row->figures, Figures::read($business, $row->ym()))
            && (! $row->show_donors || self::sorted((array) $row->donors) === self::sorted(DonorList::read($business, $row->ym(), $row->show_sums)));
    }

    /**
     * Of these versions, those the books have moved away from. The books are
     * only read again for a month up to whose last day something was written
     * after the version was made.
     *
     * @param  Collection<int, MosquePublicAccount>  $rows
     * @return list<string> ids
     */
    public static function stale(Business $business, Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        // Newest writing by month of the entry, then "up to this month". Some minutes are laid on: a voucher may have been on its way.
        $slack = 600;
        $written = DB::table('ledger_entries')->where('business_id', $business->getKey())->where('posted_at', '>=', $rows->min('prepared_at')->copy()->subSeconds($slack))
            ->groupByRaw("to_char(entry_date, 'YYYY-MM')")->selectRaw("to_char(entry_date, 'YYYY-MM') as ym, max(posted_at) as at")->pluck('at', 'ym');

        return $rows->filter(function (MosquePublicAccount $row) use ($written, $business, $slack) {
            $last = $written->filter(fn ($at, $ym) => $ym <= $row->ym())->max();

            return $last !== null && strtotime($last.' UTC') >= $row->prepared_at->getTimestamp() - $slack && ! self::matches($business, $row);
        })->map(fn (MosquePublicAccount $row) => (string) $row->getKey())->values()->all();
    }

    /** Posts that somebody holds in the managing committee now, each once, in its order. @return list<string> */
    public static function posts(Business $business): array
    {
        $committee = Committees::managing($business);

        return $committee === null ? [] : Seats::now($committee)->pluck('post')->map(fn ($p) => (string) $p)->unique()->values()->all();
    }

    // --------------------------------------------------------------- steps

    /** The database gives the keys of a row back in an order of its own. */
    private static function sorted(array $rows): array
    {
        array_is_list($rows) || ksort($rows);

        return array_map(fn ($v) => is_array($v) ? self::sorted($v) : $v, $rows);
    }

    /** @param array<int, mixed> $picked @return list<string> */
    private static function postsFrom(Business $business, array $picked, ?string $words): array
    {
        $posts = array_values(array_intersect(self::posts($business), array_map(strval(...), array_filter($picked, is_scalar(...)))));

        foreach (preg_split('/[,،;\n]+/u', (string) $words) ?: [] as $word) {
            $post = trim($word) === '' ? '' : Posts::keep(null, $word);
            $post === '' || in_array($post, $posts, true) || $posts[] = $post;
        }

        return array_slice($posts, 0, 20);
    }

    private static function close(MosquePublicAccount $account, string $from, string $to, string $event, string $refusal, ?string $reason, string $userId): MosquePublicAccount
    {
        return self::under(Business::query()->findOrFail($account->business_id), function () use ($account, $from, $to, $event, $refusal, $reason, $userId) {
            $row = self::fresh($account);
            $row->state === $from || throw self::no($refusal);
            $from === MosquePublicAccount::PUBLISHED && blank($reason) && throw self::no('reason', [], 'reason');
            $row->forceFill(['state' => $to, 'closed_by' => $userId, 'closed_at' => now(), 'close_reason' => $reason])->save();
            self::log($event, $row, array_filter(['reason' => $reason]));

            return $row;
        });
    }

    private static function fresh(MosquePublicAccount $account): MosquePublicAccount
    {
        return MosquePublicAccount::query()->withoutGlobalScope('business')->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
    }

    /** One writer at a time for the public accounts of a mosque. */
    private static function under(Business $business, Closure $do): MosquePublicAccount
    {
        return DB::transaction(function () use ($business, $do) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['community.public:'.$business->getKey()]);

            return $do();
        });
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'account'): CommunityException
    {
        return new CommunityException($reason, $values, $field, 'mosque_public');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $event, MosquePublicAccount $row, array $meta = []): void
    {
        Audit::record('community.mosque.public.'.$event, $row, summary: __('mosque_public.audit.'.$event, ['month' => $row->monthLabel('bn'), 'version' => Display::digits((string) $row->version)], 'bn'),
            meta: ['version' => $row->version, 'month' => $row->ym()] + array_filter($meta, fn ($v) => $v !== null), business: (string) $row->business_id);
    }

    /** The owner's account is deleted and the mosque closed with it: who gave goes from every version. */
    public static function forget(string $userId): void
    {
        DB::table('mosque_public_accounts')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))
            ->update(['donors' => null, 'show_donors' => false, 'show_sums' => false, 'words' => null]);
    }
}
