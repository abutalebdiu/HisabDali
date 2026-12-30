<?php

namespace App\Modules\CoopProfit\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopProfit\Models\ProfitPart;
use App\Modules\CoopProfit\Models\ProfitShare;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Meetings\Support\Meetings;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\YearClose\Models\YearClose;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M49.05 Sharing the profit of a closed year; the only writer of
 * coop_profit_shares and coop_profit_parts.
 *
 * keep(), way() and change() write the draft; book() writes it in the books
 * with the sums that were looked at (seal), once for a year; undo() takes it
 * back while nothing of it was given. Members first, then the business, then
 * the year: the closing holds the business too, so a year cannot be opened
 * again while it is being shared.
 *
 * Added by hand (batch 31).
 */
final class ProfitShares
{
    /** What was begun or written for a year, or null. */
    public static function of(Business $business, string $startsOn): ?ProfitShare
    {
        return ProfitShare::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('starts_on', $startsOn)->where('state', '<>', ProfitShare::UNDONE)->first();
    }

    /** Was the profit of this closing shared, and does that stand? Asked by YearCloses::reopen(). */
    public static function standing(YearClose $close): bool
    {
        return ProfitShare::query()->withoutGlobalScope('business')->where('year_close_id', $close->getKey())->where('state', ProfitShare::BOOKED)->exists();
    }

    /**
     * Step 2: what is kept back. Checked, so that nothing below the law stands in a draft.
     *
     * @param  array<string, array{how: string, value: int}>  $rule  reserve, bad, dev, other, losses
     *
     * @throws CoopException
     */
    public static function keep(Business $business, string $startsOn, array $rule, ?string $otherName, string $userId): ProfitShare
    {
        return self::drafting($business, $startsOn, $userId, function (ProfitShare $draft, YearClose $close) use ($business, $rule, $otherName) {
            $rule = array_filter(array_intersect_key($rule, ProfitPlan::ACCOUNTS + ['losses' => 1]), fn (?array $r) => $r !== null && (int) $r['value'] > 0);
            $sums = ProfitPlan::keep($business, $close, $rule, $otherName);
            $draft->forceFill(['keep' => $rule === [] ? new \stdClass : $rule, 'other_name' => $sums['other'] > 0 ? trim((string) $otherName) : null]);
        });
    }

    /** Step 3: how the rest is shared. @param array{way: string, shares_by?: ?string, shares_bp?: ?int} $form @throws CoopException */
    public static function way(Business $business, string $startsOn, array $form, string $userId): ProfitShare
    {
        in_array($form['way'], ProfitPlan::WAYS, true) || throw ProfitPlan::no('way_first', [], 'way');
        $form['way'] === 'both' && (($form['shares_bp'] ?? 0) < 1 || $form['shares_bp'] > 9999) && throw ProfitPlan::no('bp', [], 'shares_bp');

        return self::drafting($business, $startsOn, $userId, fn (ProfitShare $draft) => $draft->forceFill(['way' => $form['way'], 'shares_by' => ($form['shares_by'] ?? null) === 'end' ? 'end' : 'months', 'shares_bp' => $form['way'] === 'both' ? $form['shares_bp'] : null]));
    }

    /** The part of one member set by hand, always with a reason; 0 leaves the member out, null goes back to the rule. @throws CoopException why, changed_more, not_member */
    public static function change(Business $business, string $startsOn, string $partyId, ?int $paisa, ?string $why, string $userId): ProfitShare
    {
        $party = Members::find($business, $partyId) ?? throw ProfitPlan::no('not_member', [], 'party_id');
        $paisa !== null && mb_strlen(trim((string) $why)) < 3 && throw ProfitPlan::no('why', ['name' => (string) $party->name], 'why');

        return self::drafting($business, $startsOn, $userId, function (ProfitShare $draft, YearClose $close) use ($business, $party, $paisa, $why, $userId) {
            $draft->exists || throw ProfitPlan::no('keep_first');
            $draft->parts()->where('party_id', $party->getKey())->delete();

            if ($paisa !== null) {
                (new ProfitPart)->forceFill(['business_id' => $business->getKey(), 'share_id' => $draft->getKey(), 'party_id' => $party->getKey(), 'set_paisa' => $paisa, 'why' => mb_substr(trim((string) $why), 0, 200), 'changed_by' => $userId])->save();
            }

            // The others have to be able to take what is left.
            ProfitPlan::parts($business, $draft, self::sums($business, $draft, $close)['members']);
            Audit::record('community.association.profit.part_changed', $draft, summary: __('coop_profit.audit.'.($paisa === null ? 'part_back' : 'part_changed'), ['year' => $draft->year_name, 'name' => $party->name], 'bn'), business: $business);
        });
    }

