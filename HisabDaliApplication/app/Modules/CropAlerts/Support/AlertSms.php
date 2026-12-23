<?php

namespace App\Modules\CropAlerts\Support;

use App\Models\Business;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropAlerts\Models\CropAlertPerson;
use App\Modules\CropAlerts\Models\CropAlertRound;
use App\Modules\CropAlerts\Models\CropAlertSms;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M28.02 The alerts of a round as one SMS to each person the owner chose,
 * paid from the SMS the business bought. Off at the start. A round only
 * lines them up; the job of every minute sends, never between 9 PM and
 * 7 AM, at most so many a day and a month for each person. The row is taken
 * before the message goes, so nobody is told twice. When the balance is
 * empty the rest is left out and the owner is told once, until there are
 * SMS again. Added by hand (batch 25).
 */
final class AlertSms
{
    public const PURPOSE = 'crop_alert';

    /** Lines up the SMS of a round. Inside the transaction of the round. */
    public static function line(Business $business, CropAlertRound $round): int
    {
        $set = AlertSettings::of($business);

        if ((int) $set['sms'] !== 1 || ! $round->alerts()->whereIn('kind', $set['sms_kinds'])->exists()) {
            return 0;
        }

        $from = self::opensAt(AlertSettings::now());
        $day = $from->toDateString();
        $lined = 0;

        foreach (AlertPeople::of($business) as $person) {
            if ($person->mobile() === null || self::used($person, $day, $day) >= (int) $set['sms_day'] || self::used($person, $from->startOfMonth()->toDateString(), $from->endOfMonth()->toDateString()) >= (int) $set['sms_month']) {
                continue;
            }

            (new CropAlertSms)->forceFill(['business_id' => $business->getKey(), 'crop_alert_round_id' => $round->getKey(), 'crop_alert_person_id' => $person->getKey(), 'day' => $day, 'state' => CropAlertSms::WAITING, 'send_from' => $from->utc()])->save();
            $lined++;
        }

        return $lined;
    }

    /** The job, every minute. @return array{sent: int, failed: int, skipped: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        // Stopped half way: it may have gone out, so it is never sent again.
        self::rows()->where('state', CropAlertSms::SENDING)->where('updated_at', '<', now()->subMinutes((int) AlertSettings::get('sms_stuck_minutes')))
            ->update(['state' => CropAlertSms::FAILED, 'reason' => 'interrupted']);

        $now = AlertSettings::now();

        if ($now->lt(self::opensAt($now))) {
            return $done;
        }

        $ids = self::rows()->where('state', CropAlertSms::WAITING)->where('send_from', '<=', now())->orderBy('created_at')->orderBy('id')->limit((int) AlertSettings::get('sms_batch'))->pluck('id');

        foreach ($ids as $id) {
            // Only the run that took the row sends it.
            if (self::rows()->whereKey($id)->where('state', CropAlertSms::WAITING)->update(['state' => CropAlertSms::SENDING, 'updated_at' => now()]) !== 1) {
                continue;
            }

            $row = self::rows()->with(['business', 'round', 'person'])->findOrFail($id);

            try {
                $result = self::send($row);
            } catch (Throwable $e) {
                Log::warning('crop_alerts.sms failed', ['id' => (string) $id, 'error' => $e->getMessage()]);
                $result = ['state' => CropAlertSms::FAILED, 'reason' => 'gateway_error'];
            }

            $row->forceFill($result)->save();
            $done[$result['state']]++;
        }

        return $done;
    }

    /** The switch went off: nothing that waits goes out later. */
    public static function stop(Business $business): void
    {
        self::rows()->where('business_id', $business->getKey())->where('state', CropAlertSms::WAITING)->update(['state' => CropAlertSms::SKIPPED, 'reason' => 'switched_off', 'updated_at' => now()]);
    }

    /**
     * What it can cost, for the page with the switch.
     *
     * @return array{people: int, parts: int, month: int, balance: int, text: string}
     */
    public static function cost(Business $business): array
    {
        $set = AlertSettings::of($business);
        $people = AlertPeople::of($business)->count();
        $parts = (int) AlertSettings::get('sms_segments');

        return ['people' => $people, 'parts' => $parts, 'month' => max(1, $people) * (int) $set['sms_month'] * $parts, 'balance' => (int) SmsWallet::balance($business), 'text' => self::example($business)];
    }

