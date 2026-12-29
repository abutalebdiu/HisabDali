<?php

namespace App\Modules\BookSeasons\Support;

use App\Models\Business;
use App\Modules\BookSeasons\Models\PublisherTerm;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M66.04 Terms on which publishers and suppliers take books back. The only writer of publisher_terms. All may stay empty and none is proposed. Added by hand (batch 40). */
final class Terms
{
    /** @return Collection<string, PublisherTerm> by party id */
    public static function all(Business $b): Collection
    {
        return PublisherTerm::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->get()->keyBy(fn (PublisherTerm $t) => (string) $t->party_id);
    }

    public static function of(Business $b, string $partyId): ?PublisherTerm
    {
        return PublisherTerm::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $partyId)->first();
    }

    /** People and companies the shop buys from. @return Collection<int, Party> */
    public static function suppliers(Business $b, string $search = ''): Collection
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pickable()->whereHas('roles', fn ($q) => $q->withoutGlobalScopes()->where('role_key', 'supplier'))
            ->when($search !== '', fn ($q) => $q->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%']))->orderBy('name')->get();
    }

    public static function supplier(Business $b, string $id): Party
    {
        return self::suppliers($b)->first(fn (Party $p) => (string) $p->getKey() === $id) ?? abort(404);
    }

    /** @param array{return_days: ?int, most_percent_bp: ?int, words: ?string} $data nothing typed = no terms */
    public static function save(Business $b, Party $party, array $data, ?string $userId): void
    {
        DB::transaction(function () use ($b, $party, $data, $userId) {
            Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->lockForUpdate()->findOrFail($party->getKey());
            $row = self::of($b, (string) $party->getKey());

            if (array_filter($data, fn ($v) => $v !== null) === []) {
                $row?->setRelation('party', $party);
                $row === null || Audit::record('commerce.book_shop.terms.removed', $row, summary: (string) __('publisher_returns.audit.terms_removed', ['name' => $party->name], 'bn'), business: $b);
                $row?->delete();

                return;
            }

            $row ??= (new PublisherTerm)->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId]);
            $row->setRelation('party', $party)->forceFill($data);
            $changed = Audit::diff($row);
            $new = ! $row->exists;
            $row->save();
            ($new || $changed !== []) && Audit::record('commerce.book_shop.terms.saved', $row, summary: (string) __('publisher_returns.audit.terms_saved', ['name' => $party->name], 'bn'), changes: $new ? [] : $changed, business: $b);
        });
    }
}
