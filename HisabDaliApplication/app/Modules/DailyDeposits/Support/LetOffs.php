<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M38.04 A due taken away without money: let off (ছাড়, income goes down on
 * 4960) or given up (আদায়-অযোগ্য, an expense on 5950). Either for the due
 * of one day, whose vehicle is known, or for old arrears. Never more than is
 * owed now, always with a reason, once for one opened form, and taken back
 * with a reason. Neither is ever a deposit.
 *
 * Who is not the owner lets off within the limits of the business: so much
 * at a time, so much for one driver in 30 days. A write-off has no limit;
 * its right is given by the owner only.
 *
 * The only writer of daily_let_offs. Locks as Deposits does: the row of the
 * business first. Added by hand (batch 22).
 */
final class LetOffs
{
    /**
     * @param  array{kind: string, amount: int, day: string, reason: string, late_reason?: ?string, row?: ?string, asset_id?: ?string, key: string}  $data  row = a day of the driver, null = old arrears
     * @param  bool  $free  the owner: no limit
     *
     * @throws DailyException|VoucherException|PostingException
     */
    public static function give(Business $business, Party $party, array $data, ?string $userId, bool $free): DailyLetOff
    {
        $kind = $data['kind'];
        $reason = trim($data['reason']);

        if (! in_array($kind, DailyLetOff::KINDS, true) || ! Str::isUuid($data['key'])) {
            throw new DailyException('form', [], 'let_amount');
        }

        if ($data['amount'] <= 0) {
            throw new DailyException('amount', [], 'let_amount');
        }

        if (mb_strlen($reason) < (int) DailySettings::get('reason_min')) {
            throw new DailyException('let_reason', [], 'why');
        }

        return DB::transaction(function () use ($business, $party, $data, $kind, $reason, $userId, $free) {
            $business = DayBook::lock($business);
            $id = (string) $business->getKey();
            $before = DailyLetOff::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', strtolower($data['key']))->first();

            if ($before !== null) {
                return $before;
            }

            DailySettings::mustBeOpen($business, $data['day']);
            $late = Backdated::mark($business, $data['day'], $data['late_reason'] ?? null);
            $row = empty($data['row']) ? null : self::row($id, (string) $party->getKey(), $data['row']);
            self::notMore($id, $party, $row, $data['amount'], $data['day']);

            if ($kind === DailyLetOff::WAIVER && ! $free) {
                self::withinLimits($business, (string) $party->getKey(), $row, $data['amount']);
            }

            $asset = $row !== null ? (string) $row->asset_id : self::vehicle($id, (string) $party->getKey(), $data['asset_id'] ?? null);
            $code = $kind === DailyLetOff::WAIVER ? DailySettings::WAIVER_ACCOUNT : DailySettings::WRITE_OFF_ACCOUNT;

            $voucher = Vouchers::create($business, 'daily_'.$kind, [
                'voucher_date' => $data['day'], 'party_id' => (string) $party->getKey(), 'asset_id' => $asset,
                'notes' => mb_substr($party->name.($row === null ? '' : ', '.Roster::label($row->asset).', '.$row->day->format('d-m-Y')).': '.$reason, 0, 200),
                'meta' => array_filter(['daily_day_id' => $row === null ? null : (string) $row->getKey(), 'shift' => $row?->shift]),
            ], [['line_kind' => 'account', 'account_id' => (string) SystemAccounts::ensure($business, $code)->getKey(), 'amount_paisa' => $data['amount']]], $userId);

            $let = new DailyLetOff;
            $let->forceFill(['business_id' => $id, 'day' => $data['day'], 'party_id' => $party->getKey(), 'daily_deposit_day_id' => $row?->getKey(), 'asset_id' => $asset, 'kind' => $kind, 'amount_paisa' => $data['amount'],
                'reason' => mb_substr($reason, 0, 200), 'voucher_id' => $voucher->getKey(), 'form_key' => strtolower($data['key']), 'created_by' => $userId] + $late)->save();
            $late['late_days'] > 0 && Backdated::log($business, $let, 'daily_'.$kind, 'written', $data['day'], $late['late_reason']);

            return $let->setRelation('voucher', $voucher)->setRelation('party', $party);
        });
    }

