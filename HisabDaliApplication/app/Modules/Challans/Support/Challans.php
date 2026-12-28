<?php

namespace App\Modules\Challans\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Challans\Models\Challan;
use App\Modules\Challans\Models\ChallanLine;
use App\Modules\Parties\Models\Party;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\Quotations\Support\DocSeries;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * M12.09 The one way challans change. Added by hand.
 *
 *  - source(): the lines a challan can be made from: a posted sale's item
 *    lines (SalesBook::lines) or an M12.07 sales order's lines, each with
 *    what earlier challans (not cancelled) delivered and what is left. A
 *    sale made from an order is delivered from that order, so the same
 *    goods are never on two challans.
 *  - create(): partial delivery allowed; never more than what is left;
 *    number DC-; the receiver starts as the customer.
 *  - deliver(): prepared → delivered, with the receiver's signature or
 *    photo kept on the private disk (optional); cancel(): with a reason,
 *    which frees its quantities.
 *  - A challan never moves stock: the sale already did (FR note on the page).
 */
final class Challans
{
    public static function disk(): Filesystem
    {
        return Storage::disk((string) ChallanSettings::get('proof_disk'));
    }

    /**
     * What a challan can be made from.
     *
     * @return array{type: string, sale: ?Voucher, order: ?Quotation, party: ?Party, number: string, date: string, lines: list<array{id: string, item_id: string, unit_id: string, description: string, qty: int, delivered: int, left: int, unit: ?Unit}>}
     *
     * @throws ChallanException
     */
    public static function source(Business $business, string $type, string $id, bool $lock = false): array
    {
        $businessId = (string) $business->getKey();

        if ($type === Challan::FROM_SALE) {
            $lock && \App\Modules\BuildQuotes\Support\QuoteSite::lockOrder($id); // the order before its bill, as taking the bill back does (batch 39)
            $sale = Voucher::withoutGlobalScope('business')->where('business_id', $businessId)->where('voucher_type', 'sale')
                ->when($lock, fn ($q) => $q->lockForUpdate())->find($id);

            if (! $sale) {
                throw new ChallanException('source_missing', [], 'source');
            }
            if ($sale->status !== SalesBook::POSTED) {
                throw new ChallanException('sale_reversed', ['number' => $sale->number], 'source');
            }

            $link = QuotationLink::withoutGlobalScope('business')->where('business_id', $businessId)
                ->where('kind', QuotationLink::INVOICE)->where('voucher_id', $sale->getKey())->with('quotation')->first();
            // Batch 39 (M64.05): goods of a big order of building materials go bill by bill, each to its site; then the order itself has no challan.
            if ($link && $link->quotation && ! \App\Modules\BuildQuotes\Support\QuoteSite::byBills($link->quotation, $lock)) {
                throw new ChallanException('sale_from_order', ['number' => $sale->number, 'order' => $link->quotation->displayNumber()], 'source');
            }

            $rows = SalesBook::lines($sale, 'item')->map(fn ($l) => [
                'id' => (string) $l->id,
                'item_id' => (string) $l->item_id,
                'unit_id' => (string) $l->unit_id,
                'description' => (string) $l->description,
                'qty' => Num::parse((string) $l->qty, Num::QTY),
            ])->all();

            $party = $sale->party_id ? Party::withoutGlobalScope('business')->find($sale->party_id) : null;

            return self::withDelivered([
                'type' => $type, 'sale' => $sale, 'order' => null, 'party' => $party,
                'number' => (string) $sale->number, 'date' => $sale->voucher_date->format('Y-m-d'),
            ], $rows);
        }

        if ($type === Challan::FROM_ORDER) {
            $order = Quotation::withoutGlobalScope('business')->where('business_id', $businessId)
                ->when($lock, fn ($q) => $q->lockForUpdate())->find($id);

            if (! $order) {
                throw new ChallanException('source_missing', [], 'source');
            }
            if (! $order->isOrder()) {
                throw new ChallanException('not_an_order', ['number' => $order->number], 'source');
            }
            if (\App\Modules\BuildQuotes\Support\QuoteSite::hasBillChallans($order)) {
                throw new ChallanException('order_by_bills', ['number' => $order->displayNumber()], 'source');
            }

            $rows = QuotationLine::withoutGlobalScope('business')->where('quotation_id', $order->getKey())->orderBy('line_no')->get()
                ->map(fn (QuotationLine $l) => [
                    'id' => (string) $l->id,
                    'item_id' => (string) $l->item_id,
                    'unit_id' => (string) $l->unit_id,
                    'description' => (string) $l->description,
                    'qty' => $l->qtyMilli(),
                ])->all();

            $party = $order->party_id ? Party::withoutGlobalScope('business')->find($order->party_id) : null;

            return self::withDelivered([
                'type' => $type, 'sale' => null, 'order' => $order, 'party' => $party,
                'number' => $order->displayNumber(), 'date' => ($order->ordered_on ?? $order->quote_date)->format('Y-m-d'),
            ], $rows);
        }

        throw new ChallanException('source_missing', [], 'source');
    }

