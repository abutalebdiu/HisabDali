<?php

namespace App\Modules\CompanyDues\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CompanyDues\Models\CompanyBonus;
use App\Modules\CompanyDues\Models\CompanyTarget;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\Items\Models\Item;
use App\Modules\LivestockBooks\Support\Facts;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M60.03 The only writer of company_targets, and how far one is reached:
 * goods bought from the company in these days less goods given back in these
 * days, read from the vouchers each time. In money it is the price of the
 * goods after discount, without carriage and VAT; in kilos and bags it goes
 * through the units of the item, and what has no kilos or bags is named and
 * not guessed. Added by hand (batch 36).
 */
final class Targets
{
    /** The next target to look at of each company first: running, then to come, then the past. @return Collection<int, CompanyTarget> */
    public static function of(Business $b, string $partyId): Collection
    {
        $today = CompanySettings::today();

        return CompanyTarget::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $partyId)->orderByDesc('to_on')->orderByDesc('from_on')->get()
            ->sortBy(fn (CompanyTarget $t) => $t->to_on->toDateString() < $today ? 2 : ($t->from_on->toDateString() > $today ? 1 : 0))->values();
    }

    /** Targets of a day, for the list of companies. @return Collection<int, CompanyTarget> */
    public static function running(Business $b): Collection
    {
        $today = CompanySettings::today();

        return CompanyTarget::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('from_on', '<=', $today)->where('to_on', '>=', $today)->orderBy('to_on')->orderBy('created_at')->get();
    }

    public static function find(Business $b, string $partyId, string $id): CompanyTarget
    {
        Str::isUuid($id) || abort(404);

        return CompanyTarget::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $partyId)->with('party')->find($id) ?? abort(404);
    }

    /**
     * How far each target is reached, in a few queries.
     *
     * reached and left in the measure of the target (paisa, or thousandths);
     * percent whole, rounded down; days = days left with today, 0 when over;
     * a_day = still to buy a day; money = goods of these days in paisa; maybe
     * = what the reward would come to for what was bought so far, or null;
     * uncounted = goods without kilos or bags: name => amount in base units.
     *
     * @param  Collection<int, CompanyTarget>  $targets
     * @return array<string, array{reached: int, left: int, percent: int, days: int, a_day: int, state: string, money: int, maybe: ?int, uncounted: array<string, array{item: Item, qty: string}>}>
     */
    public static function figures(Business $b, Collection $targets): array
    {
        if ($targets->isEmpty()) {
            return [];
        }

        $rows = VoucherLine::withoutGlobalScope('business')->join('vouchers as v', 'v.id', '=', 'voucher_lines.voucher_id')->where('v.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', ['purchase', 'purchase_return'])
            ->whereIn('v.party_id', $targets->pluck('party_id')->unique()->all())->whereBetween('v.voucher_date', [$targets->min('from_on')->toDateString(), $targets->max('to_on')->toDateString()])->where('voucher_lines.line_kind', VoucherLine::ITEM)
            ->groupBy('v.party_id', 'v.voucher_date', 'v.voucher_type', 'voucher_lines.item_id', 'voucher_lines.unit_id')
            // VAT inside the price of a line is no price of the goods; VAT on top is a line of its own.
            ->selectRaw('v.party_id, v.voucher_date, v.voucher_type, voucher_lines.item_id, voucher_lines.unit_id, sum(voucher_lines.qty) as qty, sum(voucher_lines.qty_base) as base, sum(voucher_lines.amount_paisa - voucher_lines.discount_paisa - case when voucher_lines.meta->\'vat\'->>\'inclusive\' = \'true\' then coalesce((voucher_lines.meta->\'vat\'->>\'vat_paisa\')::bigint, 0) else 0 end) as paisa')->toBase()->get();
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', $rows->pluck('item_id')->unique()->all())->with(['baseUnit', 'packUnit'])->get()->keyBy('id');
        $bag = (string) Unit::query()->where('key', 'bag')->value('id');

        return $targets->mapWithKeys(fn (CompanyTarget $t) => [(string) $t->getKey() => self::figure($t, $rows->filter(fn ($r) => $r->party_id === $t->party_id && substr((string) $r->voucher_date, 0, 10) >= $t->from_on->toDateString() && substr((string) $r->voucher_date, 0, 10) <= $t->to_on->toDateString()), $items, $bag)])->all();
    }

    /** @return array{reached: int, left: int, percent: int, days: int, a_day: int, state: string, money: int, maybe: ?int, uncounted: array<string, array{item: Item, qty: string}>} */
    public static function reached(Business $b, CompanyTarget $target): array
    {
        return self::figures($b, collect([$target]))[(string) $target->getKey()];
    }

    /**
     * $data: form_key, from_on, to_on, measure, target (typed), reward, reward_percent, reward_rate (taka of a kilo or bag).
     *
     * @param  array<string, mixed>  $data
     */
    public static function add(Business $b, CompanyTerm $company, array $data, ?string $userId): CompanyTarget
    {
        return DB::transaction(function () use ($b, $company, $data, $userId) {
            CompanyTerm::query()->withoutGlobalScope('business')->whereKey($company->getKey())->lockForUpdate()->first();
            $again = CompanyTarget::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $target = new CompanyTarget;
            $target->forceFill(['business_id' => $b->getKey(), 'party_id' => $company->party_id, 'form_key' => $data['form_key'], 'created_by' => $userId] + self::words($data))->save();
            Audit::record('commerce.feed_shop.target.created', $target, summary: (string) __('company_dues.audit.target_created', ['name' => $company->party->name], 'bn'), meta: ['measure' => $target->measure, 'from' => $data['from_on'], 'to' => $data['to_on']], business: $b);

            return $target;
        });
    }

    /** @param array<string, mixed> $data */
    public static function change(CompanyTarget $target, array $data): void
    {
        $target->forceFill(self::words($data));
        $changed = array_keys($target->getDirty());
        $target->save();
        $changed === [] || Audit::record('commerce.feed_shop.target.updated', $target, summary: (string) __('company_dues.audit.target_updated', ['name' => $target->party->name], 'bn'), meta: ['fields' => $changed], business: (string) $target->business_id);
    }

    /** @throws CompanyException target_has_bonus */
    public static function remove(Business $b, CompanyTarget $target): void
    {
        DB::transaction(function () use ($b, $target) {
            CompanyTarget::query()->withoutGlobalScope('business')->whereKey($target->getKey())->lockForUpdate()->first();
            Bonuses::ofTargets($b, [(string) $target->getKey()]) === [] || throw new CompanyException('target_has_bonus');
            CompanyBonus::query()->withoutGlobalScope('business')->where('company_target_id', $target->getKey())->update(['company_target_id' => null]);
            $target->delete();
            Audit::record('commerce.feed_shop.target.deleted', $target, summary: (string) __('company_dues.audit.target_deleted', ['name' => $target->party->name], 'bn'), business: $b);
        });
    }

    /** First and last day of what one tap offers. @return array<string, array{0: string, 1: string}> */
    public static function spans(?string $today = null): array
    {
        $d = CarbonImmutable::parse($today ?? CompanySettings::today());
        $of = fn (CarbonImmutable $from, CarbonImmutable $to) => [$from->toDateString(), $to->toDateString()];

        return ['month' => $of($d->startOfMonth(), $d->endOfMonth()), 'next_month' => $of($d->startOfMonth()->addMonth(), $d->startOfMonth()->addMonth()->endOfMonth()), 'quarter' => $of($d->startOfQuarter(), $d->endOfQuarter()), 'year' => $of($d->startOfYear(), $d->endOfYear())];
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<int, object> $rows @param Collection<string, Item> $items @return array<string, mixed> */
    private static function figure(CompanyTarget $t, Collection $rows, Collection $items, string $bag): array
    {
        $money = 0;
        $amounts = 0;
        $uncounted = [];

        foreach ($rows->groupBy('item_id') as $id => $list) {
            $item = $items->get($id);
            // Bags told as bags, and the rest in the unit it is kept in; each in thousandths, less what went back.
            [$bags, $base, $all] = [0, 0, 0];

            foreach ($list as $r) {
                $sign = $r->voucher_type === 'purchase' ? 1 : -1;
                $money += $sign * (int) $r->paisa;
                $milli = Num::parse((string) $r->base, Num::QTY);
                $all += $sign * $milli;
                (string) $r->unit_id === $bag ? $bags += $sign * Num::parse((string) $r->qty, Num::QTY) : $base += $sign * $milli;
            }

            $got = match ($t->measure) {
                'kg' => ($one = Facts::kilos($item?->baseUnit?->key, 1)) === null ? null : (int) round($all * $one),
                'bags' => $base === 0 ? $bags : ($item?->packUnit?->key === 'bag' && (float) $item->pack_factor > 0 ? $bags + Num::mulDiv($base, 1000000, Num::parse((string) $item->pack_factor, Num::FACTOR)) : null),
                default => 0,
            };

            if ($got === null) {
                $all === 0 || $item === null || $uncounted[$item->name] = ['item' => $item, 'qty' => Num::format($all, Num::QTY)];
                // Bags of an item that was also bought loose still count.
                $amounts += $t->measure === 'bags' ? $bags : 0;

                continue;
            }

            $amounts += $got;
        }

        $reached = $t->measure === 'money' ? $money : $amounts;
        $left = max(0, $t->target_amount - $reached);
        $today = CompanySettings::today();
        [$from, $to] = [$t->from_on->toDateString(), $t->to_on->toDateString()];
        $days = $to < $today ? 0 : (int) CarbonImmutable::parse(max($today, $from))->diffInDays(CarbonImmutable::parse($to)) + 1;

        return [
            'reached' => $reached, 'left' => $left, 'percent' => max(0, intdiv($reached * 100, $t->target_amount)), 'days' => $days, 'a_day' => $days > 0 ? intdiv($left + $days - 1, $days) : 0, 'state' => $to < $today ? 'over' : ($from > $today ? 'coming' : 'running'),
            'money' => $money, 'maybe' => self::maybe($t, $money, $reached), 'uncounted' => $uncounted,
        ];
    }

    private static function maybe(CompanyTarget $t, int $money, int $reached): ?int
    {
        return match (true) {
            $t->reward_percent !== null => Num::mulDiv(max(0, $money), Num::parse((string) $t->reward_percent, 2), 10000),
            $t->reward_rate_paisa !== null && $t->measure !== 'money' => Num::mulDiv(max(0, $reached), (int) $t->reward_rate_paisa, 1000),
            default => null,
        };
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $percent = filled($data['reward_percent'] ?? null) && (float) $data['reward_percent'] > 0 ? (string) $data['reward_percent'] : null;
        $rate = $percent === null && $data['measure'] !== 'money' && filled($data['reward_rate'] ?? null) ? Num::parse((string) $data['reward_rate'], 2) : 0;

        return [
            'from_on' => $data['from_on'], 'to_on' => $data['to_on'], 'measure' => $data['measure'], 'target_amount' => Num::parse((string) $data['target'], $data['measure'] === 'money' ? 2 : Num::QTY),
            'reward' => ($data['reward'] ?? null) ?: null, 'reward_percent' => $percent, 'reward_rate_paisa' => $rate ?: null,
        ];
    }
}
