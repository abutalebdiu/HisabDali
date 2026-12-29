<?php

namespace App\Modules\DiagReady\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientConsents;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPatients\Support\PatientHouses;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagReady\Models\DiagMessage;
use App\Modules\EduMessages\Support\GuardianSms;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M77.05 "Your papers are ready" by SMS, paid from the SMS the centre bought
 * (M22): once for a bill, and once more when nobody came for some days. Only
 * while the gate of the centres is open and with the patient's own yes to
 * SMS. By itself only when the centre switched it on, some minutes after the
 * last tick; by hand after it was shown what it costs. The text has the name
 * the centre wrote for SMS, the number of the bill and its hours: never the
 * patient, a test, the word report, or a sum. The way of
 * ChamberSerials\Support\SerialSms. Added by hand (batch 45).
 */
final class PaperSms
{
    /** Purpose in the list of SMS (M22). */
    public const PURPOSE = 'diag_ready';

    private const HOUSE = PatientHouses::DIAGNOSTIC;

    // --------------------------------------------------------------- by itself

    /** The job of every few minutes. @return int how many were sent */
    public static function run(): int
    {
        if (! self::open() || PatientGate::row(self::HOUSE) === null) {
            return 0;
        }

        $sent = 0;
        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("(COALESCE(settings->'diag_ready'->>'sms', 'false') = 'true' OR COALESCE(settings->'diag_ready'->>'again', '0') <> '0')")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M77')->where('enabled', true))
            ->orderBy('id')->each(function (Business $business) use (&$sent) {
                foreach ([DiagMessage::READY, DiagMessage::AGAIN] as $kind) {
                    foreach (self::due($business, $kind) as $id) {
                        try {
                            $state = self::byItself($business, (string) $id, $kind);
                        } catch (Throwable $e) {
                            // One bill never stops the others.
                            Log::warning('diag_messages failed', ['bill' => (string) $id, 'error' => $e::class]);

                            continue;
                        }

                        $sent += $state === DiagMessage::SENT ? 1 : 0;

                        if ($state === 'empty') {
                            return;
                        }
                    }
                }
            });

        return $sent;
    }

    /** Bills that would get one by itself now; those of long ago never, so that switching it on writes to nobody of last month. @return list<string> */
    private static function due(Business $business, string $kind): array
    {
        $set = ReadySettings::of($business);

        if (! $set['sms'] && $kind === DiagMessage::READY || $set['again'] === 0 && $kind === DiagMessage::AGAIN) {
            return [];
        }

        $told = fn (string $what) => fn ($q) => $q->selectRaw('1')->from('diag_messages as m')->whereColumn('m.bill_id', 'diag_bills.id')->where('m.kind', $what);
        $all = Ready::uncollected($business)->whereNotNull('patient_id')->whereDoesntHave('live', fn ($q) => $q->whereNull('ready_at'))->whereNotExists($told($kind));
        $fresh = (int) ReadySettings::get('fresh_days');

        if ($kind === DiagMessage::READY) {
            $all->whereDoesntHave('live', fn ($q) => $q->where('ready_at', '>', now()->subMinutes((int) ReadySettings::get('wait_minutes'))))->whereHas('live', fn ($q) => $q->where('ready_at', '>=', now()->subDays($fresh)));
        } else {
            $all->whereExists(fn ($q) => $told(DiagMessage::READY)($q)->where('m.state', DiagMessage::SENT)->whereBetween('m.created_at', [now()->subDays($set['again'] + $fresh), now()->subDays($set['again'])]));
        }

        return $all->limit((int) ReadySettings::get('sms_max'))->get()->map(fn (DiagBill $b) => (string) $b->getKey())->all();
    }

    // --------------------------------------------------------------- by hand

    /** Which SMS is next for a bill: all ready, some ready, or once more after the days of the setting. */
    public static function next(Business $business, DiagBill $bill): string
    {
        if (Ready::papers($bill) === 'part') {
            return DiagMessage::PART;
        }

        $days = ReadySettings::of($business)['again'];
        $sent = $days === 0 ? null : self::rows($business)->where('bill_id', $bill->getKey())->where('kind', DiagMessage::READY)->where('state', DiagMessage::SENT)->value('created_at');

        return $sent !== null && CarbonImmutable::parse($sent)->addDays($days)->isPast() ? DiagMessage::AGAIN : DiagMessage::READY;
    }

