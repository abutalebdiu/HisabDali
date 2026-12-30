<?php

namespace App\Modules\CityBus\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\CityBus\Models\BusOwner;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Models\BusSharePart;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\CityBus\Models\BusTerms;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\VehicleCosts\Support\VehicleCostSettings;
use App\Modules\VehicleCosts\Support\VehicleMoney;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M40.03 The income of a bus shared among its owners for a time, from the
 * money of the vehicle in the ledger (VehicleMoney):
 *
 *     tickets (less what was let off), other income that was ticked
 *   - every cost booked on the bus; loss in value only when ticked
 *   + what was written later into days shared before (more or less)
 *   + a loss carried over from the last time (never above zero)
 *   - the management fee, a sum for each day the bus ran or a percent of the income
 *   = result: above zero it is shared (voucher bus_share for the others), below
 *     zero nothing is posted and it is carried to the next time
 *
 * A bus is shared forward in time: never the same day twice, and only the last
 * sharing can be undone, while no owner was paid out of it. The fee stays with
 * the business, so it is no entry. The only writer of bus_shares and
 * bus_share_parts. Added by hand (batch 26).
 */
final class Sharing
{
    /**
     * What a sharing would come to.
     *
     * @param  list<string>|null  $other  keys of other income that counts; null = as last time
     * @param  bool|null  $wear  loss in value counts; null = as last time
     * @return array{asset: Asset, from: string, to: string, terms: BusTerms, lines: list<array<string, mixed>>, income: int, cost: int, late: int, carried: int, fee: int, result: int, days_run: int, parts: list<array{party_id: ?string, name: string, bp: int, paisa: int}>, other: list<string>, wear: bool, open: list<string>, gap: ?array{0: string, 1: string}}
     *                                                                                                                                                                                                                                                                                                                                                                                                                                       lines: key, side, kind, code, name, paisa, counts, choice
     *
     * @throws BusException no_terms, terms_change, days, future, overlap, too_long
     */
    public static function work(Business $business, Asset $asset, string $from, string $to, ?array $other = null, ?bool $wear = null): array
    {
        $id = (string) $asset->getKey();
        $last = self::last($id);
        self::mustFit($asset, $from, $to, $last);
        $terms = self::terms($id, $from, $to);
        $before = $last === null ? null : (array) $last->counted;
        $other ??= array_values((array) ($before['other'] ?? []));
        $wear ??= (bool) ($before['wear'] ?? false);
        $sum = self::counted($business, $id, $from, $to, $other, $wear);
        $days = self::daysRun($id, $from, $to);
        $late = self::late($business, $id);
        $carried = min(0, (int) $last?->result_paisa);
        $fee = match ($terms->fee_kind) {
            BusTerms::DAY => $terms->fee_paisa * $days, BusTerms::PERCENT => SheetMath::part(max(0, $sum['income']), $terms->fee_bp), default => 0
        };
        $result = $sum['income'] - $sum['cost'] + $late + $carried - $fee;
        $owners = $terms->owners->values();
        $money = SheetMath::split(max(0, $result), $owners->map(fn (BusOwner $o) => $o->percent_bp)->all());

        return ['asset' => $asset, 'from' => $from, 'to' => $to, 'terms' => $terms, 'lines' => $sum['lines'], 'income' => $sum['income'], 'cost' => $sum['cost'], 'late' => $late, 'carried' => $carried, 'fee' => $fee, 'result' => $result, 'days_run' => $days,
            'parts' => $owners->map(fn (BusOwner $o, int $i) => ['party_id' => $o->party_id === null ? null : (string) $o->party_id, 'name' => $o->name(), 'bp' => $o->percent_bp, 'paisa' => $money[$i]])->all(),
            'other' => $other, 'wear' => $wear, 'open' => self::open($id, $from, $to), 'gap' => self::gap($business, $id, $from, $last)];
    }

