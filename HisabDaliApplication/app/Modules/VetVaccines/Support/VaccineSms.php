<?php

namespace App\Modules\VetVaccines\Support;

use App\Models\Business;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\VetVaccines\Models\VetMessage;
use App\Modules\VetVaccines\Models\VetVaccine;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M78.03 The owner hears of a vaccine day by SMS, paid from the SMS the
 * clinic bought, the way of LaundrySms\Support\ReadySms. Off at the start.
 * The job of every few minutes sends so many days before (SmsRules), only to
 * those who agreed, never between 9 PM and 9 AM, at most so many a day and a
 * month, once for an owner and a day however many animals he has. By hand
 * (sendTo) the same holds, whether the switch is on or not. The row is taken
 * before the message goes, so nobody is told twice. The words say the name of
 * the clinic, the day and how many animals: no vaccine and no illness. The
 * only writer of vet_messages. Added by hand (batch 45).
 */
final class VaccineSms
{
    public const PURPOSE = 'vet_vaccine';

    /** The job. @return array{sent: int, failed: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0];

        // Stopped half way: it may have gone out, so it is never sent again by itself.
        VetMessage::query()->withoutGlobalScope('business')->where('state', VetMessage::SENDING)->where('updated_at', '<', now()->subMinutes((int) SmsRules::get('sms_stuck_minutes')))
            ->update(['state' => VetMessage::FAILED, 'reason' => 'interrupted', 'updated_at' => now()]);

        if (! SmsRules::isOpenHour()) {
            return $done;
        }

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'vet_sms'->>'sms', '0') = '1'")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M78')->where('enabled', true))
            ->orderBy('id')->each(function (Business $business) use (&$done) {
                try {
                    foreach (self::forBusiness($business) as $state => $count) {
                        $done[$state] += $count;
                    }
                } catch (Throwable $e) {
                    // One clinic never stops the others.
                    Log::warning('vet_sms failed', ['business' => (string) $business->getKey(), 'error' => $e::class]);
                }
            });

        return $done;
    }

    /** @return array{sent: int, failed: int} */
    public static function forBusiness(Business $business): array
    {
        $done = ['sent' => 0, 'failed' => 0];
        $today = Vaccines::today();
        $days = self::days($business, CareWords::after($today, 1, 'day'), CareWords::after($today, SmsRules::of($business)['before'], 'day'));

        foreach ($days->filter(fn (OwnerDay $d) => $d->noSms === null && $d->told === null)->take((int) SmsRules::get('sms_batch')) as $day) {
            $state = self::go($business, $day, false);

            if ($state === 'empty') {
                self::tellEmpty($business);

                break;
            }
            isset($done[$state]) && $done[$state]++;
        }

        return $done;
    }

    /** By hand, for one owner and a day. @throws \App\Modules\VetAnimals\Support\VetException sms_gone, sms_<why>, sms_told, sms_hour, sms_empty, sms_limit, sms_failed */
    public static function sendTo(Business $business, string $partyId, string $day, string $userId): void
    {
        $one = self::days($business, $day, $day, $partyId)->first() ?? throw Vaccines::no('sms_gone');
        $one->noSms === null || throw Vaccines::no('sms_'.$one->noSms);
        $one->isTold() && throw Vaccines::no('sms_told');
        SmsRules::isOpenHour() || throw Vaccines::no('sms_hour');
        $state = self::go($business, $one, true, $userId);
        $state === 'sent' || throw Vaccines::no('sms_'.$state);
    }

    /** Called, or told in some other way. */
    public static function told(Business $business, string $partyId, string $day, string $userId): void
    {
        $one = self::days($business, $day, $day, $partyId)->first() ?? throw Vaccines::no('sms_gone');
        self::take($business, $one, VetMessage::TOLD, $userId) || throw Vaccines::no('sms_told');
    }

    /** Pressed by mistake: only what a person told, never an SMS that went. */
    public static function untold(Business $business, string $partyId, string $day): void
    {
        self::rows($business)->where('party_id', $partyId)->where('due_on', $day)->where('state', VetMessage::TOLD)->delete();
    }

