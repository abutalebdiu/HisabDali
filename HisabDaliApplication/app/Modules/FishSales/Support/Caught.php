<?php

namespace App\Modules\FishSales\Support;

use App\Models\Business;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use Illuminate\Support\Facades\DB;

/**
 * M85.04 What came out of each cycle: kilos, pieces and money, for the page of
 * a cycle now and for its profit later (M85.06). Kilos are those that left
 * the pond, not those on the slip of the arot. Reads only.
 * Added by hand (batch 47).
 */
final class Caught
{
    /** kg and pieces: all that was caught; paisa: the whole price of what is sold; commission, kept: what was taken off it; costs: net, labour, ice, carriage paid by oneself; sent_kg: at an arot without a price yet; lost_kg: loss of weight on the way. */
    public const NONE = ['kilos' => 0.0, 'pieces' => 0, 'estimated' => false, 'paisa' => 0, 'commission' => 0, 'kept' => 0, 'costs' => 0, 'sent_kg' => 0.0, 'lost_kg' => 0.0, 'kinds' => []];

    /**
     * @param  list<string>  $batchIds
     * @return array<string, array{kilos: float, pieces: int, estimated: bool, paisa: int, commission: int, kept: int, costs: int, sent_kg: float, lost_kg: float, kinds: array<string, array{name: ?string, kilos: float, pieces: int, paisa: int}>}> for every id asked; kinds by livestock_batch_kinds.id, "" for a mixed lot or a fish nobody stocked
     */
    public static function of(Business $business, array $batchIds): array
    {
        $out = array_fill_keys(array_map('strval', $batchIds), self::NONE);

        if ($out === []) {
            return [];
        }

        $priced = DB::table('fish_sale_slip_rows as p')->join('fish_sale_slips as s', 's.id', '=', 'p.fish_sale_slip_id')->whereNull('s.undone_at')->groupBy('p.fish_sale_row_id')->selectRaw('p.fish_sale_row_id as id, sum(p.kg) as kg, sum(p.amount_paisa) as paisa');
        $rows = DB::table('fish_sale_rows as r')->join('fish_sales as f', 'f.id', '=', 'r.fish_sale_id')->leftJoinSub($priced, 'p', 'p.id', '=', 'r.id')
            ->where('r.business_id', $business->getKey())->whereIn('r.livestock_batch_id', array_keys($out))->whereNull('f.undone_at')->orderBy('f.done_on')->orderBy('r.line_no')
            ->get(['r.livestock_batch_id as batch', 'r.livestock_batch_kind_id as kind', 'r.kind_name', 'r.kg', 'r.pieces', 'r.pieces_estimated', 'f.kind as sale', 'f.state', 'f.id as sale_id', 'p.kg as priced_kg', 'p.paisa']);

        foreach ($rows as $r) {
            $mine = &$out[(string) $r->batch];
            $paisa = in_array($r->sale, [FishSale::AROT, FishSale::WHOLESALE, FishSale::RETAIL], true) ? (int) $r->paisa : 0;
            $mine['kilos'] = round($mine['kilos'] + (float) $r->kg, 3);
            $mine['pieces'] += (int) $r->pieces;
            $mine['estimated'] = $mine['estimated'] || $r->pieces_estimated || $r->pieces === null;
            $mine['paisa'] += $paisa;

            if ($r->sale === FishSale::AROT) {
                $rest = $r->state === FishSale::SENT ? 'sent_kg' : 'lost_kg';
                $mine[$rest] = round($mine[$rest] + (float) $r->kg - (float) $r->priced_kg, 3);
            }

            $kind = &$mine['kinds'][(string) $r->kind];
            $kind ??= ['name' => $r->kind === null ? null : $r->kind_name, 'kilos' => 0.0, 'pieces' => 0, 'paisa' => 0];
            $kind = ['name' => $kind['name'], 'kilos' => round($kind['kilos'] + (float) $r->kg, 3), 'pieces' => $kind['pieces'] + (int) $r->pieces, 'paisa' => $kind['paisa'] + $paisa];
            unset($kind, $mine);
        }

        // Fish may also be written on the common page of sales of animals, without a harvest here: they left the pond all the same.
        $other = DB::table('livestock_trade_lines as l')->join('livestock_trades as t', 't.id', '=', 'l.livestock_trade_id')->leftJoin('livestock_batch_kinds as k', 'k.id', '=', 'l.livestock_batch_kind_id')->where('t.business_id', $business->getKey())->whereIn('t.livestock_batch_id', array_keys($out))->whereNull('t.undone_at')
            ->where('t.kind', '<>', LivestockTrade::BUY)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fish_sale_trades as f')->whereColumn('f.livestock_trade_id', 't.id'))->orderBy('t.done_on')->orderBy('l.line_no')
            ->get(['t.livestock_batch_id as batch', 't.kind as sale', 'l.livestock_batch_kind_id as kind', 'k.name as kind_name', 'l.qty', 'l.heads', 'l.amount_paisa']);

        foreach ($other as $r) {
            $mine = &$out[(string) $r->batch];
            $paisa = $r->sale === LivestockTrade::SALE ? (int) $r->amount_paisa : 0;
            $mine['kinds'][(string) $r->kind] ??= ['name' => $r->kind_name, 'kilos' => 0.0, 'pieces' => 0, 'paisa' => 0];

            foreach ([&$mine, &$mine['kinds'][(string) $r->kind]] as &$at) {
                $at['kilos'] = round($at['kilos'] + (float) $r->qty, 3);
                $at['pieces'] += (int) $r->heads;
                $at['paisa'] += $paisa;
            }
            unset($at);

            $mine['estimated'] = $mine['estimated'] || $r->heads === null;
            unset($mine);
        }

        // What an arotdar or buyer took off, and carriage, toll and broker paid by oneself on that common page.
        $off = DB::table('livestock_trades')->where('business_id', $business->getKey())->whereNull('undone_at')->where('kind', LivestockTrade::SALE)->whereIn('livestock_batch_id', array_keys($out))->groupBy('livestock_batch_id')
            ->selectRaw('livestock_batch_id as batch, sum(commission_paisa)::bigint as commission, sum(kept_paisa)::bigint as kept, sum(transport_paisa + toll_paisa + broker_paisa)::bigint as costs')->get();

        foreach ($off as $r) {
            $out[(string) $r->batch]['commission'] = (int) $r->commission;
            $out[(string) $r->batch]['kept'] = (int) $r->kept;
            $out[(string) $r->batch]['costs'] = (int) $r->costs;
        }

        foreach (HarvestCosts::standing($rows->pluck('sale_id')->unique()->values()->all()) as $cost) {
            isset($out[$cost['batch_id']]) && $out[$cost['batch_id']]['costs'] += (int) $cost['voucher']->total_paisa;
        }

        return $out;
    }
}
