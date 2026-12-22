<?php

namespace App\Modules\Vehicles\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentSettings;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Documents\Support\ExpiryMath;
use Illuminate\Support\Collection;

/**
 * M37.04 How the papers of vehicles stand on a day, read from M34 with one
 * query for all of them. A paper is never kept here: adding and renewing is
 * on the Documents pages, and the reminders come from there too.
 *
 *     ok | soon | over | no_date (the last day is not written) | missing | none (not needed)
 *
 * A paper that is not needed but is there anyway shows how it stands.
 * Added by hand (batch 21).
 */
final class VehiclePapers
{
    public const STATES = ['over', 'missing', 'no_date', 'soon', 'ok', 'none'];

    /**
     * @param  iterable<Asset>  $vehicles  of this business
     * @return array<string, array<string, array{state: string, needed: bool, document: ?Document, left: ?int}>> vehicle id => paper => how it stands
     */
    public static function states(Business $business, iterable $vehicles, ?string $day = null): array
    {
        $day ??= DocumentSettings::today();
        $vehicles = collect($vehicles);
        $needs = VehicleSettings::of($business)['papers'];
        $found = $vehicles->isEmpty() ? collect() : self::documents($business, $vehicles->map(fn (Asset $a) => (string) $a->getKey())->all());
        $out = [];

        foreach ($vehicles as $vehicle) {
            $id = (string) $vehicle->getKey();
            $needed = (array) ($needs[Vehicles::kindOf($vehicle)] ?? []);

            foreach (VehicleSettings::PAPERS as $type) {
                $out[$id][$type] = self::one($found->get($id.'|'.$type), in_array($type, $needed, true), $type, $day);
            }
        }

        return $out;
    }

    /** The worst state of the needed papers of one vehicle, for a list. @param array<string, array{state: string}> $papers */
    public static function worst(array $papers): string
    {
        $states = array_column($papers, 'state');

        foreach (self::STATES as $state) {
            if (in_array($state, $states, true)) {
                return $state;
            }
        }

        return 'none';
    }

    /** Vehicles and papers per state. @param array<string, array<string, array{state: string}>> $states @return array<string, int> */
    public static function counts(array $states): array
    {
        $count = array_fill_keys(self::STATES, 0);

        foreach ($states as $papers) {
            foreach ($papers as $paper) {
                $count[$paper['state']]++;
            }
        }

        return $count;
    }

    /** @return array{state: string, needed: bool, document: ?Document, left: ?int} */
    private static function one(?Document $document, bool $needed, string $type, string $day): array
    {
        if ($document === null) {
            return ['state' => $needed ? 'missing' : 'none', 'needed' => $needed, 'document' => null, 'left' => null];
        }

        $left = $document->expires_on === null ? null : ExpiryMath::daysLeft($day, $document->expires_on->toDateString());
        $state = match (true) {
            $left === null => DocumentTypes::find($type)?->has_expiry ? 'no_date' : 'ok',
            $left < 0 => 'over',
            $left <= (int) DocumentSettings::get('soon_days') => 'soon',
            default => 'ok',
        };

        return ['state' => $state, 'needed' => $needed, 'document' => $document, 'left' => $left];
    }

    /** Of each kind the paper that runs longest. @param list<string> $ids @return Collection<string, Document> keyed "vehicle|paper" */
    private static function documents(Business $business, array $ids): Collection
    {
        return Document::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->current()->whereNull('page_of_id')->where('documentable_type', 'asset')->whereIn('documentable_id', $ids)->whereIn('kind', VehicleSettings::PAPERS)
            ->orderByRaw('expires_on asc nulls first')->orderBy('created_at')->get()
            ->keyBy(fn (Document $d) => $d->documentable_id.'|'.$d->kind);
    }
}
