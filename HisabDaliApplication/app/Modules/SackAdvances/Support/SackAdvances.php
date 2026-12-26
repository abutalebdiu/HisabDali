<?php

namespace App\Modules\SackAdvances\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdRents\Support\Rents;
use App\Modules\SackAdvances\Models\SackAdvance;
use App\Modules\SackAdvances\Models\SackAdvanceLot;
use App\Modules\SackAdvances\Models\SackAdvanceStep;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M61.04 The only writer of sack_advances with its lots and steps.
 *
 *  - The lender is a bank or an MFI with a licence (AdvanceGate, asked here);
 *    never the storage and never HisabDali.
 *  - "direct": the lender gave the money himself, so nothing is in the books.
 *    "through": it passed through the storage, on account 2240 of the lender
 *    (LenderMoney), which stands at zero when all is passed on.
 *  - No interest, charge or commission is reckoned. What is still owed is only
 *    what the lender says, with the day and who said it.
 *  - Sacks are held until the lender lets them go; never more stand for
 *    advances than lie there (Holds).
 *  - What exists goes on when the papers end or are shut: paying back, passing
 *    on to the lender, letting sacks go. Only a new advance and money for a
 *    farmer ask the gate.
 *
 * Lock order as in OutDesk: the farmer, the lots by id, then the lender.
 * No sum and no name goes to the change log. Added by hand (batch 37).
 */
final class SackAdvances
{
    /**
     * @param  array<string, mixed>  $data  form_key, lender_party_id, party_id, paisa, given_on, due_on, way, agreed (bool), agreed_on, lender_ref, note, sacks (lot id => number), account_id and passed_on (bool) when it goes through us
     *
     * @throws AdvanceException|\Throwable
     */
    public static function record(Business $b, array $data, ?string $userId): SackAdvance
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            $farmer = (string) $data['party_id'];
            Rents::farmer($b, $farmer);
            $again = SackAdvance::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $lender = (string) $data['lender_party_id'];
            AdvanceGate::assertOpen($b, $lender);
            empty($data['agreed']) && throw new AdvanceException('agreed', [], 'agreed');
            (int) $data['paisa'] > 0 || throw new AdvanceException('sum', [], 'amount');
            $lender !== $farmer || throw new AdvanceException('same', [], 'lender_party_id');
            self::days($data);
            $through = $data['way'] === 'through';
            $lots = self::free($b, $farmer, (array) ($data['sacks'] ?? []));

