<?php

namespace App\Modules\PoultryEggs\Support;

use App\Models\Business;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\PoultryEggs\Models\PoultryEggMove;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M57.04 Eggs in hand: picked up - sold - eaten - given - broken in the
 * store, put right by countings. Always worked out from the rows, never kept.
 * The only writer of poultry_egg_moves; eating and giving go through
 * LivestockBooks\Support\Trades. Lock order: the business first. Added by
 * hand (batch 35).
 */
final class EggStore
{
    /** What may be written on the page of eggs. */
    public const GONE = ['broken', 'home', 'give', 'count'];

    /** @return array{picked: int, sold: int, home: int, given: int, broken: int, counted: int, left: int} */
    public static function hand(Business $business): array
    {
        $id = $business->getKey();
        $picked = (int) DB::table('livestock_records')->where('business_id', $id)->whereNull('cancelled_at')->where('kind', 'eggs')->sum('qty');
        $trades = DB::table('livestock_trade_lines as l')->join('livestock_trades as t', 't.id', '=', 'l.livestock_trade_id')->where('t.business_id', $id)->whereNull('t.undone_at')->where('l.what', 'eggs')
            ->groupBy('t.kind')->selectRaw('t.kind, sum(l.qty)::bigint as n')->pluck('n', 'kind');
        $moves = DB::table('poultry_egg_moves')->where('business_id', $id)->whereNull('cancelled_at')->groupBy('kind')->selectRaw('kind, sum(pieces)::bigint as n')->pluck('n', 'kind');
        $out = [
            'picked' => $picked, 'sold' => (int) ($trades[LivestockTrade::SALE] ?? 0), 'home' => (int) ($trades[LivestockTrade::HOME] ?? 0), 'given' => (int) ($trades[LivestockTrade::GIVE] ?? 0),
            'broken' => -(int) ($moves[PoultryEggMove::BROKEN] ?? 0), 'counted' => (int) ($moves[PoultryEggMove::COUNT] ?? 0),
        ];

        return $out + ['left' => $out['picked'] - $out['sold'] - $out['home'] - $out['given'] - $out['broken'] + $out['counted']];
    }

    /**
     * $data: form_key, what (broken|home|give|count), pieces, done_on, note, wait_ok, wait_reason. A count is always of now.
     *
     * @param  array<string, mixed>  $data
     * @return PoultryEggMove|LivestockTrade|null null: the count was right
     *
     * @throws PoultryException not_there
     * @throws LivestockBooksException
     */
    public static function write(Business $business, array $data, ?string $userId): PoultryEggMove|LivestockTrade|null
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::lock($business);
            $what = (string) $data['what'];
            $pieces = (int) $data['pieces'];
            $again = PoultryEggMove::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first()
                ?? LivestockTrade::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $left = self::hand($business)['left'];

            if ($what !== 'count' && $pieces > $left) {
                throw new PoultryException('poultry_eggs.errors.not_there', ['n' => Display::number(max(0, $left))], 'pieces');
            }

            if (in_array($what, ['home', 'give'], true)) {
                return Trades::write($business, null, [
                    'form_key' => $data['form_key'], 'kind' => $what, 'what' => 'eggs', 'done_on' => $data['done_on'], 'lines' => [['qty' => $pieces, 'amount_paisa' => 0]], 'note' => $data['note'] ?? null,
                    'wait_ok' => $data['wait_ok'] ?? false, 'wait_reason' => $data['wait_reason'] ?? null,
                ], $userId);
            }

            if ($what === 'count' && $pieces === $left) {
                return null;
            }

            $move = new PoultryEggMove;
            $move->forceFill([
                'business_id' => $business->getKey(), 'form_key' => $data['form_key'], 'kind' => $what, 'done_on' => $what === 'count' ? EggSettings::today() : $data['done_on'],
                'pieces' => $what === 'count' ? $pieces - $left : -$pieces, 'found' => $what === 'count' ? $pieces : null, 'note' => $data['note'] ?? null, 'created_by' => $userId,
            ])->save();
            Audit::record('agri.livestock.eggs.'.$what, $move, summary: (string) __('poultry_eggs.audit.'.$what, ['n' => Display::number($pieces)], 'bn'), meta: ['pieces' => $move->pieces, 'day' => $move->done_on->toDateString()], business: $business);

            return $move;
        });
    }

    /** Written wrongly. Twice is once. */
    public static function cancel(PoultryEggMove $move, ?string $userId): void
    {
        DB::transaction(function () use ($move, $userId) {
            self::lock(Business::query()->findOrFail($move->business_id));
            $row = PoultryEggMove::query()->withoutGlobalScope('business')->whereKey($move->getKey())->lockForUpdate()->firstOrFail();

            if ($row->cancelled_at !== null) {
                return;
            }

            $row->forceFill(['cancelled_at' => now(), 'cancelled_by' => $userId])->save();
            Audit::record('agri.livestock.eggs.cancelled', $row, summary: (string) __('poultry_eggs.audit.cancelled', ['what' => __('poultry_eggs.moves.'.$row->kind, [], 'bn')], 'bn'), meta: ['pieces' => $row->pieces], business: (string) $row->business_id);
        });
    }

    /** Two sales of the same eggs wait for each other. */
    public static function lock(Business $business): void
    {
        DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
    }
}
