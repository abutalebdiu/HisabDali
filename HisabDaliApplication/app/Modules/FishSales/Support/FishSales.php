<?php

namespace App\Modules\FishSales\Support;

use App\Models\Business;
use App\Modules\FishArots\Support\Arots;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Models\FishSaleRow;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Modules\LivestockBooks\Support\Waiting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M85.04 A harvest: the only writer of fish_sales and fish_sale_rows.
 *
 *  - The fish leave their ponds here, on the day they were caught, whatever
 *    becomes of them (Heads::take; only this page gives them back).
 *  - The money is on a slip (Slips): written at once for a sale by hand, or
 *    later when the paper of the arotdar comes. A sale at an arot has
 *    no price until then.
 *  - Pieces nobody counted are worked out from the last sample weight and
 *    marked as such; without any weight only the kilos are known.
 *  - Days after a medicine: a tick and a reason, asked once for all ponds.
 *  - Lock order: the business (Heads::lock and every voucher take it first
 *    too), then the units one after the other.
 *
 * Added by hand (batch 47).
 */
final class FishSales
{
    /** Why heads go, as Heads::take() says it. */
    private const WHY = [FishSale::AROT => 'sold', FishSale::WHOLESALE => 'sold', FishSale::RETAIL => 'sold', FishSale::HOME => 'home', FishSale::GIVEN => 'given'];

    public const OWNER = 'fish_sales';

