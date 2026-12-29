<?php

namespace App\Modules\BrickDadons\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BrickDadons\Models\BrickSettling;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\HomeLending\Support\Lending;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Loans\Support\Loans;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Pays;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M72.03 Settling with one person, at the end of a season or in between: the
 * only writer of brick_settlings and of the voucher brick_dadon_off.
 *
 *   taken off   what he earned pays back what he was given ahead: never more than he is owed, never more than is left of it
 *   paid        the rest of what is owed, or a part of it (WorkWages\Pays), or nothing: then it stays owed
 *   the rest of the money ahead   stays his loan | comes back in cash (Loans) | is let off (HomeLending\Lending, 5974)
 *
 * All of it in one transaction, once for a form; undone as a whole, or paper
 * by paper from the pages of the books (DadonKeeper). Locks: the wages of the
 * trade, the business, then the loans by id. Added by hand (batch 42).
 */
final class Settling
{
    public const STAY = 'stay';

    public const BACK = 'back';

    public const LET_OFF = 'let_off';

    public const RESTS = [self::STAY, self::BACK, self::LET_OFF];

    /**
     * What the form shows before anything is written.
     *
     * @return array{contract: bool, wages: array<string, mixed>, loans: Collection<int, array<string, mixed>>, left: int, given: int, propose: int, seen: string}
     */
    public static function plan(Business $business, string $partyId, BrickSeason $season, bool $lock = false): array
    {
        $partyId = strtolower($partyId);
        $rows = DadonBook::rows($business, null, $partyId, $lock);
        $wages = DadonBook::wages($business, $partyId, $season);
        $total = DadonBook::total($rows);

        // Where he is owed: a sardar who was one of the staff before may still have his wages on 2020.
        $contract = People::isContract($business, Trades::BRICK, $partyId) || ($wages['owed'] === 0 && Sardars::is($business, $partyId));

        return ['contract' => $contract, 'wages' => $wages, 'loans' => $rows, 'open' => $rows->where('left', '>', 0)->values(), 'total' => $total, 'left' => $total['left'], 'propose' => max(0, min($wages['owed'], $total['left'])), 'seen' => $wages['owed'].':'.$total['left']];
    }

    /**
     * @param  array{form_key: string, day: string, seen: string, off_paisa: int, pay_paisa: int, account_id?: ?string, rest: string, back_paisa?: int, back_account_id?: ?string, sure?: bool, words?: ?string}  $data
     *
     * @throws DadonException moved, off_owed, off_left, pay_more, account, back_more, sure, let_words, nothing, before_loan, loans_many|\App\Modules\WorkWages\Support\WageException|\App\Modules\Loans\Support\LoanException|\App\Modules\HomeSavings\Support\HomeException|\App\Modules\Vouchers\Support\VoucherException
     */
    public static function save(Business $business, Party $party, BrickSeason $season, array $data, string $userId): BrickSettling
    {
        return WageBook::locked($business, Trades::BRICK, function () use ($business, $party, $season, $data, $userId) {
            Sardars::lock($business);
            $again = self::query($business)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $partyId = (string) $party->getKey();
            $plan = self::plan($business, $partyId, $season, true);
            $plan['seen'] === $data['seen'] || throw new DadonException('moved');
            [$owed, $left, $off, $pay] = [max(0, $plan['wages']['owed']), $plan['left'], $data['off_paisa'], $data['pay_paisa']];
            $off <= $owed || throw new DadonException('off_owed', ['sum' => Money::show($owed)], 'off');
            $off <= $left || throw new DadonException('off_left', ['sum' => Money::show($left)], 'off');
            $pay <= $owed - $off || throw new DadonException('pay_more', ['sum' => Money::show($owed - $off)], 'pay');
            $pay === 0 || filled($data['account_id'] ?? null) || throw new DadonException('account', [], 'account_id');
            $over = $left - $off;
            [$back, $let] = [$data['rest'] === self::BACK ? (int) ($data['back_paisa'] ?? 0) : 0, $data['rest'] === self::LET_OFF ? $over : 0];
            $back <= $over || throw new DadonException('back_more', ['sum' => Money::show($over)], 'back');
            $data['rest'] === self::BACK && $back === 0 && throw new DadonException('back_sum', [], 'back');
            $back === 0 || filled($data['back_account_id'] ?? null) || throw new DadonException('account', [], 'back_account_id');

            if ($let > 0) {
                ($data['sure'] ?? false) || throw new DadonException('sure', [], 'sure');
                mb_strlen(trim((string) ($data['words'] ?? ''))) >= 3 || throw new DadonException('let_words', [], 'words');
            }

            $off + $pay + $back + $let > 0 || throw new DadonException('nothing');
            $plan['open']->count() <= (int) DadonSettings::get('loans_max') || throw new DadonException('loans_many', ['n' => Display::number((int) DadonSettings::get('loans_max'))], 'off');
            $papers = [];

            if ($off > 0) {
                $papers[] = ['kind' => 'off', 'voucher' => (string) self::takeOff($business, $partyId, $plan, $off, $data['day'], $userId)->getKey()];
            }

            if ($pay > 0) {
                foreach (Pays::pay($business, Trades::BRICK, [$partyId => $pay], ['account_id' => $data['account_id'], 'day' => $data['day'], 'key' => $data['form_key'], 'ahead' => false, 'note' => null] + ($plan['contract'] ? ['contract' => true] : []), $userId) as $payment) {
                    $papers[] = ['kind' => 'pay', 'voucher' => (string) $payment->voucher_id];
                }
            }

            // What is left of each after the taking off, the oldest first.
            foreach (self::spread($plan['open'], $off, $back + $let) as [$row, $part]) {
                self::notBefore($row, $data['day']);
                $papers[] = $back > 0
                    ? ['kind' => 'back', 'voucher' => (string) Loans::record($row['dadon']->loan, 'back', ['voucher_date' => $data['day'], 'principal_paisa' => $part, 'account_id' => $data['back_account_id']], $userId)->getKey()]
                    : ['kind' => 'let', 'voucher' => (string) Lending::letOff($row['dadon']->loan, ['amount_paisa' => $part, 'day' => $data['day'], 'sure' => true], $userId)->getKey()];
            }

            $w = $plan['wages'];
            $settling = new BrickSettling;
            $settling->forceFill([
                'business_id' => $business->getKey(), 'operation_id' => $season->operation_id, 'party_id' => $partyId, 'contract' => $plan['contract'], 'day' => $data['day'],
                'figures' => ['before' => $w['before'], 'earned' => $w['earned'], 'got' => $w['got'], 'off_before' => $w['off'], 'elsewhere' => $w['elsewhere'], 'owed' => $w['owed'], 'off' => $off, 'pay' => $pay, 'owed_left' => $owed - $off - $pay,
                    'given' => $plan['total']['given'], 'gone' => $plan['total']['given'] - $left, 'left' => $left, 'back' => $back, 'let' => $let, 'left_after' => $left - $off - $back - $let],
                'papers' => $papers, 'words' => $data['words'] ?? null, 'form_key' => $data['form_key'], 'created_by' => $userId,
            ])->save();
            Audit::record('commerce.brick.dadon.settled', $settling->setRelation('party', $party), summary: __('brick_dadons.audit.settled', ['season' => $season->name], 'bn'), meta: ['papers' => array_column($papers, 'kind')], business: $business);

            return $settling;
        });
    }

