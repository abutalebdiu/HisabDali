<?php

namespace App\Modules\SalePlans\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Instalments\Support\InstalmentMath;
use App\Modules\Ledger\Support\Money;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\SalePlans\Models\SalePlanChange;
use App\Modules\SalePlans\Models\SalePlanRow;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\UsedPhones\Support\PhoneShopException;
use App\Modules\UsedPhones\Support\SellRow;
use App\Modules\UsedPhones\Support\UsedBook;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M63.05 The only writer of sale_plans. A plan hangs on one ordinary sale; the
 * price is what the shop typed, nothing is called interest and no percent is
 * reckoned. The rows always add up to what was paid on the plan and what is
 * open on the sale: follow() brings them in step when goods come back, and
 * ends the plan when the sale is gone. Added by hand (batch 38).
 */
final class SalePlans
{
    /**
     * $data: form_key; sale_id, or who (party_id or name and mobile), items
     * [[number, item_id, qty, price]], down (taka), account_id,
     * override_reason; rows [[due_on, amount]] as shown before; freq,
     * remind_days, note, guarantor (party_id or name and mobile).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PhoneShopException and those of Sales, Serials and Vouchers
     */
    public static function make(Business $b, array $data, string $userId): SalePlan
    {
        Str::isUuid($data['form_key'] ?? null) || throw new PhoneShopException('used_phones.form');

        return DB::transaction(function () use ($b, $data, $userId) {
            UsedBook::lock($b);
            $key = strtolower((string) $data['form_key']);

            if (($again = self::query($b)->where('form_key', $key)->first()) !== null) {
                return $again;
            }

            $sale = filled($data['sale_id'] ?? null) ? self::sale($b, (string) $data['sale_id']) : self::sell($b, $data, $userId);
            $open = SalesBook::openOn($sale);
            $open > 0 || throw new PhoneShopException('sale_plans.nothing_open', [], 'down');
            $rows = self::checked((array) ($data['rows'] ?? []), $open, SalesService::dateOf($sale));
            $guarantor = self::guarantor($b, (array) ($data['guarantor'] ?? []), (string) $sale->party_id);
            $plan = new SalePlan;
            $plan->forceFill(['business_id' => $b->getKey(), 'voucher_id' => $sale->getKey(), 'party_id' => $sale->party_id, 'guarantor_id' => $guarantor, 'freq' => ($data['freq'] ?? null) === 'weekly' ? 'weekly' : 'monthly', 'remind_days' => (int) ($data['remind_days'] ?? PlanSettings::get('remind_days')), 'note' => ($data['note'] ?? null) ?: null, 'form_key' => $key, 'created_by' => $userId]);
            $plan->forceFill(['before_paisa' => SalesBook::collectedAgainst((string) $b->getKey(), (string) $sale->party_id)[(string) $sale->getKey()] ?? 0])->save();
            self::write($plan, $rows);
            Audit::record(PlanShop::key($b).'.plan.created', $plan, summary: (string) __('sale_plans.audit.created', ['number' => $sale->number, 'n' => count($rows)], 'bn'), meta: ['voucher_id' => (string) $sale->getKey(), 'count' => count($rows)], business: $b);

            return $plan;
        }, 2);
    }

    /** What will be left to pay by instalments, before anything is written. @param array<string, mixed> $data as make() @throws PhoneShopException */
    public static function left(Business $b, array $data): int
    {
        if (filled($data['sale_id'] ?? null)) {
            return SalesBook::openOn(self::sale($b, (string) $data['sale_id']));
        }

        $total = SaleBuilder::build($b, ['voucher_date' => PlanSettings::today(), 'party_id' => (string) $b->getKey(), 'items' => self::items($b, $data), 'payments' => []])['totals']['total'];
        $down = filled($data['down'] ?? null) ? Money::toPaisa((string) $data['down']) : 0;
        $down < $total || throw new PhoneShopException('sale_plans.nothing_open', [], 'down');

        return $total - $down;
    }

