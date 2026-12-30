<?php

namespace App\Modules\GarageReminders\Support;

use App\Models\Business;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageReminders\Models\GarageMessage;
use App\Modules\GarageReminders\Models\GarageReminder;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M84.05 Customers of a garage hear by SMS that the vehicle is ready, or that
 * a next service comes, paid from the SMS the garage bought; the way of
 * RepairSms\Support\ReadySms and VetVaccines\Support\VaccineSms. Both start
 * off. The job of every few minutes sends only to those who agreed, between 9
 * AM and 8 PM, at most so many a day and a month (typed by the owner), once
 * for a job and once for a next service. "Ready" waits some minutes after the
 * press, so that a press by mistake can be taken back. By hand (sendTo) the
 * same holds, whether the switch is on or not. The row is taken before the
 * message goes, so nobody is told twice. The only writer of garage_messages.
 * Added by hand (batch 47).
 */
final class GarageSms
{
    /** kind of message => purpose of the SMS. */
    public const PURPOSE = [GarageMessage::READY => 'garage_ready', GarageMessage::SERVICE => 'garage_service'];

    /** The job. @return array{sent: int, failed: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0];

        // Stopped half way: it may have gone out, so it is never sent again by itself.
        GarageMessage::query()->withoutGlobalScope('business')->where('state', GarageMessage::SENDING)->where('updated_at', '<', now()->subMinutes((int) SmsRules::get('sms_stuck_minutes')))
            ->update(['state' => GarageMessage::FAILED, 'reason' => 'interrupted', 'updated_at' => now()]);

        if (! SmsRules::isOpenHour()) {
            return $done;
        }

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("'1' IN (COALESCE(settings->'garage_sms'->>'ready', '0'), COALESCE(settings->'garage_sms'->>'service', '0'))")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M84')->where('enabled', true))
            ->orderBy('id')->each(function (Business $business) use (&$done) {
                try {
                    foreach (self::forBusiness($business) as $state => $count) {
                        $done[$state] += $count;
                    }
                } catch (Throwable $e) {
                    // One garage never stops the others. The kind of the error only: the words of a database error may hold a mobile.
                    Log::warning('garage_sms failed', ['business' => (string) $business->getKey(), 'error' => $e::class]);
                }
            });

        return $done;
    }

    /** @return array{sent: int, failed: int} */
    public static function forBusiness(Business $business): array
    {
        $done = ['sent' => 0, 'failed' => 0];
        $items = self::ready($business)->concat(self::service($business));

        // One that failed is for a call, not for a second SMS by itself.
        foreach ($items->filter(fn (SmsItem $i) => $i->noSms === null && $i->told === null)->take((int) SmsRules::get('sms_batch')) as $item) {
            $state = self::go($business, $item, false);

            if ($state === 'empty') {
                self::tellEmpty($business);

                break;
            }
            if ($state === 'limit') {
                break;
            }

            isset($done[$state]) && $done[$state]++;
        }

        return $done;
    }

    /** By hand, for one that is in the list. @throws ReminderException sms_gone, sms_<why>, sms_told, sms_hour, sms_empty, sms_limit, sms_no_limits, sms_failed */
    public static function sendTo(Business $business, SmsItem $item, string $userId): void
    {
        $set = SmsRules::of($business);
        $item->noSms === null || throw new ReminderException('sms_'.$item->noSms);
        $item->isTold() && throw new ReminderException('sms_told');
        $set['sms_day'] !== null && $set['sms_month'] !== null || throw new ReminderException('sms_no_limits');
        SmsRules::isOpenHour() || throw new ReminderException('sms_hour');
        $state = self::go($business, $item, true, $userId);
        $state === 'sent' || throw new ReminderException('sms_'.$state);
    }

    /** Called, or told in some other way. @throws ReminderException sms_told */
    public static function told(Business $business, SmsItem $item, string $userId): void
    {
        DB::transaction(function () use ($business, $item, $userId) {
            self::take($business, $item, GarageMessage::TOLD, $userId) || throw new ReminderException('sms_told');
            $item->reminder === null || Reminders::told($item->reminder);
        });
    }

    /** Pressed by mistake: only what a person told, never an SMS that went. One whose SMS had failed before stays failed. */
    public static function untold(Business $business, SmsItem $item): void
    {
        DB::transaction(function () use ($business, $item) {
            [$column, $id] = $item->ref();
            $mine = fn () => self::rows($business)->where($column, $id)->where('state', GarageMessage::TOLD);
            // An SMS was tried before the call and may have gone after all: he is never sent a second one by itself.
            $gone = $mine()->whereNotNull('reason')->update(['state' => GarageMessage::FAILED, 'updated_at' => now()]) + $mine()->delete();
            $gone > 0 && $item->reminder !== null && Reminders::told($item->reminder, false);
        });
    }

    // --------------------------------------------------------------- reading