    // --------------------------------------------------------------- reading

    /** Owners with days that wait, of animals that are here. @return Collection<int, OwnerDay> */
    public static function days(Business $business, string $from, string $until, ?string $partyId = null): Collection
    {
        $rows = Vaccines::query($business)->waiting()->whereBetween('due_on', [$from, $until])->when($partyId !== null, fn ($q) => $q->whereHas('animal', fn ($a) => $a->withoutGlobalScope('business')->where('party_id', $partyId)))
            ->with('animal.party')->orderBy('due_on')->orderBy('id')->limit((int) SmsRules::get('list_max'))->get();
        $ids = $rows->pluck('animal.party_id')->unique()->map(strval(...))->values()->all();
        $agreed = Consents::among($business, $ids);
        $told = $ids === [] ? collect() : self::rows($business)->whereIn('party_id', $ids)->whereBetween('due_on', [$from, $until])->get()->keyBy(fn (VetMessage $m) => $m->party_id.$m->due_on->toDateString());

        return $rows->groupBy(fn (VetVaccine $v) => $v->animal->party_id.$v->due_on->toDateString())->map(function (Collection $group, string $key) use ($agreed, $told) {
            $party = $group->first()->animal->party;
            $yes = $agreed[(string) $party->getKey()] ?? null;

            return new OwnerDay($party, $group->first()->due_on->toDateString(), (int) $group->unique('animal_id')->sum(fn (VetVaccine $v) => $v->animal->count), $told->get($key), $yes, match (true) {
                blank($party->mobile) => 'no_mobile', (bool) $party->sms_opt_out => 'opted_out', $yes !== true => 'not_agreed', default => null,
            });
        })->values()->toBase();
    }

