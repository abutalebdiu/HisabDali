<?php

namespace App\Modules\Locations\Support\Import;

use App\Models\Upazila;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M03.05 Writes what PlaceCompare found, in groups of rows, inside the
 * transaction of PlaceImports. First the places that change: they give up
 * their old names before any other place takes one, so two unions can change
 * names. Then the new ones. Never retires, merges or deletes (FR-M03.05-05).
 * Added by hand (batch 50).
 */
final class PlaceWriter
{
    private const GROUP = 1000;

    private readonly string $table;

    private readonly string $parentKey;

    private readonly bool $hasPolice;

    private readonly string $now;

    /** @var resource new rows wait here, so that a big file never stands in memory */
    private $new;

    /** @var list<array<string, mixed>> */
    private array $changed = [];

    /** @var list<array<string, mixed>> */
    private array $audits = [];

    /** @param bool $audit one line in the audit log for each place (FR-M03.05-04); not for the lists the app ships */
    public function __construct(private readonly string $level, private readonly bool $audit, private readonly string $source, private readonly ?User $by = null)
    {
        $model = ImportLevels::ALL[$level][0];
        $this->table = (new $model)->getTable();
        $this->parentKey = $model::PARENT_KEY;
        $this->hasPolice = $model === Upazila::class;
        $this->now = now()->format('Y-m-d H:i:s');
        $this->new = tmpfile();
    }

    /** What PlaceCompare tells. */
    public function take(string $what, array $info): void
    {
        if ($what === 'new') {
            fwrite($this->new, json_encode($info['set'], JSON_UNESCAPED_UNICODE)."\n");
        } elseif (in_array($what, ['renamed', 'moved', 'filled'], true)) {
            $was = $info['was'];
            $this->changed[] = $info['set'] + ['id' => $info['id'], 'what' => $what, 'parent' => $was[0], 'name_bn' => $was[2], 'name_en' => $was[3], 'geo_code' => $was[4],
                'lat' => $was[5], 'lng' => $was[6], 'police' => $was[7], 'name_key' => $was[8], 'former_names' => $was[9], 'old' => $info['old'], 'new' => $info['new']];
        }
    }

    public function write(): void
    {
        $this->giveUpNames();
        array_map($this->change(...), array_chunk($this->changed, self::GROUP));
        $this->insertNew();
        $this->flushAudits();
    }

    private function giveUpNames(): void
    {
        $ids = array_column(array_filter($this->changed, fn (array $r) => $r['what'] !== 'filled'), 'id');

        foreach (array_chunk($ids, self::GROUP) as $some) {
            DB::table($this->table)->whereIn('id', $some)->update(['name_key' => DB::raw("'~' || id::text")]);
        }
    }

    /** @param list<array<string, mixed>> $rows */
    private function change(array $rows): void
    {
        $police = $this->hasPolice ? 'police = v.police,' : '';
        $values = array_map(fn (array $r) => array_intersect_key($r, array_flip(['id', 'parent', 'name_bn', 'name_en', 'name_key', 'geo_code', 'lat', 'lng', 'police']))
            + ['former_names' => $r['former_names'] ?: null], $rows);

        DB::statement("UPDATE {$this->table} AS t SET {$this->parentKey} = v.parent, name_bn = v.name_bn, name_en = v.name_en, name_key = v.name_key, geo_code = v.geo_code,
            lat = v.lat, lng = v.lng, {$police} former_names = case when jsonb_typeof(v.former_names) = 'array' then v.former_names end, updated_at = ?
            FROM jsonb_to_recordset(?::jsonb) AS v(id uuid, parent uuid, name_bn text, name_en text, name_key text, geo_code text, lat numeric, lng numeric, police text, former_names jsonb)
            WHERE t.id = v.id", [$this->now, json_encode($values, JSON_UNESCAPED_UNICODE)]);

        foreach ($rows as $r) {
            $this->audit(match ($r['what']) {
                'moved' => 'core.location.location.moved',
                'renamed' => 'core.location.location.renamed',
                default => 'core.location.location.updated',
            }, $r['id'], $r['name_bn'], Audit::compare($r['old'], $r['new']));
        }
    }

    private function insertNew(): void
    {
        rewind($this->new);
        $rows = [];

        while (($line = fgets($this->new)) !== false) {
            $r = json_decode($line, true);
            $id = (string) Str::uuid7();
            $row = ['id' => $id, $this->parentKey => $r['parent'], 'type' => $r['type'], 'name_bn' => $r['name_bn'], 'name_en' => $r['name_en'], 'name_key' => $r['name_key'],
                'geo_code' => $r['geo_code'], 'lat' => $r['lat'], 'lng' => $r['lng'], 'status' => 'active', 'valid_from' => $r['valid_from'] ?? $this->from(), 'created_at' => $this->now, 'updated_at' => $this->now];
            $this->hasPolice && $row['police'] = $r['police'];
            $rows[] = $row;
            $this->audit('core.location.location.created', $id, $r['name_bn'], Audit::compare([], array_filter(['name_bn' => $r['name_bn'], 'name_en' => $r['name_en'], 'type' => $r['type'], 'geo_code' => $r['geo_code']])));

            if (count($rows) === self::GROUP) {
                DB::table($this->table)->insert($rows);
                $rows = [];
            }
        }

        $rows !== [] && DB::table($this->table)->insert($rows);
        fclose($this->new);
    }

    /** Without a day in the file: today, and for the lists the app ships the first day, as the older rows have. */
    private function from(): string
    {
        return $this->audit ? now('Asia/Dhaka')->toDateString() : '2000-01-01';
    }

    private function audit(string $event, string $id, string $label, array $changes): void
    {
        if (! $this->audit) {
            return;
        }

        $this->audits[] = ['event' => $event, 'subject_id' => $id, 'subject_label' => $label, 'changes' => $changes, 'meta' => ['source' => $this->source]];
        count($this->audits) >= self::GROUP && $this->flushAudits();
    }

    private function flushAudits(): void
    {
        $this->audits !== [] && Audit::recordMany(ImportLevels::ALL[$this->level][0]::LEVEL, $this->audits, $this->by, $this->by === null ? 'system' : 'admin');
        $this->audits = [];
    }
}
