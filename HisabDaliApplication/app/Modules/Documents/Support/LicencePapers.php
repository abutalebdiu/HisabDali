<?php

namespace App\Modules\Documents\Support;

use App\Models\Business;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sellers\Models\SellerLicence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * M34.02 and M15.02 share papers: a seller's licence keeps its scan as a
 * document (seller_licences.document_id). Added by hand (batch 11).
 *
 *  - The Seller Center already reminds about a checked licence, so while it
 *    is on for the business those papers get no second reminder here;
 *  - a licence that was renewed there has a new paper of its own, so the
 *    old paper no longer counts as ended on the expiry page;
 *  - such a paper is renewed on the licence page, where the admin checks it.
 */
final class LicencePapers
{
    /** Leave out papers the Seller Center reminds about. */
    public static function withoutReminded(Builder $documents, Business $business): Builder
    {
        if (! self::ready() || ! ModuleSwitch::on($business, 'commerce.seller')) {
            return $documents;
        }

        return $documents->whereNotIn('documents.id', self::ids($business)->whereIn('status', [SellerLicence::APPROVED, SellerLicence::EXPIRED]));
    }

    /** Leave out papers of licences that a newer checked licence follows, or that were taken back. */
    public static function withoutReplaced(Builder $documents, string $businessId): Builder
    {
        if (! self::ready()) {
            return $documents;
        }

        $followed = SellerLicence::query()->withoutGlobalScope('business')->select('renews_id')
            ->where('business_id', $businessId)->whereNotNull('renews_id')->where('status', SellerLicence::APPROVED);

        return $documents->whereNotIn('documents.id', self::ids($businessId)
            ->where(fn (Builder $q) => $q->where('status', SellerLicence::REVOKED)->orWhereIn('id', $followed)));
    }

    /** Which of these papers are scans of seller licences (none while the Seller Center is off)? @param  list<string>  $documentIds @return list<string> */
    public static function among(array $documentIds, Business $business): array
    {
        if ($documentIds === [] || ! self::ready() || ! ModuleSwitch::on($business, 'commerce.seller')) {
            return [];
        }

        return SellerLicence::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('document_id', $documentIds)->pluck('document_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
    }

    private static function ids(Business|string $business): Builder
    {
        return SellerLicence::query()->withoutGlobalScope('business')->select('document_id')
            ->where('business_id', $business instanceof Business ? $business->getKey() : $business)->whereNotNull('document_id');
    }

    private static function ready(): bool
    {
        static $ready = null;

        return $ready ??= class_exists(SellerLicence::class) && Schema::hasTable('seller_licences');
    }
}
