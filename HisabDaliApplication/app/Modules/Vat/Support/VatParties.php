<?php

namespace App\Modules\Vat\Support;

use App\Models\Business;
use App\Modules\Vat\Models\VatPartyBin;
use App\Support\Audit\Audit;

/**
 * M13.18 The BIN of buyers and suppliers (vat_party_bins), for the tax
 * invoice and the registers. Added by hand.
 */
final class VatParties
{
    /** "000-123-456-0101" → "0001234560101"; null when empty. */
    public static function clean(?string $bin): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) \App\Support\BanglaInput::digits((string) $bin));

        return $digits === '' ? null : $digits;
    }

    /** Is a cleaned BIN of an allowed length (VatSettings bin_digits)? */
    public static function valid(string $digits): bool
    {
        [$min, $max] = VatSettings::range('bin_digits');

        return ctype_digit($digits) && strlen($digits) >= $min && strlen($digits) <= $max;
    }

    /** BIN of one party, or null. */
    public static function binOf(Business $business, ?string $partyId): ?string
    {
        if ($partyId === null || $partyId === '') {
            return null;
        }

        return VatPartyBin::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->value('bin');
    }

    /**
     * BINs of many parties at once, party id => BIN.
     *
     * @param  list<string>  $partyIds
     * @return array<string, string>
     */
    public static function bins(Business $business, array $partyIds): array
    {
        $partyIds = array_values(array_filter(array_unique($partyIds)));

        if ($partyIds === []) {
            return [];
        }

        return VatPartyBin::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $partyIds)
            ->pluck('bin', 'party_id')->map(fn ($b) => (string) $b)->all();
    }

    /** Save (or remove, with null) a party's BIN. */
    public static function setBin(Business $business, string $partyId, ?string $bin, ?string $userId = null): void
    {
        $row = VatPartyBin::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->first();
        $old = $row?->bin;

        if ($bin === null) {
            $row?->delete();
        } elseif ($row) {
            $row->forceFill(['bin' => $bin, 'updated_by' => $userId])->save();
        } else {
            $row = new VatPartyBin;
            $row->forceFill(['business_id' => $business->getKey(), 'party_id' => $partyId, 'bin' => $bin, 'updated_by' => $userId])->save();
        }

        if ($old !== $bin) {
            Audit::record('core.ledger.vat.party_bin_updated', $business,
                summary: __('vat.audit.party_bin', [], 'bn'),
                changes: ['bin' => ['old' => $old, 'new' => $bin]], meta: ['party_id' => $partyId], business: $business);
        }
    }
}
