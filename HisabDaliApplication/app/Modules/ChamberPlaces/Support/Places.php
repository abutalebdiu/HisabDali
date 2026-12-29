<?php

namespace App\Modules\ChamberPlaces\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\Schedule;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPlaces\Models\ChamberPlace;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\Operations\Support\Operations;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M76.04 The chambers of a doctor who sits at more than one, and the only
 * writer of them. With one chamber there is no row at all, and nothing
 * anywhere asks or shows one (on() is false). With the second one the first
 * gets its name and a row too, and the hours, serials and fees that are there
 * go to it; the books keep their lines as they are. In the books a chamber is
 * the operation (chamber_place, HB) on a line. Nothing is deleted, only
 * closed. Added by hand (batch 45).
 */
final class Places
{
    // --------------------------------------------------------------- reading

    /** All of a business in their order, once a request. @return Collection<string, ChamberPlace> by id */
    public static function all(Business|string $b): Collection
    {
        $id = (string) ($b instanceof Business ? $b->getKey() : $b);
        app()->bound('chamber_places.memo') || app()->scoped('chamber_places.memo', fn () => new \ArrayObject);
        $memo = app('chamber_places.memo');

        return $memo[$id] ??= ChamberPlace::query()->withoutGlobalScope('business')->where('business_id', $id)->orderBy('sort')->orderBy('created_at')->orderBy('id')->get()->toBase()->keyBy(fn (ChamberPlace $p) => (string) $p->getKey());
    }

    /** Does this doctor have several chambers? */
    public static function on(Business|string $b): bool
    {
        return self::all($b)->isNotEmpty();
    }

    /** @return Collection<string, ChamberPlace> */
    public static function active(Business|string $b): Collection
    {
        return self::all($b)->filter(fn (ChamberPlace $p) => $p->isActive());
    }

    public static function find(Business|string $b, ?string $id): ?ChamberPlace
    {
        return $id === null ? null : self::all($b)->get(strtolower($id));
    }

    public static function name(Business|string $b, ?string $id): ?string
    {
        return self::find($b, $id)?->name;
    }

    /** The operation that stands on a line of the books; null for one chamber. */
    public static function operation(Business|string $b, ?string $id): ?string
    {
        return ($p = self::find($b, $id)) === null ? null : (string) $p->operation_id;
    }

    /** The name for an SMS: his own of this chamber, else the common one. */
    public static function smsName(Business $b, ?string $id): ?string
    {
        $own = self::find($b, $id)?->sms_name;

        return filled($own) ? $own : ChamberSettings::of($b)['sms_name'];
    }

    /** Where something new may be written: null for one chamber, else the id of one that runs. @throws ChamberException which, shut */
    public static function open(Business|string $b, ?string $id): ?string
    {
        if (! self::on($b)) {
            return null;
        }

        $place = self::find($b, $id) ?? throw self::no('which', [], 'place');

        return $place->isActive() ? (string) $place->getKey() : throw self::no('shut', ['name' => $place->name], 'place');
    }

    /** For a list to choose from. @return array<string, string> id => name */
    public static function options(Business|string $b, bool $closed = false): array
    {
        return ($closed ? self::all($b) : self::active($b))->map(fn (ChamberPlace $p) => $p->label())->all();
    }

    /** For the common forms of costs and other income: running chambers, a closed one only when it is asked for. @return array<string, string> operation id => name */
    public static function operationOptions(?string $keep = null): array
    {
        $b = CurrentBusiness::get();

        return $b === null || ! ModuleSwitch::on($b, 'health.chamber') ? [] : self::all($b)->filter(fn (ChamberPlace $p) => $p->isActive() || (string) $p->operation_id === $keep)->mapWithKeys(fn (ChamberPlace $p) => [(string) $p->operation_id => $p->label()])->all();
    }

    /** Where the doctor sits now, else where he sits next today. */
    public static function now(Business $b): ?ChamberPlace
    {
        if (! self::on($b)) {
            return null;
        }

        $clock = ChamberSettings::clock();
        // The last hours of a chamber that was closed today count no more.
        $sitting = Hours::on($b, ChamberSettings::today())->first(fn (object $s) => ! $s->off && $s->until >= $clock && self::find($b, $s->place)?->isActive());

        return self::find($b, $sitting?->place);
    }

