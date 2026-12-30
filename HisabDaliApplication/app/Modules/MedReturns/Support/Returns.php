<?php

namespace App\Modules\MedReturns\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\MedReturns\Models\MedReturn;
use App\Modules\MedReturns\Models\MedReturnAnswer;
use App\Modules\MedReturns\Models\MedReturnAnswerLine;
use App\Modules\MedReturns\Models\MedReturnLine;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M83.04 Medicine given back to its company or exchanged: the only writer of
 * med_returns, their lines and answers.
 *
 *  - give(): a paper for one company. The lots leave the stock at their cost
 *    and wait on 1195 (voucher med_return): out of the shop, not lost yet.
 *  - answer(): what the company said, for all of it or a part, on one day:
 *    money (off what is owed, or in hand), other goods of the same medicine
 *    (a new lot), no and it is lost, or no and it came back to the shop. What
 *    came less than it had cost goes to 5230, and more as well, so 1195 of the
 *    paper is exactly 0 when all is answered: the last piece of a line takes
 *    what is left of its cost.
 *  - undoAnswer(), undo(): taken back, the answer first (ReturnKeeper).
 *
 * Goods that came instead are worth, when no price is typed, what the same
 * number of pieces had cost: fewer pieces, less worth; more pieces are never
 * worth more than all that was given for them. What came back to the shop lies
 * in its own lot again: out of date it cannot be sold (ExpiryWatch\Support\
 * SaleStops) and is thrown away on that page. What was spoilt and is not out
 * of date does not come back to the stock, because it would be sold.
 *
 * Whether a paper stands and what is still open is read from the vouchers,
 * never kept. Locks: the business (advisory), then the paper. Added by hand
 * (batch 46).
 */
