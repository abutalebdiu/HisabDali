<?php

namespace App\Modules\SiteCredits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuildGoods\Support\BuildSettings;
use App\Modules\BuildGoods\Support\GoodsChoices;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteCredits\Models\SiteSale;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M64.02 Goods and money for a site, and the only writer of site_sales. The
 * sale is an ordinary one (SalesService::createSale) that carries the site in
 * its meta; SiteWatcher ties it, wherever it was written, and looks at the
 * limit of the site. Money is an ordinary collection set against the open
 * sales of the site, the oldest first. Added by hand (batch 38).
 */
final class SiteSales
{
    /** Meta keys of a collection that nobody else has a claim on. */
    private const PLAIN = ['allocations', 'owed_before_paisa', 'site_id', 'site_key'];

    /**
     * $data: form_key, done_on, lines (what "item:unit", qty, rate), paid (taka), payment_account_id, note, override_reason, over (a word: over the limit of the site knowingly).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SiteException closed, account and those of BuildGoods, Sales, Stock and Vouchers
     */
    public static function give(Business $b, CustomerSite $site, array $data, ?string $userId): Voucher
    {
        return DB::transaction(function () use ($b, $site, $data, $userId) {
            $site = Sites::lock($b, (string) $site->getKey());
            $again = SiteSale::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again->voucher;
            }

            $site->isOpen() || throw new SiteException('closed', ['name' => $site->name]);
            StockAccounts::ensureBooks($b);
            $store = (string) Stores::ensureDefault($b)->getKey();
            $paid = Money::toPaisa((string) (($data['paid'] ?? null) ?: '0'));
            $paid > 0 && blank($data['payment_account_id'] ?? null) && throw new SiteException('account', [], 'payment_account_id');

            [$sale] = SalesService::createSale($b, [
                'voucher_date' => $data['done_on'], 'party_id' => (string) $site->party_id, 'notes' => ($data['note'] ?? null) ?: null, 'override_reason' => ($data['override_reason'] ?? null) ?: null,
                'items' => array_map(fn (array $l) => ['item_id' => $l['item_id'], 'unit_id' => $l['unit_id'], 'qty' => $l['qty'], 'rate' => $l['rate'], 'stock_location_id' => $store], GoodsChoices::lines($b, $data['lines'])),
                'payments' => $paid > 0 ? [['account_id' => $data['payment_account_id'], 'amount' => (string) $data['paid']]] : [],
                'extra_meta' => array_filter(['site_id' => (string) $site->getKey(), 'site_key' => (string) $data['form_key'], 'site_over' => ($data['over'] ?? null) ?: null]) + ($data['extra_meta'] ?? []),
            ], $userId);

            return $sale;
        });
    }

    /**
     * Money for this site: one collection, set against its open sales.
     *
     * @param  array<string, mixed>  $data  form_key, done_on, amount (taka), payment_account_id, note
     *
     * @throws SiteException nothing, more and those of Sales
     */
    public static function take(Business $b, CustomerSite $site, array $data, ?string $userId): Voucher
    {
        return DB::transaction(function () use ($b, $site, $data, $userId) {
            BooksLock::take((string) $b->getKey());
            // The customer first: two collections at once must not take the same open sale.
            DB::table('parties')->where('id', $site->party_id)->lockForUpdate()->first();
            $site = Sites::lock($b, (string) $site->getKey());
            $again = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'collection')->where('party_id', $site->party_id)->where('meta->site_key', (string) $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $amount = Money::toPaisa((string) $data['amount']);
            $open = self::openOf($b, $site);
            $all = array_sum($open);
            $all > 0 || throw new SiteException('nothing', ['name' => $site->name], 'amount');
            $amount <= $all || throw new SiteException('more', ['sum' => Money::show($all)], 'amount');

            return SalesService::createCollection($b, [
                'voucher_date' => $data['done_on'], 'party_id' => (string) $site->party_id, 'payments' => [['account_id' => $data['payment_account_id'], 'amount' => (string) $data['amount']]], 'notes' => ($data['note'] ?? null) ?: null,
                'allocations' => array_map(Money::toTaka(...), self::over($open, $amount)), 'meta' => ['site_id' => (string) $site->getKey(), 'site_key' => (string) $data['form_key']],
            ], $userId);
        });
    }

    /**
     * Sales of the counter are put to a site.
     *
     * @param  list<string>  $voucherIds
     *
     * @throws SiteException sales, closed
     */
    public static function tie(Business $b, CustomerSite $site, array $voucherIds, ?string $userId): int
    {
        return DB::transaction(function () use ($b, $site, $voucherIds, $userId) {
            // The customer first: two people putting one sale to two sites wait for each other.
            DB::table('parties')->where('id', $site->party_id)->lockForUpdate()->first();
            $site = Sites::lock($b, (string) $site->getKey());
            $site->isOpen() || throw new SiteException('closed', ['name' => $site->name], 'sales');
            $free = self::untied($b, (string) $site->party_id)->whereIn('id', $voucherIds);
            $free->isNotEmpty() && $free->count() === count(array_unique($voucherIds)) || throw new SiteException('sales', [], 'sales');
            $free->each(fn (Voucher $v) => self::link($b, $site, $v, $userId, null));

            return $free->count();
        });
    }

    /** Off the site again; the sale itself stays. Not while a delivery to the site hangs on it. @throws SiteException on_delivery */
    public static function untie(Business $b, CustomerSite $site, string $voucherId): void
    {
        DB::transaction(function () use ($b, $site, $voucherId) {
            Sites::lock($b, (string) $site->getKey());
            $row = SiteSale::query()->withoutGlobalScope('business')->where('customer_site_id', $site->getKey())->where('voucher_id', $voucherId)->first() ?? abort(404);
            DB::table('site_deliveries')->where('sale_voucher_id', $voucherId)->where('state', '!=', 'cancelled')->exists() && throw new SiteException('on_delivery', [], 'sales');
            $row->delete();
            Audit::record('commerce.hardware.site.untied', $site, summary: (string) __('site_credits.audit.untied', ['number' => $row->voucher->number, 'name' => $site->name], 'bn'), meta: ['voucher' => $row->voucher->number], business: $b);
        });
    }

    /** Sales to this customer that are for no site yet, the newest first. @return Collection<int, Voucher> */
    public static function untied(Business $b, string $partyId): Collection
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'sale')->where('party_id', $partyId)->where('status', Voucher::POSTED)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('site_sales as s')->whereColumn('s.voucher_id', 'vouchers.id'))
            ->orderByDesc('voucher_date')->orderByDesc('created_at')->limit((int) BuildSettings::get('untied_max'))->get();
    }

    /**
     * Money of the customer that is set against no sale yet, the oldest first.
     * An advance on an order or another service is somebody else's: left out.
     *
     * @return list<array{voucher: Voucher, free: int}>
     */
    public static function loose(Business $b, string $partyId, bool $lock = false): array
    {
        $out = [];
        $all = Voucher::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'collection')->where('party_id', $partyId)->where('status', Voucher::POSTED)->orderBy('voucher_date')->orderBy('created_at')->when($lock, fn ($q) => $q->lockForUpdate())->get()
            ->filter(fn (Voucher $v) => array_diff(array_keys((array) $v->meta), self::PLAIN) === []);
        $sales = $all->flatMap(fn (Voucher $v) => array_column((array) $v->metaValue('allocations', []), 'voucher_id'))->unique();
        // What was set against a sale that was taken back since is free again.
        $gone = $sales->isEmpty() ? collect() : Voucher::withoutGlobalScope('business')->whereIn('id', $sales)->where('status', '!=', Voucher::POSTED)->pluck('id')->map(strval(...))->flip();

        foreach ($all as $v) {
            $free = (int) $v->total_paisa - (int) collect((array) $v->metaValue('allocations', []))->reject(fn ($a) => $gone->has((string) ($a['voucher_id'] ?? '')))->sum('amount_paisa');
            $free > 0 && $out[] = ['voucher' => $v, 'free' => $free];
        }

        return $out;
    }

    /** Money that was for no site is set against the open sales of this one. The books do not move: it was the customer's already. @throws SiteException money, nothing */
    public static function assign(Business $b, CustomerSite $site, string $collectionId): int
    {
        return DB::transaction(function () use ($b, $site, $collectionId) {
            DB::table('parties')->where('id', $site->party_id)->lockForUpdate()->first();
            $row = collect(self::loose($b, (string) $site->party_id, lock: true))->first(fn (array $r) => (string) $r['voucher']->getKey() === $collectionId) ?? throw new SiteException('money', [], 'money');
            $set = self::over(self::openOf($b, $site), $row['free']);
            $set !== [] || throw new SiteException('nothing', ['name' => $site->name], 'money');
            $meta = (array) $row['voucher']->meta;
            $numbers = Voucher::withoutGlobalScope('business')->whereIn('id', [...array_keys($set), ...array_column((array) ($meta['allocations'] ?? []), 'voucher_id')])->where('status', Voucher::POSTED)->pluck('number', 'id');
            $meta['allocations'] = array_values(array_filter((array) ($meta['allocations'] ?? []), fn ($a) => $numbers->has((string) ($a['voucher_id'] ?? ''))));

            foreach ($set as $saleId => $paisa) {
                $meta['allocations'][] = ['voucher_id' => (string) $saleId, 'number' => (string) $numbers[$saleId], 'amount_paisa' => $paisa];
            }

            $row['voucher']->forceFill(['meta' => $meta])->save();
            Audit::record('commerce.hardware.site.money', $site, summary: (string) __('site_credits.audit.money', ['number' => $row['voucher']->number, 'name' => $site->name], 'bn'), meta: ['voucher' => $row['voucher']->number], business: $b);

            return array_sum($set);
        });
    }

    /** For SiteWatcher, tie() and the deliveries. */
    public static function link(Business $b, CustomerSite $site, Voucher $sale, ?string $userId, ?string $key): void
    {
        (new SiteSale)->forceFill(['business_id' => $b->getKey(), 'customer_site_id' => $site->getKey(), 'voucher_id' => $sale->getKey(), 'form_key' => $key, 'created_by' => $userId])->save();
        Audit::record('commerce.hardware.site.sale', $site, summary: (string) __('site_credits.audit.sale', ['number' => $sale->number, 'name' => $site->name], 'bn'), meta: ['voucher' => $sale->number], business: $b);
    }

    /** The site of a sale, or null. */
    public static function siteOf(string $voucherId): ?CustomerSite
    {
        return SiteSale::query()->withoutGlobalScope('business')->where('voucher_id', $voucherId)->with('site.party')->first()?->site;
    }

    // ------------------------------------------------------------------ steps

    /** Open sales of a site, the oldest first: sale id => paisa. @return array<string, int> */
    private static function openOf(Business $b, CustomerSite $site): array
    {
        $mine = SiteSale::query()->withoutGlobalScope('business')->where('customer_site_id', $site->getKey())->pluck('voucher_id')->map(strval(...))->flip();

        return collect(SalesBook::openSales((string) $b->getKey(), (string) $site->party_id))->filter(fn (array $r) => $mine->has((string) $r['sale']->getKey()))->mapWithKeys(fn (array $r) => [(string) $r['sale']->getKey() => $r['open']])->all();
    }

    /** @param array<string, int> $open @return array<string, int> */
    private static function over(array $open, int $amount): array
    {
        $out = [];

        foreach ($open as $id => $sum) {
            if (($take = min($sum, $amount)) > 0) {
                $out[$id] = $take;
                $amount -= $take;
            }
        }

        return $out;
    }
}