    /** The words, in the language of the papers of the clinic. */
    public static function text(Business $business, string $day, int $animals): string
    {
        $locale = SmsRules::locale($business);
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            $name = trim((string) preg_replace('/\s+/u', ' ', (string) $business->name));
            $most = (int) SmsRules::get('letters');

            return (string) __('vet_sms.text', ['clinic' => mb_strlen($name) > $most ? rtrim(mb_substr($name, 0, $most)) : $name, 'day' => Display::date(CarbonImmutable::parse($day)), 'n' => Display::number($animals)]);
        } finally {
            app()->setLocale($was);
        }
    }

    /** SMS of this day and month, those that are on their way included. @return array{day: int, month: int} */
    public static function used(Business $business): array
    {
        $now = SmsRules::now();
        $row = self::rows($business)->whereIn('state', [VetMessage::SENT, VetMessage::SENDING])->whereBetween('day', [$now->startOfMonth()->toDateString(), $now->endOfMonth()->toDateString()])
            ->selectRaw('COUNT(*) as month_count, COUNT(*) FILTER (WHERE day = ?) as day_count', [$now->toDateString()])->toBase()->first();

        return ['day' => (int) $row->day_count, 'month' => (int) $row->month_count];
    }

    /** What a month can cost at most, for the page with the switch. @return array{messages: int, parts: int, month: int, balance: int} */
    public static function cost(Business $business): array
    {
        $set = SmsRules::of($business);
        $messages = min($set['sms_month'], $set['sms_day'] * 31);
        $parts = SmsText::segments(self::text($business, '2027-12-28', 9999));

        return ['messages' => $messages, 'parts' => $parts, 'month' => $messages * $parts, 'balance' => (int) SmsWallet::balance($business)];
    }

    /** Every night: who was told long ago is nobody's business any more. */
    public static function purge(): int
    {
        return \App\Support\Privacy\Retention::free(DB::table('vet_messages'), 'mobile_numbers', 'business_id')->where('due_on', '<', SmsRules::now()->subMonths((int) SmsRules::get('keep_months'))->toDateString())->delete();
    }

    /** The owner deletes the account: nobody is told anything from the closed businesses, and who gave a vaccine and the notes go too. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('vet_messages')->whereIn('business_id', $closed)->delete();
        DB::table('vet_consents')->whereIn('business_id', $closed)->delete();
        DB::table('vet_vaccines')->whereIn('business_id', $closed)->update(['by_name' => null, 'note' => null]);
    }

    // ----------------------------------------------------------------- steps

    /** @return 'sent'|'failed'|'empty'|'limit'|'told' */
    private static function go(Business $business, OwnerDay $day, bool $byHand, ?string $userId = null): string
    {
        $body = self::text($business, $day->day, $day->animals);

        if (! BusinessSms::preview($business, [[$day->mobile(), $body]])['enough']) {
            return 'empty';
        }

        $row = DB::transaction(function () use ($business, $day, $byHand, $userId) {
            // One at a time for a clinic, so that the limits hold.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['vet_sms:'.$business->getKey()]);
            $set = SmsRules::of(Business::query()->findOrFail($business->getKey()));
            $used = self::used($business);
            // As it is now: the day may have been moved, the switch or the yes taken back since the run began.
            $now = self::days($business, $day->day, $day->day, (string) $day->party->getKey())->first();

            return match (true) {
                $used['day'] >= $set['sms_day'] || $used['month'] >= $set['sms_month'] => 'limit',
                (! $byHand && $set['sms'] !== 1) || $now === null || $now->noSms !== null || ! self::take($business, $now, VetMessage::SENDING, $userId) => 'told',
                default => self::rows($business)->where('party_id', $day->party->getKey())->where('due_on', $day->day)->sole(),
            };
        });

        if (is_string($row)) {
            return $row;
        }

        try {
            $message = BusinessSms::send($business, (string) $day->mobile(), $body, self::PURPOSE, $day->party, $row, $userId);
        } catch (Throwable $e) {
            // The kind of the error only: the words of a database error hold the mobile.
            Log::warning('vet_sms failed', ['id' => (string) $row->getKey(), 'error' => $e::class]);
            $row->forceFill(['state' => VetMessage::FAILED, 'reason' => 'gateway_error'])->save();

            return 'failed';
        }

        if ($message->status === SmsMessage::NO_BALANCE) {
            // Nothing went out: it is tried again when there are SMS.
            $row->delete();

            return 'empty';
        }

        $sent = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
        $row->forceFill(['sms_message_id' => $message->getKey(), 'state' => $sent ? VetMessage::SENT : VetMessage::FAILED, 'reason' => $sent ? null : mb_substr((string) $message->error, 0, 60)])->save();
        $sent && SmsRules::emptySince($business) !== null && SmsRules::setEmpty($business, false);

        return $sent ? 'sent' : 'failed';
    }

    /** Writes the row, or takes one whose SMS did not go; false when he was told already. */
    private static function take(Business $business, OwnerDay $day, string $state, ?string $userId): bool
    {
        $values = ['day' => Vaccines::today(), 'animals' => $day->animals, 'state' => $state, 'reason' => null, 'created_by' => $userId, 'updated_at' => now()];

        return DB::table('vet_messages')->insertOrIgnore(['id' => (new VetMessage)->newUniqueId(), 'business_id' => $business->getKey(), 'party_id' => $day->party->getKey(), 'due_on' => $day->day, 'created_at' => now()] + $values) === 1
            || DB::table('vet_messages')->where('business_id', $business->getKey())->where('party_id', $day->party->getKey())->where('due_on', $day->day)->where('state', VetMessage::FAILED)->update($values) === 1;
    }

    /** One notice in the app, not one for every SMS that could not go. */
    private static function tellEmpty(Business $business): void
    {
        if (SmsRules::setEmpty($business, true)) {
            Notify::send($business, null, 'vet.sms_empty', ['title_key' => 'vet_sms.sms_empty.title', 'body_key' => 'vet_sms.sms_empty.body', '_dedupe' => $business->getKey().':'.Vaccines::today()], route('panel.vet_vaccines.index', absolute: false));
        }
    }

    /** @return Builder<VetMessage> */
    private static function rows(Business $business): Builder
    {
        return VetMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
