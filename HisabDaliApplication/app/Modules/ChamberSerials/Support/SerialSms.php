<?php

namespace App\Modules\ChamberSerials\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientConsents;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Models\ChamberMessage;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\EduMessages\Support\GuardianSms;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M76.01 SMS on a serial, paid from the SMS the chamber bought (M22): the
 * number when it is given, "soon your turn", and the evening before. Only
 * while the gate is open and with the patient's own yes to SMS, each once for
 * a serial, never before everything is written down. By itself only what the
 * chamber switched on; by hand after it was shown what it costs. The text has
 * the name of the chamber as it was written for SMS, day, time and number:
 * never the patient, the kind of visit or a word about health. Added by hand
 * (batch 44).
 */
final class SerialSms
{
    /** Purpose in the list of SMS (M22). */
    public const PURPOSE = 'chamber_serial';

    // --------------------------------------------------------------- by itself

    /** After the serial is written: the number, when the chamber switched that on. */
    public static function later(ChamberSerial $serial, string $kind): void
    {
        $id = (string) $serial->getKey();
        self::after(function () use ($id, $kind) {
            $row = ChamberSerial::query()->withoutGlobalScope('business')->find($id);
            $row === null || self::byItself(Business::query()->findOrFail($row->business_id), $row, $kind);
        });
    }

    /** After somebody was called in: those who are expected, are not here yet and have only a few before them. */
    public static function nearLater(Business $business, string $day, string $from, ?string $place = null): void
    {
        if (! ChamberSettings::of($business)['sms_near'] || $day !== ChamberSettings::today()) {
            return;
        }

        self::after(function () use ($business, $day, $from, $place) {
            $few = (int) ChamberSettings::of($business)['near'];
            $rows = Serials::query($business)->where('day', $day)->where('from_time', $from)->when($place, fn ($q) => $q->where('place_id', $place))->whereIn('state', [ChamberSerial::BOOKED, ChamberSerial::WAITING])->orderBy('number')->limit($few + 1)->get();

            foreach ($rows as $ahead => $row) {
                // Who is marked as here needs no SMS.
                $row->state === ChamberSerial::BOOKED && self::byItself($business, $row, ChamberMessage::NEAR, $ahead);
            }
        });
    }

