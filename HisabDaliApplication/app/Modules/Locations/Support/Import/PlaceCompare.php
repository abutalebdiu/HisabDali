<?php

namespace App\Modules\Locations\Support\Import;

use App\Models\District;
use App\Models\Union;
use App\Models\Upazila;
use App\Modules\Locations\Support\PlaceTwins;
use App\Modules\Locations\Support\PlaceUse;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * M03.05 Compares a file of places with the tables, row by row (FR-M03.05-01
 * and -02, BR-M03.05-02), and tells a listener what it found. The same class
 * makes the report an admin looks at and drives the writing, so what is
 * written is what was shown. Writes nothing itself. Added by hand (batch 50).
 *
 * A row is found by its geo code, else by kind, parent and Bangla name, also
 * a former name of a place an admin renamed. It is new, renamed, moved (the
 * parent differs; the names may differ too), filled (only a code, a point or
 * the police of a thana is added or changed), unchanged or an error. A place
 * that was merged or retired by an admin is left as it is and said so.
 *
 * $gentle is for the lists the app itself ships: empty fields are filled and
 * new places added, but nothing that is there is renamed, moved or changed.
 *
 * Batch 51: records keep the name of an upazila or a union, so a name that goes
 * from one place to its neighbour takes them along. Such a row is also said as
 * "swapped", with how many records there are; and a new upazila that looks like
 * one that is there as "twin".
 */
final class PlaceCompare
{
    /** @var array<string, int> */
    public array $counts = ['new' => 0, 'renamed' => 0, 'moved' => 0, 'filled' => 0, 'unchanged' => 0, 'error' => 0, 'missing' => 0, 'same_name' => 0, 'swapped' => 0, 'twin' => 0, 'swap_records' => 0];

    public string $fingerprint = '';

    /** @var array<string, array{0: string, 1: string, 2: string, 3: ?string, 4: ?string, 5: bool, 6: ?string}> parents: kind, name, code, code above, district id, in scope, label */
    private array $parents = [];

    private array $parentByCode = [];

    private array $parentByName = [];

    private array $parentByFormer = [];

    /** @var array<string, array<int, mixed>> places: [parent, type, name_bn, name_en, code, lat, lng, police, key, former, status, valid_from] */
    private array $places = [];

    private array $byCode = [];

    private array $byName = [];

    private array $byFormer = [];

    private array $gone = [];

    private array $byEnglish = [];

    /** @var array<string, string> code => id */
    private array $districtByCode = [];

    /** @var array<string, string> id => key of a district */
    private array $districtKeys = [];

    /** @var class-string<Model> */
    private string $model;

    /** @var list<string> */
    private array $types;

    /** @var list<string> */
    private array $above;

    private string $parentLevel;

    private bool $needsEnglish;

    /**
     * @param  callable(string $what, int $row, array $info): void  $tell  $what is one of the counts; info: key, id, parent, set, old, new, note, messages
     */
    public function __construct(
        private readonly string $level,
        private readonly ?string $scopeLevel,
        private readonly ?string $scopeId,
        private readonly bool $gentle,
        private $tell,
    ) {
        [$this->model, $this->types, $this->parentLevel, $this->above] = ImportLevels::ALL[$level];
        $this->needsEnglish = in_array($this->model::LEVEL, (array) config('hisabdali.locations.name_en_required'), true);
    }

