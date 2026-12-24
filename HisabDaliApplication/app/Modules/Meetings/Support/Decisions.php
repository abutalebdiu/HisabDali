<?php

namespace App\Modules\Meetings\Support;

use App\Models\Business;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Models\MeetingDecision;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M49.06 The only writer of decisions. A number is year and serial and is
 * given once; the words, the votes and who does it until when stand still
 * when the minutes are approved, whether it is done does not. Votes are
 * numbers only. Added by hand (batch 31).
 */
final class Decisions
{
    /**
     * @param  array<string, mixed>  $data  words, vote (all, count), votes_for, votes_against, votes_none, party_id, who_words, until_on, nothing (nothing is left to do); new ones also form_key
     *
     * @throws MeetingException frozen, not_held, votes_more, votes, until, full
     */
    public static function save(Meeting $meeting, ?MeetingDecision $decision, array $data, string $userId): MeetingDecision
    {
        $kept = null;
        Meetings::under($meeting, function (Meeting $row, Business $business) use ($decision, $data, $userId, &$kept) {
            $new = $decision === null;

            if ($new && filled($data['form_key'] ?? null) && ($done = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                $kept = $done;

                return;
            }

            Meetings::isHeld($row);
            $one = $new ? (new MeetingDecision)->forceFill(['business_id' => $row->business_id, 'meeting_id' => $row->getKey(), 'created_by' => $userId, 'form_key' => $data['form_key'] ?? null]) : $row->decisions()->whereKey($decision->getKey())->lockForUpdate()->firstOrFail();

            if ($new) {
                $most = (int) MeetingSettings::get('decisions_max');
                $row->decisions()->count() >= $most && throw new MeetingException('full', ['n' => Display::number($most)]);
                $one->forceFill(['year' => $row->day->year, 'serial' => self::nextSerial($business, $row->day->year)]);
            }

            $one->fill(array_intersect_key($data, array_flip(['words', 'who_words', 'until_on'])));
            self::votes($row, $one, $data);
            $known = is_string($data['party_id'] ?? null) && Str::isUuid($data['party_id']) && DB::table('parties')->where('business_id', $row->business_id)->where('id', $data['party_id'])->exists();
            $one->forceFill(['party_id' => $known ? $data['party_id'] : null, 'who_words' => $known ? null : $one->who_words]);
            $one->until_on !== null && $one->until_on->lt($row->day) && throw new MeetingException('until', ['date' => Display::date($row->day)], 'until_on');

            // Only something to know, like "the accounts were agreed to": done on the day itself.
            if ($data['nothing'] ?? false) {
                $one->forceFill(['state' => MeetingDecision::DONE, 'state_on' => $row->day->toDateString(), 'state_words' => null, 'until_on' => null, 'party_id' => null, 'who_words' => null]);
            } elseif ($new || self::onlyToKnow($one, $row)) {
                $one->forceFill(['state' => MeetingDecision::OPEN, 'state_on' => null]);
            }

            $one->save();
            Meetings::log($new ? 'decision' : 'decision_changed', $row, number: $one->numberLabel());
            $kept = $one;
        });

        return $kept;
    }

    /** Written by mistake. @throws MeetingException frozen, not_held */
    public static function delete(MeetingDecision $decision): void
    {
        Meetings::under($decision->meeting, function (Meeting $row) use ($decision) {
            Meetings::isHeld($row);
            $one = $row->decisions()->whereKey($decision->getKey())->firstOrFail();
            Meetings::log('decision_deleted', $row, number: $one->numberLabel());
            $one->delete();
        });
    }

    /** Done, dropped, or open again; also after the minutes were approved. @throws MeetingException dropped_why */
    public static function state(MeetingDecision $decision, string $state, ?string $words): MeetingDecision
    {
        $kept = null;
        Meetings::under($decision->meeting, function (Meeting $row) use ($decision, $state, $words, &$kept) {
            $one = $row->decisions()->whereKey($decision->getKey())->lockForUpdate()->firstOrFail();
            $state === MeetingDecision::DROPPED && blank($words) && throw new MeetingException('dropped_why', [], 'state_words');
            $one->forceFill(['state' => $state, 'state_on' => $state === MeetingDecision::OPEN ? null : MeetingSettings::today(), 'state_words' => $words])->save();
            Meetings::log('decision_'.$state, $row, number: $one->numberLabel());
            $kept = $one;
        });

        return $kept;
    }

    public static function query(Business $business): Builder
    {
        return MeetingDecision::query()->withoutGlobalScope('business')->where('meeting_decisions.business_id', $business->getKey());
    }

    /** The list of all decisions: open ones first, the soonest last day on top, then the newest. $show: all, open, late, done. */
    public static function list(Business $business, string $show, string $words): Builder
    {
        $today = MeetingSettings::today();

        return self::search(self::query($business), $words)
            ->when($show === 'open', fn (Builder $q) => $q->where('state', MeetingDecision::OPEN))
            ->when($show === 'late', fn (Builder $q) => $q->where('state', MeetingDecision::OPEN)->where('until_on', '<', $today))
            ->when($show === 'done', fn (Builder $q) => $q->where('state', '!=', MeetingDecision::OPEN))
            ->orderByRaw("case state when 'open' then 0 else 1 end")->orderByRaw("case when state = 'open' then until_on end asc nulls last")->orderByDesc('year')->orderByDesc('serial')->orderBy('id');
    }

    /** By words, by who does it, and by the number ("২০২৬/৩" or "৩"). */
    private static function search(Builder $query, string $words): Builder
    {
        if ($words === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';
        $digits = (string) BanglaInput::digits($words);
        preg_match('#^(?:(\d{4})\s*/\s*)?(\d{1,6})$#', $digits, $number);

        return $query->where(function (Builder $q) use ($like, $number) {
            $q->whereRaw('lower(words) like ?', [$like])->orWhereRaw('lower(who_words) like ?', [$like])
                ->orWhereIn('party_id', DB::table('parties')->select('id')->whereColumn('parties.business_id', 'meeting_decisions.business_id')->whereRaw('lower(name) like ?', [$like]));
            $number !== [] && $q->orWhere(fn (Builder $w) => $w->where('serial', (int) $number[2])->when($number[1] !== '', fn (Builder $y) => $y->where('year', (int) $number[1])));
        });
    }

    private static function nextSerial(Business $business, int $year): int
    {
        return (int) self::query($business)->where('year', $year)->max('serial') + 1;
    }

    /** Was it one with nothing to do until now? */
    private static function onlyToKnow(MeetingDecision $one, Meeting $row): bool
    {
        return $one->state === MeetingDecision::DONE && $one->state_words === null && $one->state_on?->equalTo($row->day) === true;
    }

    /** @param array<string, mixed> $data */
    private static function votes(Meeting $row, MeetingDecision $one, array $data): void
    {
        if (($data['vote'] ?? 'all') === 'all') {
            $one->forceFill(['all_agreed' => true, 'votes_for' => null, 'votes_against' => null, 'votes_none' => null]);

            return;
        }

        $votes = ['votes_for' => (int) ($data['votes_for'] ?? 0), 'votes_against' => (int) ($data['votes_against'] ?? 0), 'votes_none' => (int) ($data['votes_none'] ?? 0)];
        array_sum($votes) < 1 && throw new MeetingException('votes', [], 'votes_for');
        // With equal votes the chair may have a second one.
        $row->came_count !== null && array_sum($votes) > $row->came_count + 1 && throw new MeetingException('votes_more', ['n' => Display::number($row->came_count)], 'votes_for');
        $one->forceFill(['all_agreed' => false] + $votes);
    }
}
