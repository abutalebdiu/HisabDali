<?php

namespace App\Modules\FreeTime\Support;

use App\Models\Membership;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTime\Models\FreeClock;
use App\Modules\FreeTime\Models\FreeTime;
use Illuminate\Support\Facades\DB;

/**
 * M47.01 The clock of a member, kept on the server: closing the phone does
 * not stop it. One runs at a time; starting another stops the first and
 * writes its time. One that ran longer than clock_hours was forgotten: it
 * counts nothing until the person has typed how long the work took.
 * The only writer of free_clocks. Added by hand (batch 29).
 */
final class Clocks
{
    public static function of(?Membership $member): ?FreeClock
    {
        return $member === null ? null : FreeClock::query()->withoutGlobalScope('business')->where('membership_id', $member->getKey())->with('project.party')->first();
    }

    /** @throws FreeException over, forgotten (the clock that runs has to be settled first) */
    public static function start(FreeProject $project, Membership $member, ?string $words, bool $billable, string $userId): FreeClock
    {
        return DB::transaction(function () use ($project, $member, $words, $billable, $userId) {
            self::lock($member);
            $running = self::of($member);

            if ($running !== null && (string) $running->project_id === (string) $project->getKey()) {
                return $running;
            }

            $running !== null && self::stop($running, [], $userId);
            $project->refresh();

            if (! $project->isOpen()) {
                throw new FreeException('over', ['state' => $project->stateLabel()], 'project_id');
            }

            $clock = (new FreeClock)->forceFill(['business_id' => $project->business_id, 'membership_id' => $member->getKey(), 'project_id' => $project->getKey(), 'started_at' => now(), 'words' => filled($words) ? $words : null, 'billable' => $billable]);
            $clock->save();

            return $clock;
        });
    }

    /**
     * Stop and write the time, on the day it was started.
     *
     * @param  array<string, mixed>  $data  minutes (typed; needed when it was forgotten), words, billable
     * @return FreeTime|null null when it was stopped already
     *
     * @throws FreeException forgotten, and those of Time::add()
     */
    public static function stop(FreeClock $clock, array $data, string $userId): ?FreeTime
    {
        return DB::transaction(function () use ($clock, $data, $userId) {
            // The project before the clock: the order of every other writer.
            Projects::lock($clock->project);
            $row = FreeClock::query()->withoutGlobalScope('business')->whereKey($clock->getKey())->lockForUpdate()->first();

            if ($row === null) {
                return null;
            }

            $minutes = $data['minutes'] ?? null;

            if ($minutes === null && $row->isForgotten()) {
                throw new FreeException('forgotten', [], 'hours', 'free_time');
            }

            $time = Time::add($row->project, [
                'membership_id' => (string) $row->membership_id, 'on_day' => $row->started_at->timezone('Asia/Dhaka')->toDateString(), 'minutes' => $minutes ?? $row->minutes(), 'words' => $data['words'] ?? $row->words, 'billable' => $data['billable'] ?? $row->billable,
                'started_at' => $row->started_at, 'stopped_at' => $minutes === null ? now() : null,
            ], $userId);
            $row->delete();

            return $time;
        });
    }

    /** Let go without writing any time. */
    public static function drop(FreeClock $clock): void
    {
        FreeClock::query()->withoutGlobalScope('business')->whereKey($clock->getKey())->delete();
    }

    /** Two presses at once of the same member. */
    private static function lock(Membership $member): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['freelance.clock:'.$member->getKey()]);
    }

    /** Clocks that were forgotten and whose people were not told yet. @return \Illuminate\Support\Collection<int, FreeClock> */
    public static function forgotten(): \Illuminate\Support\Collection
    {
        return FreeClock::query()->withoutGlobalScope('business')->whereNull('told_at')->where('started_at', '<', now()->subHours((int) FreeSettings::get('clock_hours')))->with(['project', 'membership'])->orderBy('started_at')->limit(500)->get();
    }
}
