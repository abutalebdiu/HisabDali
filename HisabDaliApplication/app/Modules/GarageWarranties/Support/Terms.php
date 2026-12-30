<?php

namespace App\Modules\GarageWarranties\Support;

use App\Models\Business;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\GarageWarranties\Models\GarageWarrantyTerm;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M84.05 The usual warranties of a garage: the only writer of garage_warranty_terms. A name stands once; days or km, one of them at least. Warranties that were said already stay as they were. Added by hand (batch 47). */
final class Terms
{
    /** @param array<string, mixed> $data name, days, km, covers, words @throws WarrantyException term_when, term_there */
    public static function save(Business $business, ?GarageWarrantyTerm $term, array $data): GarageWarrantyTerm
    {
        return DB::transaction(function () use ($business, $term, $data) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['garage.term:'.$business->getKey()]);
            $name = trim((string) preg_replace('/\s+/u', ' ', (string) $data['name']));
            $mine = GarageWarrantyTerm::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
            $there = (clone $mine)->when($term !== null, fn ($q) => $q->whereKeyNot($term->getKey()))->pluck('name')->contains(fn ($n) => CareWords::key((string) $n) === CareWords::key($name));
            $there && throw new WarrantyException('term_there', 'name', ['name' => $name]);
            (filled($data['days'] ?? null) || filled($data['km'] ?? null)) || throw new WarrantyException('term_when', 'days');
            $row = $term ?? new GarageWarrantyTerm;
            $row->fill(['name' => $name, 'days' => $data['days'] ?? null, 'km' => $data['km'] ?? null, 'covers' => $data['covers'], 'words' => ($data['words'] ?? null) ?: null]);
            $row->forceFill(['business_id' => $business->getKey()]);
            $changes = $term === null ? [] : Audit::diff($row, ['updated_at']);
            $row->save();
            Audit::record('service.garage.warranty.terms', $business, summary: (string) __('garage_warranty_terms.audit.'.($term === null ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $changes, business: $business);

            return $row;
        });
    }

    public static function remove(Business $business, GarageWarrantyTerm $term): void
    {
        $term->delete();
        Audit::record('service.garage.warranty.terms', $business, summary: (string) __('garage_warranty_terms.audit.deleted', ['name' => $term->name], 'bn'), business: $business);
    }
}