    /** @param ?callable(int): void $progress */
    public function run(PlaceFile $file, ?callable $progress = null): void
    {
        $scopeIsParent = $this->scopeLevel === $this->parentLevel;

        if (! $scopeIsParent && ! $file->has('parent_geo_code') && ! $file->has('parent_name_bn')) {
            throw ImportException::of('columns', ['columns' => 'parent_geo_code / parent_name_bn']);
        }

        $this->loadParents();
        $this->loadPlaces();

        $seen = [];     // place id => row
        $codes = [];    // code => row
        $final = [];    // parent|type|name after the import => row
        $moves = [];    // place id => its place in the list after the import
        $waiting = [];  // rows that take a name another place holds: fine if that place gives it up
        $names = [];    // district|name => first parent, for the same-name review
        $taken = [];    // rows whose place gets a name that means another place now
        $hash = hash_init('sha256');
        $n = 0;

        foreach ($file->rows() as $no => $row) {
            ++$n % 5000 === 0 && $progress !== null && $progress($n);
            $messages = [];
            $parent = $this->parentOf($row, $messages);
            $data = $this->read($row, $messages);
            $code = $data['geo_code'];
            $label = trim(($code !== null ? $code.' ' : '').$row['name_bn']);

            if ($code !== null && isset($codes[$code])) {
                $messages[] = __('location_imports.row.code_twice', ['row' => Display::digits((string) $codes[$code])]);
            }

            if ($messages !== []) {
                $this->say('error', $no, ['key' => $label, 'messages' => $messages, 'cells' => $row]);

                continue;
            }

            $code !== null && $codes[$code] = $no;
            $spot = $parent.'|'.$row['type'].'|'.$data['name_key'];

            if (isset($final[$spot])) {
                $this->say('error', $no, ['key' => $label, 'messages' => [__('location_imports.row.name_twice', ['row' => Display::digits((string) $final[$spot])])], 'cells' => $row]);

                continue;
            }

            [$id, $how, $problem] = $this->find($row['type'], $parent, $spot, $data);

            if ($problem !== null || ($id !== null && isset($seen[$id]))) {
                $this->say('error', $no, ['key' => $label, 'messages' => [$problem ?? __('location_imports.row.name_twice', ['row' => Display::digits((string) $seen[$id])])], 'cells' => $row]);

                continue;
            }

            $id !== null && $seen[$id] = $no;

            if ($how === 'gone') {
                $final[$spot] = $no;
                $this->say('unchanged', $no, ['key' => $label, 'note' => __('location_imports.row.gone')]);

                continue;
            }

            if ($id === null) {
                if ($this->needsEnglish && $data['name_en'] === null) {
                    $this->say('error', $no, ['key' => $label, 'messages' => [__('location_imports.row.english_needed')], 'cells' => $row]);

                    continue;
                }

                $final[$spot] = $no;
                $what = 'new';
                $set = $data + ['type' => $row['type'], 'parent' => $parent];
                $old = [];
            } else {
                // Under a former name an admin's own name stays; only what is empty is filled.
                [$what, $set, $old] = $this->changes($this->places[$id], $parent, $data, $this->gentle || $how === 'former', $how === 'english');
                $mine = ($set['parent'] ?? $this->places[$id][0]).'|'.$row['type'].'|'.($set['name_key'] ?? $this->places[$id][8]);

                if (isset($final[$mine]) || (isset($this->byName[$mine]) && $this->byName[$mine] !== $id)) {
                    if (isset($final[$mine])) {
                        $this->say('error', $no, ['key' => $label, 'messages' => [__('location_imports.row.name_twice', ['row' => Display::digits((string) $final[$mine])])], 'cells' => $row]);

                        continue;
                    }

                    $waiting[] = [$mine, $id, $no, $label, $row];
                }

                $final[$mine] = $no;
                ($what === 'renamed' || $what === 'moved') && $moves[$id] = $mine;
            }

            if (($row['type'] === 'union' || $row['type'] === 'pourashava') && ($district = $this->parents[$parent][4]) !== null) {
                $pair = $district.'|'.$row['type'].'|'.$data['name_key'];

                if (isset($names[$pair]) && $names[$pair] !== $parent) {
                    $this->say('same_name', $no, ['key' => $label, 'old' => ['parent' => $this->parents[$names[$pair]][6]], 'new' => ['parent' => $this->parents[$parent][6]], 'note' => __('location_imports.row.same_name')]);
                }

                $names[$pair] ??= $parent;
            }

            if (! $this->gentle && ($what === 'new' || isset($set['name_key']) || isset($set['parent']))) {
                $taken[] = [$no, $label, $id, $row['type'], $parent, $data['name_bn']];
                $what === 'new' && $this->tellTwins($no, $label, $row['type'], $parent, $data);
            }

            $what !== 'unchanged' && hash_update($hash, $what.'|'.$id.'|'.json_encode($set)."\n");
            $this->say($what, $no, ['key' => $label, 'id' => $id, 'note' => $how === 'former' ? __('location_imports.row.former', ['name' => $this->places[$id][2]]) : '', 'set' => $set, 'old' => $old, 'new' => $what === 'new' ? [] : $this->show($set), 'was' => $id === null ? null : $this->places[$id]]);
        }

        foreach ($waiting as [$spot, $id, $no, $label, $row]) {
            $holder = $this->byName[$spot];

            // The other place got another name or parent out of the same file: the two change places.
            if (! isset($moves[$holder]) || $moves[$holder] === $spot) {
                $this->say('error', $no, ['key' => $label, 'messages' => [__('location_imports.row.name_held')], 'cells' => $row]);
            }
        }

        array_map(fn (array $t) => $this->tellTaken($t, $moves), $taken);

        if ($n === 0) {
            throw ImportException::of('no_rows');
        }

        foreach ($this->places as $id => $p) {
            if ($p[10] === 'active' && ! isset($seen[$id]) && in_array($p[1], $this->types, true) && ($this->parents[$p[0]][5] ?? false)) {
                $this->say('missing', 0, ['key' => trim($p[4].' '.$p[2]), 'id' => $id, 'old' => ['parent' => $this->parents[$p[0]][6]]]);
            }
        }

        $progress !== null && $progress($n);
        $this->fingerprint = hash_final($hash);
    }