    /**
     * Delivered so far per source line (thousandths), from challans that are not cancelled.
     *
     * @param  list<string>  $sourceLineIds
     * @return array<string, int>
     */
    public static function delivered(array $sourceLineIds): array
    {
        if ($sourceLineIds === []) {
            return [];
        }

        $out = [];
        $rows = ChallanLine::withoutGlobalScope('business')
            ->join('challans', 'challans.id', '=', 'challan_lines.challan_id')
            ->whereIn('challan_lines.source_line_id', $sourceLineIds)
            ->where('challans.status', '!=', Challan::CANCELLED)
            ->get(['challan_lines.source_line_id', 'challan_lines.qty']);

        foreach ($rows as $row) {
            $key = (string) $row->source_line_id;
            $out[$key] = ($out[$key] ?? 0) + Num::parse((string) $row->qty, Num::QTY);
        }

        return $out;
    }

    /**
     * Make a challan.
     *
     * @param  array<string, mixed>  $data  challan_date, delivered_to_name, delivered_to_mobile, delivered_to_address, vehicle_note, notes, lines (source line id => qty)
     *
     * @throws ChallanException
     */
    public static function create(Business $business, string $type, string $sourceId, array $data, ?string $userId): Challan
    {
        return DB::transaction(function () use ($business, $type, $sourceId, $data, $userId) {
            $source = self::source($business, $type, $sourceId, lock: true);
            $date = (string) $data['challan_date'];

            if ($date < $source['date']) {
                throw new ChallanException('before_source', ['date' => Display::date(\Carbon\Carbon::parse($source['date']))], 'challan_date');
            }

            $typed = (array) ($data['lines'] ?? []);
            $lines = [];

            foreach ($source['lines'] as $row) {
                $want = filled($typed[$row['id']] ?? null) ? Num::parse((string) $typed[$row['id']], Num::QTY) : 0;

                if ($want <= 0) {
                    continue;
                }
                if ($want > $row['left']) {
                    throw new ChallanException('over_left', [
                        'item' => $row['description'],
                        'left' => Display::quantity(Num::format($row['left'], 3)),
                    ], 'lines.'.$row['id']);
                }

                $lines[] = [
                    'line_no' => count($lines) + 1,
                    'source_line_id' => $row['id'],
                    'item_id' => $row['item_id'],
                    'unit_id' => $row['unit_id'],
                    'description' => mb_substr($row['description'], 0, 200),
                    'qty' => Num::format($want, 3),
                ];
            }

            if ($lines === []) {
                throw new ChallanException('nothing_entered', [], 'lines');
            }
            if (count($lines) > (int) ChallanSettings::get('max_lines')) {
                throw new ChallanException('too_many_lines', ['max' => ChallanSettings::get('max_lines')], 'lines');
            }

            $businessId = (string) $business->getKey();
            $challan = new Challan;
            $challan->forceFill([
                'business_id' => $businessId,
                'number' => DocSeries::next($businessId, 'challans', 'number', (string) ChallanSettings::get('prefix'), $date),
                'challan_date' => $date,
                'party_id' => $source['party']?->getKey(),
                'delivered_to_name' => trim((string) $data['delivered_to_name']),
                'delivered_to_mobile' => $data['delivered_to_mobile'] ?? null,
                'delivered_to_address' => $data['delivered_to_address'] ?? null,
                'vehicle_note' => $data['vehicle_note'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => Challan::PREPARED,
                'source_type' => $type,
                'sale_voucher_id' => $source['sale']?->getKey(),
                'quotation_id' => $source['order']?->getKey(),
                'created_by' => $userId,
                'updated_by' => $userId,
            ])->save();

            foreach ($lines as $line) {
                (new ChallanLine)->forceFill([...$line, 'business_id' => $businessId, 'challan_id' => $challan->getKey()])->save();
            }

            Audit::record('core.sales.challan.created', $challan,
                summary: __('challans.audit.created', ['number' => $challan->number, 'source' => $source['number']], 'bn'),
                meta: ['source_type' => $type, 'source_id' => $sourceId, 'lines' => count($lines)],
                business: $business);

            return $challan;
        });
    }

    /**
     * Change the receiver, vehicle, date or note while the challan is prepared.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ChallanException
     */
    public static function update(Challan $challan, array $data, ?string $userId): Challan
    {
        return DB::transaction(function () use ($challan, $data, $userId) {
            $row = self::locked($challan);

            if (! $row->isPrepared()) {
                throw new ChallanException('not_editable', ['status' => __('challans.options.status.'.$row->status)], 'status');
            }

            $sourceDate = $row->source_type === Challan::FROM_SALE
                ? $row->sale?->voucher_date?->format('Y-m-d')
                : ($row->order?->ordered_on ?? $row->order?->quote_date)?->format('Y-m-d');
            if ($sourceDate && (string) $data['challan_date'] < $sourceDate) {
                throw new ChallanException('before_source', ['date' => Display::date(\Carbon\Carbon::parse($sourceDate))], 'challan_date');
            }

            $fields = ['challan_date', 'delivered_to_name', 'delivered_to_mobile', 'delivered_to_address', 'vehicle_note', 'notes'];
            $before = $row->only($fields);
            $row->forceFill([...array_intersect_key($data, array_flip($fields)), 'updated_by' => $userId])->save();

            $changes = [];
            foreach ($fields as $f) {
                $old = $before[$f] instanceof \DateTimeInterface ? $before[$f]->format('Y-m-d') : $before[$f];
                $new = $row->{$f} instanceof \DateTimeInterface ? $row->{$f}->format('Y-m-d') : $row->{$f};
                if ((string) $old !== (string) $new) {
                    $changes[$f] = [$old, $new];
                }
            }

            Audit::record('core.sales.challan.updated', $row, summary: __('challans.audit.updated', ['number' => $row->number], 'bn'), changes: $changes);

            return $row;
        });
    }

    /**
     * Delivered: the goods reached the customer; the receiver's signature or
     * photo may be kept with it (private disk).
     *
     * @throws ChallanException
     */
    public static function deliver(Business $business, Challan $challan, ?string $receivedBy, ?UploadedFile $proof, ?string $userId): Challan
    {
        $stored = $proof ? self::storeProof($business, $proof) : null;

        try {
            return DB::transaction(function () use ($challan, $receivedBy, $stored, $userId) {
                $row = self::locked($challan);

                if (! $row->isPrepared()) {
                    throw new ChallanException('not_prepared', ['status' => __('challans.options.status.'.$row->status)], 'status');
                }

                $row->forceFill([
                    'status' => Challan::DELIVERED,
                    'delivered_at' => now(),
                    'received_by' => filled($receivedBy) ? trim((string) $receivedBy) : null,
                    ...($stored ?? []),
                    'updated_by' => $userId,
                ])->save();

                \App\Modules\SiteDeliveries\Support\Deliveries::followed($row); // batch 38 (M64.03): the delivery to a site is there too

                Audit::record('core.sales.challan.delivered', $row,
                    summary: __('challans.audit.delivered', ['number' => $row->number], 'bn'),
                    changes: ['status' => [Challan::PREPARED, Challan::DELIVERED]],
                    meta: array_filter(['received_by' => $row->received_by, 'proof' => $stored ? true : null]));

                return $row;
            });
        } catch (\Throwable $e) {
            if ($stored) {
                self::disk()->delete($stored['proof_path']);
            }

            throw $e;
        }
    }

    /**
     * Add the receiver's signature or photo to a delivered challan that has none yet.
     *
     * @throws ChallanException
     */
    public static function addProof(Business $business, Challan $challan, UploadedFile $proof, ?string $userId): Challan
    {
        $stored = self::storeProof($business, $proof);

        try {
            return DB::transaction(function () use ($challan, $stored, $userId) {
                $row = self::locked($challan);

                if ($row->status !== Challan::DELIVERED || $row->hasProof()) {
                    throw new ChallanException('proof_not_allowed', [], 'proof');
                }

                $row->forceFill([...$stored, 'updated_by' => $userId])->save();
                Audit::record('core.sales.challan.proof_added', $row, summary: __('challans.audit.proof_added', ['number' => $row->number], 'bn'));

                return $row;
            });
        } catch (\Throwable $e) {
            self::disk()->delete($stored['proof_path']);

            throw $e;
        }
    }

    /**
     * Cancel with a reason; its quantities can be delivered again. The proof file stays (audit).
     *
     * @throws ChallanException
     */
    public static function cancel(Challan $challan, string $reason, ?string $userId): Challan
    {
        return DB::transaction(function () use ($challan, $reason, $userId) {
            $row = self::locked($challan);

            if ($row->status === Challan::CANCELLED) {
                throw new ChallanException('already_cancelled', [], 'reason');
            }
            // Batch 38 (M64.03): a vehicle, its hire or a purchase hangs on it: called off on the page of the delivery.
            if (\App\Modules\SiteDeliveries\Support\Deliveries::holds($row)) {
                throw new ChallanException('site_delivery', ['number' => $row->number], 'reason');
            }

            $old = $row->status;
            $row->forceFill(['status' => Challan::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $reason, 'updated_by' => $userId])->save();

            Audit::record('core.sales.challan.cancelled', $row,
                summary: __('challans.audit.cancelled', ['number' => $row->number], 'bn'),
                changes: ['status' => [$old, Challan::CANCELLED]],
                meta: ['reason' => $reason]);

            return $row;
        });
    }

    /** @param  array<string, mixed>  $source  @param  list<array<string, mixed>>  $rows */
    private static function withDelivered(array $source, array $rows): array
    {
        $done = self::delivered(array_column($rows, 'id'));
        $units = Unit::query()->whereIn('id', array_unique(array_column($rows, 'unit_id')))->get()->keyBy('id');

        $source['lines'] = array_map(fn (array $r) => $r + [
            'delivered' => $done[$r['id']] ?? 0,
            'left' => max(0, $r['qty'] - ($done[$r['id']] ?? 0)),
            'unit' => $units->get($r['unit_id']),
        ], $rows);

        return $source;
    }

    /** @return array{proof_path: string, proof_mime: string, proof_size: int} */
    private static function storeProof(Business $business, UploadedFile $file): array
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $folder = 'businesses/'.$business->getKey().'/challans/'.now('Asia/Dhaka')->format('Y/m');
        $path = self::disk()->putFileAs($folder, $file, (string) Str::uuid7().'.'.$ext);

        if ($path === false) {
            throw new \RuntimeException('Challan proof file could not be stored.');
        }

        return [
            'proof_path' => $path,
            'proof_mime' => mb_substr((string) ($file->getMimeType() ?: $file->getClientMimeType()), 0, 100),
            'proof_size' => (int) $file->getSize(),
        ];
    }

    private static function locked(Challan $challan): Challan
    {
        return Challan::withoutGlobalScope('business')->where('business_id', $challan->business_id)->lockForUpdate()->findOrFail($challan->getKey());
    }
}