final class Returns
{
    /** @return Builder<MedReturn> */
    public static function of(Business $b): Builder
    {
        return MedReturn::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    public static function find(Business $b, string $id): MedReturn
    {
        Str::isUuid($id) || abort(404);

        return self::of($b)->with(['party', 'voucher', 'lines.item.baseUnit', 'lines.item.packUnit', 'lines.lot', 'lines.unit', 'answers.voucher', 'answers.lines'])->findOrFail($id);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /**
     * $data: form_key, party_id or party_name, given_on, given_to, note, rows
     * (each lot_id, store_id, qty, unit_id, why).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws MedReturnException and those of Vouchers, Stock and Lots
     */
    public static function give(Business $b, array $data, string $userId): MedReturn
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            self::lock($b);
            $again = self::of($b)->where('form_key', strtolower((string) $data['form_key']))->first();

            if ($again !== null) {
                return $again;
            }

            $rows = array_values((array) ($data['rows'] ?? []));
            $rows === [] && throw new MedReturnException('nothing', [], 'rows');
            $party = self::party($b, $data);
            $lots = Lot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', '!=', Lot::VOID)->whereIn('id', array_column($rows, 'lot_id'))->with(['item.baseUnit', 'item.packUnit'])->get()->keyBy('id');
            $lines = $asked = [];

            foreach ($rows as $row) {
                $lot = $lots->get((string) $row['lot_id']) ?? throw new MedReturnException('lot', [], 'rows');
                [$qty, $factor, $base] = self::quantity($b, $lot->item, $row['qty'], $row['unit_id'] ?? null);
                $at = $lot->getKey().'|'.$row['store_id'];
                isset($asked[$at]) && throw new MedReturnException('twice', ['item' => $lot->item->name, 'lot' => $lot->lot_no], 'rows');
                $asked[$at] = true;
                $why = in_array($row['why'] ?? null, MedReturnLine::WHY, true) ? (string) $row['why'] : 'spoilt';
                // The day on the packet says whether it is out of date, not the person.
                $why = $lot->isExpired((string) $data['given_on']) ? 'over' : ($why === 'over' ? 'soon' : $why);
                $lines[] = ['lot' => $lot, 'store' => (string) $row['store_id'], 'unit' => (string) $row['unit_id'], 'qty' => $qty, 'factor' => $factor, 'base' => $base, 'why' => $why];
            }

            SystemAccounts::ensure($b, MedReturnType::WAITS);
            $costs = OutCosts::preview($b, array_map(fn (array $l) => ['item_id' => (string) $l['lot']->item_id, 'qty_base' => $l['base']], $lines));
            $voucher = Vouchers::create($b, 'med_return', ['voucher_date' => $data['given_on'], 'party_id' => (string) $party->getKey(), 'notes' => ($data['note'] ?? null) ?: null],
                array_map(fn (array $l, int $i) => [
                    'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $l['lot']->item_id, 'stock_location_id' => $l['store'], 'qty' => Num::format($l['qty'], Num::QTY), 'unit_id' => $l['unit'], 'factor' => Num::format($l['factor'], Num::FACTOR),
                    'qty_base' => Num::format($l['base'], Num::QTY), 'amount_paisa' => $costs[$i], 'rate_paisa' => OutCosts::rate($costs[$i], $l['qty']), 'description' => $l['lot']->item->name,
                    'meta' => ['expense_code' => MedReturnType::WAITS, 'lot_id' => (string) $l['lot']->getKey(), 'confirm_expired' => true],
                ], $lines, array_keys($lines)), $userId);
            $moves = collect($voucher->getRelation('movements') ?? [])->values();

            $paper = new MedReturn;
            $paper->forceFill([
                'business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'number' => (int) self::of($b)->max('number') + 1, 'given_on' => $data['given_on'], 'given_to' => ($data['given_to'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null,
                'voucher_id' => $voucher->getKey(), 'form_key' => strtolower((string) $data['form_key']), 'created_by' => $userId,
            ])->save();

            foreach ($lines as $i => $l) {
                (new MedReturnLine)->forceFill([
                    'business_id' => $b->getKey(), 'med_return_id' => $paper->getKey(), 'line_no' => $i + 1, 'item_id' => $l['lot']->item_id, 'lot_id' => $l['lot']->getKey(), 'stock_location_id' => $l['store'], 'unit_id' => $l['unit'],
                    'qty' => Num::format($l['qty'], Num::QTY), 'qty_base' => Num::format($l['base'], Num::QTY), 'why' => $l['why'], 'cost_paisa' => isset($moves[$i]) ? abs((int) $moves[$i]->total_cost_paisa) : $costs[$i],
                ])->save();
            }

            return $paper;
        }, 3);
    }

    /**
     * What is still waiting of each line: line id => pieces (thousandths) and
     * their cost. Only answers that stand count.
     *
     * @return array<string, array{qty: int, cost: int}>
     */
    public static function open(MedReturn $paper): array
    {
        $said = self::said([(string) $paper->getKey()]);

        return $paper->lines()->get()->mapWithKeys(fn (MedReturnLine $l) => [(string) $l->getKey() => [
            'qty' => Num::parse((string) $l->qty_base, Num::QTY) - Num::parse((string) ($said[(string) $l->getKey()]->qty ?? '0'), Num::QTY),
            'cost' => (int) $l->cost_paisa - (int) ($said[(string) $l->getKey()]->cost ?? 0),
        ]])->all();
    }

    /**
     * $data: form_key, answered_on, note, less_paisa (off what is owed),
     * cash_paisa, account_id, all (one answer for everything that waits), rows
     * (line id => how, qty, unit_id, came_qty, came_unit_id, came_lot,
     * came_expires_on, came_paisa).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws MedReturnException and those of Vouchers, Stock and Lots
     */
    public static function answer(Business $b, MedReturn $paper, array $data, string $userId): MedReturnAnswer
    {
        return DB::transaction(function () use ($b, $paper, $data, $userId) {
            self::lock($b);
            $key = strtolower((string) $data['form_key']);
            $again = MedReturnAnswer::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $key)->first();

            if ($again !== null) {
                return $again;
            }

            $paper = self::of($b)->whereKey($paper->getKey())->lockForUpdate()->firstOrFail();
            $paper->load('voucher');
            $paper->stands() || throw new MedReturnException('undone');
            (string) $data['answered_on'] < $paper->given_on->toDateString() && throw new MedReturnException('before', [], 'answered_on');

            [$rows, $cost, $items] = self::rows($b, $paper, $data);
            [$less, $cash] = [max(0, (int) ($data['less_paisa'] ?? 0)), max(0, (int) ($data['cash_paisa'] ?? 0))];
            $money = in_array('money', array_column($rows, 'how'), true);
            $money && $less + $cash === 0 && throw new MedReturnException('sum', [], 'less');
            ! $money && $less + $cash > 0 && throw new MedReturnException('for_what', [], 'less');
            $cash > 0 && blank($data['account_id'] ?? null) && throw new MedReturnException('account', [], 'account_id');

            $party = (string) $paper->party_id;
            $lines = [['line_kind' => VoucherLine::ACCOUNT, 'side' => 'credit', 'account_id' => (string) SystemAccounts::ensure($b, MedReturnType::WAITS)->getKey(), 'amount_paisa' => $cost, 'party_id' => $party, 'meta' => ['side' => 'in']]];
            $meta = [];

            if ($less > 0) {
                Party::withoutGlobalScope('business')->whereKey($party)->lockForUpdate()->first();
                $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'side' => 'debit', 'account_id' => (string) SystemAccounts::ensure($b, MedReturnEndType::OWED)->getKey(), 'amount_paisa' => $less, 'party_id' => $party];
                // The oldest purchases first, as a payment does; what is more than owed waits for the next purchase.
                $meta = array_filter(['allocations' => PurchaseDues::allocate($less, PurchaseDues::openPurchases((string) $b->getKey(), $party))]);
            }

            if ($cash > 0) {
                $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => (string) $data['account_id'], 'amount_paisa' => $cash];
            }

            $voucher = Vouchers::create($b, 'med_return_end', ['voucher_date' => $data['answered_on'], 'party_id' => $party, 'ref_voucher_id' => null, 'notes' => ($data['note'] ?? null) ?: null, 'meta' => $meta], [...$lines, ...$items], $userId);
            $answer = new MedReturnAnswer;
            $answer->forceFill(['business_id' => $b->getKey(), 'med_return_id' => $paper->getKey(), 'answered_on' => $data['answered_on'], 'note' => ($data['note'] ?? null) ?: null, 'less_paisa' => $less, 'cash_paisa' => $cash, 'voucher_id' => $voucher->getKey(), 'form_key' => $key, 'created_by' => $userId])->save();

            foreach ($rows as $row) {
                (new MedReturnAnswerLine)->forceFill($row + ['business_id' => $b->getKey(), 'answer_id' => $answer->getKey()])->save();
            }

            return $answer;
        }, 3);
    }

    /** What the company said is taken back: the goods wait for an answer again. */
    public static function undoAnswer(MedReturn $paper, string $answerId, string $reason, string $userId): void
    {
        $answer = MedReturnAnswer::query()->withoutGlobalScope('business')->where('med_return_id', $paper->getKey())->with('voucher')->findOrFail($answerId);
        Vouchers::reverse($answer->voucher, $reason, $userId);
    }

    /** The paper was wrong, or the goods were not given after all: they lie in the shop again. The answers go first. @throws MedReturnException answer_first */
    public static function undo(MedReturn $paper, string $reason, string $userId): void
    {
        Vouchers::reverse($paper->voucher()->firstOrFail(), $reason, $userId);
    }

    /** The owner deletes the account: who it was handed to and the notes of closed pharmacies go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('med_returns')->whereIn('business_id', $closed)->update(['given_to' => null, 'note' => null, 'updated_at' => now()]);
        DB::table('med_return_answers')->whereIn('business_id', $closed)->update(['note' => null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ steps

    /** One at a time for a business: two people never answer for the same strip. */
    private static function lock(Business $b): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['med_returns:'.$b->getKey()]);
    }

    /** What stands of answers, by line. @param list<string> $papers @return array<string, object> */
    public static function said(array $papers): array
    {
        return $papers === [] ? [] : DB::table('med_return_answer_lines as l')->join('med_return_answers as a', 'a.id', '=', 'l.answer_id')->join('vouchers as v', 'v.id', '=', 'a.voucher_id')
            ->whereIn('a.med_return_id', $papers)->where('v.status', Voucher::POSTED)->groupBy('l.line_id')->selectRaw('l.line_id, sum(l.qty_base) as qty, sum(l.cost_paisa) as cost')->get()->keyBy('line_id')->all();
    }

    /**
     * What the answer means for each line, the cost it settles in all, and
     * the goods that come into the stock by it (lines for the voucher).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: list<array<string, mixed>>, 1: int, 2: list<array<string, mixed>>}
     */
    private static function rows(Business $b, MedReturn $paper, array $data): array
    {
        $open = self::open($paper);
        $all = in_array($data['all'] ?? null, ['money', 'lost', 'back'], true) ? (string) $data['all'] : null;
        $today = self::today();
        [$rows, $items, $cost] = [[], [], 0];

        foreach ($paper->lines()->with(['item.baseUnit', 'item.packUnit', 'lot'])->get() as $line) {
            $id = (string) $line->getKey();
            $row = (array) ($data['rows'][$id] ?? []);
            $how = $all ?? (in_array($row['how'] ?? null, MedReturnAnswerLine::HOW, true) ? (string) $row['how'] : null);
            $left = $open[$id];

            if ($how === null || ($all !== null && $left['qty'] <= 0)) {
                continue;
            }

            $item = $line->item;
            $left['qty'] <= 0 && throw new MedReturnException('answered', ['item' => $item->name], 'rows.'.$id.'.how');
            $qty = $all !== null || blank($row['qty'] ?? null) ? $left['qty'] : self::quantity($b, $item, $row['qty'], $row['unit_id'] ?? null, 'rows.'.$id.'.qty')[2];
            $qty > $left['qty'] && throw new MedReturnException('more_than_waits', ['item' => $item->name, 'left' => StockQty::text($item, Num::format($left['qty'], Num::QTY))], 'rows.'.$id.'.qty');
            $part = $qty === $left['qty'] ? $left['cost'] : Num::mulDiv($left['cost'], $qty, $left['qty']);
            $made = ['line_id' => $id, 'how' => $how, 'qty_base' => Num::format($qty, Num::QTY), 'cost_paisa' => $part];

            if ($how === 'back') {
                // What is spoilt but not out of date would be sold again as if nothing had happened.
                $line->why === 'spoilt' && ! $line->lot->isExpired($today) && throw new MedReturnException('back', ['item' => $item->name], 'rows.'.$id.'.how');
                $items[] = self::itemLine($line, $qty, 1000000, (string) $item->base_unit_id, $qty, $part, ['lot_id' => (string) $line->lot_id]);
            }

            if ($how === 'goods') {
                [$typed, $factor, $came, $unit] = blank($row['came_qty'] ?? null) ? [$qty, 1000000, $qty, (string) $item->base_unit_id] : self::quantity($b, $item, $row['came_qty'], $row['came_unit_id'] ?? null, 'rows.'.$id.'.came_qty');
                LotTracker::tracksExpiry($item) && blank($row['came_expires_on'] ?? null) && throw new MedReturnException('came_expiry', ['item' => $item->name], 'rows.'.$id.'.came_expires_on');
                filled($row['came_expires_on'] ?? null) && (string) $row['came_expires_on'] < (string) $data['answered_on'] && throw new MedReturnException('came_over', ['item' => $item->name], 'rows.'.$id.'.came_expires_on');
                $worth = ($row['came_paisa'] ?? null) !== null ? (int) $row['came_paisa'] : ($came >= $qty ? $part : Num::mulDiv($part, $came, $qty));
                $made += ['came_base' => Num::format($came, Num::QTY), 'came_paisa' => $worth, 'came_lot' => ($row['came_lot'] ?? null) ?: null, 'came_expires_on' => ($row['came_expires_on'] ?? null) ?: null];
                $items[] = self::itemLine($line, $typed, $factor, $unit, $came, $worth, ['new_lot' => array_filter(['lot_no' => $row['came_lot'] ?? null, 'expires_on' => $row['came_expires_on'] ?? null], filled(...))]);
            }

            $rows[] = $made;
            $cost += $part;
        }

        $rows === [] && throw new MedReturnException('no_answer', [], 'rows');

        return [$rows, $cost, $items];
    }

    /** @param array<string, mixed> $meta @return array<string, mixed> */
    private static function itemLine(MedReturnLine $line, int $qty, int $factor, string $unit, int $base, int $worth, array $meta): array
    {
        return ['line_kind' => VoucherLine::ITEM, 'item_id' => (string) $line->item_id, 'stock_location_id' => (string) $line->stock_location_id, 'qty' => Num::format($qty, Num::QTY), 'unit_id' => $unit, 'factor' => Num::format($factor, Num::FACTOR), 'qty_base' => Num::format($base, Num::QTY),
            'amount_paisa' => $worth, 'rate_paisa' => OutCosts::rate($worth, $qty), 'description' => $line->item->name, 'meta' => $meta];
    }

    /** A typed quantity in a unit of the item. @return array{0: int, 1: int, 2: int, 3: string} typed (thousandths), factor (millionths), pieces (thousandths), unit id */
    private static function quantity(Business $b, Item $item, mixed $typed, mixed $unitId, string $field = 'rows'): array
    {
        $unit = filled($unitId) ? (string) $unitId : (string) $item->base_unit_id;
        $qty = Num::parse((string) $typed, Num::QTY);
        $factor = ItemUnits::factor($item, $b, $unit) ?? throw new MedReturnException('unit', ['item' => $item->name], $field);
        $base = Num::toBase($qty, $factor);
        $base <= 0 && throw new MedReturnException('qty', ['item' => $item->name], $field);

        return [$qty, $factor, $base, $unit];
    }

    /** @param array<string, mixed> $data @throws MedReturnException party */
    private static function party(Business $b, array $data): Party
    {
        $mine = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            $party = $mine->find($data['party_id']) ?? throw new MedReturnException('party', [], 'party_id');
        } else {
            $name = trim((string) ($data['party_name'] ?? ''));
            $name === '' && throw new MedReturnException('party', [], 'party_id');
            $party = $mine->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first() ?? Suppliers::quickAdd($b, $name);
        }

        Suppliers::ensureRole($party);

        return $party;
    }
}