    /** A name goes to another place: the records that have it go along. @param array{0: int, 1: string, 2: ?string, 3: string, 4: string, 5: string} $t @param array<string, string> $moves */
    private function tellTaken(array $t, array $moves): void
    {
        [$no, $label, $id, $type, $parent, $name] = $t;
        $p = $this->parents[$parent];
        $level = $this->model::LEVEL;
        $was = PlaceUse::meantBy($level, $type, $this->districtKeys[$p[4]] ?? null, $level === 'union' ? $p[1] : null, $name, $id);

        if ($was === null || (! $was['now'] && $was['records'] === 0)) {
            return;
        }

        // The other one keeps the name as another kind of place: the kind that stands first in the lists has the records.
        if ($was['now'] && ! isset($moves[$was['id']]) && ! in_array($type, ['city_corporation', 'union'], true)) {
            return;
        }

        $this->counts['swap_records'] += $was['records'];
        $this->say('swapped', $no, ['key' => $label, 'note' => __('location_imports.row.swapped', ['name' => $name, 'place' => $was['name'], 'n' => Display::number($was['records'])])]);
    }

    /** A new upazila beside one that may be the same (PlaceTwins). */
    private function tellTwins(int $no, string $label, string $type, string $parent, array $data): void
    {
        if ($type !== 'upazila' || $this->level !== 'upazila') {
            return;
        }

        foreach ($this->places as $p) {
            if ($p[0] === $parent && $p[1] === $type && $p[10] === 'active' && PlaceTwins::alike([$data['name_bn'], $data['name_en'], $data['lat'], $data['lng']], [$p[2], $p[3], $p[5], $p[6]]) !== []) {
                $this->say('twin', $no, ['key' => $label, 'note' => __('location_imports.row.twin', ['name' => trim($p[2].($p[3] === null ? '' : ' ('.$p[3].')'))])]);
            }
        }
    }

    private function say(string $what, int $row, array $info): void
    {
        $this->counts[$what]++;
        ($this->tell)($what, $row, $info);
    }

    // ------------------------------------------------------------ a row

    /** The id of the place above, or null with a message. */
    private function parentOf(array $row, array &$messages): ?string
    {
        if (! in_array($row['type'], $this->types, true)) {
            $messages[] = __('location_imports.row.type', ['type' => implode(' / ', $this->types)]);

            return null;
        }

        $code = $row['parent_geo_code'];
        $name = $row['parent_name_bn'];
        $district = null;

        if ($row['district_geo_code'] !== '' && ($district = $this->districtByCode[$row['district_geo_code']] ?? null) === null) {
            $messages[] = __('location_imports.row.district', ['code' => mb_substr($row['district_geo_code'], 0, 20)]);

            return null;
        }

        if ($code !== '' && ($id = $this->parentByCode[$code] ?? null) !== null) {
            return $this->fits($id, $messages);
        }

        if ($name === '') {
            if ($code === '' && $this->scopeLevel === $this->parentLevel) {
                return $this->scopeId;
            }

            $messages[] = $code === '' ? __('location_imports.row.parent_needed') : __('location_imports.row.parent_code', ['code' => mb_substr($code, 0, 20)]);

            return null;
        }

        $key = $this->model::nameKey($name);
        $found = $this->parentByName[$key] ?? $this->parentByFormer[$key] ?? [];
        // Two upazilas or unions can have one name: the district, and the part of the code above it, tell them apart.
        $found = array_values(array_filter($found, fn (string $id) => ($district === null || $this->parents[$id][4] === $district)
            && ($code === '' || $this->parents[$id][3] === null || str_starts_with($code, $this->parents[$id][3]))));

        if (count($found) !== 1) {
            $messages[] = __($found === [] ? 'location_imports.row.parent_name' : 'location_imports.row.parent_many', ['name' => mb_substr($name, 0, 60)]);

            return null;
        }

        return $this->fits($found[0], $messages);
    }

