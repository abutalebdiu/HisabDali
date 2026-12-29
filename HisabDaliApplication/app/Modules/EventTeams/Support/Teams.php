<?php

namespace App\Modules\EventTeams\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\EventCosts\Support\EventCostException;
use App\Modules\EventTeams\Models\EventTeam;
use App\Modules\EventTeams\Models\EventTeamJob;
use App\Support\Audit\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M68.04 Cooks and hired teams: the only writer of event_teams and
 * event_team_jobs. A team is a supplier, never one of the staff. For an event
 * it is asked, sure, done or called off; when the work is done its bill is
 * one cost of the event (Costs, 5953), owed to it (2010) or paid at once.
 * Added by hand (batch 40).
 */
final class Teams
{
    /**
     * @param  array{party_id?: ?string, who?: ?string, trade: string, usual_rate?: ?string, note?: ?string, is_active: bool}  $data
     *
     * @throws EventCostException supplier, team_name, team_there
     */
    public static function save(Business $business, ?EventTeam $team, array $data): EventTeam
    {
        return DB::transaction(function () use ($business, $team, $data) {
            Costs::lock($business);
            $row = $team === null ? new EventTeam : EventTeam::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($team->getKey());
            $new = ! $row->exists;

            if ($new) {
                $party = Costs::supplier($business, $data) ?? throw new EventCostException('team_name', [], 'who');
                EventTeam::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->exists() && throw new EventCostException('team_there', ['name' => $party->name], filled($data['party_id'] ?? null) ? 'party_id' : 'who');
                $row->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey()]);
            }

            $row->forceFill(['trade' => $data['trade'], 'usual_rate' => $data['usual_rate'] ?? null, 'note' => $data['note'] ?? null, 'is_active' => $data['is_active']])->save();
            Audit::record('service.events.team.'.($new ? 'created' : 'updated'), $row->load('party'), summary: __('event_teams.audit.'.($new ? 'created' : 'updated'), ['name' => $row->party?->name], 'bn'), business: $business);

            return $row;
        });
    }

    /** Only a team that was never asked; the supplier stays. @throws EventCostException team_used */
    public static function delete(EventTeam $team): void
    {
        DB::transaction(function () use ($team) {
            Costs::lock((string) $team->business_id);
            $team->jobs()->exists() && throw new EventCostException('team_used');
            Audit::record('service.events.team.deleted', $team->load('party'), summary: __('event_teams.audit.deleted', ['name' => $team->party?->name], 'bn'), business: (string) $team->business_id);
            $team->delete();
        });
    }

    /**
     * @param  array{team_id?: string, words?: ?string, agreed_paisa: ?int, state: string}  $data
     *
     * @throws EventCostException team, billed
     */
    public static function job(EventBooking $booking, ?EventTeamJob $job, array $data, string $userId): EventTeamJob
    {
        return DB::transaction(function () use ($booking, $job, $data, $userId) {
            Costs::lock((string) $booking->business_id);
            $row = $job === null ? new EventTeamJob : self::locked($job);
            $new = ! $row->exists;

            if ($new) {
                $team = EventTeam::query()->withoutGlobalScope('business')->where('business_id', $booking->business_id)->find($data['team_id'] ?? null) ?? throw new EventCostException('team', [], 'team_id');
                $row->forceFill(['business_id' => $booking->business_id, 'operation_id' => $booking->operation_id, 'team_id' => $team->getKey(), 'created_by' => $userId]);
            } elseif ($row->isBilled() && $data['state'] !== EventTeamJob::DONE) {
                throw new EventCostException('billed', ['number' => $row->voucher->number], 'state');
            }

            $before = $row->state;
            $row->forceFill(['words' => $data['words'] ?? null, 'agreed_paisa' => $data['agreed_paisa'], 'state' => $data['state']])->save();
            $row->load(['team.party', 'booking.operation']);
            Audit::record('service.events.team.'.($new ? 'asked' : 'job_updated'), $row, summary: __('event_teams.audit.'.($new ? 'asked' : 'job_updated'), ['who' => $row->auditLabel(), 'state' => __('event_teams.states.'.$row->state, [], 'bn')], 'bn'), meta: ['from' => $before, 'to' => $row->state], business: (string) $row->business_id);

            return $row;
        });
    }

    /**
     * "বিল লিখুন": the work is done, once.
     *
     * @param  array<string, mixed>  $data  paisa, day, paid_paisa, account_id, note, receipt_no, form_key as Costs::write() takes them
     *
     * @throws EventCostException billed, job_off
     */
    public static function bill(EventTeamJob $job, array $data, string $userId, ?UploadedFile $photo = null): Voucher
    {
        return DB::transaction(function () use ($job, $data, $userId, $photo) {
            Costs::lock((string) $job->business_id);
            $row = self::locked($job)->load(['team.party', 'booking']);

            if ($row->isBilled()) {
                return $row->voucher->client_uuid === strtolower((string) $data['form_key']) ? $row->voucher : throw new EventCostException('billed', ['number' => $row->voucher->number]);
            }

            $row->state === EventTeamJob::OFF && throw new EventCostException('job_off');
            $voucher = Costs::write(Business::query()->findOrFail($row->business_id), $row->booking, ['kind' => 'cook', 'party_id' => (string) $row->team->party_id, 'words' => implode(', ', array_filter([$row->team->tradeLabel('bn'), $row->words]))] + $data, $userId, $photo);
            $row->forceFill(['voucher_id' => $voucher->getKey(), 'state' => EventTeamJob::DONE])->save();

            return $voucher;
        });
    }

    /** The same team at another event of that day. @param Collection<int, EventTeamJob> $jobs with booking @return array<string, string> job id => title of the other event */
    public static function twice(Collection $jobs): array
    {
        $on = $jobs->filter(fn (EventTeamJob $j) => $j->state !== EventTeamJob::OFF && $j->booking !== null && $j->booking->isStanding());

        if ($on->isEmpty()) {
            return [];
        }

        $others = EventTeamJob::query()->withoutGlobalScope('business')->whereIn('team_id', $on->pluck('team_id')->unique())->where('state', '!=', EventTeamJob::OFF)->whereHas('booking', fn ($q) => $q->withoutGlobalScope('business')->standing()->whereIn('event_on', $on->map(fn ($j) => $j->booking->event_on->toDateString())->unique()->values()))->with('booking')->get();

        return $on->mapWithKeys(fn (EventTeamJob $j) => [(string) $j->getKey() => $others->first(fn (EventTeamJob $o) => $o->team_id === $j->team_id && $o->operation_id !== $j->operation_id && $o->booking->event_on->equalTo($j->booking->event_on))?->booking->title])->filter()->all();
    }

    /** Teams that are still called. @return array<string, string> id => "name (trade)" */
    public static function options(Business $business): array
    {
        return EventTeam::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('is_active', true)->with('party')->get()->sortBy(fn (EventTeam $t) => array_search($t->trade, EventTeam::TRADES, true).$t->party?->name)->mapWithKeys(fn (EventTeam $t) => [(string) $t->getKey() => $t->label()])->all();
    }

    private static function locked(EventTeamJob $job): EventTeamJob
    {
        return EventTeamJob::query()->withoutGlobalScope('business')->whereKey($job->getKey())->lockForUpdate()->with('voucher')->firstOrFail();
    }
}
