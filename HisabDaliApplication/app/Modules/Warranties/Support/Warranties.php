<?php

namespace App\Modules\Warranties\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Documents\Support\ExpiryMath;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Serials\Models\SerialMove;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\Missing;
use App\Modules\Serials\Support\Serials;
use App\Modules\Warranties\Models\Warranty;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M63.02 The only writer of warranties. follow($sale) brings the warranties
 * of a sale up to its papers: one for each piece with a number, one for the
 * whole of a line without, with the terms the good had on the day they were
 * made; void when the sale is taken back or the thing came back.
 *
 * For other modules: Warranties::now($b, $number) is the warranty that runs
 * today for the piece with this IMEI or serial, or null. The last day is the
 * same day so many months later (31 August and 6 months: 28 February) and
 * counts. Added by hand (batch 38).
 */
final class Warranties
{
    /** The warranty that runs today for the piece with this number, if any. */
    public static function now(Business $b, string $number): ?Warranty
    {
        $unit = Serials::find($b, $number);

        return $unit === null ? null : Warranty::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('serial_unit_id', $unit->getKey())->where('state', Warranty::ACTIVE)
            ->where('starts_on', '<=', self::today())->where('ends_on', '>=', self::today())->with(['item', 'center', 'sale'])->latest('starts_on')->first();
    }

    /** Up to the papers of the sale; may be called as often as one likes. */
    public static function follow(Voucher $sale): void
    {
        if ($sale->voucher_type !== 'sale') {
            return;
        }

        $sale = Voucher::query()->withoutGlobalScope('business')->findOrFail($sale->getKey());
        $have = Warranty::query()->withoutGlobalScope('business')->where('voucher_id', $sale->getKey())->with('unit')->lockForUpdate()->get();

        if ($sale->status !== Voucher::POSTED) {
            Warranty::query()->withoutGlobalScope('business')->whereIn('id', $have->modelKeys())->update(['state' => Warranty::VOID, 'updated_at' => now()]);

            return;
        }

        $lines = VoucherLine::withoutGlobalScope('business')->where('voucher_id', $sale->getKey())->where('line_kind', VoucherLine::ITEM)->orderBy('line_no')->get();
        $goods = PhoneGood::query()->withoutGlobalScope('business')->whereIn('item_id', $lines->pluck('item_id')->unique())->get()->keyBy('item_id');

        if ($goods->isEmpty() || ! ModuleSwitch::on(Business::query()->findOrFail($sale->business_id), 'M63')) {
            return;
        }

        $sold = SerialMove::query()->withoutGlobalScope('business')->where('voucher_id', $sale->getKey())->where('kind', 'sold')->whereNull('undone_at')->get()->groupBy('voucher_line_id');
        $units = SerialUnit::query()->withoutGlobalScope('business')->whereIn('id', $sold->flatten()->pluck('serial_unit_id'))->get()->keyBy('id');
        $missing = Missing::ofSale($sale);

        foreach ($lines as $line) {
            $good = $goods[$line->item_id] ?? null;
            $here = $have->where('voucher_line_id', $line->getKey());
            // The terms of the day of the sale: those that stand already, else those of the good now.
            $terms = $here->isNotEmpty() ? self::termsOf($here->first()) : ($good === null ? null : self::termsFor($good, $sale->voucher_date->toDateString()));

            if ($terms === null) {
                continue;
            }

            foreach ($sold->get($line->getKey(), collect()) as $move) {
                $unit = $units[$move->serial_unit_id];
                $row = $here->firstWhere('serial_unit_id', $unit->getKey()) ?? self::make($sale, $line, $terms, $unit, 1);
                self::set($row, 1, (string) $unit->sale_line_id === (string) $line->getKey() ? 0 : 1);
            }

            $numbered = data_get($line->meta, 'serials_wanted') !== null;
            $loose = $numbered ? (float) ($missing[$line->getKey()]['missing'] ?? 0) : (float) $line->qty_base;
            $row = $here->firstWhere('serial_unit_id', null);

            if ($numbered && $loose <= 0) {
                $row?->delete(); // all its pieces have a warranty of their own now
            } else {
                self::set($row ?? self::make($sale, $line, $terms, null, $loose), $loose, $numbered ? 0 : self::back($line));
            }
        }
    }

