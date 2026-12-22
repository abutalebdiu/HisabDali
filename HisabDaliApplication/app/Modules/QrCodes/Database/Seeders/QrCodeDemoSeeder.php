<?php

namespace App\Modules\QrCodes\Database\Seeders;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Modules\Lots\Models\Lot;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrConsents;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo QR codes (M35.01 to M35.03) for "রহিম খামার": module M35 is
 * switched on, the farm agreed to show its name, and the farm, one machine
 * and one harvest lot have a code with a few openings. Run it after the farm,
 * machinery, harvest and lot demos. Safe to run again. Added by hand (batch 18).
 */
class QrCodeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $farm = Business::query()->where('name', 'রহিম খামার')->where('status', 'active')->first();
        $member = $farm === null ? null : Membership::withoutGlobalScope('business')->where('business_id', $farm->id)->where('user_id', $farm->owner_id)->first();

        if ($farm === null || $member === null) {
            $this->command?->warn('QrCodeDemoSeeder: রহিম খামার is missing; no demo QR codes.');

            return;
        }

        if (QrCode::withoutGlobalScope('business')->where('business_id', $farm->id)->exists()) {
            return;
        }

        BusinessModule::query()->updateOrCreate(['business_id' => $farm->id, 'module' => 'M35'], ['enabled' => true]);
        CurrentBusiness::set($farm, $member);

        try {
            $owner = (string) $farm->owner_id;
            QrConsents::give($farm, $owner);
            $records = array_filter([
                $farm,
                Asset::query()->active()->where('asset_type', '!=', 'land')->orderBy('code')->first(),
                Lot::query()->where('source_type', 'harvest')->where('status', Lot::OPEN)->orderBy('lot_no')->first(),
            ]);
            $today = CarbonImmutable::now('Asia/Dhaka');

            foreach (array_values($records) as $i => $record) {
                $code = QrCodes::make($farm, $record, $owner);

                if ($record instanceof Lot) {
                    QrCodes::show($code, ['variety' => true, 'grade' => true, 'area' => true, 'harvest' => true, 'pesticide' => true, 'farm_name' => true]);
                }

                foreach ([1, 2, 4, 6, 9] as $n => $back) {
                    DB::table('qr_scans')->insert(['id' => (string) Str::uuid7(), 'business_id' => $farm->id, 'qr_code_id' => $code->id,
                        'day' => $today->subDays($back + $i)->toDateString(), 'scans' => 2 + ($n * 3 + $i) % 7]);
                }
            }
        } finally {
            CurrentBusiness::clear();
        }
    }
}