    /** All its papers that still stand are taken back, the last one first. @throws DadonException undone|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(BrickSettling $given, string $reason, string $userId): void
    {
        $business = Business::query()->findOrFail($given->business_id);
        WageBook::locked($business, Trades::BRICK, function () use ($business, $given, $reason, $userId) {
            Sardars::lock($business);
            $row = self::query($business)->with(['party', 'season'])->lockForUpdate()->findOrFail($given->getKey());
            $row->undone_at === null || throw new DadonException('undone', [], 'reason');
            DadonBook::rows($business, null, (string) $row->party_id, true);

            foreach ($row->vouchers()->filter(fn (Voucher $v) => $v->isPosted())->reverse() as $voucher) {
                Vouchers::reverse($voucher, $reason, $userId);
            }

            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId])->save();
            Audit::record('commerce.brick.dadon.settling_undone', $row, summary: __('brick_dadons.audit.settling_undone', ['season' => $row->season?->name], 'bn'), meta: ['reason' => $reason], business: $business);
        });
    }

    /** @return Builder<BrickSettling> */
    public static function query(Business $business): Builder
    {
        return BrickSettling::query()->withoutGlobalScope('business')->where('brick_settlings.business_id', $business->getKey());
    }

    /** The voucher: what he is owed less, his loans less. @param array<string, mixed> $plan */
    private static function takeOff(Business $business, string $partyId, array $plan, int $paisa, string $day, string $userId): Voucher
    {
        $lent = (string) SystemAccounts::ensure($business, DadonOffType::LENT)->getKey();
        $lines = [['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, $plan['contract'] ? WageBook::OWED_CONTRACT : WageBook::OWED)->getKey(), 'side' => 'debit', 'amount_paisa' => $paisa]];
        $operations = [];

        foreach (self::spread($plan['open'], 0, $paisa) as [$row, $part]) {
            self::notBefore($row, $day);
            $operations[] = (string) $row['dadon']->loan->operation_id;
            $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $lent, 'side' => 'credit', 'amount_paisa' => $part, 'party_id' => $partyId, 'operation_id' => end($operations)];
        }

        $voucher = Vouchers::create($business, 'brick_dadon_off', ['voucher_date' => $day, 'party_id' => $partyId, 'meta' => array_filter(['contract' => $plan['contract']])], $lines, $userId);
        array_walk($operations, fn (string $op) => Loans::refreshForOperation($op));

        return $voucher;
    }

    /** $paisa over the loans, the oldest first, after $skip is gone from them. @param Collection<int, array<string, mixed>> $rows @return list<array{0: array<string, mixed>, 1: int}> */
    private static function spread(Collection $rows, int $skip, int $paisa): array
    {
        $out = [];

        foreach ($rows as $row) {
            $gone = min($skip, $row['left']);
            $skip -= $gone;
            $part = min($paisa, $row['left'] - $gone);
            $paisa -= $part;
            $part > 0 && $out[] = [$row, $part];
        }

        return $out;
    }

    /** @param array<string, mixed> $row @throws DadonException before_loan */
    private static function notBefore(array $row, string $day): void
    {
        $day >= $row['dadon']->loan->started_on->toDateString() || throw new DadonException('before_loan', ['date' => Display::date($row['dadon']->loan->started_on)], 'day');
    }
}
