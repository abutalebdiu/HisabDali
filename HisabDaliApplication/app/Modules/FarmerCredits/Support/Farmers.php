<?php

namespace App\Modules\FarmerCredits\Support;

use App\Models\Business;
use App\Modules\FarmerCredits\Models\FarmerFarm;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M60.02 The only writer of farmer_farms: who is on the list of farmers, and what he keeps. Added by hand (batch 36). */
final class Farmers
{
    /** With party, by name. @return Collection<int, FarmerFarm> */
    public static function all(Business $b): Collection
    {
        return self::query($b)->with('party')->get()->sortBy(fn (FarmerFarm $f) => mb_strtolower((string) $f->party?->name))->values();
    }

    /** One farmer by the person, or 404. */
    public static function find(Business $b, string $partyId): FarmerFarm
    {
        Str::isUuid($partyId) || abort(404);

        return self::query($b)->where('party_id', $partyId)->with('party')->first() ?? abort(404);
    }

    /**
     * $data: party_id or party_name, keeps, heads, days, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FarmerException party, already
     */
    public static function add(Business $b, array $data, ?string $userId): FarmerFarm
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $party = self::party($b, $data);

            if (self::query($b)->where('party_id', $party->getKey())->exists()) {
                throw new FarmerException('already', ['name' => $party->name], 'party_id');
            }

            $farm = new FarmerFarm;
            $farm->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId] + self::words($data))->save();
            $farm->setRelation('party', $party);
            CategoryVouchers::giveRole((string) $party->getKey(), 'customer');
            Audit::record('commerce.feed_shop.farmer.created', $farm, summary: (string) __('farmer_credits.audit.created', ['name' => $party->name], 'bn'), meta: ['keeps' => $farm->keeps], business: $b);

            return $farm;
        });
    }

    /** @param array<string, mixed> $data */
    public static function change(FarmerFarm $farm, array $data): void
    {
        $farm->forceFill(self::words($data));
        $changed = array_keys($farm->getDirty());
        $farm->save();
        $changed === [] || Audit::record('commerce.feed_shop.farmer.updated', $farm, summary: (string) __('farmer_credits.audit.updated', ['name' => $farm->party->name], 'bn'), meta: ['fields' => $changed], business: (string) $farm->business_id);
    }

    /**
     * Off the list; the person and the books stay. Not while he has batches: what they say about the dues would go with them.
     *
     * @throws FarmerException has_batches
     */
    public static function remove(FarmerFarm $farm): void
    {
        DB::transaction(function () use ($farm) {
            $row = FarmerFarm::query()->withoutGlobalScope('business')->whereKey($farm->getKey())->lockForUpdate()->firstOrFail();
            $row->batches()->exists() && throw new FarmerException('has_batches', ['name' => $farm->party->name]);
            $row->delete();
            Audit::record('commerce.feed_shop.farmer.deleted', $farm, summary: (string) __('farmer_credits.audit.deleted', ['name' => $farm->party->name], 'bn'), business: (string) $farm->business_id);
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    private static function query(Business $b): Builder
    {
        return FarmerFarm::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    /** @param array<string, mixed> $data @throws FarmerException party */
    private static function party(Business $b, array $data): Party
    {
        $mine = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            return $mine->find($data['party_id']) ?? throw new FarmerException('party', [], 'party_id');
        }

        $name = trim((string) ($data['party_name'] ?? ''));
        $name === '' && throw new FarmerException('party', [], 'party_id');

        if (($same = $mine->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()) !== null) {
            return $same;
        }

        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $b->getKey()])->save();
        Audit::record('core.party.party.created', $party, summary: (string) __('farmer_credits.audit.party', ['name' => $name], 'bn'), meta: ['source' => 'farmer_credits'], business: $b);

        return $party;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $n = fn (string $key) => filled($data[$key] ?? null) ? (int) $data[$key] : null;

        return ['keeps' => $data['keeps'] ?? 'poultry', 'heads' => $n('heads'), 'days' => $n('days'), 'note' => ($data['note'] ?? null) ?: null];
    }
}