    /** The job of the evening: booked visits of tomorrow. Whose serial was sent to him today is not told twice. @return int how many were sent */
    public static function run(): int
    {
        [$from, $until] = (array) ChamberSettings::get('evening_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');
        $sent = 0;

        if ($now->hour < $from || $now->hour >= $until || PatientGate::row() === null) {
            return 0;
        }

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'chamber'->>'sms_before', 'false') = 'true'")->orderBy('id')->each(function (Business $business) use (&$sent, $now) {
            $rows = Serials::query($business)->where('day', $now->addDay()->toDateString())->where('state', ChamberSerial::BOOKED)->whereNotNull('patient_id')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('chamber_messages as m')->whereColumn('m.serial_id', 'chamber_serials.id')->where(fn ($w) => $w->where('m.kind', ChamberMessage::BEFORE)->orWhere(fn ($g) => $g->where('m.kind', ChamberMessage::GIVEN)->where('m.state', ChamberMessage::SENT)->where('m.created_at', '>=', $now->startOfDay()->utc()))))
                ->orderBy('from_time')->orderBy('number')->limit((int) ChamberSettings::get('sms_max'))->get();

            foreach ($rows as $row) {
                try {
                    $state = self::byItself($business, $row, ChamberMessage::BEFORE);
                } catch (Throwable $e) {
                    Log::warning('chamber_messages.before failed', ['serial' => (string) $row->getKey(), 'error' => $e::class]);

                    continue;
                }

                $sent += $state === ChamberMessage::SENT ? 1 : 0;

                if ($state === 'empty') {
                    break;
                }
            }
        });

        return $sent;
    }

    // --------------------------------------------------------------- by hand

    /**
     * How it stands with one SMS of a serial.
     *
     * @return array{block: ?string, body: ?string, preview: ?array{count: int, segments: int, balance: int, enough: bool}} block: shut, nobody, not_agreed, no_mobile, sms_name, over, told, hours; null = can go now
     */
    public static function state(Business $business, ChamberSerial $serial, string $kind, ?int $ahead = null): array
    {
        $mobile = PatientGate::open($business) ? BusinessSms::normalizeMobile($serial->patient?->mobile()) : null;
        $no = fn (string $why) => ['block' => $why, 'body' => null, 'preview' => null];
        $block = match (true) {
            ! PatientGate::open($business) => 'shut',
            $serial->patient === null || $serial->patient->isWiped() => 'nobody',
            ! PatientConsents::sms($business, [(string) $serial->patient_id])[(string) $serial->patient_id] => 'not_agreed',
            $mobile === null => 'no_mobile',
            blank(Places::smsName($business, $serial->place_id)) => 'sms_name',
            ! in_array($serial->state, [ChamberSerial::BOOKED, ChamberSerial::WAITING], true) || $serial->day->toDateString() < ChamberSettings::today() => 'over',
            ChamberMessage::query()->withoutGlobalScope('business')->where('serial_id', $serial->getKey())->where('kind', $kind)->where('state', '!=', ChamberMessage::FAILED)->exists() => 'told',
            default => null,
        };

        if ($block !== null) {
            return $no($block);
        }

        $body = self::text($business, $serial, $kind, $ahead);

        return ['block' => self::open() ? null : 'hours', 'body' => $body, 'preview' => BusinessSms::preview($business, [[$mobile, $body]])];
    }

    /** By hand: the number of a serial. @throws ChamberException sms_<block>, sms_balance, sms_failed */
    public static function send(Business $business, ChamberSerial $serial, string $userId): void
    {
        $state = self::state($business, $serial, ChamberMessage::GIVEN);
        $state['block'] === null || throw new ChamberException('sms_'.$state['block'], $state['block'] === 'hours' ? self::hourWords() : [], 'sms');
        $state['preview']['enough'] || throw new ChamberException('sms_balance', [], 'sms');
        $done = self::go($business, $serial, ChamberMessage::GIVEN, (string) $state['body'], $userId, false);
        $done === 'empty' && throw new ChamberException('sms_balance', [], 'sms');
        $done === ChamberMessage::FAILED && throw new ChamberException('sms_failed', [], 'sms');
        $done === ChamberMessage::SENT && Audit::record('health.chamber.message.sent', $serial, summary: __('chamber_serials.audit.sms', ['serial' => $serial->plain('bn')], 'bn'), meta: ['segments' => $state['preview']['segments']], business: $business);
    }

    // ----------------------------------------------------------------- words

    /** Day, time and number; the time of one patient is only "about". */
    public static function text(Business $business, ChamberSerial $serial, string $kind, ?int $ahead = null): string
    {
        return GuardianSms::words($business, function () use ($business, $serial, $kind, $ahead) {
            $about = Serials::about($serial, Serials::minutes($serial));
            $time = match (true) {
                $about !== null => __('chamber_serials.sms.about', ['time' => Hours::clock($about)]),
                $serial->from_time !== '' => __('chamber_serials.sms.from', ['time' => Hours::clock($serial->from_time)]),
                default => '',
            };

            return (string) __('chamber_serials.sms.'.($kind === ChamberMessage::NEAR && $ahead === 0 ? 'near_next' : $kind), [
                'chamber' => Places::smsName($business, $serial->place_id), 'n' => ChamberSettings::num($serial->number), 'date' => Display::date($serial->day), 'time' => $time, 'ahead' => ChamberSettings::num((int) $ahead),
            ]);
        });
    }

    /** Is it an hour in which SMS go? */
    public static function open(): bool
    {
        [$from, $until] = (array) ChamberSettings::get('sms_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        return $hour >= $from && $hour < $until;
    }

    /** @return array{from: string, until: string} */
    public static function hourWords(): array
    {
        [$from, $until] = (array) ChamberSettings::get('sms_hours');

        return ['from' => Hours::clock(sprintf('%02d:00', $from)), 'until' => Hours::clock(sprintf('%02d:00', $until))];
    }

    /** May the reader of the list of SMS not see that and to whom one went (SmsMessage::shownBody, veiled)? */
    public static function veiled(): bool
    {
        $business = CurrentBusiness::get();

        return ! $business instanceof Business || ! PatientGate::names($business);
    }

    /** What went for these serials: serial id => kind => state. @param list<string> $ids @return array<string, array<string, string>> */
    public static function of(Business $business, array $ids): array
    {
        $out = [];

        foreach (ChamberMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('serial_id', $ids)->get(['serial_id', 'kind', 'state']) as $m) {
            $out[(string) $m->serial_id][$m->kind] = $m->state;
        }

        return $out;
    }

    /** The name of a patient is taken off: his number goes out of the list of SMS too. */
    public static function unlink(string $patientId): void
    {
        self::unnumber(DB::table('chamber_messages as m')->join('chamber_serials as s', 's.id', '=', 'm.serial_id')->where('s.patient_id', $patientId)->pluck('m.id')->all());
    }

    /** M01.05: the owner's account is deleted and his chambers closed: who got an SMS goes. Called by Serials::forget. @param list<string> $businesses */
    public static function forget(array $businesses): void
    {
        DB::table('sms_messages')->whereIn('business_id', $businesses)->where('purpose', self::PURPOSE)->update(['mobile' => '']);
        DB::table('chamber_messages')->whereIn('business_id', $businesses)->delete();
    }

    // ---------------------------------------------------------------- inside

    /** @param \Closure(): void $do An SMS never spoils a serial that is written. */
    private static function after(\Closure $do): void
    {
        DB::afterCommit(function () use ($do) {
            try {
                $do();
            } catch (Throwable $e) {
                Log::warning('chamber_messages failed', ['error' => $e::class]);
            }
        });
    }

    /** @return string|null sent, failed, empty; null = not switched on or not possible */
    private static function byItself(Business $business, ChamberSerial $serial, string $kind, ?int $ahead = null): ?string
    {
        if (! ChamberSettings::of($business)['sms_'.$kind]) {
            return null;
        }

        $state = self::state($business, $serial, $kind, $ahead);

        if ($state['block'] !== null) {
            return null;
        }

        // Nothing is tried on an empty wallet: a number that cannot be written to stays out of the list of SMS too.
        if (! $state['preview']['enough']) {
            self::tellEmpty($business);

            return 'empty';
        }

        return self::go($business, $serial, $kind, (string) $state['body'], null, true);
    }

    /** The row is taken before the SMS goes, so nobody gets it twice. */
    private static function go(Business $business, ChamberSerial $serial, string $kind, string $body, ?string $userId, bool $byItself): ?string
    {
        // One that failed may be tried again; its row goes, so nobody could find the number in the list of SMS any more when the name is taken off.
        $failed = ChamberMessage::query()->withoutGlobalScope('business')->where('serial_id', $serial->getKey())->where('kind', $kind)->where('state', ChamberMessage::FAILED)->pluck('id')->all();
        self::unnumber($failed);
        $failed === [] || ChamberMessage::query()->withoutGlobalScope('business')->whereIn('id', $failed)->delete();
        $id = (new ChamberMessage)->newUniqueId();

        if (ChamberMessage::query()->withoutGlobalScope('business')->toBase()->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'serial_id' => $serial->getKey(), 'kind' => $kind, 'by_itself' => $byItself, 'state' => ChamberMessage::SENDING, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
            return null;
        }

        $row = ChamberMessage::query()->withoutGlobalScope('business')->findOrFail($id);

        try {
            $message = BusinessSms::send($business, (string) $serial->patient->mobile(), $body, self::PURPOSE, null, $row, $userId);
        } catch (Throwable $e) {
            Log::warning('chamber_messages.sms failed', ['id' => $id, 'error' => $e::class]);
            $row->forceFill(['state' => ChamberMessage::FAILED])->save();

            return ChamberMessage::FAILED;
        }

        if ($message->status === SmsMessage::NO_BALANCE) {
            // Nothing went out: it can be tried again when there are SMS.
            self::unnumber([$id]);
            $row->delete();
            self::tellEmpty($business);

            return 'empty';
        }

        $ok = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
        $row->forceFill(['state' => $ok ? ChamberMessage::SENT : ChamberMessage::FAILED, 'sms_message_id' => $message->getKey()])->save();

        return $row->state;
    }

    /** The number goes out of the SMS of these rows; every SMS names its row (BusinessSms ref), also one that failed. @param list<string> $messageIds of chamber_messages */
    private static function unnumber(array $messageIds): void
    {
        $messageIds === [] || DB::table('sms_messages')->where('ref_type', (new ChamberMessage)->getMorphClass())->whereIn('ref_id', array_map(strval(...), $messageIds))->update(['mobile' => '']);
    }

    /** One line in the app in a month, not one for every SMS that did not go. */
    private static function tellEmpty(Business $business): void
    {
        Notify::send($business, null, 'chamber.sms_empty', ['title_key' => 'chamber_serials.sms_empty.title', 'body_key' => 'chamber_serials.sms_empty.body', '_dedupe' => $business->getKey().':'.substr(ChamberSettings::today(), 0, 7)], route('panel.chamber_hours.index', absolute: false));
    }
}