    // --------------------------------------------------------------- writing

    /**
     * One more chamber. The first time the one he has now gets its name in the
     * same press, and what is there goes to it.
     *
     * @param  array{name: string, sms_name?: ?string, now?: ?string, form_key?: ?string}  $data  now = name of the chamber he has, asked the first time only
     *
     * @throws ChamberException now, name_twice, many
     */
    public static function add(Business $given, array $data, string $userId): ChamberPlace
    {
        return self::writing((string) $given->getKey(), function (Business $b) use ($data, $userId) {
            $key = $data['form_key'] ?? null;

            if ($key !== null && ($done = self::all($b)->firstWhere('form_key', $key)) !== null) {
                return $done;
            }

            if (! self::on($b)) {
                $now = Str::squish((string) ($data['now'] ?? ''));
                $now !== '' || throw self::no('now', [], 'now');
                self::same($now, $data['name']) && throw self::no('name_twice', [], 'name');
                self::takeOver($b, self::make($b, ['name' => $now], $userId));
            }

            self::all($b)->count() >= ($most = (int) config('hisabdali.chamber.places_max', 10)) && throw self::no('many', ['n' => Display::number($most)]);
            self::free($b, $data['name'], null);

            return self::make($b, $data, $userId);
        });
    }

    /** @param array{name: string, sms_name?: ?string, sort?: ?int} $data @throws ChamberException name_twice */
    public static function change(ChamberPlace $given, array $data): ChamberPlace
    {
        return self::writing((string) $given->business_id, function (Business $b) use ($given, $data) {
            $place = self::fresh($given);
            self::free($b, $data['name'], $place);
            $place->forceFill(['name' => Str::squish($data['name']), 'sms_name' => $data['sms_name'] ?? null, 'sort' => $data['sort'] ?? $place->sort]);

            if ($place->isDirty()) {
                $place->save();
                $place->operation->forceFill(['title' => $place->name])->save();
                self::log('changed', $place, Audit::diff($place));
            }

            return $place;
        });
    }

    /** Nothing new there any more; what was stays. @throws ChamberException last, hours, serials */
    public static function close(ChamberPlace $given): ChamberPlace
    {
        return self::writing((string) $given->business_id, function (Business $b) use ($given) {
            $place = self::fresh($given);

            if (! $place->isActive()) {
                return $place;
            }

            $id = (string) $place->getKey();
            self::active($b)->count() > 1 || throw self::no('last');
            $n = ChamberSerial::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('place_id', $id)->where('day', '>=', ChamberSettings::today())->whereIn('state', ChamberSerial::OPEN)->count();
            $n > 0 && throw self::no('serials', ['name' => $place->name, 'n' => Display::number($n)]);
            // Hours that end today are ended: an earlier last day cannot be written.
            Hours::all($b, CarbonImmutable::parse(ChamberSettings::today())->addDay()->toDateString(), $id)->isNotEmpty() && throw self::no('hours', ['name' => $place->name]);
            $place->forceFill(['state' => ChamberPlace::CLOSED])->save();
            Operations::transition($place->operation, 'completed', null, null, true);
            self::log('closed', $place);

            return $place;
        });
    }

    public static function reopen(ChamberPlace $given): ChamberPlace
    {
        return self::writing((string) $given->business_id, function () use ($given) {
            $place = self::fresh($given);

            if (! $place->isActive()) {
                $place->forceFill(['state' => ChamberPlace::ACTIVE])->save();
                Operations::transition($place->operation, 'active', null, null, true);
                self::log('reopened', $place);
            }

            return $place;
        });
    }

