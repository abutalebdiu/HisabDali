<?php

namespace App\Modules\AreaMessages\Support;

use App\Models\District;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\User;
use App\Models\Village;
use App\Modules\AreaMessages\Models\AreaMessage;
use App\Modules\Locations\Support\Levels;
use App\Modules\SmsPacks\Support\GatewayCosts;
use App\Modules\Sms\Support\SmsSettings;
use App\Modules\Sms\Support\SmsText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

/**
 * M22.05 Who gets a message: the people of a place and of everything below
 * it in the tree of M03.
 *
 * Where a person is: the place in their profile when they picked one, else
 * the district and upazila of their account. An owner is also where their
 * open business is, so a flood warning reaches the shop too. "owners" are
 * people whose business (of the chosen types) is in the place; "buyers"
 * people of the place who ordered in the shop at least once.
 *
 * Somebody without any place gets only messages to the whole country, and a
 * message to a union reaches only those who picked their union or village.
 * News is not sent to those who stopped it, nor to those who took back
 * their word on marketing. Added by hand (batch 18).
 */
final class AreaAudience
{
    /** @return Builder<User> people, each once */
    public static function query(AreaMessage $message): Builder
    {
        $places = $message->level === AreaMessage::COUNTRY ? null : self::places($message->level, (string) $message->location_id);
        $types = $message->who === AreaMessage::OWNERS ? array_values((array) $message->business_types) : [];
        $query = User::query()->where('users.status', 'active')->whereNull('users.deleted_at');

        match ($message->who) {
            AreaMessage::OWNERS => $query->whereExists(fn (Query $q) => self::business($q, $places, $types)),
            AreaMessage::BUYERS => $query->whereExists(fn (Query $q) => $q->selectRaw('1')->from('shop_orders')->whereColumn('shop_orders.buyer_user_id', 'users.id'))
                ->when($places !== null, fn (Builder $q) => $q->where(fn (Builder $w) => self::person($w, $places))),
            default => $places === null ? null : $query->where(fn (Builder $w) => self::person($w, $places)->orWhereExists(fn (Query $q) => self::business($q, $places, []))),
        };

        return $message->isNews() ? self::wantNews($query) : $query;
    }

    /**
     * What it reaches and costs now.
     *
     * @return array{people: int, sms: int, parts: int, cost_e4: int, parts_bn: int, parts_en: int}
     */
    public static function count(AreaMessage $message): array
    {
        $people = self::query($message)->count();
        $out = ['people' => $people, 'sms' => 0, 'parts' => 0, 'cost_e4' => 0, 'parts_bn' => 0, 'parts_en' => 0];

        if (! $message->by_sms || blank($message->sms_bn)) {
            return $out;
        }

        $by = self::bySms($message, self::query($message))->toBase()->selectRaw("sum(case when locale = 'en' then 1 else 0 end) as en, count(*) as n")->first();
        $en = (int) $by->en;
        $out['parts_bn'] = SmsText::segments($message->text('sms', 'bn'));
        $out['parts_en'] = SmsText::segments($message->text('sms', 'en'));
        $out['sms'] = (int) $by->n;
        $out['parts'] = ($out['sms'] - $en) * $out['parts_bn'] + $en * $out['parts_en'];
        $out['cost_e4'] = $out['parts'] * self::partCostE4();

        return $out;
    }

    /** What one part costs HisabDali, 1/10000 taka (M24.12). */
    public static function partCostE4(): int
    {
        return filled(SmsSettings::get('sender_id')) ? GatewayCosts::maskingE4() : GatewayCosts::nonMaskingE4();
    }

    /** Those of them who also get an SMS: with a number; news only to grown-ups who agreed to marketing. */
    public static function bySms(AreaMessage $message, Builder $query): Builder
    {
        return $query->whereNotNull('users.mobile')->where('users.mobile', '!=', '')
            ->when($message->isNews(), fn (Builder $q) => $q->where('users.is_minor', false)->whereNotNull('users.age_asked_at')->whereRaw(self::marketing().' is true'));
    }

    public static function wantNews(Builder $query): Builder
    {
        return $query->whereNotExists(fn (Query $q) => $q->selectRaw('1')->from('area_message_stops')->whereColumn('area_message_stops.user_id', 'users.id'))
            ->whereRaw('coalesce('.self::marketing().', true)');
    }