    /**
     * $data: form_key, kind, done_on, rows (list of batch_id, kind_id or
     * other_name, grade, kg, pieces, rate_paisa, rate_by, amount_paisa),
     * total_paisa (all rows together), party_id or party_name, crates,
     * carried_by, note, pay (now|part|due), paid_paisa, payment_account_id,
     * costs [net|labour|ice|carriage|other => paisa], cost_account_id,
     * wait_ok, wait_reason, more_ok (more came out than the app knows of).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FishSaleException rows, batch, kind, pieces, party, wait, wait_reason, and those of Slips
     * @throws LivestockException
     */
    public static function write(Business $business, array $data, ?string $userId): FishSale
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::lock($business);
            $again = FishSale::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $kind = (string) $data['kind'];
            $day = (string) $data['done_on'];
            $rows = array_values((array) $data['rows']);
            $rows === [] && throw new FishSaleException('rows', [], 'rows');
            $batches = LivestockBatch::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_column($rows, 'batch_id'))->with(['operation', 'unit.asset', 'kinds'])->get()->keyBy(fn (LivestockBatch $b) => (string) $b->getKey());
            $wait = self::waits($business, $rows, $batches, $day, $data);
            $party = self::party($business, $kind, $data, $userId);

            $sale = new FishSale;
            $sale->forceFill([
                'business_id' => $business->getKey(), 'form_key' => $data['form_key'], 'kind' => $kind, 'state' => $kind === FishSale::AROT ? FishSale::SENT : FishSale::SOLD, 'done_on' => $day, 'party_id' => $party,
                'serial' => 1 + (int) FishSale::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->max('serial'),
                'crates' => ($data['crates'] ?? null) ?: null, 'carried_by' => ($data['carried_by'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null,
                'wait_until' => $wait === [] ? null : max(array_column($wait, 'until')), 'wait_reason' => $wait === [] ? null : $data['wait_reason'], 'created_by' => $userId,
            ])->save();

            $prices = [];

            foreach ($rows as $i => $row) {
                $made = self::row($sale, $i, $row, $batches[(string) $row['batch_id']], ! empty($data['more_ok']), $userId);
                $prices[(string) $made->getKey()] = ['kg' => $made->kg] + array_intersect_key($row, array_flip(['rate_paisa', 'rate_by', 'amount_paisa']));
            }

            $sale->unsetRelation('rows');

            if ($kind !== FishSale::AROT) {
                Slips::direct($business, $sale, $prices, $data, $userId);
            }

            HarvestCosts::write($business, $sale, ['form_key' => $data['form_key'], 'day' => $day, 'parts' => $data['costs'] ?? [], 'account_id' => $data['cost_account_id'] ?? null], $userId);
            Audit::record('agri.fishery.sale.created', $sale, summary: (string) __('fish_sales.audit.created', ['n' => $sale->serial, 'kind' => __('fish_sales.kinds.'.$kind, [], 'bn'), 'kg' => Display::quantity(self::kilos($sale))], 'bn'),
                meta: array_filter(['kind' => $kind, 'day' => $day, 'kg' => self::kilos($sale), 'wait_until' => $sale->wait_until?->toDateString(), 'wait_reason' => $sale->wait_reason]), business: $business);

            return $sale;
        });
    }

    /**
     * It was written wrongly: slips, money, costs and fish go back together.
     *
     * @throws FishSaleException undone
     * @throws LivestockException batch_closed: the cycle is over, open it again first
     */
    public static function undo(FishSale $sale, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($sale, $reason, $userId) {
            $row = self::hold($sale);
            $row->isUndone() && throw new FishSaleException('undone', [], 'reason');
            self::release($row, $reason, $userId);
            $sale->refresh();
        });
    }

    /** Mark the harvest undone first, so that a sale in the books that is taken back on the way does not come here again. For undo() and Slips, inside their transaction. */
    public static function release(FishSale $sale, string $reason, ?string $userId): void
    {
        if ($sale->isUndone()) {
            return;
        }

        $sale->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 300)])->save();

        foreach ($sale->slips()->standing()->get()->reverse() as $slip) {
            Slips::release($slip, $reason, $userId);
        }

        foreach ($sale->rows()->whereNotNull('livestock_record_id')->get()->reverse() as $row) {
            Heads::giveBack((string) $row->livestock_record_id, $reason, $userId);
        }

        HarvestCosts::release($sale, $reason, $userId);
        Audit::record('agri.fishery.sale.undone', $sale, summary: (string) __('fish_sales.audit.undone', ['n' => $sale->serial], 'bn'), meta: ['kind' => $sale->kind, 'reason' => $reason], business: (string) $sale->business_id);
    }

    /** Hold the business and read the harvest again under it. Inside a transaction. */
    public static function hold(FishSale $sale): FishSale
    {
        self::lock(Business::query()->findOrFail($sale->business_id));

        return FishSale::query()->withoutGlobalScope('business')->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
    }

    public static function lock(Business $business): void
    {
        DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->value('id');
    }

    /** All kilos of a harvest. */
    public static function kilos(FishSale $sale): float
    {
        return round((float) $sale->rows->sum('kg'), 3);
    }

    // ------------------------------------------------------------------ steps

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  \Illuminate\Support\Collection<string, LivestockBatch>  $batches
     * @param  array<string, mixed>  $data
     * @return list<array{name: string, until: string}>
     *
     * @throws FishSaleException batch, wait, wait_reason
     * @throws LivestockException
     */
    private static function waits(Business $business, array $rows, $batches, string $day, array $data): array
    {
        $wait = [];

        foreach ($rows as $i => $row) {
            $batch = $batches[(string) $row['batch_id']] ?? null;
            $batch?->unit->isPond() || throw new FishSaleException('batch', [], 'rows.'.$i.'.of');
        }

        foreach ($batches as $batch) {
            Heads::checkDay($batch->unit, $batch, $day);

            foreach (Waiting::on($business, $batch->unit, $batch, LivestockTradeLine::HEADS, $day) as $one) {
                $wait[] = ['name' => Water::name($batch), 'until' => $one['until']];
            }
        }

        if ($wait === []) {
            return [];
        }
        if (empty($data['wait_ok'])) {
            throw new FishSaleException('wait', ['who' => Waiting::text($wait)], 'wait_ok');
        }
        if (mb_strlen(trim((string) ($data['wait_reason'] ?? ''))) < (int) FishSaleSettings::get('reason_min')) {
            throw new FishSaleException('wait_reason', [], 'wait_reason');
        }

        return $wait;
    }

    /** @param array<string, mixed> $row @throws FishSaleException kind, pieces */
    private static function row(FishSale $sale, int $i, array $row, LivestockBatch $batch, bool $moreOk, ?string $userId): FishSaleRow
    {
        $other = trim((string) ($row['other_name'] ?? ''));
        $kind = match (true) {
            filled($row['kind_id'] ?? null) => $batch->kinds->firstWhere('id', $row['kind_id']) ?? throw new FishSaleException('kind', [], 'rows.'.$i.'.of'),
            $other === '' && $batch->kinds->count() === 1 => $batch->kinds->first(),
            default => null,
        };
        $kg = (float) $row['kg'];
        $pieces = (int) ($row['pieces'] ?? 0) ?: null;
        $now = Heads::of($batch);
        $alive = max(0, $kind === null ? $now->alive : min($now->alive, $now->kinds[(string) $kind->getKey()] ?? 0));
        $estimated = false;
        $gone = 0;

        // A fish nobody stocked was never in the number of the pond.
        if ($other === '') {
            if ($pieces === null && ($one = Water::weight($batch, $kind === null ? null : (string) $kind->getKey())) !== null) {
                $pieces = max(1, (int) round($kg / $one));
                $estimated = true;
            }
            if (! $estimated && $pieces !== null && $pieces > $alive && ! $moreOk) {
                throw new FishSaleException('pieces', ['pond' => Water::name($batch), 'n' => Display::number($alive)], 'more_ok');
            }

            $gone = min((int) $pieces, $alive);
        }

        $record = Heads::take($batch, $gone, self::WHY[$sale->kind], $sale->done_on->toDateString(), $userId, [
            'kind_id' => $kind?->getKey(), 'kg' => $row['kg'], 'owner' => self::OWNER, 'note' => $other !== '' ? $other : null,
        ]);

        $made = new FishSaleRow;
        $made->forceFill([
            'business_id' => $sale->business_id, 'fish_sale_id' => $sale->getKey(), 'line_no' => $i + 1, 'livestock_batch_id' => $batch->getKey(), 'livestock_batch_kind_id' => $kind?->getKey(),
            'kind_name' => $kind?->name ?? ($other !== '' ? mb_substr($other, 0, 60) : null), 'grade' => ($row['grade'] ?? null) ?: null, 'kg' => $row['kg'], 'pieces' => $pieces, 'pieces_estimated' => $estimated, 'livestock_record_id' => $record,
        ])->save();

        return $made->setRelation('batch', $batch);
    }

    /** Whose arot, or which buyer: chosen, or a new name. Retail, home and gifts have nobody. @param array<string, mixed> $data @throws FishSaleException party */
    private static function party(Business $business, string $kind, array $data, ?string $userId): ?string
    {
        if ($kind === FishSale::AROT) {
            return (string) (Arots::ensure($business, $data, $userId) ?? throw new FishSaleException('arot', [], 'party_id'))->getKey();
        }

        return $kind === FishSale::WHOLESALE ? (($id = Arots::customer($business, $data)?->getKey()) === null ? null : (string) $id) : null;
    }

    /**
     * Account deletion: words about leases, cycles, fish that came, moves,
     * arots and sales go from this owner's closed fish farms; the numbers
     * and the books stay.
     */
    public static function forget(string $userId): void
    {
        $mine = fn () => DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');

        foreach (['fish_ponds' => ['water'], 'fish_leases' => ['note'], 'fish_cycles' => ['note'], 'fish_stockings' => ['source', 'note', 'undo_reason'], 'fish_moves' => ['note', 'undo_reason'],
            'fish_arots' => ['arot_name', 'market', 'terms', 'note'], 'fish_sales' => ['carried_by', 'wait_reason', 'note', 'undo_reason'], 'fish_sale_slips' => ['slip_no', 'kept_note', 'note', 'undo_reason']] as $table => $columns) {
            DB::table($table)->whereIn('business_id', $mine())->update(array_fill_keys($columns, null) + ['updated_at' => now()]);
        }
    }
}
