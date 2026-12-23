<?php

namespace App\Modules\PressEstimates\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressRates\Support\PressCustomers;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressItems;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Fields\CustomFields;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M46.02 The only writer of press_estimates. Each save works out everything
 * again with the rates of the day and keeps those rates. An estimate a
 * quotation or a job was made from stays as it is; another one like it can be
 * made. Costs and prices typed by hand need the right to see costs. The
 * change log names no cost and no profit. Added by hand (batch 28).
 */
final class Estimates
{
    /**
     * What it comes to, nothing written.
     *
     * @param  array<string, mixed>  $data
     * @param  bool  $cost  this person may see costs, so also write sums over them
     * @return array{rates: array<string, mixed>, result: array<string, mixed>}
     */
    public static function look(Business $business, array $data, bool $cost): array
    {
        return Estimator::work($business, $cost ? $data : self::withoutMoney($data));
    }

    /**
     * @param  array<string, mixed>  $data  as Estimator
     * @param  array<string, mixed>  $about  form_key (new ones), party_id or customer_name and mobile, notes
     *
     * @throws PressException
     */
    public static function save(Business $business, ?PressEstimate $given, array $data, array $about, string $userId, bool $cost): PressEstimate
    {
        return DB::transaction(function () use ($business, $given, $data, $about, $userId, $cost) {
            $row = $given === null ? null : self::lock($given);

            if ($row === null) {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['press.estimate:'.$business->getKey()]);

                if (($before = self::query($business)->where('form_key', $about['form_key'])->first()) !== null) {
                    return $before;
                }
            } else {
                self::assertOpen($row);
                ! $cost && self::hasMoney((array) $row->data) && throw new PressException('cost_right');
            }

            $data = $cost ? $data : self::withoutMoney($data);
            ['rates' => $rates, 'result' => $result] = Estimator::work($business, $data);

            if (! $result['ok']) {
                throw new PressException('missing', [], 'rates');
            }

            $old = $row?->prices();
            $row ??= (new PressEstimate)->forceFill(['business_id' => $business->getKey(), 'serial' => 1 + (int) self::query($business)->max('serial'), 'form_key' => $about['form_key'], 'created_by' => $userId]);
            $row->forceFill(['kind' => $data['kind'], 'name' => $data['name'], 'data' => $data, 'rates' => $rates, 'result' => $result, 'notes' => blank($about['notes'] ?? null) ? null : mb_substr(trim((string) $about['notes']), 0, 1000)] + PressCustomers::of($business, $about, false, false))->save();
            $say = fn (?array $prices) => $prices === null ? null : implode('; ', array_map(fn (array $p) => $p['qty'].' = '.Money::toTaka($p['price']), $prices));
            $fresh = $row->wasRecentlyCreated;
            Audit::record('service.press.estimate.'.($fresh ? 'created' : 'updated'), $row, summary: __('press_estimates.audit.'.($fresh ? 'created' : 'updated'), ['n' => $row->serial, 'name' => $row->name], 'bn'), changes: $fresh ? [] : Audit::compare(['price' => $say($old)], ['price' => $say($row->prices())]), business: $business);

            return $row;
        });
    }

    /** @throws PressException quoted, has_job */
    public static function delete(PressEstimate $given): void
    {
        DB::transaction(function () use ($given) {
            $row = self::lock($given);
            self::assertOpen($row);
            Audit::record('service.press.estimate.deleted', $row, summary: __('press_estimates.audit.deleted', ['n' => $row->serial, 'name' => $row->name], 'bn'), business: $row->business_id);
            $row->delete();
        });
    }

    /**
     * A quotation (M12.07) with one line for each quantity that was picked.
     * Its own pages send it, print it and take the answer of the customer.
     *
     * @param  list<int>  $picked  numbers of the quantities, from 0
     * @param  array<string, mixed>  $who  customer_name and mobile, when the estimate has nobody yet
     * @param  string|null  $addTo  a draft of the same customer (drafts()) to put it into, so that several products are one quotation
     *
     * @throws PressException option, name, customer|\App\Modules\Quotations\Support\QuotationException
     */
    public static function quote(Business $business, PressEstimate $given, array $picked, array $who, string $userId, ?string $addTo = null): Quotation
    {
        return DB::transaction(function () use ($business, $given, $picked, $who, $userId, $addTo) {
            $row = self::lock($given);

            // Pressed twice, or by two people: there is one quotation.
            if (($there = $row->liveQuotation()) !== null) {
                return $there;
            }
            if (PressJob::query()->withoutGlobalScope('business')->where('estimate_id', $row->getKey())->where('state', '<>', PressJob::CANCELLED)->exists()) {
                throw new PressException('has_job');
            }

            $prices = $row->prices();
            $picked = array_values(array_unique(array_filter($picked, fn ($n) => isset($prices[$n]))));
            $picked === [] && throw new PressException('option', [], 'options');
            $customer = PressCustomers::of($business, $row->party_id === null && blank($row->customer_name) ? $who : ['party_id' => $row->party_id, 'customer_name' => $row->customer_name, 'mobile' => $row->mobile], false, true);
            $lines = array_map(fn (int $n) => ['name' => $row->name, 'spec' => $row->spec()->line(), 'qty' => $prices[$n]['qty'], 'price' => $prices[$n]['price']], $picked);
            $into = $addTo === null ? null : self::drafts($business, $row->forceFill($customer))->firstWhere('id', $addTo) ?? throw new PressException('draft', [], 'into');
            $quotation = self::quotation($business, $lines, $customer, $userId, $into);
            $row->forceFill(['quotation_id' => $quotation->getKey(), 'quoted_options' => $picked, 'quoted_line' => $quotation->lines()->max('line_no') - count($picked) + 1] + $customer)->save();
            Audit::record('service.press.estimate.quoted', $row, summary: __('press_estimates.audit.quoted', ['n' => $row->serial, 'number' => $quotation->number], 'bn'), business: $business);
            $given->setRawAttributes($row->getAttributes(), true)->setRelation('quotation', $quotation);

            return $quotation;
        });
    }

    /**
     * The quotation of printing work, for an estimate and for a job without one (Jobs::quote()).
     *
     * @param  list<array{name: string, spec: string, qty: int, price: int}>  $lines  price in paisa for all of the quantity
     * @param  array{party_id: ?string, customer_name: ?string, mobile: ?string}  $customer
     * @param  Quotation|null  $into  the lines go under those of this draft
     */
    public static function quotation(Business $business, array $lines, array $customer, string $userId, ?Quotation $into = null): Quotation
    {
        $item = PressItems::work($business);
        $today = PressSettings::today();

        $items = array_map(function (array $line) use ($item) {
            // The sum has to be right to the paisa: where the price of one is no whole paisa, the whole job is one line of 1.
            $even = $line['price'] % $line['qty'] === 0;
            $count = $even ? '' : ', '.__('press_estimates.pieces', ['n' => Display::number($line['qty'])]);

            return ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) ($even ? $line['qty'] : 1), 'rate' => Money::toTaka($even ? intdiv($line['price'], $line['qty']) : $line['price']),
                'description' => mb_substr($line['name'], 0, 80).$count.($line['spec'] === '' ? '' : mb_substr(': '.$line['spec'], 0, 200 - mb_strlen(mb_substr($line['name'], 0, 80).$count)))];
        }, $lines);

        if ($into !== null) {
            $old = $into->lines()->get()->map(fn (QuotationLine $l) => ['rate' => Money::toTaka($l->rate_paisa)] + $l->only(['item_id', 'unit_id', 'description', 'qty', 'discount_type', 'discount_value', 'price_source']))->all();

            return Quotations::save($business, $into, ['quote_date' => $into->quote_date->toDateString(), 'valid_until' => $into->valid_until->toDateString(), 'items' => [...$old, ...$items]] + $into->only(['doc_kind', 'party_id', 'prospect_name', 'prospect_mobile', 'notes', 'terms', 'bill_discount_type', 'bill_discount_value']), $userId);
        }

        return Quotations::save($business, null, [
            'doc_kind' => 'quotation', 'party_id' => $customer['party_id'], 'prospect_name' => $customer['customer_name'], 'prospect_mobile' => $customer['mobile'],
            'quote_date' => $today, 'valid_until' => CarbonImmutable::parse($today)->addDays(QuotationSettings::validDays($business))->toDateString(), 'terms' => QuotationSettings::terms($business), 'items' => $items,
        ], $userId);
    }

    /** Drafts made from other estimates for the same customer: this one can go in there. @return Collection<int, Quotation> */
    public static function drafts(Business $business, PressEstimate $row): Collection
    {
        if ($row->party_id === null && blank($row->customer_name)) {
            return collect();
        }

        return Quotation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Quotation::DRAFT)->whereIn('id', self::query($business)->whereNotNull('quotation_id')->select('quotation_id'))
            ->when($row->party_id !== null, fn ($q) => $q->where('party_id', $row->party_id), fn ($q) => $q->whereNull('party_id')->where('prospect_name', $row->customer_name)->where('prospect_mobile', $row->mobile))->orderByDesc('created_at')->limit(5)->get();
    }

    /** The estimate and its quantity a line of a quotation was made from; null when the quotation was changed by hand since. @return array{0: PressEstimate, 1: int}|null */
    public static function behind(Quotation $quotation, QuotationLine $line): ?array
    {
        foreach (PressEstimate::query()->withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())->get() as $row) {
            $option = ((array) $row->quoted_options)[$line->line_no - (int) $row->quoted_line] ?? null;

            if ($option !== null && str_starts_with((string) $line->description, mb_substr($row->name, 0, 80))) {
                return [$row, (int) $option];
            }
        }

        return null;
    }

    /** Quotations are M12: switched on for the business, and allowed to this person. */
    public static function mayQuote(Business $business): bool
    {
        return in_array('M12', CustomFields::modulesOn($business), true) && Access::allows('core.sales.quotation.create');
    }

    /** @return Builder<PressEstimate> */
    public static function query(Business $business): Builder
    {
        return PressEstimate::query()->withoutGlobalScope('business')->where('press_estimates.business_id', $business->getKey());
    }

    /** By the running number, the name of the work, the customer or the mobile. @return Builder<PressEstimate> */
    public static function search(Business $business, string $words): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';
        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');

        return self::query($business)->when($words !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(customer_name) like ?', [$like])
            ->when(preg_match('/^\d{1,9}$/', $words) === 1, fn ($x) => $x->orWhere('serial', (int) $words))
            ->when(strlen($digits) >= 4, fn ($x) => $x->orWhere('mobile', 'like', '%'.$digits.'%'))));
    }

    /** The estimate as it is now, for nobody else until the transaction ends. */
    public static function lock(PressEstimate $given): PressEstimate
    {
        return PressEstimate::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail()->load('quotation');
    }

    /** Can it still be changed or deleted? */
    public static function isOpen(PressEstimate $row): bool
    {
        return $row->liveQuotation() === null && ! PressJob::query()->withoutGlobalScope('business')->where('estimate_id', $row->getKey())->where('state', '<>', PressJob::CANCELLED)->exists();
    }

    /** Were sums written by hand in it that only some may see? @param array<string, mixed> $data */
    public static function hasMoney(array $data): bool
    {
        return ($data['profit_bp'] ?? null) !== null || array_filter((array) ($data['typed']['q'] ?? []), fn ($q) => ($q['cost'] ?? []) !== [] || ($q['price'] ?? null) !== null) !== [];
    }

    private static function assertOpen(PressEstimate $row): void
    {
        if (($q = $row->liveQuotation()) !== null) {
            throw new PressException('quoted', ['number' => $q->number]);
        }
        if (! self::isOpen($row)) {
            throw new PressException('has_job');
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function withoutMoney(array $data): array
    {
        unset($data['profit_bp']);

        foreach (array_keys((array) ($data['typed']['q'] ?? [])) as $n) {
            unset($data['typed']['q'][$n]['cost'], $data['typed']['q'][$n]['price']);
        }

        return $data;
    }
}
