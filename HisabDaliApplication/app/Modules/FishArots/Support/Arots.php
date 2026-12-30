<?php

namespace App\Modules\FishArots\Support;

use App\Models\Business;
use App\Modules\FeedDealers\Support\Dealers;
use App\Modules\FishArots\Models\FishArot;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Models\FishSaleSlip;
use App\Modules\FishSales\Models\FishSaleTrade;
use App\Modules\FishSales\Support\FishWords;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.04 The only writer of fish_arots, and what stands between the farm and
 * an arotdar: what he owes for fish (1100), dadon taken from him (2110) and
 * goods bought from him on credit (2010). The sums and their history are those
 * of FeedDealers\Support\Dealers, which read the ledger of any person.
 *
 * Added by hand (batch 47).
 */
final class Arots
{
    /** With party, by name. @return Collection<int, FishArot> */
    public static function all(Business $b): Collection
    {
        return FishArot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with('party')->get()->sortBy(fn (FishArot $a) => mb_strtolower((string) $a->party->name))->values();
    }

    /** One by the person, or 404. */
    public static function find(Business $b, string $partyId): FishArot
    {
        Str::isUuid($partyId) || abort(404);

        return self::of($b, $partyId) ?? abort(404);
    }

    public static function of(Business $b, string $partyId): ?FishArot
    {
        return FishArot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $partyId)->with('party')->first();
    }

    /** What all arotdars together owe for fish now (paisa); what some of them paid ahead does not make it smaller. For the dashboard. */
    public static function owed(Business $b): int
    {
        return array_sum(array_map(fn (array $s) => max(0, $s['owes_us']), Dealers::accounts($b, FishArot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pluck('party_id')->all())));
    }

    /**
     * $data: party_id or party_name, arot_name, market, commission_pct, terms, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ArotException party, already
     */
    public static function add(Business $b, array $data, ?string $userId): FishArot
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $party = self::customer($b, $data) ?? throw new ArotException('party', [], 'party_id');
            self::of($b, (string) $party->getKey()) === null || throw new ArotException('already', ['name' => $party->name], 'party_id');

            return self::put($b, $party, $data, $userId);
        });
    }

    /** The arotdar of a harvest: chosen or a new name; one who is not on the list yet comes onto it. Null when nobody was said. @param array<string, mixed> $data party_id or party_name */
    public static function ensure(Business $b, array $data, ?string $userId): ?Party
    {
        $party = self::customer($b, $data);
        $party === null || self::of($b, (string) $party->getKey()) !== null || self::put($b, $party, [], $userId);

        return $party;
    }

    /** A buyer: chosen, or a new name; one who has exactly this name is not made twice. @param array<string, mixed> $data party_id or party_name */
    public static function customer(Business $b, array $data): ?Party
    {
        $mine = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            $party = $mine->find($data['party_id']);
            $party === null || CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

            return $party;
        }

        $name = trim((string) ($data['party_name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $party = $mine->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($party === null) {
            $party = new Party(['name' => $name]);
            $party->forceFill(['business_id' => $b->getKey()])->save();
            Audit::record('core.party.party.created', $party, summary: (string) __('fish_arots.audit.party', ['name' => $party->name], 'bn'), meta: ['source' => 'fish_sale_form'], business: $b);
        }

        CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

        return $party;
    }

    /** @param array<string, mixed> $data */
    public static function change(FishArot $arot, array $data): void
    {
        $arot->forceFill(self::words($data));
        $changed = array_keys($arot->getDirty());
        $arot->save();
        // Which of the terms changed, not the words or the percent.
        $changed === [] || Audit::record('agri.fishery.arot.updated', $arot, summary: (string) __('fish_arots.audit.updated', ['name' => $arot->party->name], 'bn'), meta: ['fields' => $changed], business: (string) $arot->business_id);
    }

    /** Off the list; the person and the books stay. */
    public static function remove(FishArot $arot): void
    {
        $arot->delete();
        Audit::record('agri.fishery.arot.deleted', $arot, summary: (string) __('fish_arots.audit.deleted', ['name' => $arot->party->name], 'bn'), business: (string) $arot->business_id);
    }

    /**
     * Everything with him by day, the oldest first (Dealers::statement), with
     * one row for one slip as it stands in his khata, though the books have a
     * sale for each cycle: the whole price, what he took off, what he paid.
     * owes_us and left are from the side of the farm: left above zero means that he has to pay.
     *
     * @return list<array{day: string, what: string, said: string, number: ?string, voucher_id: ?string, link: bool, sale_id: ?string, sum: int, off: int, paid: int, goods: int, dadon: int, owes_us: int, left: int}>
     */
    public static function statement(Business $b, string $partyId): array
    {
        $rows = Dealers::statement($b, $partyId);
        $slips = FishSaleTrade::query()->withoutGlobalScope('business')->where('fish_sale_trades.business_id', $b->getKey())->join('livestock_trades as t', 't.id', '=', 'fish_sale_trades.livestock_trade_id')
            ->whereIn('t.voucher_id', array_filter(array_column($rows, 'voucher_id')))->pluck('fish_sale_trades.fish_sale_slip_id', 't.voucher_id');
        $known = FishSaleSlip::query()->withoutGlobalScope('business')->whereIn('id', $slips->unique()->values())->with(['sale.rows', 'rows.row'])->get()->keyBy(fn (FishSaleSlip $s) => (string) $s->getKey());
        $out = [];
        $left = 0;

        foreach ($rows as $r) {
            $slip = $known[$slips[$r['voucher_id']] ?? ''] ?? null;
            $left += $r['owes_us'] - $r['goods'] - $r['dadon'];
            $key = $slip === null ? 'r-'.count($out) : 's-'.$slip->getKey();

            if (isset($out[$key])) {
                foreach (['goods', 'dadon', 'owes_us'] as $part) {
                    $out[$key][$part] += $r[$part];
                }

                $out[$key]['left'] = $left;

                continue;
            }

            $out[$key] = $slip === null
                ? array_intersect_key($r, array_flip(['day', 'what', 'said', 'number', 'voucher_id', 'link', 'sum', 'goods', 'dadon', 'owes_us'])) + ['sale_id' => null, 'off' => 0, 'paid' => 0, 'left' => $left]
                : [
                    'day' => $r['day'], 'what' => (string) __($slip->sale->kind === FishSale::AROT ? 'fish_arots.slip' : 'fish_arots.sale'), 'number' => $slip->slip_no ?: $slip->sale->number(), 'voucher_id' => null, 'link' => false, 'sale_id' => (string) $slip->fish_sale_id,
                    'said' => $slip->rows->map(fn ($p) => FishWords::fish($p->row).' '.FishWords::kg($p->kg).(FishWords::rate($p) === '' ? '' : ' × '.FishWords::rate($p)))->implode(', '),
                    'sum' => $slip->total_paisa, 'off' => $slip->commission_paisa + $slip->kept_paisa, 'paid' => $slip->paid_paisa, 'goods' => $r['goods'], 'dadon' => $r['dadon'], 'owes_us' => $r['owes_us'], 'left' => $left,
                ];
        }

        return array_values($out);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data */
    private static function put(Business $b, Party $party, array $data, ?string $userId): FishArot
    {
        $arot = new FishArot;
        $arot->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId] + self::words($data))->save();
        $arot->setRelation('party', $party);
        Audit::record('agri.fishery.arot.created', $arot, summary: (string) __('fish_arots.audit.created', ['name' => $party->name], 'bn'), business: $b);

        return $arot;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        return array_map(fn (string $key) => filled($data[$key] ?? null) ? $data[$key] : null, array_combine($keys = ['arot_name', 'market', 'commission_pct', 'terms', 'note'], $keys));
    }
}
