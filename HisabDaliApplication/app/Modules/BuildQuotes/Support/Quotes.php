<?php

namespace App\Modules\BuildQuotes\Support;

use App\Models\Business;
use App\Modules\BuildGoods\Support\GoodsChoices;
use App\Modules\BuildQuotes\Models\BuildQuote;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteCredits\Support\Sites;
use App\Modules\SiteDeliveries\Support\HireItem;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M64.05 The only writer of build_quotes. The quotation itself is an ordinary
 * one (Quotations::save) with the goods and, when the shop's vehicle goes, the
 * hire as its last line; its own pages send it, take the answer, make the
 * order and the bills. Added by hand (batch 39).
 */
final class Quotes
{
    /** @return Builder<BuildQuote> */
    public static function query(Business $b): Builder
    {
        return BuildQuote::query()->withoutGlobalScope('business')->where('build_quotes.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): BuildQuote
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with(['quotation.party', 'site.party', 'before.quotation', 'after.quotation'])->find($id) ?? abort(404);
    }

    /** Of a quotation, or null. */
    public static function of(string $quotationId): ?BuildQuote
    {
        return BuildQuote::query()->withoutGlobalScope('business')->where('quotation_id', $quotationId)->first();
    }

    /**
     * Written or changed. $data: form_key, party_id or prospect_name and
     * prospect_mobile, site_id, work, hold_days, carrying, hire (taka), reprice,
     * loading, note, lines (what "item:unit", qty, rate, discount in taka;
     * without a rate the price of today).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws QuoteException site, site_closed, site_party, lines_max|QuotationException|\App\Modules\BuildGoods\Support\BuildException|\App\Modules\Sales\Support\SalesException
     */
    public static function save(Business $b, ?BuildQuote $given, array $data, ?string $userId): BuildQuote
    {
        return DB::transaction(function () use ($b, $given, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if ($given === null && ($again = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $again;
            }

            $row = $given === null ? new BuildQuote : self::query($b)->whereKey($given->getKey())->with('quotation')->firstOrFail();
            $site = self::site($b, $data);
            $partyId = $site !== null ? (string) $site->party_id : (($data['party_id'] ?? null) ?: null);
            $goods = self::goods($b, (array) ($data['lines'] ?? []), $partyId);
            $hire = $data['carrying'] === 'with_us' && filled($data['hire'] ?? null) ? Money::toPaisa((string) $data['hire']) : 0;
            $sum = fn (string $key) => (int) array_sum(array_column($goods, $key));
            DiscountLimits::check($b, $userId, $sum('amount') + $hire, $sum('off'), array_map(fn (array $g) => ['amount' => $g['amount'], 'discount' => $g['off'], 'name' => $g['name']], $goods));
            $today = QuotationSettings::today();
            // A quotation that is changed keeps its day, unless the price would be over by then.
            $day = $given === null ? $today : $row->quotation->quote_date->toDateString();
            $until = CarbonImmutable::parse($day)->addDays((int) $data['hold_days'])->toDateString();
            [$day, $until] = $until < $today ? [$today, CarbonImmutable::parse($today)->addDays((int) $data['hold_days'])->toDateString()] : [$day, $until];

            $quotation = self::quotation($b, $given === null ? null : $row->quotation, ['party_id' => $partyId, 'prospect_name' => ($data['prospect_name'] ?? null) ?: null, 'prospect_mobile' => ($data['prospect_mobile'] ?? null) ?: null, 'quote_date' => $day, 'valid_until' => $until, 'notes' => ($data['note'] ?? null) ?: null],
                array_map(fn (array $g) => $g['line'], $goods), $hire, $data, $userId);
            $row->forceFill(['business_id' => $b->getKey(), 'quotation_id' => $quotation->getKey(), 'customer_site_id' => $site?->getKey()] + self::words($data) + ($given === null ? ['form_key' => $data['form_key'], 'created_by' => $userId] : []))->save();
            $row->setRelation('quotation', $quotation)->setRelation('site', $site);
            Audit::record('commerce.hardware.quote.'.($given === null ? 'created' : 'updated'), $row, summary: (string) __('build_quotes.audit.'.($given === null ? 'created' : 'updated'), ['number' => $quotation->number], 'bn'), business: $b);

            return $row;
        });
    }

    /**
     * A company changed its prices: a new quotation with today's prices for
     * those goods and everything else as it was. The old one is set aside
     * (cancelled, with the number of the new one) and stays readable.
     *
     * @throws QuoteException answered, not_changed|QuotationException
     */
    public static function renew(Business $b, BuildQuote $given, ?string $userId): BuildQuote
    {
        return DB::transaction(function () use ($b, $given, $userId) {
            $old = self::query($b)->whereKey($given->getKey())->lockForUpdate()->with(['quotation', 'site', 'after.quotation'])->firstOrFail();

            // Pressed twice: there is one new one.
            if ($old->after !== null) {
                return $old->after;
            }

            $q = $old->quotation;
            $q->isEditable() || throw new QuoteException('answered');
            $changed = QuoteBook::changedItems($b, [(string) $q->getKey()])[(string) $q->getKey()] ?? [];
            $changed !== [] || throw new QuoteException('not_changed');
            $lines = []; // the hire is one of them

            foreach ($q->lines()->with('item.baseUnit', 'item.packUnit')->get() as $l) {
                $rate = in_array((string) $l->item_id, $changed, true) ? (QuotePrices::now($b, $l->item, (string) $l->unit_id, $q->party_id === null ? null : (string) $q->party_id) ?? (int) $l->rate_paisa) : (int) $l->rate_paisa;
                $lines[] = ['rate' => Money::toTaka($rate)] + $l->only(['item_id', 'unit_id', 'description', 'qty', 'discount_type', 'discount_value', 'price_source']);
            }

            $today = QuotationSettings::today();
            $about = ['carrying' => $old->carrying, 'hold_days' => $old->hold_days, 'reprice' => $old->reprice, 'loading' => $old->loading, 'work' => $old->work];
            $quotation = self::quotation($b, null, ['quote_date' => $today, 'valid_until' => CarbonImmutable::parse($today)->addDays($old->hold_days)->toDateString()] + $q->only(['party_id', 'prospect_name', 'prospect_mobile', 'notes', 'bill_discount_type', 'bill_discount_value']), $lines, 0, $about, $userId);
            $new = new BuildQuote;
            $new->forceFill(['business_id' => $b->getKey(), 'quotation_id' => $quotation->getKey(), 'customer_site_id' => $old->customer_site_id, 'before_id' => $old->getKey(), 'form_key' => (string) Str::uuid7(), 'created_by' => $userId] + self::words($about))->save();
            Quotations::cancel($q, (string) __('build_quotes.renewed_reason', ['number' => $quotation->number], 'bn'), $userId);
            Audit::record('commerce.hardware.quote.renewed', $new, summary: (string) __('build_quotes.audit.renewed', ['number' => $quotation->number, 'old' => $q->number], 'bn'), business: $b);

            return $new->setRelation('quotation', $quotation);
        });
    }

    /** Words about works of businesses this owner had; the quotations stay in the books. */
    public static function forget(string $userId): void
    {
        DB::table('build_quotes')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['work' => null, 'loading' => null]);
    }

    /** Is this line the hire of the vehicle? Goods are never services here. */
    public static function isHire(QuotationLine $l): bool
    {
        return $l->item?->item_type === 'service';
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @throws QuoteException site, site_closed, site_party */
    private static function site(Business $b, array $data): ?CustomerSite
    {
        if (blank($data['site_id'] ?? null)) {
            return null;
        }

        $site = (Str::isUuid($data['site_id']) ? Sites::query($b)->with('party')->find($data['site_id']) : null) ?? throw new QuoteException('site', [], 'site_id');
        $site->isOpen() || throw new QuoteException('site_closed', ['name' => $site->name], 'site_id');
        blank($data['party_id'] ?? null) || (string) $site->party_id === (string) $data['party_id'] || throw new QuoteException('site_party', ['name' => $site->name], 'site_id');

        return $site;
    }

    /**
     * Lines of the form as the quotation takes them, with sums for the limit
     * on discounts.
     *
     * @param  array<int|string, array<string, mixed>>  $typed
     * @return list<array{line: array<string, mixed>, amount: int, off: int, name: string}>
     */
    private static function goods(Business $b, array $typed, ?string $partyId): array
    {
        count($typed) <= QuoteSettings::get('lines_max') || throw new QuoteException('lines_max', ['n' => Display::number(QuoteSettings::get('lines_max'))], 'lines');
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_filter(array_map(fn (array $l) => explode(':', (string) ($l['what'] ?? ''))[0], $typed), Str::isUuid(...)))->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());

        foreach ($typed as $i => $l) {
            [$itemId, $unitId] = array_pad(explode(':', (string) ($l['what'] ?? ''), 2), 2, '');

            // Nothing typed: the price of today, the customer's own list first.
            if (blank($l['rate'] ?? null) && $items->has($itemId) && Str::isUuid($unitId) && ($now = QuotePrices::now($b, $items[$itemId], $unitId, $partyId)) !== null) {
                $typed[$i]['rate'] = Money::toTaka($now);
            }
        }

        $offs = array_values(array_map(fn (array $l) => $l['discount'] ?? null, $typed));

        return array_map(function (array $g, int $n) use ($offs) {
            $amount = Num::mulDiv(Num::parse($g['qty'], Num::QTY), Money::toPaisa($g['rate']), 1000);
            $off = filled($offs[$n]) ? Money::toPaisa((string) $offs[$n]) : 0;

            return ['line' => ['item_id' => $g['item_id'], 'unit_id' => $g['unit_id'], 'qty' => $g['qty'], 'rate' => $g['rate'], 'discount_type' => 'amount', 'discount_value' => $off > 0 ? Money::toTaka($off) : null], 'amount' => $amount, 'off' => $off, 'name' => $g['item']->name];
        }, $lines = GoodsChoices::lines($b, $typed), array_keys($lines));
    }