    /**
     * Money for instalments: an ordinary collection set against this sale; one
     * instalment, a part of it, several or all that is left.
     *
     * @param  array{form_key: string, paisa: int, account_id: ?string, note?: ?string}  $data
     *
     * @throws PhoneShopException amount, over_open
     */
    public static function take(Business $b, SalePlan $plan, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($b, $plan, $data, $userId) {
            // The shop first, as every voucher does it (batch 42).
            UsedBook::lock($b);
            $row = self::lock($plan);
            $key = strtolower($data['form_key']);
            $again = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'collection')->where('party_id', $row->party_id)->whereRaw("meta->>'sale_plan_key' = ?", [$key])->first();

            if ($again !== null) {
                return $again;
            }

            // The customer's money waits for its turn, so that two people cannot take the same instalment twice.
            DB::table('parties')->where('id', $row->party_id)->lockForUpdate()->first();
            $sale = $row->sale()->firstOrFail();
            $open = SalesBook::openOn($sale);
            $data['paisa'] > 0 || throw new PhoneShopException('sale_plans.amount', [], 'amount');
            $data['paisa'] <= $open || throw new PhoneShopException('sale_plans.over_open', ['left' => Money::show($open)], 'amount');

            // follow() runs behind it (PlanKeeper).
            return SalesService::createCollection($b, [
                'party_id' => (string) $row->party_id, 'voucher_date' => PlanSettings::today(), 'payments' => [['account_id' => $data['account_id'] ?: SalesBook::cashAccountId($b), 'amount' => Money::toTaka($data['paisa'])]],
                'allocations' => [(string) $row->voucher_id => Money::toTaka($data['paisa'])], 'notes' => ($data['note'] ?? null) ?: null, 'meta' => ['sale_plan_id' => (string) $row->getKey(), 'sale_plan_key' => $key]
                    // Batch 42 (M71.01): on the bill of an order for furniture it is money of that order too, also when the bill is taken back.
                    + array_intersect_key((array) $sale->meta, ['furniture_order_id' => 1, 'furniture_order_number' => 1]),
            ], $userId);
        }, 2);
    }

    /** New days or sums for what is left; what is paid stays as it was. @param list<array{due_on: ?string, paisa: int}> $typed @throws PhoneShopException */
    public static function change(Business $b, SalePlan $plan, array $typed, string $word, string $userId): void
    {
        DB::transaction(function () use ($b, $plan, $typed, $word, $userId) {
            $row = self::lock($plan);
            $row->state === SalePlan::ACTIVE || throw new PhoneShopException('sale_plans.not_active');
            $row->load(['rows', 'sale']);
            $money = PlanMoney::of([$row])[(string) $row->getKey()];
            $paid = array_values(array_map(fn (array $r) => ['due_on' => $r['due_on'], 'paisa' => $r['paid']], array_filter($money['rows'], fn (array $r) => $r['paid'] > 0)));
            $rows = self::checked($typed, $money['open'], SalesService::dateOf($row->sale));
            count($paid) + count($rows) <= 2 * (int) PlanSettings::get('count_max') || throw new PhoneShopException('sale_plans.too_many', ['n' => (int) PlanSettings::get('count_max')], 'rows');
            self::note($row, 'person', $word, $userId);
            self::write($row, [...$paid, ...$rows]);
            Audit::record(PlanShop::key($b).'.plan.changed', $row, summary: (string) __('sale_plans.audit.changed', ['number' => $row->sale->number], 'bn'), meta: ['count' => count($rows)], business: $b);
        });
    }

    /** Guarantor, days to remind before, note. @param array<string, mixed> $data @throws PhoneShopException */
    public static function details(Business $b, SalePlan $plan, array $data): void
    {
        DB::transaction(function () use ($b, $plan, $data) {
            $row = self::lock($plan);
            $row->forceFill(['guarantor_id' => self::guarantor($b, (array) ($data['guarantor'] ?? []), (string) $row->party_id), 'remind_days' => (int) ($data['remind_days'] ?? $row->remind_days), 'note' => ($data['note'] ?? null) ?: null]);
            $fields = array_keys($row->getDirty());
            $row->save();
            $fields === [] || Audit::record(PlanShop::key($b).'.plan.details', $row, summary: (string) __('sale_plans.audit.details', ['number' => $row->sale->number], 'bn'), meta: ['fields' => $fields], business: $b);
        });
    }

    /**
     * In step with the books again, after money or goods of the sale moved.
     * The rows add up to what was paid on the plan and what is open; when goods
     * came back, what is open is spread again over the days that are left.
     */
    public static function follow(SalePlan $plan, ?string $userId = null): void
    {
        $row = self::lock($plan)->load(['rows', 'sale']);

        if ($row->sale->status !== Voucher::POSTED) {
            if ($row->state !== SalePlan::ENDED) {
                $row->forceFill(['state' => SalePlan::ENDED])->save();
                self::note($row, 'ended', null, $userId);
            }

            return;
        }

        ['open' => $open, 'collected' => $collected] = PlanMoney::opens([$row])[(string) $row->getKey()];
        // Money from before the plan was taken back: what comes after that is paid on the plan.
        $collected < $row->before_paisa && $row->forceFill(['before_paisa' => $collected])->save();
        $paid = $collected - $row->before_paisa;

        if ($paid + $open !== (int) $row->rows->sum('amount_paisa') && $paid + $open > 0) {
            self::note($row, 'goods', null, $userId);
            self::write($row, self::spread($row, $paid, $open));
        }

        $state = $open > 0 ? SalePlan::ACTIVE : ($paid > 0 ? SalePlan::DONE : SalePlan::ENDED);
        $row->state === $state || $row->forceFill(['state' => $state])->save();
    }

    /** @return Builder<SalePlan> */
    public static function query(Business $b): Builder
    {
        return SalePlan::query()->withoutGlobalScope('business')->where('sale_plans.business_id', $b->getKey());
    }

    /** Words of the closed businesses of somebody whose account goes; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('sale_plans')->whereIn('business_id', clone $closed)->update(['note' => null, 'guarantor_id' => null]);
        DB::table('sale_plan_changes')->whereIn('business_id', clone $closed)->update(['word' => null]);
    }

    // ------------------------------------------------------------------ steps

    private static function lock(SalePlan $plan): SalePlan
    {
        return SalePlan::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($plan->getKey());
    }

    /** A credit sale of this shop that has no plan yet. @throws PhoneShopException */
    private static function sale(Business $b, string $id): Voucher
    {
        $sale = Str::isUuid($id) ? Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'sale')->where('status', Voucher::POSTED)->whereNotNull('party_id')->find($id) : null;
        $sale ?? throw new PhoneShopException('sale_plans.sale');
        self::query($b)->where('voucher_id', $sale->getKey())->exists() && throw new PhoneShopException('sale_plans.has_plan');

        return $sale;
    }

    /** @param array<string, mixed> $data */
    private static function sell(Business $b, array $data, string $userId): Voucher
    {
        $party = UsedBook::seller($b, $data, 'customer');

        return SalesService::createSale($b, [
            'voucher_date' => PlanSettings::today(), 'party_id' => (string) $party->getKey(), 'items' => self::items($b, $data), 'override_reason' => $data['override_reason'] ?? null,
            'payments' => filled($data['down'] ?? null) && (float) $data['down'] > 0 ? [['account_id' => $data['account_id'] ?? null, 'amount' => (string) $data['down']]] : [],
        ], $userId)[0];
    }

    /** @param array<string, mixed> $data @return list<array<string, mixed>> */
    private static function items(Business $b, array $data): array
    {
        $items = [];

        foreach ((array) ($data['items'] ?? []) as $i => $row) {
            if (filled($row['number'] ?? null) || filled($row['item_id'] ?? null) || filled($row['price'] ?? null)) {
                try {
                    $items[] = SellRow::of($b, (array) $row, 'items.'.$i);
                } catch (PhoneShopException $e) {
                    // Batch 42 (M71.04): a furniture workshop is not asked for an IMEI.
                    throw $e->key === 'used_phones.goods' && ! PlanShop::phones($b) ? new PhoneShopException('sale_plans.goods', [], $e->field) : $e;
                }
            }
        }

        return $items !== [] ? $items : throw new PhoneShopException(PlanShop::phones($b) ? 'used_phones.goods' : 'sale_plans.goods', [], 'items.0.item_id');
    }

    /** @param array<string, mixed> $data @throws PhoneShopException same_guarantor */
    private static function guarantor(Business $b, array $data, string $customerId): ?string
    {
        if (blank($data['party_id'] ?? null) && blank($data['name'] ?? null)) {
            return null;
        }

        try {
            $id = (string) UsedBook::person(fn () => Customers::of($b, $data, 'guarantor'))->getKey();
        } catch (PhoneShopException $e) {
            throw new PhoneShopException($e->key, $e->values, 'guarantor.'.$e->field);
        }

        $id !== $customerId || throw new PhoneShopException('sale_plans.same_guarantor', [], 'guarantor.party_id');

        return $id;
    }

    /** Days that go up, sums that are exactly what is open. @param array<int, array{due_on?: ?string, paisa?: ?int}> $typed @return list<array{due_on: string, paisa: int}> @throws PhoneShopException */
    private static function checked(array $typed, int $open, string $from): array
    {
        $rows = array_values(array_filter($typed, fn ($r) => (int) ($r['paisa'] ?? 0) > 0));
        $most = (int) PlanSettings::get('count_max');
        $rows !== [] || throw new PhoneShopException('sale_plans.no_rows', [], 'rows');
        count($rows) <= $most || throw new PhoneShopException('sale_plans.too_many', ['n' => $most], 'rows');
        $last = $from;

        foreach ($rows as $i => $r) {
            filled($r['due_on'] ?? null) || throw new PhoneShopException('sale_plans.no_day', ['n' => $i + 1], 'rows');
            $r['due_on'] > $last || ($i === 0 && $r['due_on'] === $last) || throw new PhoneShopException('sale_plans.days', ['n' => $i + 1], 'rows');
            $last = $r['due_on'];
        }

        $sum = array_sum(array_column($rows, 'paisa'));
        $sum === $open || throw new PhoneShopException('sale_plans.sum', ['sum' => Money::show($sum), 'left' => Money::show($open)], 'rows');

        return array_map(fn (array $r) => ['due_on' => $r['due_on'], 'paisa' => (int) $r['paisa']], $rows);
    }

    /** What is open over the days that are not paid yet. @return list<array{due_on: string, paisa: int}> */
    private static function spread(SalePlan $plan, int $paid, int $open): array
    {
        $rows = PlanMoney::lay($plan->rows->map(fn (SalePlanRow $r) => ['no' => $r->no, 'due_on' => $r->due_on->toDateString(), 'amount' => $r->amount_paisa])->all(), $paid, PlanSettings::today());
        $over = $paid - array_sum(array_column($rows, 'paid'));
        $free = array_keys(array_filter($rows, fn (array $r) => $r['left'] > 0));

        // Everything was paid once and something is open again: one more day after the last.
        if ($free === [] && $open > 0) {
            $last = CarbonImmutable::parse(end($rows)['due_on']);
            $rows[] = ['due_on' => ($plan->freq === 'weekly' ? $last->addWeek() : $last->addMonthNoOverflow())->toDateString(), 'paid' => 0, 'left' => 0];
            $free = [array_key_last($rows)];
        }

        $shares = $open > 0 ? array_combine($free, InstalmentMath::equal($open, count($free))) : [];
        $out = [];

        foreach ($rows as $i => $r) {
            $paisa = $r['paid'] + ($shares[$i] ?? 0) + ($i === 0 ? $over : 0);
            $paisa > 0 && $out[] = ['due_on' => $r['due_on'], 'paisa' => $paisa];
        }

        return $out;
    }

    /** @param list<array{due_on: string, paisa: int}> $rows */
    private static function write(SalePlan $plan, array $rows): void
    {
        SalePlanRow::query()->withoutGlobalScope('business')->where('plan_id', $plan->getKey())->delete();

        foreach (array_values($rows) as $i => $r) {
            (new SalePlanRow)->forceFill(['business_id' => $plan->business_id, 'plan_id' => $plan->getKey(), 'no' => $i + 1, 'due_on' => $r['due_on'], 'amount_paisa' => $r['paisa']])->save();
        }

        $plan->unsetRelation('rows');
    }

    private static function note(SalePlan $plan, string $kind, ?string $word, ?string $userId): void
    {
        (new SalePlanChange)->forceFill(['business_id' => $plan->business_id, 'plan_id' => $plan->getKey(), 'kind' => $kind, 'word' => $word === null ? null : mb_substr($word, 0, 200), 'created_by' => $userId ?? auth()->id(),
            'rows_before' => $plan->rows()->get()->map(fn (SalePlanRow $r) => [$r->due_on->toDateString(), $r->amount_paisa])->all()])->save();
    }
}