    /**
     * Shared, with what the person saw: when the sums changed since, it is refused and shown again.
     *
     * @param  array{key: string, from: string, to: string, other: list<string>, wear: bool, seen: int, day: string}  $data  seen = the result on the page; day = of the voucher
     *
     * @throws BusException as work(), open_days, changed, day_before; and those of Vouchers and Posting
     */
    public static function write(Business $business, Asset $asset, array $data, string $userId): BusShare
    {
        return DB::transaction(function () use ($business, $asset, $data, $userId) {
            $asset = Owners::bus($business, (string) $asset->getKey());
            $again = BusShare::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', strtolower($data['key']))->first();

            if ($again !== null) {
                return $again;
            }

            $w = self::work($business, $asset, $data['from'], $data['to'], $data['other'], $data['wear']);

            match (true) {
                $w['open'] !== [] => throw BusException::share('open_days', ['days' => self::dates($w['open'])], 'to'),
                $w['result'] !== $data['seen'] => throw BusException::share('changed'),
                $data['day'] < $data['to'] => throw BusException::share('day_before', [], 'day'),
                default => null,
            };

            $share = new BusShare;
            $share->forceFill([
                'business_id' => $business->getKey(), 'asset_id' => $asset->getKey(), 'bus_terms_id' => $w['terms']->getKey(), 'from_on' => $w['from'], 'to_on' => $w['to'], 'income_paisa' => $w['income'], 'cost_paisa' => $w['cost'], 'late_paisa' => $w['late'], 'carried_paisa' => $w['carried'],
                'fee_paisa' => $w['fee'], 'result_paisa' => $w['result'], 'days_run' => $w['days_run'], 'counted' => ['other' => $w['other'], 'wear' => $w['wear']], 'detail' => $w['lines'], 'form_key' => strtolower($data['key']), 'created_by' => $userId,
            ])->save();
            $share->setRelation('asset', $asset);
            $lines = [];

            foreach ($w['parts'] as $part) {
                (new BusSharePart)->forceFill(['business_id' => $business->getKey(), 'bus_share_id' => $share->getKey(), 'party_id' => $part['party_id'], 'percent_bp' => $part['bp'], 'amount_paisa' => $part['paisa']])->save();

                if ($part['party_id'] !== null && $part['paisa'] > 0) {
                    $lines[] = ['line_kind' => 'account', 'account_id' => (string) SystemAccounts::ensure($business, BusSettings::SHARED)->getKey(), 'party_id' => $part['party_id'], 'amount_paisa' => $part['paisa'], 'description' => mb_substr($part['name'], 0, 200)];
                }
            }

            if ($lines !== []) {
                SystemAccounts::ensure($business, BusSettings::OWED);
                $voucher = Vouchers::create($business, 'bus_share', [
                    'voucher_date' => $data['day'], 'asset_id' => (string) $asset->getKey(), 'meta' => ['bus_share_id' => (string) $share->getKey()],
                    'notes' => mb_substr(Vehicles::label($asset).', '.$share->from_on->format('d-m-Y').' - '.$share->to_on->format('d-m-Y'), 0, 200),
                ], $lines, $userId);
                $share->forceFill(['voucher_id' => $voucher->getKey()])->save();
            }

            Audit::record('transport.city_bus.share.shared', $share, summary: __('bus_shares.audit.shared', ['share' => $share->auditLabel()], 'bn'), meta: ['result_paisa' => $w['result'], 'days_run' => $w['days_run']], business: $business);

            return $share;
        });
    }

    /** The last sharing is taken back, with its voucher. @throws BusException undone, not_last, paid_out */
    public static function undo(BusShare $share, string $reason, string $userId): void
    {
        DB::transaction(function () use ($share, $reason, $userId) {
            Sheets::lock((string) $share->asset_id);
            $row = BusShare::query()->withoutGlobalScope('business')->whereKey($share->getKey())->lockForUpdate()->with(['asset', 'voucher', 'parts'])->firstOrFail();
            self::mayUndo($row);

            if ($row->voucher !== null) {
                Vouchers::reverse($row->voucher, $reason, $userId); // BusKeeper marks the row
            } else {
                self::mark($row, $reason, $userId);
            }
        });
    }

