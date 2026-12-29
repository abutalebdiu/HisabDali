<?php

namespace App\Modules\BrickDadons\Support;

use App\Models\Business;
use App\Modules\BrickDadons\Models\BrickDadon;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Loans\Support\Loans;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Trades;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M72.03 The only writer of brick_dadons: money given ahead to a sardar, or
 * to one of the staff while HR is on. Each time is one loan of M13.05 (Dr
 * 1120 the person / Cr cash), never a cost and never a wage; it bears no
 * interest and has no day on which it costs more (Loans refuses it). [Legal
 * side to be confirmed with a lawyer.]
 *
 *     Dadons::openOf($season)    how many people and how much are not settled of what was given for a season
 *
 * Added by hand (batch 42).
 */
final class Dadons
{
    /** The mark on the loan (loans.kept_by). */
    public const MARK = 'brick';

    /**
     * @param  array{form_key: string, operation_id: string, party_id: string, day: string, paisa: int, account_id: string, words?: ?string}  $data
     * @param  bool  $late  also for a season that is over (rows of a demo; no page asks for it)
     *
     * @throws DadonException season, person, not_here|\App\Modules\WorkWages\Support\WageException hr_off|\App\Modules\Loans\Support\LoanException|\App\Modules\Vouchers\Support\VoucherException
     */
    public static function give(Business $business, array $data, string $userId, bool $late = false): BrickDadon
    {
        return DB::transaction(function () use ($business, $data, $userId, $late) {
            Sardars::lock($business);
            $again = self::query($business)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $season = Seasons::ofOperation($business, $data['operation_id']);
            $season !== null && ($season->isOpen() || $late) || throw new DadonException('season', [], 'operation_id');
            $partyId = strtolower($data['party_id']);
            $sardar = Sardars::find($business, $partyId);

            if ($sardar !== null) {
                $sardar->is_active || throw new DadonException('not_here', ['name' => $sardar->party?->name], 'party_id');
            } else {
                // A worker is there only with HR.
                People::pick($business, Trades::BRICK, $partyId, 'party_id');
            }

            $loan = Loans::create($business, [
                'loan_kind' => 'lending', 'party_id' => $partyId, 'started_on' => $data['day'], 'amount_paisa' => $data['paisa'], 'account_id' => $data['account_id'],
                'name' => __('brick_dadons.loan_name', ['season' => $season->name], 'bn'), 'notes' => $data['words'] ?? null, 'kept_by' => self::MARK,
            ], $userId);
            $row = new BrickDadon;
            $row->forceFill(['business_id' => $business->getKey(), 'loan_id' => $loan->getKey(), 'operation_id' => $season->operation_id, 'party_id' => $partyId, 'contract' => $sardar !== null, 'form_key' => $data['form_key'], 'created_by' => $userId])->save();
            Audit::record('commerce.brick.dadon.given', $row->setRelation('loan', $loan)->load('party'), summary: __('brick_dadons.audit.given', ['code' => $loan->code, 'season' => $season->name, 'day' => Display::date($loan->started_on)], 'bn'), business: $business);

            return $row;
        });
    }

    /** Written by mistake: the money is back where it was. Only while nothing was taken off or given back. @throws DadonException undone|\App\Modules\Loans\Support\LoanException */
    public static function undo(BrickDadon $given, string $reason, string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            Sardars::lock((string) $given->business_id);
            $row = BrickDadon::query()->withoutGlobalScope('business')->with(['loan.firstVoucher', 'party'])->findOrFail($given->getKey());
            $row->stands() || throw new DadonException('undone', [], 'reason');
            Loans::reverse($row->loan, $row->loan->firstVoucher, $reason, $userId);
            Audit::record('commerce.brick.dadon.undone', $row, summary: __('brick_dadons.audit.undone', ['code' => $row->loan->code], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }

    /** Not settled yet of what was given for this season. @return array{people: int, paisa: int} */
    public static function openOf(BrickSeason $season): array
    {
        $left = DadonBook::rows(Business::query()->findOrFail($season->business_id), (string) $season->operation_id)->where('left', '>', 0);

        return ['people' => $left->map(fn (array $r) => (string) $r['dadon']->party_id)->unique()->count(), 'paisa' => (int) $left->sum('left')];
    }

    /** Who can be given money ahead now: sardars, and the staff while HR is on. @return array{sardars: array<string, string>, staff: array<string, string>} party id => name */
    public static function options(Business $business): array
    {
        $sardars = Sardars::options($business);

        return ['sardars' => $sardars, 'staff' => array_diff_key(People::options($business, Trades::BRICK), $sardars)];
    }

    /** @return Builder<BrickDadon> */
    public static function query(Business $business): Builder
    {
        return BrickDadon::query()->withoutGlobalScope('business')->where('brick_dadons.business_id', $business->getKey());
    }
}