    private function fits(string $id, array &$messages): ?string
    {
        $parent = $this->parents[$id];

        if ($this->above !== [] && ! in_array($parent[0], $this->above, true)) {
            $messages[] = __('location_imports.row.parent_kind', ['name' => $parent[1]]);

            return null;
        }

        if (! $parent[5]) {
            $messages[] = __('location_imports.row.parent_outside', ['name' => $parent[1]]);

            return null;
        }

        return $id;
    }

    /** @return array{name_bn: string, name_key: string, name_en: ?string, geo_code: ?string, lat: ?string, lng: ?string, police: ?string, valid_from: ?string} */
    private function read(array $row, array &$messages): array
    {
        $bn = $row['name_bn'];
        $en = $row['name_en'] === '' ? null : $row['name_en'];
        $code = $row['geo_code'] === '' ? null : $row['geo_code'];

        if ($bn === '' || preg_match('/\p{Bengali}/u', $bn) !== 1 || preg_match('/[\p{Cc}<>]/u', $bn) === 1) {
            $messages[] = __('location_imports.row.name_bn');
        } elseif (mb_strlen($bn) > 100) {
            $messages[] = __('location_imports.row.name_long');
        }

        if ($en !== null && (mb_strlen($en) > 100 || preg_match("/^[\\p{Latin}0-9 .,'()\\-]+$/u", $en) !== 1)) {
            $messages[] = __('location_imports.row.name_en');
        }

        if ($code !== null && preg_match('/^[0-9]{1,20}$/', $code) !== 1) {
            $messages[] = __('location_imports.row.code');
        } elseif ($code !== null && $row['parent_geo_code'] !== '' && ! str_starts_with($code, $row['parent_geo_code'])) {
            $messages[] = __('location_imports.row.code_prefix', ['code' => mb_substr($row['parent_geo_code'], 0, 20)]);
        }

        [$lat, $lng] = $this->point($row['lat'], $row['lng'], $messages);
        $from = $row['valid_from'] === '' ? null : $row['valid_from'];

        if ($from !== null && (preg_match('/^(19|20)\d\d-\d\d-\d\d$/', $from) !== 1 || ! checkdate((int) substr($from, 5, 2), (int) substr($from, 8, 2), (int) substr($from, 0, 4)))) {
            $messages[] = __('location_imports.row.valid_from');
        }

        $police = $row['police'] === '' ? null : $row['police'];

        if ($police !== null && ($this->level !== 'thana' || preg_match('/^[A-Z]{2,10}$/', $police) !== 1)) {
            $messages[] = __('location_imports.row.police');
        }

        return ['name_bn' => $bn, 'name_key' => $this->model::nameKey($bn), 'name_en' => $en, 'geo_code' => $code, 'lat' => $lat, 'lng' => $lng, 'police' => $police, 'valid_from' => $from];
    }

