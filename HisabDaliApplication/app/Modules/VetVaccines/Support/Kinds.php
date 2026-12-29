<?php

namespace App\Modules\VetVaccines\Support;

use App\Models\Business;
use App\Modules\CarePlans\Support\CareDrafts;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVaccines\Models\VetVaccineKind;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M78.03 The clinic's own list: which vaccine after how long, by animal. The
 * only writer of vet_vaccine_kinds. Drafts are those of CarePlans\Support\
 * CareDrafts (two public pages, with their source): only the lines that say
 * after how long again, shown first and saved on a press. Added by hand
 * (batch 45).
 */
final class Kinds
{
    /** Draft of CareDrafts => animal of a clinic. */
    public const DRAFTS = ['cow' => 'cow', 'layer' => 'chicken', 'duck' => 'duck'];

    /** @param array<string, mixed> $data name, species, again_n, again_unit, note @throws VetException kind_taken */
    public static function save(Business $business, ?VetVaccineKind $kind, array $data): VetVaccineKind
    {
        return DB::transaction(function () use ($business, $kind, $data) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = $kind ?? new VetVaccineKind;
            $data['name'] = trim((string) preg_replace('/\s+/u', ' ', (string) $data['name']));
            $data['species'] = ($data['species'] ?? null) ?: null;
            self::taken($business, $data['name'], $data['species'], $kind) && throw Vaccines::no('kind_taken', 'name', ['name' => $data['name']]);
            $row->forceFill(['business_id' => $business->getKey(), ...array_intersect_key($data, array_flip(['name', 'species', 'again_n', 'again_unit'])), 'note' => ($data['note'] ?? null) ?: null]);
            $changes = $kind === null ? [] : Audit::diff($row, ['updated_at']);
            $row->save();
            Audit::record('health.vet.vaccine.list', $row, summary: (string) __('vet_vaccine_kinds.audit.'.($kind === null ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $changes, business: $business);

            return $row;
        });
    }

    public static function remove(Business $business, VetVaccineKind $kind): void
    {
        $kind->delete();
        Audit::record('health.vet.vaccine.list', $kind, summary: (string) __('vet_vaccine_kinds.audit.deleted', ['name' => $kind->name], 'bn'), business: $business);
    }

    /**
     * A draft with what is on the list already marked, or null.
     *
     * @return array{key: string, species: string, source: string, lines: list<array{name: string, again_n: int, again_unit: string, note: ?string, there: bool}>}|null
     */
    public static function draft(Business $business, string $key): ?array
    {
        $draft = isset(self::DRAFTS[$key]) ? CareDrafts::get($key) : null;

        return $draft === null ? null : ['key' => $key, 'species' => self::DRAFTS[$key], 'source' => $draft['source'], 'lines' => array_values(array_map(fn (array $s) => [
            'name' => $s['name'], 'again_n' => (int) $s['every'], 'again_unit' => $s['every_unit'], 'note' => $s['note'], 'there' => self::taken($business, $s['name'], self::DRAFTS[$key]),
        ], array_filter($draft['steps'], fn (array $s) => $s['every'] !== null)))];
    }

    /** The lines he ticked, once each. @param list<int> $lines */
    public static function take(Business $business, string $key, array $lines): int
    {
        $draft = self::draft($business, $key) ?? abort(404);
        $n = 0;

        foreach ($draft['lines'] as $i => $line) {
            if (in_array($i, $lines, true) && ! self::taken($business, $line['name'], $draft['species'])) {
                self::save($business, null, ['species' => $draft['species'], 'note' => mb_substr($draft['source'], 0, 300)] + $line);
                $n++;
            }
        }

        return $n;
    }

    private static function taken(Business $business, string $name, ?string $species, ?VetVaccineKind $but = null): bool
    {
        return VetVaccineKind::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($species === null, fn ($q) => $q->whereNull('species'), fn ($q) => $q->where('species', $species))->when($but !== null, fn ($q) => $q->whereKeyNot($but->getKey()))->pluck('name')
            ->contains(fn ($n) => CareWords::key((string) $n) === CareWords::key($name));
    }
}