    /** @param array<string, mixed> $head @param list<array<string, mixed>> $lines @param array<string, mixed> $about */
    private static function quotation(Business $b, ?Quotation $there, array $head, array $lines, int $hire, array $about, ?string $userId): Quotation
    {
        if ($hire > 0) {
            $item = HireItem::of($b);
            $lines[] = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => '1', 'rate' => Money::toTaka($hire), 'description' => $item->name];
        }

        // A discount on the whole bill was given on the common page: it stays.
        $bill = $there === null ? [] : $there->only(['bill_discount_type', 'bill_discount_value']);

        return Quotations::save($b, $there, $head + $bill + ['doc_kind' => 'quotation', 'terms' => self::terms($b, $about), 'items' => $lines], $userId);
    }

    /** What stands under the goods on the paper: the terms of the shop, then what was agreed here. @param array<string, mixed> $about */
    private static function terms(Business $b, array $about): string
    {
        $say = fn (string $key, array $with = []) => (string) __('build_quotes.paper.'.$key, $with, 'bn');
        $digits = strtr((string) (int) $about['hold_days'], ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
        $lines = array_filter([filled($about['work'] ?? null) ? $say('work', ['work' => $about['work']]) : null, $say('hold', ['n' => $digits]), ($about['reprice'] ?? false) ? $say('reprice') : null, $say('carrying.'.$about['carrying']), filled($about['loading'] ?? null) ? $say('loading', ['words' => $about['loading']]) : null]);
        $own = implode("\n", $lines);

        return trim(mb_substr(QuotationSettings::terms($b), 0, max(0, (int) QuotationSettings::get('terms_max') - mb_strlen($own) - 1))."\n".$own);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        return ['work' => trim((string) ($data['work'] ?? '')) ?: null, 'carrying' => $data['carrying'], 'hold_days' => (int) $data['hold_days'], 'reprice' => (bool) ($data['reprice'] ?? false), 'loading' => trim((string) ($data['loading'] ?? '')) ?: null];
    }
}