    /**
     * How it stands with one SMS of a bill.
     *
     * @return array{block: ?string, body: ?string, preview: ?array{count: int, segments: int, balance: int, enough: bool}} block: shut, nobody, not_agreed, no_mobile, sms_name, over, told, hours; null = can go now
     */
    public static function state(Business $business, DiagBill $bill, string $kind): array
    {
        $open = PatientGate::open($business, self::HOUSE);
        $patient = $open ? $bill->patient : null;
        $mobile = BusinessSms::normalizeMobile($patient?->mobile());
        $papers = Ready::papers($bill);
        $block = match (true) {
            ! $open => 'shut',
            $patient === null || $patient->isWiped() => 'nobody',
            ! PatientConsents::sms($business, [(string) $patient->getKey()])[(string) $patient->getKey()] => 'not_agreed',
            $mobile === null => 'no_mobile',
            blank(ReadySettings::of($business)['sms_name']) => 'sms_name',
            $papers !== ($kind === DiagMessage::PART ? 'part' : 'ready') => 'over',
            self::rows($business)->where('bill_id', $bill->getKey())->where('kind', $kind)->where('state', '!=', DiagMessage::FAILED)->exists() => 'told',
            default => null,
        };

        if ($block !== null) {
            return ['block' => $block, 'body' => null, 'preview' => null];
        }

        $body = self::text($business, $bill, $kind);

        return ['block' => self::open() ? null : 'hours', 'body' => $body, 'preview' => BusinessSms::preview($business, [[$mobile, $body]])];
    }

    /** By hand. @throws ChamberException sms_<block>, sms_balance, sms_failed */
    public static function send(Business $business, DiagBill $bill, string $userId): void
    {
        $kind = self::next($business, $bill);
        $state = self::state($business, $bill, $kind);
        $no = fn (string $why, array $values = []) => new ChamberException('sms_'.$why, $values, 'sms', 'diag_ready');
        $state['block'] === null || throw $no($state['block'], $state['block'] === 'hours' ? self::hourWords() : []);
        $state['preview']['enough'] || throw $no('balance');
        $done = self::go($business, $bill, $kind, (string) $state['body'], $userId, false);
        $done === 'empty' && throw $no('balance');
        $done === DiagMessage::FAILED && throw $no('failed');
        $done === DiagMessage::SENT && Audit::record('health.diagnostic.message.sent', $bill, summary: __('diag_ready.audit.sms', ['bill' => $bill->label('bn')], 'bn'), meta: ['segments' => $state['preview']['segments']], business: $business);
    }

    // ----------------------------------------------------------------- words

    /** The SMS; also to copy while none can go. Number of the bill, hours, and that something is owed only when the centre wants that said. */
    public static function text(Business $business, DiagBill $bill, string $kind): string
    {
        $set = ReadySettings::of($business);
        $owed = $set['owed'] && Bills::owed($bill) > 0;

        return GuardianSms::words($business, fn () => implode(' ', array_filter([
            blank($set['sms_name']) ? null : $set['sms_name'].':',
            __('diag_ready.sms.'.$kind, ['n' => ChamberSettings::num($bill->number)]),
            blank($set['hours']) ? null : __('diag_ready.sms.hours', ['hours' => rtrim($set['hours'], ' ।.')]),
            $owed ? __('diag_ready.sms.owed') : null,
        ])));
    }

