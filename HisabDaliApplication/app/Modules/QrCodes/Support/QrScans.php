<?php

namespace App\Modules\QrCodes\Support;

use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Models\QrScan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M35.02 How often a page was opened, by day. No address, phone, person or
 * time is kept, so it is openings and not people. Added by hand (batch 18).
 */
final class QrScans
{
    /** One more today. Never stops the page. */
    public static function add(QrCode $code): void
    {
        try {
            DB::table('qr_scans')->upsert(
                [['id' => (string) Str::uuid7(), 'business_id' => $code->business_id, 'qr_code_id' => $code->getKey(), 'day' => self::today()->toDateString(), 'scans' => 1]],
                ['qr_code_id', 'day'],
                ['scans' => DB::raw('qr_scans.scans + 1')],
            );
        } catch (Throwable $e) {
            Log::warning('qr_codes.scan failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Openings of each code in the last days and ever.
     *
     * @param  list<string>  $ids
     * @return array<string, array{recent: int, all: int}>
     */
    public static function sums(array $ids): array
    {
        $rows = $ids === [] ? collect() : QrScan::withoutGlobalScope('business')->toBase()->whereIn('qr_code_id', $ids)->groupBy('qr_code_id')
            ->selectRaw('qr_code_id, SUM(scans) AS total, SUM(CASE WHEN day > ? THEN scans ELSE 0 END) AS recent', [self::from()->subDay()->toDateString()])->get()->keyBy('qr_code_id');

        return collect($ids)->mapWithKeys(fn (string $id) => [$id => ['recent' => (int) ($rows[$id]->recent ?? 0), 'all' => (int) ($rows[$id]->total ?? 0)]])->all();
    }

    /** Openings of all codes of a business in the last days. */
    public static function ofBusiness(string $businessId): int
    {
        return (int) QrScan::withoutGlobalScope('business')->where('business_id', $businessId)->where('day', '>=', self::from()->toDateString())->sum('scans');
    }

    /** Every one of the last days, also those with none. @return array<string, int> Y-m-d => openings */
    public static function days(QrCode $code): array
    {
        $rows = QrScan::withoutGlobalScope('business')->toBase()->where('qr_code_id', $code->getKey())->where('day', '>=', self::from()->toDateString())->pluck('scans', 'day');
        $out = [];

        for ($day = self::from(); $day->lessThanOrEqualTo(self::today()); $day = $day->addDay()) {
            $out[$day->toDateString()] = (int) ($rows[$day->toDateString()] ?? 0);
        }

        return $out;
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka')->startOfDay();
    }

    private static function from(): CarbonImmutable
    {
        return self::today()->subDays((int) QrSettings::get('chart_days') - 1);
    }
}
