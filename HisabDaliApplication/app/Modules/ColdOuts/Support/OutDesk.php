<?php

namespace App\Modules\ColdOuts\Support;

use App\Models\Business;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdLots\Support\LotDesk;
use App\Modules\ColdOuts\Models\ColdOut;
use App\Modules\ColdOuts\Models\ColdOutLine;
use App\Modules\ColdRents\Support\RentBook;
use App\Modules\ColdRents\Support\Rents;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\ColdRooms\Support\ColdException;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\SackAdvances\Support\Holds;
use App\Modules\Sales\Support\SalesService;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M61.03 Sacks go out: the only writer of cold_outs and cold_out_lines, and
 * with LotDesk of cold_places.
 *
 *  - One going out is of one farmer and one season, with a line for each lot;
 *    never more than lies there, less what is held for a lender (Holds).
 *  - Who may make rent bills makes the bill of these sacks with it; money
 *    given pays that bill first, then older rent. When somebody else lets
 *    sacks go they wait for a bill (Rents::season takes them).
 *  - "Rent first" (ColdSettings): with rent owed the sacks go only with a
 *    tick and a word. Off: rent may be owed without a word.
 *
 * Lock order as in Rents: the farmer, the season, the lots by id.
 * Added by hand (batch 37).
 */
final class OutDesk
{
    /**
     * $data: form_key, party_id, sacks (by lot id), out_on, taken_by, note, owed_ok, owed_word; and with $bills: discount_paisa,
     * pay_all or paid_paisa, payment_account_id.
     *
     * @param  array<string, mixed>  $data
     * @param  bool  $bills  this person may make rent bills
     *
     * @throws ColdException lots, one_season, too_many, held, day_out, no_rate, owed_first, ask_rent, paid_over, account, discount_none|\Throwable
     */
    public static function letGo(Business $b, array $data, ?string $userId, bool $bills): ColdOut
    {
        return DB::transaction(function () use ($b, $data, $userId, $bills) {
            Rents::farmer($b, (string) $data['party_id']);
            $again = self::query($b)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $want = array_filter(array_map(intval(...), (array) $data['sacks']), fn (int $n) => $n > 0);
            $ids = array_filter(array_keys($want), Str::isUuid(...));
            $seasons = ColdLot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $data['party_id'])->whereIn('id', $ids)->whereNull('undone_at')->pluck('season_id', 'id');

            if ($want === [] || $seasons->count() !== count($want)) {
                throw new ColdException('lots', [], 'sacks');
            }
            if ($seasons->unique()->count() > 1) {
                throw new ColdException('one_season', [], 'sacks');
            }

            $season = ColdSeason::query()->withoutGlobalScope('business')->whereKey($seasons->first())->lockForUpdate()->firstOrFail();
            $lots = ColdLot::query()->withoutGlobalScope('business')->whereIn('id', array_keys($want))->whereNull('undone_at')->orderBy('id')->lockForUpdate()->get()->toBase();
            $lots->count() === count($want) || throw new ColdException('lots', [], 'sacks');
            $number = $season->last_out + 1;
            $season->forceFill(['last_out' => $number])->save();
            $out = new ColdOut;
            $out->forceFill(['business_id' => $b->getKey(), 'season_id' => $season->getKey(), 'party_id' => $data['party_id'], 'out_no' => $number, 'out_on' => $data['out_on'], 'taken_by' => ($data['taken_by'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null, 'form_key' => $data['form_key'], 'created_by' => $userId])->save();

            foreach ($lots as $lot) {
                self::take($b, $out, $lot, $want[(string) $lot->getKey()], (string) $data['out_on']);
            }

            self::rent($b, $season, $out, $lots, $want, $data, $userId, $bills);
            Audit::record('agri.rice_mill.storage.sacks_out', $out, summary: (string) __('cold_outs.audit.out', ['no' => $number, 'n' => array_sum($want)], 'bn'), meta: ['season' => $season->name, 'sacks' => array_sum($want), 'lots' => $lots->pluck('slip_no')->all(), 'owed' => $out->owed_word !== null], business: $b);

            return $out;
        });
    }

    /** Written wrongly: the sacks are back in their rooms and the bill made with it is taken back. @throws ColdException out_undone|\Throwable */
    public static function undo(Business $b, ColdOut $out, string $why, ?string $userId): void
    {
        DB::transaction(function () use ($b, $out, $why, $userId) {
            Rents::farmer($b, (string) $out->party_id);
            $row = self::query($b)->whereKey($out->getKey())->lockForUpdate()->firstOrFail();
            $row->stands() || throw new ColdException('out_undone', ['no' => $row->out_no], 'reason');
            $lines = $row->lines()->get()->sortBy('lot_id');
            $lots = ColdLot::query()->withoutGlobalScope('business')->whereIn('id', $lines->pluck('lot_id'))->orderBy('id')->lockForUpdate()->get()->keyBy(fn (ColdLot $l) => (string) $l->getKey());

            foreach ($lines as $line) {
                foreach ($line->took_from as $room => $n) {
                    LotDesk::put($lots[(string) $line->lot_id], (string) $room, (int) $n, null);
                }
            }

            foreach ($row->bills()->whereNull('undone_at')->with('voucher')->get() as $bill) {
                SalesService::reverseSale($bill->voucher, mb_substr((string) __('cold_outs.audit.undone', ['no' => $row->out_no], 'bn').': '.$why, 0, 250), $userId);
            }

            $row->forceFill(['undone_at' => now(), 'undone_why' => $why])->save();
            Audit::record('agri.rice_mill.storage.out_undone', $row, summary: (string) __('cold_outs.audit.undone', ['no' => $row->out_no], 'bn'), meta: ['reason' => $why, 'sacks' => $row->sacks()], business: $b);
        });
        $out->refresh();
    }

    /** One of this storage, or 404. */
    public static function find(Business $b, string $id): ColdOut
    {
        return (Str::isUuid($id) ? self::query($b)->with(['season', 'party', 'lines.lot.season', 'bills.voucher'])->find($id) : null) ?? abort(404);
    }

    public static function query(Business $b): Builder
    {
        return ColdOut::query()->withoutGlobalScope('business')->where('cold_outs.business_id', $b->getKey());
    }

    /** Sacks of a lot that may go out now. */
    public static function may(ColdLot $lot): int
    {
        return max(0, (int) ($lot->getAttribute('left') ?? ColdLots::left($lot)) - Holds::on($lot));
    }

    // ------------------------------------------------------------------ steps

    private static function take(Business $b, ColdOut $out, ColdLot $lot, int $n, string $day): void
    {
        $left = ColdLots::left($lot);
        $held = Holds::on($lot);
        $field = 'sacks.'.$lot->getKey();
        $day < $lot->in_on->toDateString() && throw new ColdException('day_out', ['no' => $lot->slip_no, 'day' => Display::date($lot->in_on)], 'out_on');
        $n > $left && throw new ColdException('too_many', ['no' => $lot->slip_no, 'n' => $left], $field);
        $n > $left - $held && throw new ColdException('held', ['n' => $held, 'no' => $lot->slip_no, 'why' => Holds::why($lot)], $field);
        $from = [];
        $need = $n;

        // From the room with the most of them first.
        foreach ($lot->places()->where('sacks', '>', 0)->get() as $place) {
            $take = min($need, $place->sacks);

            if ($take > 0) {
                $place->forceFill(['sacks' => $place->sacks - $take])->save();
                $from[(string) $place->room_id] = $take;
                $need -= $take;
            }
        }

        (new ColdOutLine)->forceFill(['business_id' => $b->getKey(), 'out_id' => $out->getKey(), 'lot_id' => $lot->getKey(), 'sacks' => $n, 'took_from' => $from])->save();
    }

    /** @param Collection<int, ColdLot> $lots @param array<string, int> $want @param array<string, mixed> $data */
    private static function rent(Business $b, ColdSeason $season, ColdOut $out, Collection $lots, array $want, array $data, ?string $userId, bool $bills): void
    {
        $party = (string) $out->party_id;
        $first = ColdSettings::of($b)['rent_first'] === 1;
        $word = empty($data['owed_ok']) ? '' : trim((string) ($data['owed_word'] ?? ''));
        $lines = Rents::lines($lots, $want);
        $priced = array_values(array_filter($lines, fn (array $l) => (int) $l['rent_paisa'] > 0));
        $none = collect($lines)->first(fn (array $l) => $l['rent_paisa'] === null);
        $older = RentBook::openBills($b, $party);
        $before = (int) array_sum(array_column($older, 'open'));

        if (! $bills) {
            // No sums in the words: whoever only carries sacks need not know them.
            if ($first && ($none !== null || $before + array_sum(array_column($priced, 'sum')) > 0)) {
                throw new ColdException('ask_rent');
            }

            return;
        }
        if ($none !== null && $first && $word === '') {
            throw new ColdException('no_rate', ['no' => $none['lot']->slip_no], 'owed_ok');
        }

        $all = ! empty($data['pay_all']);
        $paid = (int) ($data['paid_paisa'] ?? 0);
        $less = (int) ($data['discount_paisa'] ?? 0);
        $given = ['day' => $data['out_on'], 'payment_account_id' => $data['payment_account_id'] ?? null];
        $owed = $before;

        if ($priced !== []) {
            // First what the bill itself can take; it knows its total (VAT, let-off, money paid ahead).
            $bill = Rents::bill($b, $season, $party, $priced, $given + ['form_key' => $data['form_key'], 'kind' => 'out', 'out_id' => $out->getKey(), 'discount_paisa' => $less, 'pay_all' => $all, 'paid_paisa' => $paid, 'override_reason' => $word ?: null], $userId);
            $money = RentBook::money($b, [(string) $bill->voucher_id])[(string) $bill->voucher_id];
            $paid -= (int) $bill->voucher->paid_paisa;
            $owed += $money['owed'];
        } elseif ($less > 0) {
            throw new ColdException('discount_none', [], 'discount');
        }

        $rest = $all ? $before : $paid;

        if ($rest > 0) {
            $rest > $before && throw new ColdException('paid_over', ['n' => Money::show($rest - $before)], 'paid');
            filled($given['payment_account_id']) || throw new ColdException('account', [], 'payment_account_id');
            Rents::older($b, $party, $older, $rest, $given, $userId);
            $owed -= $rest;
        }
        if ($owed > 0 && $first && $word === '') {
            throw new ColdException('owed_first', ['n' => Money::show($owed)], 'owed_ok');
        }

        $owed > 0 && $word !== '' && $out->forceFill(['owed_word' => mb_substr($word, 0, 200)])->save();
    }
}