            // One number after the other within the storage.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['sack_advances.number:'.$b->getKey()]);
            $row = new SackAdvance;
            $row->forceFill([
                'business_id' => $b->getKey(), 'number' => 1 + (int) SackAdvance::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->max('number'), 'lender_party_id' => $lender, 'party_id' => $farmer, 'paisa' => (int) $data['paisa'],
                'given_on' => $data['given_on'], 'due_on' => $data['due_on'], 'way' => $through ? 'through' : 'direct', 'agreed_on' => $data['agreed_on'], 'lender_ref' => ($data['lender_ref'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null, 'form_key' => $data['form_key'], 'created_by' => $userId,
            ])->save();

            foreach ($lots as $lotId => $sacks) {
                (new SackAdvanceLot)->forceFill(['business_id' => $b->getKey(), 'sack_advance_id' => $row->getKey(), 'cold_lot_id' => $lotId, 'sacks' => $sacks])->save();
            }

            if ($through) {
                self::money($b, $row, 'came', (int) $row->paisa, (string) $data['given_on'], (string) ($data['account_id'] ?? ''), $data['form_key'], $userId);
                empty($data['passed_on']) || self::money($b, $row, 'given', (int) $row->paisa, (string) $data['given_on'], (string) $data['account_id'], (string) Str::uuid(), $userId);
            }

            self::log('written', $row, ['lots' => count($lots), 'sacks' => array_sum($lots), 'way' => $row->way]);

            return $row->refresh();
        });
    }

    /**
     * One more thing that happened: $kind of SackAdvanceStep. Money: amount
     * and account; the lender's word: amount and who; sacks let go: sacks by
     * lot and who.
     *
     * @param  array<string, mixed>  $data  form_key, on_day, paisa, account_id, who, note, sacks
     *
     * @throws AdvanceException|\Throwable
     */
    public static function step(Business $b, SackAdvance $advance, string $kind, array $data, ?string $userId): SackAdvance
    {
        return DB::transaction(function () use ($b, $advance, $kind, $data, $userId) {
            $row = self::locked($b, $advance);

            if (SackAdvanceStep::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->exists()) {
                return $row;
            }

            $row->stands() || throw new AdvanceException('undone');
            $day = (string) $data['on_day'];
            $day <= AdvanceSettings::today() || throw new AdvanceException('future', [], 'on_day');
            $day >= $row->given_on->toDateString() || throw new AdvanceException('before', ['day' => Display::date($row->given_on)], 'on_day');
            $f = self::figures($row);
            $paisa = (int) ($data['paisa'] ?? 0);
            $kind === 'freed' || $kind === 'said' || $paisa > 0 || throw new AdvanceException('sum', [], 'amount');
            in_array($kind, ['paid_direct', 'said', 'freed'], true) && blank($data['who'] ?? null) && throw new AdvanceException('who', [], 'who');

            match ($kind) {
                'came' => $row->way === 'through' && $f['came'] === 0 && $paisa === (int) $row->paisa || throw new AdvanceException('came'),
                'given' => $row->way === 'through' && $paisa <= min($f['came'] - $f['given'], $f['here']) || throw new AdvanceException('give_more', [], 'amount'),
                'passed' => $paisa <= $f['here'] || throw new AdvanceException('pass_more', [], 'amount'),
                default => null,
            };

            if (in_array($kind, ['came', 'given'], true)) {
                AdvanceGate::assertOpen($b, (string) $row->lender_party_id);
            }

            if ($kind === 'freed') {
                self::letGo($b, $row, $data, $userId);
            } elseif (isset(SackAdvanceStep::MONEY[$kind])) {
                self::money($b, $row, $kind, $paisa, $day, (string) ($data['account_id'] ?? ''), (string) $data['form_key'], $userId, $data);
            } else {
                self::add($b, $row, $kind, $day, ['paisa' => $paisa], (string) $data['form_key'], $userId, $data);
            }

            self::settle($row);
            self::log($kind, $row, ['on' => $day]);

            return $row->refresh();
        });
    }

    /** One step was written wrongly. Its voucher is reversed; sacks that were let go are held again if they are still there. @throws AdvanceException|\Throwable */
    public static function undoStep(Business $b, SackAdvance $advance, string $stepId, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($b, $advance, $stepId, $reason, $userId) {
            $row = self::locked($b, $advance);
            $step = $row->steps()->whereKey($stepId)->first();
            $step !== null && $step->stands() && $row->stands() || throw new AdvanceException('step_gone');

            if ($step->kind === 'freed') {
                self::free($b, (string) $row->party_id, [(string) $step->cold_lot_id => (int) $step->sacks]);
            }

            // LenderKeeper marks the step when the voucher is reversed, from whatever page.
            $step->voucher_id === null ? self::mark($step, $userId) : Vouchers::reverse($step->voucher, $reason, $userId);
            self::settle($row);
            self::log('step_undone', $row, ['kind' => $step->kind, 'reason' => $reason]);
        });
    }

    /** The whole advance was written wrongly: nothing may have happened after it. The sacks are free again. @throws AdvanceException has_steps, undone|\Throwable */
    public static function undo(Business $b, SackAdvance $advance, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($b, $advance, $reason, $userId) {
            $row = self::locked($b, $advance);
            $row->stands() || throw new AdvanceException('undone');
            $steps = $row->steps()->whereNull('undone_at')->get();
            $steps->contains(fn (SackAdvanceStep $s) => ! in_array($s->kind, ['came', 'given'], true)) && throw new AdvanceException('has_steps');

            // Out before in, so that the lender's money never stands below zero.
            foreach ($steps->sortBy(fn (SackAdvanceStep $s) => $s->kind === 'given' ? 0 : 1) as $step) {
                Vouchers::reverse($step->voucher, $reason, $userId);
            }

            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undone_reason' => mb_substr($reason, 0, 250)])->save();
            self::log('undone', $row, ['reason' => $reason]);
        });
    }

    /** Does the money of this voucher still lie here for its own advance? What lies here for another one of the same lender does not count. Asked by LenderKeeper. */
    public static function stillHere(Voucher $voucher): bool
    {
        $step = SackAdvanceStep::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
        $advance = $step === null ? null : SackAdvance::query()->withoutGlobalScope('business')->with('steps')->find($step->sack_advance_id);

        return $advance === null || self::figures($advance)['here'] >= (int) $voucher->total_paisa;
    }

    /** Set back by its voucher: called by LenderKeeper. */
    public static function voucherGone(string $voucherId, ?string $userId): void
    {
        $step = SackAdvanceStep::query()->withoutGlobalScope('business')->where('voucher_id', $voucherId)->first();
        $step === null || ! $step->stands() || self::mark($step, $userId);
    }

    /** The owner deletes the account: words about farmers and names of people at the lender in the closed storages go; numbers and days stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('sack_advances')->whereIn('business_id', clone $closed)->update(['lender_ref' => null, 'note' => null, 'undone_reason' => null]);
        DB::table('sack_advance_steps')->whereIn('business_id', clone $closed)->update(['who' => null, 'note' => null]);
    }

    // ------------------------------------------------------------- reading

    /** Of this storage, or 404. */
    public static function find(Business $b, string $id): SackAdvance
    {
        Str::isUuid($id) || abort(404);

        return SackAdvance::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['lender', 'farmer', 'lots.lot', 'steps.lot', 'steps.writer', 'steps.voucher'])->find($id) ?? abort(404);
    }

    /**
     * In paisa: given to the farmer, came and here (money of this advance that
     * still lies with the storage), back (paid back in all), and the last word
     * of the lender. With loaded steps no query.
     *
     * @return array{given: int, came: int, here: int, back: int, said: ?int, said_on: ?CarbonImmutable}
     */
    public static function figures(SackAdvance $a): array
    {
        $steps = $a->steps->filter(fn (SackAdvanceStep $s) => $s->stands());
        $sum = fn (string $kind) => (int) $steps->where('kind', $kind)->sum('paisa');
        $said = $steps->where('kind', 'said')->last();

        return [
            'given' => $a->way === 'direct' ? ($a->stands() ? (int) $a->paisa : 0) : $sum('given'), 'came' => $sum('came'), 'here' => $sum('came') + $sum('paid_in') - $sum('given') - $sum('passed'),
            'back' => $sum('paid_in') + $sum('paid_direct'), 'said' => $said?->paisa, 'said_on' => $said === null ? null : CarbonImmutable::parse($said->on_day->toDateString()),
        ];
    }

    /** Lots of a farmer with what is free to stand for an advance. @return Collection<int, ColdLot> with left and free */
    public static function lotsOf(Business $b, string $partyId): Collection
    {
        $lots = ColdLots::ofFarmer($b, $partyId);
        $held = Holds::many($lots->map(fn (ColdLot $l) => (string) $l->getKey())->all());

        return $lots->each(fn (ColdLot $l) => $l->setAttribute('free', max(0, (int) $l->getAttribute('left') - ($held[(string) $l->getKey()] ?? 0))));
    }

    // --------------------------------------------------------------- steps

    /** The lots behind their locks, when so many sacks of this farmer lie there free. @param array<string, mixed> $sacks @return array<string, int> @throws AdvanceException sacks, not_free */
    private static function free(Business $b, string $farmer, array $sacks): array
    {
        $want = array_filter(array_map(intval(...), $sacks), fn (int $n) => $n > 0);
        $ids = array_values(array_filter(array_keys($want), fn ($id) => Str::isUuid($id)));
        $want !== [] && count($ids) === count($want) || throw new AdvanceException('sacks', [], 'sacks');
        $lots = ColdLot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $farmer)->whereNull('undone_at')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        $lots->count() === count($want) || throw new AdvanceException('sacks', [], 'sacks');

        foreach ($lots as $lot) {
            $free = ColdLots::left($lot) - Holds::on($lot);
            $want[(string) $lot->getKey()] <= $free || throw new AdvanceException('not_free', ['no' => Display::number($lot->slip_no), 'n' => Display::number(max(0, $free))], 'sacks');
        }

        return $want;
    }

    /** @param array<string, mixed> $data @throws AdvanceException */
    private static function letGo(Business $b, SackAdvance $row, array $data, ?string $userId): void
    {
        $held = Holds::of($row)->mapWithKeys(fn (SackAdvanceLot $l) => [(string) $l->cold_lot_id => (int) $l->getAttribute('held')])->all();
        $go = ! empty($data['all']) ? array_filter($held) : array_filter(array_map(intval(...), (array) ($data['sacks'] ?? [])), fn (int $n) => $n > 0);
        $go !== [] || throw new AdvanceException('sacks_go', [], 'sacks');

        foreach ($go as $lotId => $n) {
            $n <= ($held[$lotId] ?? 0) || throw new AdvanceException('go_more', [], 'sacks');
            self::add($b, $row, 'freed', (string) $data['on_day'], ['cold_lot_id' => $lotId, 'sacks' => $n], (string) $data['form_key'], $userId, $data);
        }
    }

    /** @param array<string, mixed> $data */
    private static function money(Business $b, SackAdvance $row, string $kind, int $paisa, string $day, string $accountId, string $formKey, ?string $userId, array $data = []): void
    {
        Str::isUuid($accountId) || throw new AdvanceException('account', [], 'account_id');
        $voucher = LenderMoney::write($b, $row, $kind, $paisa, $day, $accountId, $userId);
        self::add($b, $row, $kind, $day, ['paisa' => $paisa, 'voucher_id' => $voucher->getKey()], $formKey, $userId, $data);
    }

    /** @param array<string, mixed> $what @param array<string, mixed> $data */
    private static function add(Business $b, SackAdvance $row, string $kind, string $day, array $what, string $formKey, ?string $userId, array $data = []): void
    {
        (new SackAdvanceStep)->forceFill($what + ['business_id' => $b->getKey(), 'sack_advance_id' => $row->getKey(), 'kind' => $kind, 'on_day' => $day, 'who' => ($data['who'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null, 'form_key' => $formKey, 'created_by' => $userId])->save();
        $row->unsetRelation('steps');
    }

    private static function mark(SackAdvanceStep $step, ?string $userId): void
    {
        $step->forceFill(['undone_at' => now(), 'undone_by' => $userId])->save();
    }

    /** Done when the last word of the lender is that nothing is owed; open again when that word is taken back. */
    private static function settle(SackAdvance $row): void
    {
        $f = self::figures($row->unsetRelation('steps')->load('steps'));
        $row->forceFill(['closed_on' => $f['said'] === 0 ? $f['said_on']->toDateString() : null])->save();
    }

    private static function locked(Business $b, SackAdvance $advance): SackAdvance
    {
        Rents::farmer($b, (string) $advance->party_id);

        return SackAdvance::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereKey($advance->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $data @throws AdvanceException future, due, ahead, agreed_on */
    private static function days(array $data): void
    {
        $today = AdvanceSettings::today();
        $data['given_on'] <= $today || throw new AdvanceException('future', [], 'given_on');
        $data['agreed_on'] <= $today || throw new AdvanceException('future', [], 'agreed_on');
        $data['due_on'] >= $data['given_on'] || throw new AdvanceException('due', [], 'due_on');
        $data['due_on'] <= CarbonImmutable::parse($today)->addDays((int) AdvanceSettings::get('ahead_days'))->toDateString() || throw new AdvanceException('ahead', [], 'due_on');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, SackAdvance $row, array $meta): void
    {
        Audit::record('agri.rice_mill.advance.'.$what, $row, summary: (string) __('sack_advances.audit.'.$what, ['no' => $row->number], 'bn'), meta: $meta, business: (string) $row->business_id);
    }
}