    /** M01.05: the owner's account is deleted and his chambers closed: where he sat goes, numbers and money stay. Called by Serials::forget. @param list<string> $businesses */
    public static function forget(array $businesses): void
    {
        foreach (ChamberPlace::query()->withoutGlobalScope('business')->whereIn('business_id', $businesses)->orderBy('sort')->orderBy('id')->get() as $n => $place) {
            $name = __('chamber_places.singular', [], 'bn').' '.ChamberSettings::num($n + 1, 'bn');
            // First out of the way: the name may be there already in the same business.
            DB::table('chamber_places')->where('id', $place->getKey())->update(['name' => $place->getKey(), 'sms_name' => null]);
            DB::table('operations')->where('id', $place->operation_id)->update(['title' => $name]);
        }

        foreach (ChamberPlace::query()->withoutGlobalScope('business')->whereIn('business_id', $businesses)->orderBy('sort')->orderBy('id')->get() as $n => $place) {
            DB::table('chamber_places')->where('id', $place->getKey())->update(['name' => __('chamber_places.singular', [], 'bn').' '.ChamberSettings::num($n + 1, 'bn')]);
        }

        self::forgetMemo();
    }

    public static function forgetMemo(): void
    {
        app()->forgetInstance('chamber_places.memo');
    }

    // --------------------------------------------------------------- inside

    /** @template T @param Closure(Business): T $do @return T one writer at a time for a chamber; what was read before counts no more, also after a refusal */
    private static function writing(string $businessId, Closure $do): mixed
    {
        try {
            return DB::transaction(function () use ($businessId, $do) {
                ChamberSettings::lock($businessId);
                self::forgetMemo();

                return $do(Business::query()->findOrFail($businessId));
            });
        } finally {
            self::forgetMemo();
        }
    }

    private static function fresh(ChamberPlace $given): ChamberPlace
    {
        return ChamberPlace::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $data */
    private static function make(Business $b, array $data, string $userId): ChamberPlace
    {
        $name = Str::squish((string) $data['name']);
        $operation = Operations::create($b, Operation::CHAMBER_PLACE, ['title' => $name, 'planned_start_on' => ChamberSettings::today()], $userId);
        Operations::transition($operation, 'active', null, null, true);
        $place = new ChamberPlace;
        $place->forceFill(['business_id' => $b->getKey(), 'name' => $name, 'sms_name' => $data['sms_name'] ?? null, 'sort' => 1 + (int) ChamberPlace::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->max('sort'), 'state' => ChamberPlace::ACTIVE,
            'operation_id' => $operation->getKey(), 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId])->save();
        self::forgetMemo();
        self::log('added', $place);

        return $place;
    }

    /** Hours, serials and fees of the one chamber he had. Nothing of the books is written anew. */
    private static function takeOver(Business $b, ChamberPlace $first): void
    {
        $id = (string) $first->getKey();
        DB::table('chamber_serials')->where('business_id', $b->getKey())->whereNull('place_id')->update(['place_id' => $id]);
        DB::table('chamber_fee_rates')->where('business_id', $b->getKey())->whereNull('place_id')->update(['place_id' => $id]);
        Schedule::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('schedule_type', Hours::TYPE)->lockForUpdate()->get()
            ->each(fn (Schedule $s) => $s->forceFill(['attributes' => Hours::more($s) + ['place' => $id], 'version' => (int) $s->version + 1])->save());
    }

    /** @throws ChamberException name_twice */
    private static function free(Business $b, string $name, ?ChamberPlace $but): void
    {
        self::all($b)->contains(fn (ChamberPlace $p) => ! $p->is($but) && self::same($p->name, $name)) && throw self::no('name_twice', [], 'name');
    }

    private static function same(string $a, string $b): bool
    {
        return mb_strtolower(Str::squish($a)) === mb_strtolower(Str::squish($b));
    }

    /** @param array<string, mixed> $changes */
    private static function log(string $what, ChamberPlace $place, array $changes = []): void
    {
        Audit::record('health.chamber.place.'.$what, $place, summary: __('chamber_places.audit.'.$what, ['name' => $place->name], 'bn'), changes: $changes, business: (string) $place->business_id);
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): ChamberException
    {
        return new ChamberException($reason, $values, $field, 'chamber_places');
    }
}
