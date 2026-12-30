<?php

namespace App\Modules\Locations\Support;

use App\Models\Concerns\IsLocation;
use App\Models\Upazila;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * M03.06 search across levels: the admin page's search box and the JSON API.
 * Matches the normalized Bangla name (IsLocation::nameKey), the English name
 * and the geo code. Ranking (FR-M03.06-02, without trigram similarity for
 * MS1): exact name first, then names that start with the text, then names
 * that hold it; inside each group higher levels first, then by name.
 * Added by hand.
 */
class LocationSearch
{
    /**
     * @param  list<string>|null  $levels  limit to these levels (null = all)
     * @param  bool  $activeOnly  pickers and the API see active places only (FR-M03.09-03); the admin sees all
     * @param  string|null  $districtId  only this district and the places under it ("within", M03.06)
     * @param  bool  $withThanas  metropolitan thanas too: the admin's search only, they are no step of an address (FR-M03.02-03)
     * @return Collection<int, Model>
     */
    public static function run(string $term, ?array $levels = null, int $limit = 20, bool $activeOnly = true, ?string $districtId = null, bool $withThanas = false): Collection
    {
        $term = (string) BanglaInput::text($term);

        if ($term === '') {
            return collect();
        }

        /** @var class-string<Model&IsLocation> $any */
        $any = Levels::MODELS['division'];
        $key = $any::nameKey($term);
        $latin = mb_strtolower((string) BanglaInput::digits($term));
        $order = array_flip(array_keys(Levels::MODELS));
        $found = collect();

        foreach (Levels::MODELS as $level => $model) {
            if ($levels !== null && ! in_array($level, $levels, true)) {
                continue;
            }

            if ($districtId !== null && $level === 'division') {
                continue;
            }

            $rows = $model::query()
                ->when($activeOnly, fn ($q) => $q->active())
                ->when(! $withThanas, fn ($q) => $q->pickable())
                ->search($term)
                ->when($districtId !== null, fn ($q) => match ($level) {
                    'district' => $q->whereKey($districtId),
                    'upazila' => $q->where('district_id', $districtId),
                    'union' => $q->whereHas('upazila', fn ($u) => $u->where('district_id', $districtId)),
                    'village' => $q->whereHas('union.upazila', fn ($u) => $u->where('district_id', $districtId)),
                    default => $q,
                })
                ->orderBy('name_bn')
                ->limit($limit)
                ->get();

            foreach ($rows as $row) {
                $en = mb_strtolower((string) $row->name_en);
                $rank = match (true) {
                    $row->name_key === $key || $en === $latin || $row->geo_code === $latin => 0,
                    str_starts_with($row->name_key, $key) || ($latin !== '' && str_starts_with($en, $latin)) || str_starts_with((string) $row->geo_code, $latin) => 1,
                    default => 2,
                };
                $found->push(['rank' => $rank, 'level' => $order[$level], 'name' => $row->name_bn, 'row' => $row]);
            }
        }

        return $found
            ->sortBy([['rank', 'asc'], ['level', 'asc'], ['name', 'asc']])
            ->take($limit)
            ->pluck('row')
            ->values();
    }

    /**
     * One place as the API sends it: id, level, kind, names, the display
     * label (BR-M03-05) and the ids above it, so a form can set every
     * drop-down from one search result.
     *
     * @return array<string, mixed>
     */
    public static function row(Model $place, bool $withPath = false): array
    {
        $data = [
            'id' => $place->getKey(),
            'level' => $place->level(),
            'type' => $place::hasTypes() ? $place->type : $place->level(),
            'type_label' => Levels::kindLabel($place),
            'name_bn' => $place->name_bn,
            'name_en' => $place->name_en,
            'label' => $place->label(),
            'geo_code' => $place->geo_code,
            'status' => $place->status,
        ];

        // M03.02: a ward of a city names its metropolitan thanas (FR-M03.02-04).
        if ($place->level() === 'union' && $place->type === 'ward') {
            $data['metro_thanas'] = $place->thanas->map(fn (Upazila $t) => ['id' => $t->getKey(), 'name_bn' => $t->name_bn, 'name_en' => $t->name_en, 'label' => $t->label()])->values()->all();
        }

        if ($withPath) {
            $data['display_label'] = $place->displayLabel();
            $data['path'] = array_map(fn (Model $a) => ['level' => $a->level(), 'id' => $a->getKey(), 'label' => $a->label()], $place->ancestors());
        }

        return $data;
    }
}
