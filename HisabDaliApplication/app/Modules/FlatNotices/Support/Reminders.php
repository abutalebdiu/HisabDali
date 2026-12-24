<?php

namespace App\Modules\FlatNotices\Support;

use App\Models\Business;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatNotices\Models\FlatMessage;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M50.05 A kind word by SMS about what a flat still has to pay, to who pays
 * for it: one message with the sum of all flats of that person. Only while the
 * switch dues_sms is on; by itself once a month only while dues_monthly is on
 * too. Both are off at the start, since the association pays each SMS. Added
 * by hand (batch 31).
 */
final class Reminders
{
    /** Days of a month on which the job still tries, so an empty balance can be filled up. */
    private const TRIES = 3;

    public static function on(Business $business): bool
    {
        return (bool) (FlatSettings::of($business)['dues_sms'] ?? false);
    }

    /**
     * Who pays for flats that owe something, with all these flats together.
     *
     * @return Collection<string, object{party: Party, sms_ok: bool, flats: list<string>, owed: int, since: string, body: string}>
     */
    public static function rows(Business $business): Collection
    {
        $agreed = BuildingSms::people($business);

        return Charges::dues($business)->filter(fn (object $r) => $r->party !== null)->groupBy(fn (object $r) => (string) $r->party->getKey())->map(function (Collection $own, string $id) use ($agreed, $business) {
            $flats = $own->map(fn (object $r) => $r->flat->label())->values()->all();
            $owed = (int) $own->sum('owed');

            return (object) ['party' => $own->first()->party, 'sms_ok' => (bool) $agreed->get($id)?->sms_ok, 'flats' => $flats, 'owed' => $owed, 'since' => (string) $own->min('since'), 'body' => self::text($business, $own->map(fn (object $r) => $r->flat)->values()->all(), $owed)];
        });
    }

    /** @param list<Flat> $flats */
    public static function text(Business $business, array $flats, int $owed): string
    {
        return BuildingSms::words($business, fn () => (string) __('flat_notices.dues.sms', ['business' => mb_substr((string) $business->name, 0, 25), 'flats' => implode(', ', array_map(fn (Flat $f) => $f->label(), array_slice($flats, 0, 5))), 'sum' => self::sum($owed)]));
    }

    /** Without empty paisa and the sign of taka, which would make an English SMS three times as long. */
    public static function sum(int $paisa): string
    {
        return trim(str_replace('৳', '', (string) preg_replace('/\.(00|০০)$/u', '', Money::signed($paisa))));
    }

    /**
     * @param  list<string>  $pick  ids of parties
     * @return array{sent: int, failed: int, empty: bool}
     *
     * @throws FlatException sms_off, sms_hours, sms_nobody, sms_balance
     */
    public static function send(Business $business, array $pick, string $userId): array
    {
        self::on($business) || throw new FlatException('sms_off', [], 'pick', 'flat_notices');

        return BuildingSms::send($business, FlatMessage::DUES, '', BuildingSms::plan($business, FlatMessage::DUES, '', self::rows($business), $pick), $userId);
    }

    /** The job: once a month, for associations that switched it on. @return int how many were sent */
    public static function run(): int
    {
        $day = CarbonImmutable::now('Asia/Dhaka');
        $first = (int) FlatSettings::get('dues_sms_day');
        $sent = 0;

        if (! BuildingSms::open() || $day->day < $first || $day->day >= $first + self::TRIES) {
            return 0;
        }

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'building'->>'dues_sms', 'false') = 'true' AND COALESCE(settings->'building'->>'dues_monthly', 'false') = 'true'")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M50')->where('enabled', true))
            ->orderBy('id')->each(function (Business $business) use (&$sent, $day) {
                try {
                    // Who had one this month, by the job or by hand, waits for the next.
                    $had = FlatMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', FlatMessage::DUES)->where('day', '>=', $day->startOfMonth()->toDateString())->pluck('party_id')->map(strval(...))->all();
                    $plan = BuildingSms::plan($business, FlatMessage::DUES, '', self::rows($business)->except($had));

                    if ($plan['ready'] === []) {
                        return;
                    }

                    $done = BuildingSms::send($business, FlatMessage::DUES, '', $plan, null, true);
                    $sent += $done['sent'];
                    $done['empty'] && Notify::send($business, null, 'building.sms_empty', ['title_key' => 'flat_notices.sms_empty.title', 'body_key' => 'flat_notices.sms_empty.body', '_dedupe' => $business->getKey().':'.$day->format('Y-m')], route('panel.flat_notices.dues', absolute: false));
                } catch (Throwable $e) {
                    // One building never stops the others.
                    Log::warning('flat_notices.dues failed', ['business' => (string) $business->getKey(), 'error' => $e->getMessage()]);
                }
            });

        return $sent;
    }
}
