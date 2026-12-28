<?php

namespace App\Modules\MfsRecharges\Database\Seeders;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\MfsEntries\Support\Entries;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsRecharges\Support\Loads;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M65.04 Balance bought and recharge sold today for the নমুনা counter of MfsAgentDemoSeeder; every figure is invented. Added by hand (batch 39). */
final class MfsRechargeDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $floats = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->inUse()->where('kind', MfsFloat::RECHARGE)->get();

        if ($floats->isEmpty() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'recharge_load')->exists()) {
            return;
        }

        $first = $floats->first();
        $key = fn (): string => (string) Str::uuid();
        Loads::write($business, ['float_id' => (string) $first->getKey(), 'account_id' => (string) Drawer::of($business)->account_id, 'paid_paisa' => 1000_00, 'got_paisa' => 1020_00, 'day' => CarbonImmutable::now('Asia/Dhaka')->toDateString(), 'key' => $key()], $userId);

        foreach ([[50_00, []], [100_00, []], [48_00, ['taken' => 50_00]]] as [$paisa, $more]) {
            Entries::write($business, $first, 'recharge', $paisa, 1, $more + ['key' => $key()], $userId);
        }
    }
}