    /** The last word on marketing (M26.04); null = never asked. */
    private static function marketing(): string
    {
        return "(select c.granted from consents c where c.user_id = users.id and c.consent_type = 'marketing' order by c.created_at desc, c.seq desc limit 1)";
    }

    /** Somebody whose own place is in it. @param array<string, mixed> $places */
    private static function person(Builder $query, array $places): Builder
    {
        return $query->where(function (Builder $q) use ($places) {
            foreach (['division', 'district', 'upazila', 'union', 'village'] as $level) {
                if ($places[$level] !== null) {
                    $q->orWhere(fn (Builder $w) => $w->where('users.location_level', $level)->whereIn('users.location_id', $places[$level]));
                }
            }
            $q->orWhere(fn (Builder $w) => $w->whereNull('users.location_id')->where(fn (Builder $x) => self::named($x, 'users', $places)));
        });
    }

    /** @param array<string, mixed>|null $places @param list<string> $types */
    private static function business(Query $query, ?array $places, array $types): void
    {
        $query->selectRaw('1')->from('businesses')->whereColumn('businesses.owner_id', 'users.id')->where('businesses.status', '!=', 'closed')
            ->when($types !== [], fn (Query $q) => $q->whereIn('businesses.type', $types))
            ->when($places !== null, fn (Query $q) => $q->where(fn (Query $w) => self::named($w, 'businesses', $places)));
    }

    /** By the names accounts and businesses keep: a district's key and an upazila's name. */
    private static function named(Builder|Query $query, string $table, array $places): void
    {
        // Nothing below an upazila is kept there.
        if ($places['names'] === [] && $places['keys'] === []) {
            $query->whereRaw('false');

            return;
        }

        if ($places['keys'] !== []) {
            $query->orWhereIn($table.'.district', $places['keys']);
        }

        foreach ($places['names'] as $key => $names) {
            $query->orWhere(fn ($q) => $q->where($table.'.district', $key)->whereIn($table.'.upazila', $names));
        }
    }

    /**
     * The place and everything below it, with the rows that were merged into
     * them: ids for each level (null = that level lies above), the keys of
     * whole districts, and for an upazila the ways its name is written.
     *
     * @return array{division: ?list<string>, district: ?list<string>, upazila: ?list<string>, union: mixed, village: mixed, keys: list<string>, names: array<string, list<string>>}
     */
    private static function places(string $level, string $id): array
    {
        $out = ['division' => null, 'district' => null, 'upazila' => null, 'union' => null, 'village' => null, 'keys' => [], 'names' => []];
        $out[$level] = self::withMerged($level, [$id]);

        if ($level === 'division') {
            $out['district'] = self::withMerged('district', District::query()->whereIn('division_id', $out['division'])->pluck('id')->all());
        }

        if ($out['district'] !== null) {
            $out['keys'] = District::query()->whereKey($out['district'])->whereNotNull('key')->pluck('key')->all();
            $out['upazila'] = self::withMerged('upazila', Upazila::query()->whereIn('district_id', $out['district'])->pluck('id')->all());
        } elseif ($level === 'upazila') {
            $out['names'] = self::names($out['upazila']);
        }

        if ($out['upazila'] !== null) {
            $out['union'] = Union::query()->whereIn('upazila_id', $out['upazila'])->select('id');
        }

        $out['village'] = Village::query()->whereIn('union_id', $out['union'])->select('id');

        return $out;
    }

    /** @param list<string> $ids @return list<string> */
    private static function withMerged(string $level, array $ids): array
    {
        $model = Levels::model($level);

        return array_values(array_unique(array_map(strval(...), [...$ids, ...$model::query()->whereIn('replaced_by_id', $ids)->pluck('id')->all()])));
    }

    /** District key => names in accounts and businesses that mean one of these upazilas. @param list<string> $ids @return array<string, list<string>> */
    private static function names(array $ids): array
    {
        $out = [];

        foreach (Upazila::query()->whereKey($ids)->with('district')->get()->pluck('district.key')->filter()->unique() as $key) {
            $written = DB::table('users')->where('district', $key)->whereNotNull('upazila')->distinct()->select('upazila')
                ->union(DB::table('businesses')->where('district', $key)->distinct()->select('upazila'))->pluck('upazila');
            $names = $written->filter(fn ($name) => filled($name) && in_array((string) Upazila::findByDistrictKey($key, $name)?->getKey(), $ids, true))->values()->all();

            if ($names !== []) {
                $out[$key] = $names;
            }
        }

        return $out;
    }
}
