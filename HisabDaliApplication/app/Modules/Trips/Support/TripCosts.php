<?php

namespace App\Modules\Trips\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Trips\Models\Trip;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M39.04 What a trip costs on the road. One form is one expense voucher
 * (CategoryVouchers) with the trip and the vehicle on it and a line for each
 * cost, so it is in every report of expenses too. Paid now, or owed to
 * somebody (a pump, an agency). Costs paid out of the driver's road money
 * are written by RoadMoney. Added by hand (batch 24).
 */
final class TripCosts
{
    /**
     * @param  array<string, array{amount: int, note: ?string}>  $costs  by TripSettings::COSTS, in paisa
     * @param  array{day: string, account_id: ?string, party?: array<string, mixed>, key: string}  $data  without an account it is owed to the party
     *
     * @throws TripException state, too_late, no_costs
     */
    public static function write(Trip $trip, array $costs, array $data, string $userId): Voucher
    {
        if (! Str::isUuid($data['key'])) {
            throw new TripException('form');
        }

        return DB::transaction(function () use ($trip, $costs, $data, $userId) {
            $row = Trips::in($trip, Trip::PLANNED, Trip::ACTIVE, Trip::COMPLETED);
            $until = self::until($row);

            if ($until !== null && TripSettings::today() > $until) {
                throw new TripException('too_late', ['days' => Display::number((int) TripSettings::get('cost_days'))], 'costs');
            }

            $business = Business::query()->findOrFail($row->business_id);
            $lines = self::lines($business, $costs);

            if ($lines === []) {
                throw new TripException('no_costs', [], 'costs');
            }

            $sum = array_sum(array_column($lines, 'amount_paisa'));
            $owed = blank($data['account_id'] ?? null);

            return CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $data['day'], 'operation_id' => (string) $row->getKey(), 'asset_id' => (string) $row->asset_id, 'notes' => $row->operation->code,
                'party_id' => $owed ? (string) TripPeople::find($business, (array) ($data['party'] ?? []), 'supplier', 'cost_party_id')->getKey() : null,
                'lines' => $lines, 'payments' => $owed ? [] : [['account_id' => $data['account_id'], 'amount_paisa' => $sum]], 'client_uuid' => strtolower($data['key']),
            ], $userId);
        });
    }

    /** Voucher lines of what was filled in. @param array<string, array{amount: int, note: ?string}> $costs @return list<array{account_id: string, amount_paisa: int, description: string}> */
    public static function lines(Business $business, array $costs): array
    {
        $heads = TripSettings::heads($business);
        $lines = [];

        foreach (TripSettings::COSTS as $cost) {
            $amount = (int) ($costs[$cost]['amount'] ?? 0);

            if ($amount <= 0) {
                continue;
            }

            $head = $heads[$cost] ?? throw new TripException('no_heading', [], 'costs');
            $note = trim((string) ($costs[$cost]['note'] ?? ''));
            $lines[] = ['account_id' => (string) $head->getKey(), 'amount_paisa' => $amount, 'description' => mb_substr(__('trips.costs.'.$cost, [], 'bn').($note === '' ? '' : ': '.$note), 0, 200)];
        }

        return $lines;
    }

    /** The last day a cost can be written, or null while the trip is not over. */
    public static function until(Trip $trip): ?string
    {
        return $trip->state === Trip::COMPLETED && $trip->to_on !== null ? CarbonImmutable::parse($trip->to_on->toDateString())->addDays((int) TripSettings::get('cost_days'))->toDateString() : null;
    }

    /**
     * Every line of cost that names the trip, whoever wrote it and from which page, by day.
     *
     * @return Collection<int, object{voucher_id: string, number: string, type: string, status: string, day: string, heading_bn: string, heading_en: string, description: ?string, amount: int, party: ?string}>
     */
    public static function of(Trip $trip): Collection
    {
        return DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('parties as p', 'p.id', '=', 'v.party_id')
            ->where('v.business_id', $trip->business_id)->where('l.line_kind', 'account')->where('a.account_type', 'expense')
            ->where(fn ($q) => $q->where('l.operation_id', $trip->getKey())->orWhere(fn ($h) => $h->whereNull('l.operation_id')->where('v.operation_id', $trip->getKey())))
            ->orderBy('v.voucher_date')->orderBy('v.created_at')->orderBy('l.line_no')
            ->get(['v.id as voucher_id', 'v.number', 'v.voucher_type as type', 'v.status', 'v.voucher_date as day', 'a.name_bn as heading_bn', 'a.name_en as heading_en', 'l.description', 'l.amount_paisa as amount', 'p.name as party'])
            ->map(function (object $r) {
                $r->amount = (int) $r->amount;
                $r->day = substr((string) $r->day, 0, 10);

                return $r;
            });
    }
}