    /** The sums of a draft as its rules give them today. @return array{profit: int, reserve: int, bad: int, dev: int, other: int, losses: int, members: int} @throws CoopException */
    public static function sums(Business $business, ProfitShare $draft, YearClose $close): array
    {
        return ProfitPlan::keep($business, $close, (array) $draft->keep, $draft->other_name);
    }

    /**
     * Step 4: agreed, and written in the books.
     *
     * @param  array{day: string, seal: string, meeting_id?: ?string, words?: ?string}  $form
     *
     * @throws CoopException|VoucherException|PostingException
     */
    public static function book(Business $business, string $startsOn, array $form, string $userId): ProfitShare
    {
        return DB::transaction(function () use ($business, $startsOn, $form, $userId) {
            $business = self::lock($business);
            $draft = self::locked($business, $startsOn) ?? throw ProfitPlan::no('keep_first');

            if ($draft->isBooked()) {
                // The same page sent twice does it once; another one learns that it was done.
                return $draft->booked_by === $userId && $draft->decided_on->toDateString() === $form['day'] ? $draft : throw ProfitPlan::no('booked', ['year' => $draft->year_name]);
            }

            $close = ProfitPlan::close($business, $startsOn);
            $sums = self::sums($business, $draft, $close);
            $parts = ProfitPlan::parts($business, $draft, $sums['members']);
            hash_equals(ProfitPlan::seal($sums, $parts), $form['seal']) || throw ProfitPlan::no('changed');
            $form['day'] > $close->ends_on->toDateString() || throw ProfitPlan::no('day_early', ['date' => Display::date($close->ends_on)], 'day');
            $meeting = blank($form['meeting_id'] ?? null) ? null : (string) $form['meeting_id'];
            $meeting !== null && ! array_key_exists($meeting, self::meetings($business)) && throw ProfitPlan::no('meeting', [], 'meeting_id');
            $meeting === null && mb_strlen(trim((string) ($form['words'] ?? ''))) < 3 && throw ProfitPlan::no('who_agreed', [], 'words');
            $got = $parts->filter(fn (object $p) => $p->paisa > 0)->values();
            $sums['profit'] === $sums['losses'] && throw ProfitPlan::no('nothing');

            $draft->forceFill(array_combine(array_map(fn (string $k) => $k.'_paisa', array_keys($sums)), $sums) + ['state' => ProfitShare::BOOKED, 'year_close_id' => $close->getKey(), 'people' => $got->count(), 'decided_on' => $form['day'], 'meeting_id' => $meeting,
                'decided_words' => blank($form['words'] ?? null) ? null : mb_substr(trim((string) $form['words']), 0, 300), 'booked_by' => $userId, 'booked_at' => now()])->save();
            self::write($business, $draft, $sums, $got->map(fn (object $p) => [$p->id, $p->paisa])->all(), $userId);
            $changers = $draft->parts()->pluck('changed_by', 'party_id');
            $draft->parts()->delete();
            ProfitPart::query()->insert($parts->filter(fn (object $p) => $p->paisa > 0 || $p->changed)->map(fn (object $p) => ['id' => (string) str()->uuid7(), 'business_id' => $business->getKey(), 'share_id' => $draft->getKey(), 'party_id' => $p->id, 'set_paisa' => $p->changed ? $p->paisa : null, 'why' => $p->changed ? $p->why : null, 'changed_by' => $changers[$p->id] ?? null,
                'shares' => $p->shares, 'share_months' => $p->share_months, 'saving_paisa' => $p->saving, 'by_shares_paisa' => $p->by_shares, 'by_savings_paisa' => $p->by_savings, 'paisa' => $p->paisa, 'created_at' => now(), 'updated_at' => now()])->values()->all());
            Audit::record('community.association.profit.booked', $draft, summary: __('coop_profit.audit.booked', ['year' => $draft->year_name, 'n' => Display::number($draft->people)], 'bn'), meta: ['decided_on' => $form['day'], 'people' => $draft->people, 'way' => $draft->way], business: $business);

            return $draft;
        });
    }

    /** Take a year back while nothing of it was given; the rules stay as a new draft. @throws CoopException|VoucherException|PostingException */
    public static function undo(ProfitShare $share, string $reason, string $userId): void
    {
        DB::transaction(function () use ($share, $reason, $userId) {
            $business = self::lock(Business::query()->findOrFail($share->business_id));
            $share = ProfitShare::query()->withoutGlobalScope('business')->whereKey($share->getKey())->lockForUpdate()->firstOrFail();
            $share->isBooked() || throw ProfitPlan::no('not_booked');
            // One of its vouchers is enough: ProfitKeeper sees to the rest, as it does from the page of a voucher.
            Vouchers::reverse($share->vouchers()->firstOrFail(), $reason, $userId);
        });
    }