    /** @return array{0: ?string, 1: ?string} */
    private function point(string $lat, string $lng, array &$messages): array
    {
        if ($lat === '' && $lng === '') {
            return [null, null];
        }

        [$latMin, $latMax] = config('hisabdali.locations.lat_range');
        [$lngMin, $lngMax] = config('hisabdali.locations.lng_range');

        if (preg_match('/^\d{1,3}(\.\d{1,15})?$/', $lat) !== 1 || preg_match('/^\d{1,3}(\.\d{1,15})?$/', $lng) !== 1) {
            $messages[] = __('location_imports.row.point');

            return [null, null];
        }

        if ((float) $lat < $latMin || (float) $lat > $latMax || (float) $lng < $lngMin || (float) $lng > $lngMax) {
            $messages[] = __('location_imports.row.point_outside');

            return [null, null];
        }

        return [number_format((float) $lat, 6, '.', ''), number_format((float) $lng, 6, '.', '')];
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} id, how it was found when it is left alone, problem */
    private function find(string $type, string $parent, string $spot, array $data): array
    {
        $code = $data['geo_code'];

        if ($code !== null && ($id = $this->byCode[$code] ?? null) !== null) {
            $place = $this->places[$id];

            if ($place[1] !== $type) {
                return [null, null, __('location_imports.row.code_kind', ['name' => $place[2]])];
            }

            return [$id, $place[10] === 'active' ? 'code' : 'gone', null];
        }

        if (($id = $this->byName[$spot] ?? null) !== null) {
            return $code !== null && $this->places[$id][4] !== null && ! $this->gentle
                ? [null, null, __('location_imports.row.code_differs', ['code' => $this->places[$id][4]])]
                : [$id, 'name', null];
        }

        // Two codes are two places, though one of them had this name before.
        if (($id = $this->byFormer[$spot] ?? null) !== null && ($code === null || $this->places[$id][4] === null)) {
            return [$id, 'former', null];
        }

        if (isset($this->gone[$spot])) {
            return [$this->gone[$spot], 'gone', null];
        }

        if ($this->gentle && $data['name_en'] !== null && ($id = $this->byEnglish[$parent.'|'.$type.'|'.mb_strtolower($data['name_en'])] ?? null)) {
            return [$id, 'english', null];
        }

        return [null, null, null];
    }

    /** What the row changes on a place that is there. @return array{0: string, 1: array<string, mixed>, 2: array<string, ?string>} */
    private function changes(array $place, string $parent, array $data, bool $gentle, bool $renamed = false): array
    {
        $set = [];
        $what = 'unchanged';
        $fill = fn (int $at, string $field) => $data[$field] !== null && $data[$field] !== $place[$at] && (! $gentle || $place[$at] === null);

        foreach (['geo_code' => 4, 'police' => 7] as $field => $at) {
            $fill($at, $field) && $set[$field] = $data[$field];
        }

        if ($fill(5, 'lat') || $fill(6, 'lng')) {
            $set['lat'] = $data['lat'];
            $set['lng'] = $data['lng'];
        }

        $set !== [] && $what = 'filled';

        // Renamed by an admin before names were kept (batch 50): records still hold the name of the app's own list.
        if ($renamed && ($former = self::former($place[9], $data['name_bn'], $place[2])) !== ($place[9] ?? [])) {
            $set['former_names'] = $former;
            $what = 'filled';
        }

        if ($fill(3, 'name_en')) {
            $set['name_en'] = $data['name_en'];
            $what = $place[3] === null ? 'filled' : 'renamed';
        }

        if (! $gentle && $data['name_key'] !== $place[8]) {
            $set['name_bn'] = $data['name_bn'];
            $set['name_key'] = $data['name_key'];
            $set['former_names'] = self::former($place[9], $place[2], $data['name_bn']);
            $what = 'renamed';
        }

        if (! $gentle && $parent !== $place[0]) {
            $set['parent'] = $parent;
            $what = 'moved';
        }

        return [$what, $set, array_intersect_key($this->show(['parent' => $place[0], 'name_bn' => $place[2], 'name_en' => $place[3], 'geo_code' => $place[4], 'lat' => $place[5], 'lng' => $place[6], 'police' => $place[7]]), $set)];
    }

    /** The names a place had, with one more. @param ?list<string> $names @return list<string> */
    public static function former(?array $names, string $old, string $new): array
    {
        $names = array_values(array_filter(array_unique([...($names ?? []), $old]), fn (string $n) => $n !== $new));

        return array_slice($names, -10);
    }

    /** @return array<string, ?string> */
    private function show(array $set): array
    {
        unset($set['name_key'], $set['former_names'], $set['type'], $set['valid_from']);
        isset($set['parent']) && $set['parent'] = $this->parents[$set['parent']][6] ?? '';

        return $set;
    }

