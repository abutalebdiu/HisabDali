<?php

namespace App\Modules\VetAnimals\Support;

use App\Models\Business;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M78.01 Animals of a vet clinic: the only writer of vet_animals.
 *
 *  - The owner is a party with the role customer, picked or typed with a
 *    name and a mobile (TailorMeasures\Support\Customers, the common way of
 *    the counter). No mobile is kept with the animal.
 *  - The age is never kept: a day of birth is, or a day reckoned back from
 *    "about so old" (born_about), and the age is worked out from it.
 *  - An animal of the clinic is not an animal of M30: no asset, no stock.
 *
 * Added by hand (batch 45).
 */
final class Animals
{
    public const UNITS = ['day', 'month', 'year'];

    /** @return Builder<VetAnimal> */
    public static function query(Business $business): Builder
    {
        return VetAnimal::query()->withoutGlobalScope('business')->where('vet_animals.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, mixed $id): VetAnimal
    {
        return (is_string($id) && Str::isUuid($id) ? self::query($business)->with('party')->find($id) : null) ?? abort(404);
    }

    /**
     * By owner, mobile (last digits), name or tag.
     *
     * @param  array{q?: string, species?: ?string, state?: ?string}  $filters
     * @return Builder<VetAnimal>
     */
    public static function search(Business $business, array $filters): Builder
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $like = '%'.addcslashes(mb_strtolower($q), '\\%_').'%';
        // A tag may be typed with Bangla digits and written with English ones.
        $plain = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($q)), '\\%_').'%';