    /** A voucher of the year was reversed (ProfitKeeper): the year is undone, and what was decided stays as a draft. */
    public static function undone(ProfitShare $share): void
    {
        $share->forceFill(['state' => ProfitShare::UNDONE, 'undone_at' => now()])->save();
        $draft = $share->replicate(['state', 'year_close_id', 'decided_on', 'meeting_id', 'decided_words', 'booked_by', 'booked_at', 'undone_at', 'people', 'profit_paisa', 'reserve_paisa', 'bad_paisa', 'dev_paisa', 'other_paisa', 'losses_paisa', 'members_paisa']);
        $draft->forceFill(['state' => ProfitShare::DRAFT] + ((array) $share->keep === [] ? ['keep' => new \stdClass] : []))->save();

        foreach ($share->parts()->whereNotNull('set_paisa')->get() as $part) {
            (new ProfitPart)->forceFill(['business_id' => $part->business_id, 'share_id' => $draft->getKey(), 'party_id' => $part->party_id, 'set_paisa' => $part->set_paisa, 'why' => $part->why, 'changed_by' => $part->changed_by])->save();
        }

        Audit::record('community.association.profit.undone', $share, summary: __('coop_profit.audit.undone', ['year' => $share->year_name], 'bn'), business: (string) $share->business_id);
    }

    /** Held meetings a sharing can be agreed at (M49.06): id => words. @return array<string, string> */
    public static function meetings(Business $business, ?string $keep = null): array
    {
        return class_exists(Meetings::class) ? Meetings::options($business, $keep) : [];
    }

    /** The owner's account is deleted and the association closed with it: what was typed about people goes. Call it before Members::forget(). */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('coop_profit_shares')->whereIn('business_id', clone $closed)->update(['decided_words' => null]);
        DB::table('coop_profit_parts')->whereIn('business_id', clone $closed)->whereNotNull('why')->update(['why' => '-']);
    }

    // ------------------------------------------------------------------ steps

    /** The vouchers: what is kept back on the first one, the members on it and, when they are too many, on more. @param array<string, int> $sums @param list<array{0: string, 1: int}> $people */
    private static function write(Business $business, ProfitShare $share, array $sums, array $people, string $userId): void
    {
        $id = fn (string $code) => (string) SystemAccounts::ensure($business, $code)->getKey();
        $account = [ProfitPlan::CAPITAL => $id(ProfitPlan::CAPITAL), ProfitPlan::MEMBERS => $id(ProfitPlan::MEMBERS)];
        $lines = [];

        foreach (ProfitPlan::ACCOUNTS as $part => $code) {
            $sums[$part] > 0 && $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $id($code), 'side' => 'credit', 'amount_paisa' => $sums[$part], 'description' => $part === 'other' ? $share->other_name : null];
        }

        foreach ($people as [$party, $paisa]) {
            $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account[ProfitPlan::MEMBERS], 'party_id' => $party, 'side' => 'credit', 'amount_paisa' => $paisa];
        }

        foreach (array_chunk($lines, max(5, (int) ProfitSettings::get('chunk'))) as $some) {
            Vouchers::create($business, 'coop_profit', ['voucher_date' => $share->decided_on->toDateString(), 'notes' => __('coop_profit.memo', ['year' => Display::digits($share->year_name)], 'bn'), 'meta' => ['share_id' => (string) $share->getKey()]],
                [['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account[ProfitPlan::CAPITAL], 'side' => 'debit', 'amount_paisa' => array_sum(array_column($some, 'amount_paisa'))], ...$some], $userId);
        }
    }

    /** Change the draft of a closed year with a profit; a new one when there is none. @param \Closure(ProfitShare, YearClose): mixed $do @throws CoopException */
    private static function drafting(Business $business, string $startsOn, string $userId, \Closure $do): ProfitShare
    {
        return DB::transaction(function () use ($business, $startsOn, $userId, $do) {
            $business = self::lock($business);
            $draft = self::locked($business, $startsOn);
            $draft?->isBooked() && throw ProfitPlan::no('booked', ['year' => $draft->year_name]);
            $close = ProfitPlan::close($business, $startsOn);
            $draft ??= (new ProfitShare)->forceFill(['business_id' => $business->getKey(), 'starts_on' => $startsOn, 'ends_on' => $close->ends_on->toDateString(), 'year_name' => $close->name, 'created_by' => $userId]);
            $do($draft, $close);
            $draft->save();

            return $draft;
        });
    }

    private static function locked(Business $business, string $startsOn): ?ProfitShare
    {
        return ProfitShare::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('starts_on', $startsOn)->where('state', '<>', ProfitShare::UNDONE)->lockForUpdate()->first();
    }

    /** One writer at a time, and no closing or opening of a year meanwhile. */
    private static function lock(Business $business): Business
    {
        Members::lock($business);

        return Business::query()->whereKey($business->getKey())->lock(BooksLock::MODE)->firstOrFail(); // batch 47: not shared, for vouchers follow
    }

    /** "১ জুলাই ২০২৬" of a day. */
    public static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }
}