    // ------------------------------------------------------------ what is there

    private function loadParents(): void
    {
        $inScope = fn (stdClass $r) => match ($this->scopeLevel) {
            null => true,
            'division' => $r->division_id === $this->scopeId,
            'district' => $r->district_id === $this->scopeId,
            'upazila' => ($r->upazila_id ?? null) === $this->scopeId,
            'union' => $r->id === $this->scopeId,
            default => false,
        };

        $query = match ($this->parentLevel) {
            'district' => DB::table('districts as p')->selectRaw("p.id, 'district' as type, p.name_bn, p.geo_code, null as up_code, p.id as district_id, p.division_id, p.name_bn as label, null as former_names, p.status"),
            'upazila' => DB::table('upazilas as p')->join('districts as d', 'd.id', '=', 'p.district_id')->where('p.type', '<>', Upazila::THANA)
                ->selectRaw("p.id, p.type, p.name_bn, p.geo_code, d.geo_code as up_code, d.id as district_id, d.division_id, p.id as upazila_id, p.name_bn || ', ' || d.name_bn as label, p.former_names, p.status"),
            'union' => DB::table('unions as p')->join('upazilas as u', 'u.id', '=', 'p.upazila_id')->join('districts as d', 'd.id', '=', 'u.district_id')
                ->selectRaw("p.id, p.type, p.name_bn, p.geo_code, coalesce(u.geo_code, d.geo_code) as up_code, d.id as district_id, d.division_id, u.id as upazila_id, p.name_bn || ', ' || u.name_bn || ', ' || d.name_bn as label, p.former_names, p.status"),
        };

        foreach ($query->cursor() as $r) {
            $active = $r->status === 'active';
            $this->parents[$r->id] = [$r->type, $r->name_bn, $r->geo_code, $r->up_code, $r->district_id, $inScope($r), $r->label];

            if (! $active) {
                continue;
            }

            $r->geo_code !== null && $this->parentByCode[$r->geo_code] = $r->id;

            if ($this->parents[$r->id][5] && ($this->above === [] || in_array($r->type, $this->above, true))) {
                $this->parentByName[$this->model::nameKey($r->name_bn)][] = $r->id;

                foreach ((array) json_decode((string) $r->former_names, true) as $name) {
                    $this->parentByFormer[$this->model::nameKey($name)][] = $r->id;
                }
            }
        }

        $this->districtKeys = District::query()->whereNotNull('key')->pluck('key', 'id')->all();
        $this->districtByCode = District::query()->where('status', 'active')->whereNotNull('geo_code')->pluck('id', 'geo_code')->all();
    }

    private function loadPlaces(): void
    {
        $key = $this->model::PARENT_KEY;
        $police = $this->model === Upazila::class ? 'police' : 'null as police';
        $rows = DB::table((new $this->model)->getTable())->selectRaw("id, {$key} as parent, type, name_bn, name_en, geo_code, lat, lng, {$police}, name_key, former_names, status")->orderByRaw("case status when 'active' then 0 else 1 end")->cursor();

        foreach ($rows as $r) {
            $former = $r->former_names === null ? null : (array) json_decode($r->former_names, true);
            $this->places[$r->id] = [$r->parent, $r->type, $r->name_bn, $r->name_en, $r->geo_code, $r->lat, $r->lng, $r->police, $r->name_key, $former, $r->status];
            $r->geo_code !== null && $this->byCode[$r->geo_code] = $r->id;
            $spot = $r->parent.'|'.$r->type.'|'.$r->name_key;

            if ($r->status !== 'active') {
                $this->gone[$spot] ??= $r->id;

                continue;
            }

            $this->byName[$spot] = $r->id;

            foreach ($former ?? [] as $name) {
                $this->byFormer[$r->parent.'|'.$r->type.'|'.$this->model::nameKey($name)] ??= $r->id;
            }

            if ($this->gentle && $r->name_en !== null) {
                $en = $r->parent.'|'.$r->type.'|'.mb_strtolower($r->name_en);
                // Two places with one English name tell nothing.
                $this->byEnglish[$en] = array_key_exists($en, $this->byEnglish) ? null : $r->id;
            }
        }
    }
}
