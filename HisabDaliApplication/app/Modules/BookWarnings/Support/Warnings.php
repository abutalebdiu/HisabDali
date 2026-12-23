<?php

namespace App\Modules\BookWarnings\Support;

use App\Models\Business;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Models\BookWarningMute;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M36.06 The only writer of book_warnings and book_warning_mutes. It never
 * touches a voucher, a deposit or the stock: what is wrong is put right by
 * a person on the page of the thing itself. Added by hand (batch 24).
 *
 *     Warnings::put($business, $kinds, $found);      // a look: write what is new, take away what is no longer so
 *     Warnings::settle($warning, 'ok', $note, true, $userId);
 */
final class Warnings
{
    /**
     * What a look found. A thing is told once: its key stands while the row
     * is there. One of the lasting kinds follows the figures of today and
     * goes when it is over; said to be right and still so after a while
     * (again_days), it is told again. Call it inside the lock of Looks.
     *
     * @param  list<string>  $kinds  the kinds that were looked at
     * @param  list<Found>  $found
     * @return int rows that are new
     */
    public static function put(Business $business, array $kinds, array $found): int
    {
        $id = (string) $business->getKey();
        $muted = self::muted($id);
        $found = array_filter($found, fn (Found $f) => ! isset($muted[$f->kind.'|']) && ! isset($muted[$f->kind.'|'.$f->subjectId()]));
        $now = now();

        // The entry was reversed.
        self::rows($id)->whereNull('gone_at')->where(fn (Builder $q) => BookWarning::undone($q))->update(['gone_at' => $now, 'updated_at' => $now]);

        $lasting = array_values(array_intersect($kinds, BookWarning::LASTING));
        $there = $lasting === [] ? collect() : self::rows($id)->whereNull('gone_at')->whereIn('kind', $lasting)->get()->keyBy('unique_key');
        $keys = array_fill_keys(array_map(fn (Found $f) => $f->key, $found), true);
        $over = $there->reject(fn (BookWarning $w) => isset($keys[$w->unique_key]));
        $again = $now->copy()->subDays((int) WarningSettings::get('again_days'));
        $old = $there->filter(fn (BookWarning $w) => isset($keys[$w->unique_key]) && $w->state === BookWarning::OK && $w->settled_at?->lt($again));

        if (($gone = $over->merge($old)->map(fn (BookWarning $w) => (string) $w->getKey())->values()->all()) !== []) {
            self::rows($id)->whereKey($gone)->update(['gone_at' => $now, 'updated_at' => $now]);
        }

        $new = 0;

        foreach ($found as $f) {
            $row = $there->get($f->key);

            if ($row !== null && ! $old->has($f->key)) {
                // The figures of today; what somebody already answered stays as it was answered.
                $row->state === BookWarning::OK || $row->forceFill(['day' => $f->day, 'amount_paisa' => $f->amount, 'facts' => $f->facts] + $f->refs)->save();

                continue;
            }

            $new += DB::table('book_warnings')->insertOrIgnore($f->refs + [
                'id' => (string) Str::uuid7(), 'business_id' => $id, 'topic' => BookWarning::topicOf($f->kind), 'kind' => $f->kind, 'unique_key' => $f->key, 'day' => $f->day, 'amount_paisa' => $f->amount,
                'facts' => $f->facts === [] ? '{}' : json_encode($f->facts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'state' => BookWarning::FRESH, 'found_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        return $new;
    }

    /** The page showed them. @param list<string> $ids */
    public static function seen(string $businessId, array $ids): void
    {
        if ($ids !== []) {
            self::rows($businessId)->whereKey($ids)->where('state', BookWarning::FRESH)->update(['state' => BookWarning::SEEN, 'updated_at' => now()]);
        }
    }

    /**
     * "It is right" or "it was wrong, I am putting it right". With $mute no
     * more of this kind for this heading, driver, item or account for a time.
     *
     * @throws WarningException gone
     */
    public static function settle(BookWarning $warning, string $state, ?string $note, bool $mute, ?string $userId): BookWarning
    {
        return DB::transaction(function () use ($warning, $state, $note, $mute, $userId) {
            $row = self::lock($warning);

            if ($row->gone_at !== null) {
                throw new WarningException('gone');
            }

            $row->forceFill(['state' => $state, 'note' => $note, 'settled_by' => $userId, 'settled_at' => now()])->save();

            if ($state === BookWarning::OK && $mute) {
                $until = WarningSettings::today()->addDays((int) WarningSettings::get('mute_days'))->toDateString();
                DB::table('book_warning_mutes')->insertOrIgnore(['id' => (string) Str::uuid7(), 'business_id' => $row->business_id, 'kind' => $row->kind, 'subject_id' => $row->subjectId(), 'until' => $until, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
                self::mutes((string) $row->business_id)->where('kind', $row->kind)->where('subject_id', $row->subjectId())->update(['until' => $until, 'created_by' => $userId, 'updated_at' => now()]);
                // Others of the same are answered with it.
                self::rows((string) $row->business_id)->whereNull('gone_at')->where('kind', $row->kind)->whereKeyNot($row->getKey())->whereIn('state', [BookWarning::FRESH, BookWarning::SEEN])
                    ->when(BookWarning::SUBJECTS[$row->kind] !== null && $row->subjectId() !== null, fn (Builder $q) => $q->where((string) BookWarning::SUBJECTS[$row->kind], $row->subjectId()))
                    ->update(['state' => BookWarning::OK, 'settled_by' => $userId, 'settled_at' => now(), 'updated_at' => now()]);
            }

            self::log($row, 'settled', ['state' => $state, 'mute' => $mute]);

            return $row;
        });
    }

    /** Back on the list: pressed by mistake. @throws WarningException gone */
    public static function reopen(BookWarning $warning): BookWarning
    {
        return DB::transaction(function () use ($warning) {
            $row = self::lock($warning);

            if ($row->gone_at !== null) {
                throw new WarningException('gone');
            }

            if (in_array($row->state, [BookWarning::OK, BookWarning::WRONG], true)) {
                $row->forceFill(['state' => BookWarning::SEEN, 'note' => null, 'settled_by' => null, 'settled_at' => null])->save();
                self::mutes((string) $row->business_id)->where('kind', $row->kind)->where('subject_id', $row->subjectId())->delete();
                self::log($row, 'reopened', []);
            }

            return $row;
        });
    }

    /** Tell of it again from now on. */
    public static function unmute(BookWarningMute $mute): void
    {
        DB::transaction(function () use ($mute) {
            self::mutes((string) $mute->business_id)->whereKey($mute->getKey())->delete();
            Audit::record('core.report.warning.unmuted', null, summary: __('book_warnings.audit.unmuted', ['kind' => __('book_warnings.kinds.'.$mute->kind, [], 'bn')], 'bn'), meta: ['kind' => $mute->kind], business: (string) $mute->business_id);
        });
    }

    /** Answered or over since long ago. @return int rows */
    public static function forgetOld(): int
    {
        BookWarningMute::withoutGlobalScope('business')->where('until', '<', WarningSettings::today()->toDateString())->delete();

        return BookWarning::withoutGlobalScope('business')->where('found_at', '<', now()->subDays((int) WarningSettings::get('keep_days')))
            ->where(fn (Builder $q) => $q->whereNotNull('gone_at')->orWhere('state', BookWarning::OK))->delete();
    }

    /** Mutes that still count, as "kind|subject"; "kind|" is all of the kind. @return array<string, true> */
    private static function muted(string $businessId): array
    {
        return self::mutes($businessId)->where('until', '>=', WarningSettings::today()->toDateString())->toBase()->get(['kind', 'subject_id'])->mapWithKeys(fn ($m) => [$m->kind.'|'.$m->subject_id => true])->all();
    }

    private static function lock(BookWarning $warning): BookWarning
    {
        return self::rows((string) $warning->business_id)->whereKey($warning->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $meta */
    private static function log(BookWarning $row, string $what, array $meta): void
    {
        Audit::record('core.report.warning.'.$what, $row, summary: __('book_warnings.audit.'.$what, ['kind' => __('book_warnings.kinds.'.$row->kind, [], 'bn')], 'bn'), meta: $meta + ['kind' => $row->kind, 'amount_paisa' => $row->amount_paisa], business: (string) $row->business_id);
    }

    /** @return Builder<BookWarning> */
    private static function rows(string $businessId): Builder
    {
        return BookWarning::withoutGlobalScope('business')->where('book_warnings.business_id', $businessId);
    }

    /** @return Builder<BookWarningMute> */
    private static function mutes(string $businessId): Builder
    {
        return BookWarningMute::withoutGlobalScope('business')->where('business_id', $businessId);
    }
}
