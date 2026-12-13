<?php

namespace App\Modules\Assets\Support;

use Illuminate\Support\Facades\DB;

/**
 * M33.01 Server-made asset codes (BR-M33.01-01, FR-M33.01-02): the next
 * number of the business and prefix, taken under a row lock in
 * asset_code_sequences, so two saves at once never get the same code and a
 * deleted asset's code is never given again. "PL-004", "MC-001".
 * Added by hand. Call inside the transaction that saves the asset.
 */
class AssetCodes
{
    public static function next(string $businessId, string $type): string
    {
        $prefix = AssetTypes::prefix($type);
        $digits = (int) config('hisabdali.assets.code_digits');

        return DB::transaction(function () use ($businessId, $prefix, $digits) {
            $row = DB::table('asset_code_sequences')
                ->where('business_id', $businessId)->where('prefix', $prefix)
                ->lockForUpdate()->first();

            if ($row === null) {
                // First asset of this prefix: start after any code already used (imported rows).
                $last = self::highestUsed($businessId, $prefix);
                DB::table('asset_code_sequences')->insertOrIgnore([
                    'business_id' => $businessId, 'prefix' => $prefix, 'last_number' => $last,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $row = DB::table('asset_code_sequences')
                    ->where('business_id', $businessId)->where('prefix', $prefix)
                    ->lockForUpdate()->first();
            }

            $number = (int) $row->last_number + 1;
            DB::table('asset_code_sequences')->where('id', $row->id)->update(['last_number' => $number, 'updated_at' => now()]);

            return $prefix.'-'.str_pad((string) $number, $digits, '0', STR_PAD_LEFT);
        });
    }

    private static function highestUsed(string $businessId, string $prefix): int
    {
        $codes = DB::table('assets')->where('business_id', $businessId)
            ->where('code', 'like', $prefix.'-%')->pluck('code');

        $max = 0;

        foreach ($codes as $code) {
            if (preg_match('/-(\d+)$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $max;
    }
}