    /** @throws BusException undone, not_last, paid_out */
    public static function mayUndo(BusShare $share): void
    {
        if (! $share->stands()) {
            throw BusException::share('undone', [], 'reason');
        }
        if ((string) self::last((string) $share->asset_id)?->getKey() !== (string) $share->getKey()) {
            throw BusException::share('not_last', [], 'reason');
        }

        $ids = $share->parts->pluck('party_id')->filter()->map(fn ($id) => (string) $id)->values()->all();
        BooksLock::take((string) $share->business_id);
        // Money given to one of them at this moment is waited for, as OwnerMoney::pay() does (batch 27).
        Party::query()->withoutGlobalScope('business')->where('business_id', $share->business_id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
        $owed = OwnerMoney::owed((string) $share->business_id, $ids);

        foreach ($share->parts as $part) {
            if ($part->party_id !== null && $owed[(string) $part->party_id] < $part->amount_paisa) {
                throw BusException::share('paid_out', ['name' => $part->name()], 'reason');
            }
        }
    }

    public static function mark(BusShare $share, string $reason, ?string $userId): void
    {
        $share->forceFill(['state' => BusShare::UNDONE, 'undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 500)])->save();
        Audit::record('transport.city_bus.share.undone', $share, summary: __('bus_shares.audit.undone', ['share' => $share->auditLabel()], 'bn'), meta: ['reason' => $reason], business: (string) $share->business_id);
    }

    public static function last(string $assetId): ?BusShare
    {
        return BusShare::query()->withoutGlobalScope('business')->standing()->where('asset_id', $assetId)->orderByDesc('to_on')->first();
    }

    /** The time to offer: from the day after the last one (or the first sheet, or the first terms) to the end of that month, or today. @return array{0: string, 1: string} */
    public static function next(string $assetId): array
    {
        $today = BusSettings::today();
        $last = Owners::lastShared($assetId);
        $first = $last !== null ? CarbonImmutable::parse($last)->addDay()->toDateString()
            : max(substr((string) BusTerms::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->min('from_on'), 0, 10) ?: '2000-01-01', substr((string) (BusSheet::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->min('day') ?? CarbonImmutable::parse($today)->startOfMonth()->toDateString()), 0, 10));
        $first = min($first, $today);
        // New terms inside that month end the time before them.
        $change = BusTerms::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->where('from_on', '>', $first)->min('from_on');
        $ends = array_filter([CarbonImmutable::parse($first)->endOfMonth()->toDateString(), $today, $change === null ? null : CarbonImmutable::parse($change)->subDay()->toDateString()]);

        return [$first, max($first, min($ends))];
    }

    /** @param list<string> $days */
    public static function dates(array $days): string
    {
        $shown = array_map(fn (string $d) => Display::date(CarbonImmutable::parse($d)), array_slice($days, 0, 5));

        return implode(', ', $shown).(count($days) > 5 ? ' …' : '');
    }

    // ------------------------------------------------------------------ sums

    /** @throws BusException days, future, too_long, overlap */
    private static function mustFit(Asset $asset, string $from, string $to, ?BusShare $last): void
    {
        match (true) {
            $from > $to => throw BusException::share('days', [], 'to'),
            $to > BusSettings::today() => throw BusException::share('future', [], 'to'),
            CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > (int) BusSettings::get('share_days_max') => throw BusException::share('too_long', [], 'to'),
            $last !== null && $from <= $last->to_on->toDateString() => throw BusException::share('overlap', ['day' => Display::date($last->to_on)], 'from'),
            default => null,
        };
    }

    /** The one row of terms that counts on all these days. @throws BusException no_terms, terms_change */
    private static function terms(string $assetId, string $from, string $to): BusTerms
    {
        $terms = Owners::on($assetId, $to) ?? throw BusException::share('no_terms', [], 'from');

        if ($terms->from_on->toDateString() > $from) {
            $before = BusTerms::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->where('from_on', '<=', $from)->exists();
            throw BusException::share($before ? 'terms_change' : 'terms_start', ['day' => Display::date($terms->from_on)], $before ? 'to' : 'from');
        }

        return $terms;
    }

    /**
     * @param  list<string>  $other
     * @return array{income: int, cost: int, lines: list<array<string, mixed>>}
     */
    private static function counted(Business $business, string $assetId, string $from, string $to, array $other, bool $wear): array
    {
        $out = ['income' => 0, 'cost' => 0, 'lines' => []];

        foreach (VehicleMoney::of($business, [$assetId], $from, $to)[$assetId]['by'] as $line) {
            $key = $line['kind'].'|'.$line['code'];
            // Tickets always count, other income when it is ticked; a loss in value is no money and counts only when ticked.
            $choice = $line['side'] === 'income' ? $line['kind'] !== VehicleCostSettings::TICKET : $line['kind'] === VehicleCostSettings::WEAR;
            $counts = ! $choice || ($line['side'] === 'income' ? in_array($key, $other, true) : $wear);
            $out['lines'][] = ['key' => $key, 'choice' => $choice, 'counts' => $counts] + $line;
            $counts && $out[$line['side']] += $line['paisa'];
        }

        return $out;
    }

    /** What came into days shared before since they were shared, and was not taken into account yet. */
    private static function late(Business $business, string $assetId): int
    {
        $runs = [];

        // Times that follow each other and counted the same lines are looked up as one.
        foreach (BusShare::query()->withoutGlobalScope('business')->standing()->where('asset_id', $assetId)->orderBy('from_on')->get() as $s) {
            $other = array_values((array) ($s->counted['other'] ?? []));
            sort($other);
            $wear = (bool) ($s->counted['wear'] ?? false);
            $had = $s->income_paisa - $s->cost_paisa + $s->late_paisa;
            $i = array_key_last($runs);

            if ($i !== null && $runs[$i]['other'] === $other && $runs[$i]['wear'] === $wear && $runs[$i]['next'] === $s->from_on->toDateString()) {
                $runs[$i]['had'] += $had;
            } else {
                $runs[$i = count($runs)] = ['from' => $s->from_on->toDateString(), 'other' => $other, 'wear' => $wear, 'had' => $had];
            }

            $runs[$i] = ['to' => $s->to_on->toDateString(), 'next' => CarbonImmutable::parse($s->to_on->toDateString())->addDay()->toDateString()] + $runs[$i];
        }

        $late = 0;

        foreach ($runs as $r) {
            $now = self::counted($business, $assetId, $r['from'], $r['to'], $r['other'], $r['wear']);
            $late += $now['income'] - $now['cost'] - $r['had'];
        }

        return $late;
    }

    private static function daysRun(string $assetId, string $from, string $to): int
    {
        return BusSheet::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->where('state', BusSheet::CLOSED)->whereBetween('day', [$from, $to])->distinct()->count('day');
    }

    /** Days whose sheet is still a draft. @return list<string> */
    private static function open(string $assetId, string $from, string $to): array
    {
        return BusSheet::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->where('state', BusSheet::DRAFT)->whereBetween('day', [$from, $to])->orderBy('day')->get(['day'])->map(fn (BusSheet $s) => $s->day->toDateString())->unique()->values()->all();
    }

    /** Days between the last sharing and this one with money on the bus: nobody gets it. @return ?array{0: string, 1: string} */
    private static function gap(Business $business, string $assetId, string $from, ?BusShare $last): ?array
    {
        if ($last === null) {
            return null;
        }

        $start = CarbonImmutable::parse($last->to_on->toDateString())->addDay()->toDateString();
        $end = CarbonImmutable::parse($from)->subDay()->toDateString();

        return $start <= $end && VehicleMoney::of($business, [$assetId], $start, $end)[$assetId]['by'] !== [] ? [$start, $end] : null;
    }
}