    /**
     * Changed with a word: until when, by whom, where, what it does not cover.
     *
     * @param  array{given_by: string, ends_on: string, replace_until?: ?string, service_center_id?: ?string, words?: ?string, note: string}  $data
     */
    public static function change(Business $b, Warranty $row, array $data): void
    {
        DB::transaction(function () use ($b, $row, $data) {
            $row = Warranty::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->lockForUpdate()->findOrFail($row->getKey());
            $row->forceFill(['given_by' => $data['given_by'], 'ends_on' => $data['ends_on'], 'replace_until' => $data['replace_until'] ?? null, 'service_center_id' => $data['service_center_id'] ?? null, 'words' => $data['words'] ?? null, 'note' => $data['note']]);
            $changed = array_keys($row->getDirty());
            $row->save();
            $changed === [] || Audit::record('commerce.phone_shop.warranty.updated', $row, summary: (string) __('warranties.audit.changed', ['name' => $row->auditLabel()], 'bn'), meta: ['fields' => $changed, 'ends_on' => $data['ends_on']], business: $b);
        });
    }

    /** The same day so many months later, inside the month (the sums of M34.02). */
    public static function lastDay(string $from, int $months): string
    {
        return CarbonImmutable::parse(ExpiryMath::endDate($from, $months))->addDay()->toDateString();
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // ------------------------------------------------------------------ steps

    /** @return array<string, mixed>|null */
    private static function termsFor(PhoneGood $good, string $day): ?array
    {
        if ($good->warranty_by === 'none' || (! $good->warranty_months && ! $good->replace_days)) {
            return null;
        }

        $replace = $good->replace_days ? CarbonImmutable::parse($day)->addDays($good->replace_days)->toDateString() : null;

        return ['given_by' => $good->warranty_by, 'service_center_id' => $good->service_center_id, 'starts_on' => $day, 'ends_on' => $good->warranty_months ? self::lastDay($day, $good->warranty_months) : $replace, 'replace_until' => $replace, 'words' => $good->warranty_words];
    }

    /** @return array<string, mixed> */
    private static function termsOf(Warranty $w): array
    {
        return ['given_by' => $w->given_by, 'service_center_id' => $w->service_center_id, 'starts_on' => $w->starts_on->toDateString(), 'ends_on' => $w->ends_on->toDateString(), 'replace_until' => $w->replace_until?->toDateString(), 'words' => $w->words];
    }

    /** @param array<string, mixed> $terms */
    private static function make(Voucher $sale, VoucherLine $line, array $terms, ?SerialUnit $unit, float $qty): Warranty
    {
        $row = new Warranty;
        $row->forceFill(['business_id' => $sale->business_id, 'voucher_id' => $sale->getKey(), 'voucher_line_id' => $line->getKey(), 'item_id' => $line->item_id, 'serial_unit_id' => $unit?->getKey(), 'qty' => $qty] + $terms)->save();

        return $row;
    }

    private static function set(Warranty $row, float $qty, float $back): void
    {
        $row->forceFill(['qty' => $qty, 'qty_back' => $back, 'state' => $back >= $qty ? Warranty::VOID : Warranty::ACTIVE])->save();
    }

    private static function back(VoucherLine $line): float
    {
        return (float) VoucherLine::withoutGlobalScope('business')->join('vouchers as v', 'v.id', '=', 'voucher_lines.voucher_id')->where('voucher_lines.ref_line_id', $line->getKey())->where('v.voucher_type', 'sale_return')->where('v.status', Voucher::POSTED)->sum('voucher_lines.qty_base');
    }
}