    /** Taken back: the driver owes it again. @throws DailyException|VoucherException|PostingException */
    public static function reverse(Business $business, DailyLetOff $let, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($business, $let, $reason, $userId) {
            DayBook::lock($business);
            $voucher = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($let->voucher_id);

            if (! $voucher->isPosted()) {
                throw new DailyException('let_reversed', [], 'reason');
            }

            Vouchers::reverse($voucher, $reason, $userId);
        });
    }

    /** Given up and not taken back. @param list<string> $partyIds @return array<string, int> party id => paisa, only who has some */
    public static function writtenOff(string $businessId, array $partyIds): array
    {
        return $partyIds === [] ? [] : DailyLetOff::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('party_id', $partyIds)->where('kind', DailyLetOff::WRITE_OFF)->live()
            ->groupBy('party_id')->selectRaw('party_id, SUM(amount_paisa) AS paisa')->pluck('paisa', 'party_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * What a member may let one driver off: at a time, in 30 days, and how much of that is gone. In paisa.
     *
     * @return array{once: int, month: int, used: int}
     */
    public static function limits(Business $business, string $partyId, ?DailyDay $row = null): array
    {
        $set = DailySettings::of($business);
        $id = (string) $business->getKey();
        $due = $row?->due() ?: self::usualDue($id, $partyId);
        $from = CarbonImmutable::parse(DailySettings::today(), 'Asia/Dhaka')->subDays((int) DailySettings::get('waiver_days') - 1)->utc();

        return ['once' => (int) ($set['waiver_max'] ?? $due), 'month' => (int) ($set['waiver_month_max'] ?? $due * (int) DailySettings::get('waiver_month_dues')),
            // By the moment it was written, so another date does not make room.
            'used' => (int) DailyLetOff::query()->withoutGlobalScope('business')->where('business_id', $id)->where('party_id', $partyId)->where('kind', DailyLetOff::WAIVER)->where('created_at', '>=', $from)->live()->sum('amount_paisa')];
    }

    // ------------------------------------------------------------------ rules

    private static function row(string $businessId, string $partyId, string $rowId): DailyDay
    {
        $row = Str::isUuid($rowId) ? DailyDay::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->where('state', '!=', DailyDay::DROPPED)->whereKey($rowId)->with(['asset', 'dueVoucher'])->lockForUpdate()->first() : null;

        return $row ?? throw new DailyException('let_row', [], 'for');
    }

    /** Never more than is owed: of that day, now, and on the day it is written for. */
    private static function notMore(string $businessId, Party $party, ?DailyDay $row, int $amount, string $day): void
    {
        $partyId = (string) $party->getKey();
        $owed = DriverMoney::due($businessId, $partyId);

        if ($row !== null) {
            if ($row->day->toDateString() > $day) {
                throw new DailyException('let_before', ['day' => Display::date($row->day)], 'let_day');
            }

            $owed = min($owed, (int) collect(Arrears::of($businessId, [$partyId])[$partyId] ?? [])->where('row', (string) $row->getKey())->sum('left'));
        }

        if ($day < DailySettings::today()) {
            $owed = min($owed, DriverMoney::before($businessId, [$partyId], CarbonImmutable::parse($day)->addDay()->toDateString())[$partyId]);
        }

        if ($owed <= 0) {
            throw new DailyException('let_nothing', ['name' => $party->name], 'let_amount');
        }

        if ($amount > $owed) {
            throw new DailyException('let_more', ['name' => $party->name, 'amount' => Money::show($owed)], 'let_amount');
        }
    }

    private static function withinLimits(Business $business, string $partyId, ?DailyDay $row, int $amount): void
    {
        ['once' => $once, 'month' => $month, 'used' => $used] = self::limits($business, $partyId, $row);

        if ($amount > $once) {
            throw new DailyException('let_once', ['amount' => Money::show($once)], 'let_amount');
        }

        if ($used + $amount > $month) {
            throw new DailyException('let_month', ['days' => Display::number((int) DailySettings::get('waiver_days')), 'amount' => Money::show($month), 'left' => Money::show(max(0, $month - $used))], 'let_amount');
        }
    }

    /** The due of the last day on which he had one. */
    private static function usualDue(string $businessId, string $partyId): int
    {
        return (int) DB::table('daily_deposit_days as d')->join('vouchers as v', 'v.id', '=', 'd.due_voucher_id')->where('d.business_id', $businessId)->where('d.party_id', $partyId)->where('v.status', Voucher::POSTED)->orderByDesc('d.day')->value('v.total_paisa');
    }

    /** A vehicle he has driven, or none. */
    private static function vehicle(string $businessId, string $partyId, ?string $assetId): ?string
    {
        if (blank($assetId)) {
            return null;
        }

        return Str::isUuid($assetId) && DailyDay::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->where('asset_id', $assetId)->exists() ? $assetId : throw new DailyException('let_vehicle', [], 'vehicle');
    }
}