    /** Vehicles whose work is done and that stand ready since some minutes, not for days. @return Collection<int, SmsItem> */
    public static function ready(Business $business, ?string $jobId = null): Collection
    {
        if ($jobId === null && ! SmsRules::on($business, 'ready')) {
            return collect();
        }

        $jobs = GarageJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', GarageJob::READY)->whereNotNull('ready_at')->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', GarageJob::DONE))
            // One that went home before and is ready again only because its bill was taken back: he has had it already.
            ->whereNotExists(fn ($m) => $m->selectRaw('1')->from('garage_job_moves')->whereColumn('garage_job_moves.job_id', 'garage_jobs.id')->where('to_step', GarageJob::DELIVERED))
            ->when($jobId !== null, fn ($q) => $q->whereKey($jobId), fn ($q) => $q->where('ready_at', '<=', now()->subMinutes((int) SmsRules::get('ready_wait_minutes')))->where('ready_at', '>=', now()->subDays((int) SmsRules::get('ready_late_days')))
                ->whereNotExists(fn ($m) => $m->selectRaw('1')->from('garage_messages')->whereColumn('garage_messages.job_id', 'garage_jobs.id')))
            ->with(['party', 'vehicle'])->orderBy('ready_at')->orderBy('id')->limit((int) SmsRules::get('list_max'))->get();

        return self::items($business, GarageMessage::READY, $jobs, fn (GarageJob $j) => [$j->party, $j->vehicle, $j, null]);
    }

    /** Next services of today and so many days ahead; not those written today: he was here. @return Collection<int, SmsItem> */
    public static function service(Business $business): Collection
    {
        $set = SmsRules::of($business);

        if ($set['service'] !== 1 || $set['before'] === null) {
            return collect();
        }

        $today = Reminders::today();
        $rows = Reminders::waiting($business)->whereBetween('look_on', [$today, CareWords::after($today, $set['before'], 'day')])->where('created_at', '<', SmsRules::now()->startOfDay()->utc())
            ->whereDoesntHave('message')->with('vehicle.party')->orderBy('look_on')->orderBy('id')->limit((int) SmsRules::get('list_max'))->get();

        return self::ofReminders($business, $rows);
    }

    /** One that waits, or null. */
    public static function item(Business $business, GarageReminder $reminder): ?SmsItem
    {
        $row = Reminders::waiting($business)->with('vehicle.party')->find($reminder->getKey());

        return $row === null ? null : self::ofReminders($business, collect([$row]))->first();
    }

    /** For the lists: whom to call, what was done. @param Collection<int, GarageReminder> $rows with vehicle.party @return Collection<string, SmsItem> by id of the reminder */
    public static function ofReminders(Business $business, Collection $rows): Collection
    {
        // Whose vehicle it is now.
        return self::items($business, GarageMessage::SERVICE, $rows, fn (GarageReminder $r) => [$r->vehicle->party, $r->vehicle, null, $r]);
    }

    /** SMS of this day and month, those that are on their way included. @return array{day: int, month: int} */
    public static function used(Business $business): array
    {
        $now = SmsRules::now();
        $row = self::rows($business)->whereIn('state', [GarageMessage::SENT, GarageMessage::SENDING])->whereBetween('day', [$now->startOfMonth()->toDateString(), $now->endOfMonth()->toDateString()])
            ->selectRaw('COUNT(*) as month_count, COUNT(*) FILTER (WHERE day = ?) as day_count', [$now->toDateString()])->toBase()->first();

        return ['day' => (int) $row->day_count, 'month' => (int) $row->month_count];
    }

    /** What a month can cost at most, for the page with the switches; null while there are no limits. @return array{messages: ?int, parts: int, month: ?int, balance: int} */
    public static function cost(Business $business): array
    {
        $set = SmsRules::of($business);
        $locale = SmsRules::locale($business);
        $messages = $set['sms_day'] === null || $set['sms_month'] === null ? null : min($set['sms_month'], $set['sms_day'] * 31);
        $parts = max(array_map(fn (string $kind) => SmsWords::mostParts($business, SmsWords::template($business, $kind, $locale), $locale), SmsRules::SWITCHES));

        return ['messages' => $messages, 'parts' => $parts, 'month' => $messages === null ? null : $messages * $parts, 'balance' => (int) SmsWallet::balance($business)];
    }

    /** Every night: who was told long ago is nobody's business any more; of a vehicle or a service that still waits it stays. */
    public static function purge(): int
    {
        return \App\Support\Privacy\Retention::free(DB::table('garage_messages'), 'mobile_numbers', 'business_id')->where('day', '<', SmsRules::now()->subMonths((int) SmsRules::get('keep_months'))->toDateString())
            ->where(fn ($q) => $q->whereNull('job_id')->orWhereNotIn('job_id', DB::table('garage_jobs')->where('state', GarageJob::READY)->select('id')))
            ->where(fn ($q) => $q->whereNull('reminder_id')->orWhereNotIn('reminder_id', DB::table('garage_reminders')->where('state', GarageReminder::OPEN)->select('id')))->delete();
    }

    /** The owner deletes the account: nobody is told anything from the closed garages. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('garage_messages')->whereIn('business_id', $closed)->delete();
        DB::table('garage_consents')->whereIn('business_id', $closed)->delete();
    }

    // ----------------------------------------------------------------- steps

    /** @return Collection<string, SmsItem> by id of the job or the reminder */
    private static function items(Business $business, string $kind, Collection $rows, \Closure $facts): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $facts = $rows->mapWithKeys(fn ($r) => [(string) $r->getKey() => $facts($r)]);
        $agreed = Consents::among($business, $facts->map(fn (array $f) => (string) $f[0]->getKey())->unique()->values()->all());
        $column = $kind === GarageMessage::READY ? 'job_id' : 'reminder_id';
        $told = self::rows($business)->whereIn($column, $facts->keys()->all())->with('by')->get()->keyBy($column);

        return $facts->map(function (array $f, string $id) use ($kind, $agreed, $told) {
            [$party, $vehicle, $job, $reminder] = $f;
            $yes = $agreed[(string) $party->getKey()] ?? null;

            return new SmsItem($kind, $party, $vehicle, $job, $reminder, $told->get($id), $yes, match (true) {
                blank($party->mobile) => 'no_mobile', $party->isArchived() => 'archived', (bool) $party->sms_opt_out => 'opted_out', $yes !== true => 'not_agreed', default => null,
            });
        });
    }

    /** @return 'sent'|'failed'|'empty'|'limit'|'told' */
    private static function go(Business $business, SmsItem $item, bool $byHand, ?string $userId = null): string
    {
        $body = SmsWords::text($business, $item);

        if (! BusinessSms::preview($business, [[$item->mobile(), $body]])['enough']) {
            return 'empty';
        }

        $row = DB::transaction(function () use ($business, $item, $byHand, $userId) {
            // One at a time for a garage, so that the limits hold.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['garage_sms:'.$business->getKey()]);
            // As it is now: the switch, the yes, the step or the day may have changed since the run began.
            $fresh = Business::query()->findOrFail($business->getKey());
            $set = SmsRules::of($fresh);
            $used = self::used($business);
            $now = $item->job !== null ? self::ready($fresh, (string) $item->job->getKey())->first() : self::item($fresh, $item->reminder);

            if ($set['sms_day'] === null || $set['sms_month'] === null || $used['day'] >= $set['sms_day'] || $used['month'] >= $set['sms_month']) {
                return 'limit';
            }
            if ((! $byHand && $set[$item->kind] !== 1) || $now === null || $now->noSms !== null || (string) $now->party->getKey() !== (string) $item->party->getKey() || ! self::take($business, $now, GarageMessage::SENDING, $userId)) {
                return 'told';
            }

            [$column, $id] = $item->ref();

            return self::rows($business)->where($column, $id)->sole();
        });

        if (is_string($row)) {
            return $row;
        }

        try {
            $message = BusinessSms::send($business, (string) $item->mobile(), $body, self::PURPOSE[$item->kind], $item->party, $row, $userId);
        } catch (Throwable $e) {
            Log::warning('garage_sms failed', ['id' => (string) $row->getKey(), 'error' => $e::class]);
            $row->forceFill(['state' => GarageMessage::FAILED, 'reason' => 'gateway_error'])->save();

            return 'failed';
        }

        if ($message->status === SmsMessage::NO_BALANCE) {
            // Nothing went out: it is tried again when there are SMS.
            $row->delete();

            return 'empty';
        }

        $sent = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
        $row->forceFill(['sms_message_id' => $message->getKey(), 'state' => $sent ? GarageMessage::SENT : GarageMessage::FAILED, 'reason' => $sent ? null : mb_substr((string) $message->error, 0, 60)])->save();
        $sent && $item->reminder !== null && Reminders::told($item->reminder);
        $sent && SmsRules::emptySince($business) !== null && SmsRules::setEmpty($business, false);

        return $sent ? 'sent' : 'failed';
    }

    /** Writes the row, or takes one whose SMS did not go; false when he was told already. */
    private static function take(Business $business, SmsItem $item, string $state, ?string $userId): bool
    {
        [$column, $id] = $item->ref();
        $values = ['party_id' => $item->party->getKey(), 'day' => Reminders::today(), 'state' => $state, 'created_by' => $userId, 'updated_at' => now()];

        return DB::table('garage_messages')->insertOrIgnore(['id' => (new GarageMessage)->newUniqueId(), 'business_id' => $business->getKey(), 'kind' => $item->kind, $column => $id, 'created_at' => now()] + $values) === 1
            || DB::table('garage_messages')->where('business_id', $business->getKey())->where($column, $id)->where('state', GarageMessage::FAILED)->update($values) === 1;
    }

    /** One notice in the app, not one for every SMS that could not go. */
    private static function tellEmpty(Business $business): void
    {
        if (SmsRules::setEmpty($business, true)) {
            Notify::send($business, null, 'garage.sms_empty', ['title_key' => 'garage_sms.sms_empty.title', 'body_key' => 'garage_sms.sms_empty.body', '_dedupe' => $business->getKey().':'.Reminders::today()], route('panel.garage_reminders.index', absolute: false));
        }
    }

    /** @return Builder<GarageMessage> */
    private static function rows(Business $business): Builder
    {
        return GarageMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
