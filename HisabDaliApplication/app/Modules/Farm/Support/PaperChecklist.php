<?php

namespace App\Modules\Farm\Support;

use App\Models\Asset;
use App\Models\Document;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M05.04 The papers a plot is expected to have, by how it is held
 * (FR-M05.04-02, config hisabdali.farm.expected_papers):
 *   own:   দলিল, খতিয়ান or পর্চা, নামজারি, খাজনার রসিদ
 *   lease: লিজ চুক্তি      borga: বর্গা চুক্তি
 * A row is done when an active document of one of its types is on the
 * plot, or marked "নেই" (assets.attributes.papers_absent, the system
 * field of the land type). Adding a paper of a type takes its "নেই" mark
 * away (FR-M05.04-04). Added by hand.
 */
class PaperChecklist
{
    /** @return list<list<string>> rows of document types for this ownership */
    public static function expected(string $ownership): array
    {
        return array_values(array_map(fn ($row) => array_values((array) $row), (array) (config('hisabdali.farm.expected_papers.'.$ownership) ?? [])));
    }

    /**
     * The checklist of a plot.
     *
     * @return list<array{key: string, kinds: list<string>, label: string, document: ?Document, absent: bool}>
     */
    public static function rows(Asset $asset): array
    {
        $papers = Document::forOwner($asset)->active()->where('kind', '!=', Document::PHOTO)->latest()->get()->groupBy('kind');
        $absent = (array) $asset->typeAttribute('papers_absent', []);
        $rows = [];

        foreach (self::expected((string) $asset->ownership) as $kinds) {
            $doc = null;
            foreach ($kinds as $kind) {
                $doc ??= $papers->get($kind)?->first();
            }
            $rows[] = [
                'key' => $kinds[0],
                'kinds' => $kinds,
                'label' => implode(' / ', array_map(fn ($k) => Document::kindLabel($k), $kinds)),
                'document' => $doc,
                'absent' => $doc === null && array_intersect($kinds, $absent) !== [],
            ];
        }

        return $rows;
    }

    /** Papers still missing: neither added nor marked "নেই" (MSG-M05.04-01). */
    public static function missingCount(Asset $asset): int
    {
        return count(array_filter(self::rows($asset), fn ($r) => $r['document'] === null && ! $r['absent']));
    }

    /**
     * Missing counts for many plots with one query (PG-A17 list).
     *
     * @param  iterable<Asset>  $assets
     * @return array<string, int> asset id => missing
     */
    public static function missingCounts(iterable $assets): array
    {
        $assets = collect($assets);
        if ($assets->isEmpty()) {
            return [];
        }

        $kinds = Document::query()->active()->where('documentable_type', 'asset')
            ->whereIn('documentable_id', $assets->map(fn ($a) => (string) $a->getKey())->all())
            ->where('kind', '!=', Document::PHOTO)
            ->get(['documentable_id', 'kind'])
            ->groupBy('documentable_id')
            ->map(fn ($rows) => $rows->pluck('kind')->unique()->all());

        $out = [];
        foreach ($assets as $asset) {
            $have = $kinds->get((string) $asset->getKey(), []);
            $absent = (array) $asset->typeAttribute('papers_absent', []);
            $out[(string) $asset->getKey()] = count(array_filter(self::expected((string) $asset->ownership),
                fn ($row) => array_intersect($row, $have) === [] && array_intersect($row, $absent) === []));
        }

        return $out;
    }

    /** Mark a checklist row "এই কাগজ আমার নেই", or take the mark away (FR-M05.04-03). */
    public static function setAbsent(Asset $asset, string $kind, bool $absent): void
    {
        DB::transaction(function () use ($asset, $kind, $absent) {
            $attrs = $asset->typeAttributes();
            $list = array_values(array_diff((array) ($attrs['papers_absent'] ?? []), [$kind]));
            if ($absent) {
                $list[] = $kind;
            }
            sort($list);
            $old = (array) ($attrs['papers_absent'] ?? []);
            if ($list === []) {
                unset($attrs['papers_absent']);
            } else {
                $attrs['papers_absent'] = $list;
            }
            $asset->setAttribute('attributes', $attrs);
            $asset->save();

            Audit::record('agri.farm.plot.papers_absent', $asset,
                summary: __('plots.audit.papers_absent', ['code' => $asset->code, 'type' => Document::kindLabel($kind)]),
                changes: ['papers_absent' => [$old, $list]]);
        });
    }

    /** A paper of this type was added to the plot: its row is no longer "নেই". */
    public static function paperAdded(Asset $asset, string $kind): void
    {
        $absent = (array) $asset->typeAttribute('papers_absent', []);
        foreach (self::expected((string) $asset->ownership) as $row) {
            if (in_array($kind, $row, true) && array_intersect($row, $absent) !== []) {
                foreach (array_intersect($row, $absent) as $marked) {
                    self::setAbsent($asset->refresh(), $marked, false);
                }
            }
        }
    }
}
