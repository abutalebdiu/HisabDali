<?php

namespace App\Modules\RentTerms\Support;

use App\Models\Business;
use App\Models\Document;
use App\Modules\RentTerms\Models\RentAgreement;
use App\Modules\Tenants\Models\RentTenancy;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** M55.02 The scan of a signed agreement in M34: the end of its term is told by TermNews, so M34 does not tell of the same day again; the picture shows the rent, so only who may see agreements finds it there. Added by hand (batch 34). */
final class Deeds
{
    public const KIND = 'rent_agreement';

    public const KEY = 'home.rent.agreement.view';

    /** Leaves the agreements of tenants out of a list of papers for who may not see agreements. @param Builder<Document> $documents @param Closure(string): bool $holds @return Builder<Document> */
    public static function limit(Builder $documents, Closure $holds): Builder
    {
        return $holds(self::KEY) ? $documents : $documents->whereNot(fn (Builder $q) => $q->where('documents.kind', self::KIND)->where('documents.documentable_type', 'party')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('rent_tenancies as t')->whereColumn('t.party_id', 'documents.documentable_id')));
    }

    /** The same for one paper. @param Closure(string): bool $holds */
    public static function mayOpen(Document $document, Closure $holds): bool
    {
        return $document->kind !== self::KIND || $document->documentable_type !== 'party' || $holds(self::KEY) || ! RentTenancy::query()->withoutGlobalScope('business')->where('party_id', $document->documentable_id)->exists();
    }

    /** @param Builder<Document> $documents @return Builder<Document> */
    public static function withoutReminded(Builder $documents, Business $business): Builder
    {
        return $business->type !== 'landlord' ? $documents : $documents->whereNot(fn (Builder $q) => $q->where('documents.kind', self::KIND)->where('documents.documentable_type', 'party')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('rent_agreements as a')->join('rent_tenancies as t', 't.id', '=', 'a.tenancy_id')->where('a.business_id', $business->getKey())->where('a.status', RentAgreement::OPEN)
                ->whereNull('t.until_on')->whereColumn('a.ends_on', 'documents.expires_on')->whereColumn('t.party_id', 'documents.documentable_id')));
    }
}