        return self::query($business)->with('party:id,name,village')
            ->when(filled($filters['species'] ?? null), fn ($b) => $b->where('species', $filters['species']))
            ->when(filled($filters['state'] ?? null), fn ($b) => $b->where('state', $filters['state']))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->whereRaw('lower(vet_animals.name) like ?', [$like])->orWhereRaw('lower(tag) like ?', [$like])->orWhereRaw('lower(tag) like ?', [$plain])->orWhereRaw('lower(species_word) like ?', [$like])->orWhereHas('party', fn ($p) => $p->withoutGlobalScope('business')->search(addcslashes($q, '\\%_')))));
    }

    /**
     * A new animal ($animal null) or its facts changed. The same form sent twice gives the first one back.
     *
     * $data: form_key (new), party_id or name and mobile (same_person) of the owner under owner_*, species, species_word, name, tag, count, breed, sex,
     * born_on, or age_n and age_unit (about so old), colour, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws VetException species_word, count_max, owner_kept|\App\Modules\TailorMeasures\Support\TailorException
     */
    public static function save(Business $business, ?VetAnimal $animal, array $data, string $userId): VetAnimal
    {
        return DB::transaction(function () use ($business, $animal, $data, $userId) {
            $new = $animal === null;

            if ($new) {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['vet.animal:'.$business->getKey()]);
                $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : (string) Str::uuid();

                if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                    return $before;
                }

                $owner = Customers::of($business, ['party_id' => $data['party_id'] ?? null, 'name' => $data['owner_name'] ?? null, 'mobile' => $data['owner_mobile'] ?? null, 'same_person' => $data['same_person'] ?? false]);
                $row = (new VetAnimal)->forceFill(['business_id' => $business->getKey(), 'party_id' => $owner->getKey(), 'form_key' => $key, 'created_by' => $userId]);
            } else {
                $row = self::lock($animal);

                if (filled($data['party_id'] ?? null) && (string) $data['party_id'] !== (string) $row->party_id) {
                    // Papers and bills of the past stay with whom they were written for.
                    self::hasVisits($row) && throw new VetException('owner_kept', [], 'party_id');
                    $row->party_id = Customers::of($business, ['party_id' => $data['party_id']])->getKey();
                }
            }

            if ($data['species'] === 'other' && blank($data['species_word'] ?? null)) {
                throw new VetException('species_word', [], 'species_word');
            }

            $row->forceFill([
                'species' => $data['species'], 'species_word' => $data['species'] === 'other' ? $data['species_word'] : null, 'count' => max(1, (int) ($data['count'] ?? 1)),
                ...array_map(fn ($v) => filled($v) ? $v : null, ['name' => $data['name'] ?? null, 'tag' => $data['tag'] ?? null, 'breed' => $data['breed'] ?? null, 'sex' => $data['sex'] ?? null, 'colour' => $data['colour'] ?? null, 'note' => $data['note'] ?? null]),
                ...self::born($row, $data),
            ]);
            $row->save();
            $changes = $new ? [] : Audit::diff($row, ['party_id', 'note']);
            Audit::record('health.vet.animal.'.($new ? 'created' : 'updated'), $row, summary: __('vet_animals.audit.'.($new ? 'created' : 'updated'), ['animal' => $row->label('bn')], 'bn'), changes: $changes, business: $business);

            return $row;
        });
    }

    /** Dead, sold, gone from a day on, or here again. @throws VetException state_day */
    public static function move(VetAnimal $animal, string $state, ?string $day = null): VetAnimal
    {
        return DB::transaction(function () use ($animal, $state, $day) {
            $row = self::lock($animal);
            $day = $state === VetAnimal::HERE ? null : ($day ?? self::today());

            if (! in_array($state, VetAnimal::STATES, true) || ($day !== null && $day > self::today())) {
                throw new VetException('state_day', [], 'state_on');
            }
            if ($row->state !== $state || $row->state_on?->toDateString() !== $day) {
                $row->forceFill(['state' => $state, 'state_on' => $day])->save();
                // Its vaccine days rest, or come back.
                Vaccines::animalMoved($row);
                Audit::record('health.vet.animal.state', $row, summary: __('vet_animals.audit.state', ['animal' => $row->label('bn'), 'state' => __('vet_animals.states.'.$state, [], 'bn')], 'bn'), business: (string) $row->business_id);
            }

            return $row;
        });
    }

    public static function lock(VetAnimal $animal): VetAnimal
    {
        return VetAnimal::query()->withoutGlobalScope('business')->whereKey($animal->getKey())->lockForUpdate()->firstOrFail();
    }

    /** A visit, or a vaccine that was given: it is sold to the owner of the animal. */
    public static function hasVisits(VetAnimal $animal): bool
    {
        return DB::table('vet_visit_animals')->where('animal_id', $animal->getKey())->exists() || DB::table('vet_vaccines')->where('animal_id', $animal->getKey())->where('state', 'given')->exists();
    }

    /** Animals of an owner that are here, for a form. @return \Illuminate\Support\Collection<int, VetAnimal> */
    public static function ofOwner(Business $business, string $partyId): Collection
    {
        return self::query($business)->where('party_id', $partyId)->where('state', VetAnimal::HERE)->orderBy('created_at')->get()->toBase();
    }

    // ------------------------------------------------------------------ age

    /** "২ বছর ৩ মাস", "প্রায় ২ বছর", "১২ দিন"; null when no day is known. After its death the age it had then. */
    public static function ageText(VetAnimal $animal, ?string $day = null, ?string $locale = null): ?string
    {
        if ($animal->born_on === null) {
            return null;
        }

        $born = CarbonImmutable::parse($animal->born_on->toDateString());
        $on = CarbonImmutable::parse($day ?? ($animal->state === 'dead' && $animal->state_on !== null ? $animal->state_on->toDateString() : self::today()));
        $on = $on->lt($born) ? $born : $on;
        $say = fn (string $unit, int $n) => (string) __('vet_animals.age.'.$unit, ['n' => self::num($n, $locale)], $locale);

        if ($animal->born_about) {
            [$n, $unit] = self::about($born, $on);

            return (string) __('vet_animals.age.about', ['age' => $say($unit, $n)], $locale);
        }

        [$years, $months] = [(int) $born->diffInYears($on), (int) $born->diffInMonths($on) % 12];

        return match (true) {
            $years > 0 => $say('year', $years).($months > 0 && $years < 5 ? ' '.$say('month', $months) : ''),
            $months > 0 => $say('month', $months),
            default => $say('day', (int) $born->diffInDays($on)),
        };
    }

    /** What stands in the box "about so old" of the form. @return array{0: ?int, 1: string} */
    public static function aboutOf(VetAnimal $animal): array
    {
        return $animal->born_about && $animal->born_on !== null ? self::about(CarbonImmutable::parse($animal->born_on->toDateString()), CarbonImmutable::parse(self::today())) : [null, 'year'];
    }

    /** In the digits of a language, also when the page is in the other one. */
    public static function num(int $n, ?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' ? number_format($n) : strtr(number_format($n), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** In the roundest unit that is not nothing. @return array{0: int, 1: string} */
    private static function about(CarbonImmutable $born, CarbonImmutable $on): array
    {
        $months = (int) $born->diffInMonths($on);

        return match (true) {
            $months >= 24 || ($months >= 12 && $months % 12 === 0) => [intdiv($months, 12), 'year'],
            $months >= 2 => [$months, 'month'],
            default => [(int) $born->diffInDays($on), 'day'],
        };
    }

    /** @param array<string, mixed> $data @return array{born_on: ?string, born_about: bool} */
    private static function born(VetAnimal $row, array $data): array
    {
        if (filled($data['born_on'] ?? null)) {
            return ['born_on' => (string) $data['born_on'], 'born_about' => false];
        }
        if (blank($data['age_n'] ?? null)) {
            return ['born_on' => null, 'born_about' => false];
        }

        $unit = in_array($data['age_unit'] ?? null, self::UNITS, true) ? $data['age_unit'] : 'year';

        // Nothing changed in the box: the day that was reckoned first stays, or the animal would grow younger with every save.
        if ($row->exists && $row->born_about && self::aboutOf($row) === [(int) $data['age_n'], $unit]) {
            return ['born_on' => $row->born_on->toDateString(), 'born_about' => true];
        }

        return ['born_on' => CarbonImmutable::parse(self::today())->sub($unit, (int) $data['age_n'])->toDateString(), 'born_about' => true];
    }
}
