<?php

namespace App\Modules\Travellers\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Travellers\Models\Traveller;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * M44.02 The only writer of travellers, and what a journey still needs of
 * their papers. No number, birth day, mobile or remark on health is ever
 * written into the change log: only which field changed. Added by hand
 * (batch 27).
 */
final class Travellers
{
    /** Columns the change log names without their contents. */
    private const HIDDEN = ['birth_on', 'mobile', 'emergency_mobile', 'emergency_name', 'passport', 'visa', 'vaccine_kind', 'vaccine_on', 'vaccine_until', 'hajj_prereg', 'hajj_tracking', 'health_note'];

    private const PLAIN = ['name', 'name_bn', 'relation', 'sex', 'nationality', 'passport_issued_on', 'passport_until', 'visa_country', 'visa_kind', 'visa_until', 'active'];

    /**
     * Only the keys that are given are written; name is needed for a new one.
     *
     * @param  array<string, mixed>  $data  the fields of Traveller, party_id, and health_agreed (bool) with a health_note
     *
     * @throws TravellerException passport_used, party, health_yes
     */
    public static function save(Business $business, ?Traveller $traveller, array $data, string $userId): Traveller
    {
        try {
            return DB::transaction(function () use ($business, $traveller, $data, $userId) {
                $row = $traveller === null
                    ? (new Traveller)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId])
                    : Traveller::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($traveller->getKey())->lockForUpdate()->firstOrFail();
                $fresh = ! $row->exists;
                $before = $fresh ? [] : self::facts($row);
                $hidden = array_map(fn (string $f) => $row->{$f}, array_combine(self::HIDDEN, self::HIDDEN));

                if (array_key_exists('party_id', $data)) {
                    if ($data['party_id'] !== null && ! Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['party_id'])->exists()) {
                        throw new TravellerException('party', [], 'party_id');
                    }

                    $row->party_id = $data['party_id'];
                }

                foreach ([...self::PLAIN, ...self::HIDDEN] as $field) {
                    if ($field !== 'health_note' && array_key_exists($field, $data)) {
                        $row->{$field} = $field === 'passport' || $field === 'visa' ? self::number($data[$field]) : $data[$field];
                    }
                }

                self::health($row, $data, $userId);

                if ($row->isDirty('passport_hash') && $row->passport_hash !== null && ($other = self::byPassport($business, (string) $row->passport)) !== null && ! $other->is($row)) {
                    throw new TravellerException('passport_used', ['name' => $other->displayName()], 'passport');
                }

                // Papers written again after they were taken away.
                if ($row->cleared_at !== null && ($row->passport_hash !== null || $row->visa_last4 !== null)) {
                    $row->cleared_at = null;
                }

                $row->save();
                $changes = $fresh ? [] : Audit::compare($before, self::facts($row));
                $touched = $fresh ? [] : array_keys(array_filter($hidden, fn ($old, string $f) => $old !== $row->{$f}, ARRAY_FILTER_USE_BOTH));

                if ($fresh || $changes !== [] || $touched !== []) {
                    Audit::record('service.travel.traveller.'.($fresh ? 'created' : 'updated'), $row, summary: __('travellers.audit.'.($fresh ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $changes, meta: $touched === [] ? [] : ['fields' => $touched], business: $business);
                }

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw new TravellerException('passport_used', ['name' => ''], 'passport');
        }
    }

    /** The traveller of the business with this passport, or null. */
    public static function byPassport(Business $business, string $number): ?Traveller
    {
        $number = self::number($number);

        return $number === null ? null : Traveller::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereSensitive('passport', $number)->first();
    }

    /**
     * What a journey needs of the papers of this person, by the settings of
     * the agency. It only warns. Texts carry no number.
     *
     * state: ok, missing (nothing written), short (ends too early, or too late given), unknown (a number without a last day).
     *
     * @return list<array{kind: string, state: string, text: string}>
     */
    public static function papersFor(Traveller $traveller, TravelGroup $group, ?array $settings = null): array
    {
        $package = $group->package;
        $settings ??= TravelSettings::of(Business::query()->findOrFail($group->business_id));
        [$from, $to] = [CarbonImmutable::parse($group->departs_on->toDateString()), CarbonImmutable::parse($group->returns_on->toDateString())];
        $out = [];

        if ($package->needs_passport) {
            $need = max($from->addMonthsNoOverflow((int) $settings['passport_months'])->toDateString(), $to->toDateString());
            $out[] = self::paper('passport', $traveller->passport_last4 !== null, $traveller->passport_until?->toDateString(), $need);
        }

        if ($package->needs_visa) {
            $out[] = self::paper('visa', $traveller->visa_last4 !== null, $traveller->visa_until?->toDateString(), $from->toDateString());
        }

        if ($package->needs_vaccine) {
            $out[] = self::vaccine($traveller, $from, $to, $settings);
        }

        return $out;
    }

    /** Papers that are not in order for a group. @return list<array{kind: string, state: string, text: string}> */
    public static function lacking(Traveller $traveller, TravelGroup $group, ?array $settings = null): array
    {
        return array_values(array_filter(self::papersFor($traveller, $group, $settings), fn (array $p) => $p['state'] !== 'ok'));
    }

    /** Last day of the vaccine's certificate: typed, or counted from the day by the settings. */
    public static function vaccineUntil(Traveller $traveller, array $settings): ?string
    {
        if (filled($traveller->vaccine_until)) {
            return (string) $traveller->vaccine_until;
        }

        if (blank($traveller->vaccine_on)) {
            return null;
        }

        $years = (int) $settings[$traveller->vaccine_kind === 'conjugate' ? 'vaccine_years' : 'vaccine_years_other'];

        return CarbonImmutable::parse($traveller->vaccine_on)->addYearsNoOverflow($years)->subDay()->toDateString();
    }

    /** A number as it is kept: English digits, big letters, no spaces or dashes. */
    public static function number(mixed $value): ?string
    {
        $value = strtoupper(preg_replace('/[\s\-]+/u', '', (string) \App\Support\BanglaInput::digits((string) $value)) ?? '');

        return $value === '' ? null : $value;
    }

    /** @return array{kind: string, state: string, text: string} */
    private static function paper(string $kind, bool $written, ?string $until, string $need): array
    {
        [$state, $day] = match (true) {
            $until === null => [$written ? 'unknown' : 'missing', $need],
            $until < $need => ['short', $until],
            default => ['ok', $until],
        };

        return ['kind' => $kind, 'state' => $state, 'text' => (string) __('travellers.papers.'.$kind.'.'.$state, ['date' => self::day($day), 'need' => self::day($need)])];
    }

    /** @param array<string, mixed> $settings @return array{kind: string, state: string, text: string} */
    private static function vaccine(Traveller $traveller, CarbonImmutable $from, CarbonImmutable $to, array $settings): array
    {
        $until = self::vaccineUntil($traveller, $settings);
        $latest = $from->subDays((int) $settings['vaccine_days'])->toDateString();
        [$state, $words] = match (true) {
            blank($traveller->vaccine_on) && $until === null => ['missing', 'missing'],
            filled($traveller->vaccine_on) && $traveller->vaccine_on > $latest => ['short', 'late'],
            $until < $to->toDateString() => ['short', 'short'],
            blank($traveller->vaccine_on) => ['unknown', 'unknown'],
            default => ['ok', 'ok'],
        };

        return ['kind' => 'vaccine', 'state' => $state, 'text' => (string) __('travellers.papers.vaccine.'.$words, ['date' => $until === null ? '' : self::day($until), 'need' => self::day($latest), 'back' => self::day($to->toDateString())])];
    }

    private static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    /** A remark on health is kept only with the yes of the person; without the tick it goes. @param array<string, mixed> $data @throws TravellerException */
    private static function health(Traveller $row, array $data, string $userId): void
    {
        if (! array_key_exists('health_note', $data)) {
            return;
        }

        $note = trim((string) $data['health_note']);

        if ($note === '') {
            $row->forceFill(['health_note' => null, 'health_agreed_at' => null, 'health_agreed_by' => null]);

            return;
        }

        if (empty($data['health_agreed'])) {
            throw new TravellerException('health_yes', [], 'health_agreed');
        }

        if ($note !== $row->health_note || $row->health_agreed_at === null) {
            $row->forceFill(['health_note' => $note, 'health_agreed_at' => now(), 'health_agreed_by' => $userId]);
        }
    }

    /** What the change log compares; hidden fields only say whether something stands there. @return array<string, mixed> */
    private static function facts(Traveller $row): array
    {
        $out = ['party' => $row->party_id === null ? null : Party::query()->withoutGlobalScope('business')->whereKey($row->party_id)->value('name')];

        foreach (self::PLAIN as $field) {
            $value = $row->{$field};
            $out[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }

        return $out;
    }
}