    /** The language of the papers of the business. */
    public static function locale(Business $business): string
    {
        return $business->setting('document_language') === 'en' ? 'en' : 'bn';
    }

    private static function example(Business $business): string
    {
        $today = AlertSettings::today();
        $day = CarbonImmutable::parse($today)->addDay();
        $alert = (new CropAlert)->forceFill(['kind' => CropAlert::DANGER, 'rule' => 'storm', 'severity' => 2, 'for_day' => $day->toDateString(), 'until_day' => $day->toDateString(),
            'data' => ['warning' => 'storm', 'crops' => [['crop_bn' => 'আলু', 'crop_en' => 'Potato']]]]);

        return AlertWords::in(self::locale($business), fn () => AlertWords::sms((string) $business->name, collect([$alert]), $today, SmsText::segments(...)));
    }

    /** @return array<string, mixed> */
    private static function send(CropAlertSms $row): array
    {
        $business = $row->business;
        $skip = fn (string $why) => ['state' => CropAlertSms::SKIPPED, 'reason' => $why];
        $set = $business === null ? [] : AlertSettings::of($business);
        $mobile = $row->person?->mobile();

        $why = match (true) {
            $business === null || ! Alerts::isOpen($business) => 'business',
            (int) $set['sms'] !== 1 => 'switched_off',
            $mobile === null => 'no_mobile',
            $row->send_from->copy()->addHours((int) AlertSettings::get('sms_late_hours'))->isPast() => 'late',
            default => null,
        };

        if ($why !== null) {
            return $skip($why);
        }

        $today = AlertSettings::today();
        $alerts = Alerts::ofRound($row->round, $today)->whereIn('kind', $set['sms_kinds'])->values();

        // Done, moved or over meanwhile.
        if ($alerts->isEmpty()) {
            return $skip('over');
        }

        $body = AlertWords::in(self::locale($business), fn () => AlertWords::sms((string) $business->name, $alerts, $today, SmsText::segments(...)));

        if (! BusinessSms::preview($business, [[$mobile, $body]])['enough']) {
            self::tellEmpty($business);

            return $skip('no_balance');
        }

        $message = BusinessSms::send($business, $mobile, $body, self::PURPOSE, $row->person->party, $row->round);

        if ($message->status === SmsMessage::NO_BALANCE) {
            self::tellEmpty($business);

            return ['sms_message_id' => $message->getKey()] + $skip('no_balance');
        }

        if (AlertSettings::emptySince($business) !== null) {
            AlertSettings::setEmpty($business, false);
        }

        return ['sms_message_id' => $message->getKey()] + (in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true)
            ? ['state' => CropAlertSms::SENT, 'reason' => null]
            : ['state' => CropAlertSms::FAILED, 'reason' => mb_substr((string) $message->error, 0, 60)]);
    }

    /** One notice in the app, not one for every SMS that could not go. */
    private static function tellEmpty(Business $business): void
    {
        if (AlertSettings::setEmpty($business, true)) {
            Notify::send($business, null, 'crop.sms_empty', ['title_key' => 'crop_alerts.sms_empty.title', 'body_key' => 'crop_alerts.sms_empty.body', '_dedupe' => $business->getKey().':'.AlertSettings::today()], route('panel.crop_alerts.settings', absolute: false));
        }
    }

    /** This time when an SMS may go now, else the next morning. */
    private static function opensAt(CarbonImmutable $now): CarbonImmutable
    {
        $from = (int) AlertSettings::get('sms_from');

        return match (true) {
            $now->hour < $from => $now->startOfDay()->addHours($from),
            $now->hour >= (int) AlertSettings::get('sms_until') => $now->startOfDay()->addDay()->addHours($from),
            default => $now,
        };
    }

    private static function used(CropAlertPerson $person, string $from, string $until): int
    {
        return self::rows()->where('crop_alert_person_id', $person->getKey())->whereBetween('day', [$from, $until])->whereNotIn('state', [CropAlertSms::SKIPPED, CropAlertSms::FAILED])->count();
    }

    private static function rows(): Builder
    {
        return CropAlertSms::query()->withoutGlobalScope('business');
    }
}