    /** Is it an hour in which SMS go? */
    public static function open(): bool
    {
        [$from, $until] = (array) ReadySettings::get('sms_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        return $hour >= $from && $hour < $until;
    }

    /** @return array{from: string, until: string} */
    public static function hourWords(): array
    {
        [$from, $until] = (array) ReadySettings::get('sms_hours');

        return ['from' => Hours::clock(sprintf('%02d:00', $from)), 'until' => Hours::clock(sprintf('%02d:00', $until))];
    }

    /** May the reader of the list of SMS not see that and to whom one went (SmsMessage::shownBody, veiled)? */
    public static function veiled(): bool
    {
        $business = CurrentBusiness::get();

        return ! $business instanceof Business || ! PatientGate::names($business, self::HOUSE);
    }

    /** May the reader open the page of the SMS of a bill? Whether it has a patient who agreed is a matter of patient.view; while the gate is shut there is only a text to copy. */
    public static function opens(Business $business): bool
    {
        return Access::allows('health.diagnostic.message.send') && (PatientGate::names($business, self::HOUSE) || ! PatientGate::open($business, self::HOUSE));
    }

    /** What went for these bills: bill id => kind => state. @param list<string> $ids @return array<string, array<string, string>> */
    public static function of(Business $business, array $ids): array
    {
        $out = [];

        foreach (self::rows($business)->whereIn('bill_id', $ids)->get(['bill_id', 'kind', 'state']) as $m) {
            $out[(string) $m->bill_id][$m->kind] = $m->state;
        }

        return $out;
    }

    /** The name of a patient is taken off: his number goes out of the list of SMS too. */
    public static function unlink(string $patientId): void
    {
        self::unnumber(DB::table('diag_messages as m')->join('diag_bills as d', 'd.id', '=', 'm.bill_id')->where('d.patient_id', $patientId)->pluck('m.id')->all());
    }

    /** M01.05: the owner's account is deleted and his centres closed: who got an SMS goes, and no bill names a patient any more; the names themselves go with Patients::forget. */
    public static function forget(string $userId): void
    {
        DB::transaction(function () use ($userId) {
            $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->pluck('id')->all();
            DB::table('sms_messages')->whereIn('business_id', $closed)->where('purpose', self::PURPOSE)->update(['mobile' => '']);
            DB::table('diag_messages')->whereIn('business_id', $closed)->delete();
            DB::table('diag_bills')->whereIn('business_id', $closed)->update(['patient_id' => null]);
        });
    }

    // ---------------------------------------------------------------- inside

    /** @return Builder<DiagMessage> */
    private static function rows(Business $business): Builder
    {
        return DiagMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /** As it is at this moment: papers may have been collected since the run began. @return string|null sent, failed, empty; null = not possible */
    private static function byItself(Business $business, string $billId, string $kind): ?string
    {
        $bill = Ready::find($business, $billId);
        $state = $bill === null ? null : self::state($business, $bill, $kind);

        if ($state === null || $state['block'] !== null) {
            return null;
        }

        // Nothing is tried on an empty wallet: a number that cannot be written to stays out of the list of SMS too.
        if (! $state['preview']['enough']) {
            self::tellEmpty($business);

            return 'empty';
        }

        return self::go($business, $bill, $kind, (string) $state['body'], null, true);
    }

    /** The row is taken before the SMS goes, so nobody gets it twice. */
    private static function go(Business $business, DiagBill $bill, string $kind, string $body, ?string $userId, bool $byItself): ?string
    {
        // One that failed may be tried again by hand; its row goes, so nobody could find the number in the list of SMS any more when the name is taken off.
        $failed = self::rows($business)->where('bill_id', $bill->getKey())->where('kind', $kind)->where('state', DiagMessage::FAILED)->pluck('id')->all();
        self::unnumber($failed);
        $failed === [] || self::rows($business)->whereIn('id', $failed)->delete();
        $id = (new DiagMessage)->newUniqueId();

        if (DiagMessage::query()->withoutGlobalScope('business')->toBase()->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'bill_id' => $bill->getKey(), 'kind' => $kind, 'by_itself' => $byItself, 'state' => DiagMessage::SENDING, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
            return null;
        }

        $row = self::rows($business)->findOrFail($id);

        try {
            $message = BusinessSms::send($business, (string) $bill->patient->mobile(), $body, self::PURPOSE, null, $row, $userId);
        } catch (Throwable $e) {
            Log::warning('diag_messages.sms failed', ['id' => $id, 'error' => $e::class]);
            $row->forceFill(['state' => DiagMessage::FAILED])->save();

            return DiagMessage::FAILED;
        }

        if ($message->status === SmsMessage::NO_BALANCE) {
            // Nothing went out: it can be tried again when there are SMS.
            self::unnumber([$id]);
            $row->delete();
            self::tellEmpty($business);

            return 'empty';
        }

        $ok = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
        $row->forceFill(['state' => $ok ? DiagMessage::SENT : DiagMessage::FAILED, 'sms_message_id' => $message->getKey()])->save();

        return $row->state;
    }

    /** The number goes out of the SMS of these rows; every SMS names its row (BusinessSms ref), also one that failed. @param list<string> $messageIds of diag_messages */
    private static function unnumber(array $messageIds): void
    {
        $messageIds === [] || DB::table('sms_messages')->where('ref_type', (new DiagMessage)->getMorphClass())->whereIn('ref_id', array_map(strval(...), $messageIds))->update(['mobile' => '']);
    }

    /** One line in the app in a month, not one for every SMS that did not go. */
    private static function tellEmpty(Business $business): void
    {
        Notify::send($business, null, 'diag.sms_empty', ['title_key' => 'diag_ready.sms_empty.title', 'body_key' => 'diag_ready.sms_empty.body', '_dedupe' => $business->getKey().':'.substr(ChamberSettings::today(), 0, 7)], route('panel.diag_ready.settings', absolute: false));
    }
}
