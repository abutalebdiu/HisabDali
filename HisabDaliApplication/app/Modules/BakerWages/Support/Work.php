<?php

namespace App\Modules\BakerWages\Support;

use App\Models\Business;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakerWages\Models\BakerWageLine;
use App\Modules\BakerWages\Models\BakerWageShare;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.05 Which batches have earned a wage and whose they are. A batch earns
 * once for each who made it. It is of the maker written on it
 * (bake_batches.maker_party_id), unless several share it (the only writer of
 * baker_wage_shares). A batch that was taken back earns nothing; one whose
 * wage is reckoned is not taken back before that reckoning is (WageKeeper).
 * Added by hand (batch 40).
 */
final class Work
{
    /**
     * Batches (or shares of them) that are in no reckoning that stands, oldest first.
     *
     * @return Collection<int, object{batch_id: string, item_id: string, qty: string, day: string, party_id: ?string, share: int, upto: int, shares: int}>
     */
    public static function due(Business $business, string $to, ?string $partyId = null): Collection
    {
        $since = Makers::settings($business)['since'];
        $all = DB::table('bake_batches as b')->leftJoin('baker_wage_shares as s', 's.batch_id', '=', 'b.id')->where('b.business_id', $business->getKey())->where('b.state', BakeBatch::DONE)->where('b.day', '<=', $to)->when($since !== null, fn ($q) => $q->where('b.day', '>=', $since))
            ->selectRaw('b.id as batch_id, b.item_id, b.qty, b.day, coalesce(s.party_id, b.maker_party_id) as party_id, coalesce(s.share, 1) as share, coalesce(sum(s.share) over (partition by b.id order by s.party_id), 1) as upto, coalesce(sum(s.share) over (partition by b.id), 1) as shares');

        return DB::query()->fromSub($all, 'w')
            ->whereRaw("not exists (select 1 from baker_wage_lines x where x.batch_id = w.batch_id and x.party_id = w.party_id and x.stands and x.kind = 'batch')")
            ->when($partyId !== null, fn ($q) => $q->where('w.party_id', $partyId))
            ->selectRaw('w.batch_id::text, w.item_id::text, w.qty, w.day::text, w.party_id::text, w.share, w.upto, w.shares')
            ->orderBy('w.day')->orderBy('w.batch_id')->orderBy('w.party_id')->limit((int) WageSettings::get('batches_max'))->get();
    }

    /** Days of these that are paid already. @param list<string> $partyIds @return array<string, true> "party|day" */
    public static function paidDays(Business $business, array $partyIds): array
    {
        return DB::table('baker_wage_lines')->where('business_id', $business->getKey())->where('kind', BakerWageLine::DAY)->where('stands', true)->whereIn('party_id', $partyIds)
            ->selectRaw("party_id::text || '|' || done_on::text as k")->pluck('k')->mapWithKeys(fn ($k) => [$k => true])->all();
    }

    /** @return Collection<int, BakeBatch> batches nobody is written for, the newest first */
    public static function nobody(Business $business): Collection
    {
        $since = Makers::settings($business)['since'];

        return BakeBatch::query()->withoutGlobalScope('business')->where('bake_batches.business_id', $business->getKey())->where('state', BakeBatch::DONE)->whereNull('maker_party_id')->when($since !== null, fn ($q) => $q->where('day', '>=', $since))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('baker_wage_shares as s')->whereColumn('s.batch_id', 'bake_batches.id'))->with('item.baseUnit')->orderByDesc('day')->orderBy('id')->limit((int) WageSettings::get('batches_on_page'))->get();
    }

    /**
     * "কে বানিয়েছেন": the ticked batches get their maker.
     *
     * @param  list<string>  $batchIds
     *
     * @throws WageException hr_off, person, no_batches
     */
    public static function give(Business $business, string $partyId, array $batchIds): int
    {
        return WageBook::locked($business, function () use ($business, $partyId, $batchIds) {
            $party = Makers::pick($business, $partyId, 'party_id');
            $n = BakeBatch::query()->withoutGlobalScope('business')->where('bake_batches.business_id', $business->getKey())->where('state', BakeBatch::DONE)->whereNull('maker_party_id')->whereIn('id', array_filter($batchIds, Str::isUuid(...)))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('baker_wage_shares as s')->whereColumn('s.batch_id', 'bake_batches.id'))->update(['maker_party_id' => $party->getKey(), 'updated_at' => now()]);
            $n === 0 && throw new WageException('no_batches', [], 'party_id');
            Audit::record('commerce.bakery.wage.batches_given', $party, summary: __('baker_wages.audit.batches_given', ['name' => $party->name, 'n' => $n], 'bn'), business: $business);

            return $n;
        });
    }

    /** Who made this batch, with his share. @return array<string, int> party id => share */
    public static function shares(BakeBatch $batch): array
    {
        $rows = BakerWageShare::query()->withoutGlobalScope('business')->where('batch_id', $batch->getKey())->pluck('share', 'party_id')->mapWithKeys(fn ($n, $id) => [(string) $id => (int) $n])->all();

        return $rows !== [] || $batch->maker_party_id === null ? $rows : [(string) $batch->maker_party_id => 1];
    }

    /** Is a wage for this batch reckoned? */
    public static function reckoned(BakeBatch $batch): bool
    {
        return BakerWageLine::query()->withoutGlobalScope('business')->where('batch_id', $batch->getKey())->where('stands', true)->exists();
    }

    /**
     * Who made it, one or several with their shares; nobody = it waits again.
     *
     * @param  array<string, int>  $people  party id => share
     *
     * @throws WageException hr_off, person, batch_paid, batch_gone, many
     */
    public static function divide(Business $business, BakeBatch $batch, array $people): void
    {
        WageBook::locked($business, function () use ($business, $batch, $people) {
            Makers::needHr($business);
            $row = BakeBatch::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->with('item')->findOrFail($batch->getKey());
            $row->isDone() || throw new WageException('batch_gone');
            self::reckoned($row) && throw new WageException('batch_paid');
            $before = self::shares($row);
            count($people) > (int) WageSettings::get('makers_max') && throw new WageException('many', [], 'people');

            foreach (array_keys($people) as $id) {
                // Who is written there already may stay, although he has left since.
                isset($before[(string) $id]) || Makers::pick($business, (string) $id, 'people');
            }

            BakerWageShare::query()->withoutGlobalScope('business')->where('batch_id', $row->getKey())->delete();
            arsort($people);
            $row->forceFill(['maker_party_id' => array_key_first($people)])->save();

            foreach (count($people) > 1 ? $people : [] as $id => $share) {
                (new BakerWageShare)->forceFill(['business_id' => $business->getKey(), 'batch_id' => $row->getKey(), 'party_id' => $id, 'share' => $share])->save();
            }

            $people == $before || Audit::record('commerce.bakery.wage.divided', $row, summary: __('baker_wages.audit.divided', ['item' => $row->item?->name, 'day' => $row->day->format('d-m-Y')], 'bn'), business: $business);
        });
    }
}
