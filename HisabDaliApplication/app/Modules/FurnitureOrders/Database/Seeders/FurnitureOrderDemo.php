<?php

namespace App\Modules\FurnitureOrders\Database\Seeders;

use App\Models\Business;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Support\FurnitureMoney;
use App\Modules\FurnitureOrders\Support\FurnitureOrders;
use App\Modules\Instalments\Support\InstalmentMath;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\SalePlans\Support\SalePlans;
use App\Modules\Sales\Support\SalesBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M71.01 and M71.04 in "নমুনা ফার্নিচার ঘর": a quote, an order with an advance in the making, one that is ready, and one delivered whose rest is paid by instalments. Invented and marked নমুনা. Safe to run again. Added by hand (batch 42). */
final class FurnitureOrderDemo
{
    public static function fill(Business $b, string $userId): void
    {
        if (FurnitureOrders::query($b)->exists()) {
            return;
        }

        DB::transaction(function () use ($b, $userId) {
            $now = CarbonImmutable::now('Asia/Dhaka');
            $day = fn (int $n) => $now->addDays($n)->toDateString();
            $was = Carbon::getTestNow();
            $piece = fn (string $what, int $taka, int $qty = 1, array $more = []) => $more + ['what' => $what, 'qty' => $qty, 'unit' => 'inch', 'wood' => 'মেহগনি', 'finish' => 'লেকার পালিশ', 'price_paisa' => $taka * 100];
            $make = fn (array $data) => FurnitureOrders::create($b, $data + ['form_key' => (string) Str::uuid()], $userId);
            // Each paper is written on its own day, as a person would have done it.
            $at = function (int $n, callable $do) use ($now) {
                Carbon::setTestNow($now->addDays($n));

                return $do();
            };

            try {
                $at(-2, fn () => $make(['quote' => true, 'name' => 'নমুনা ক্রেতা রফিক', 'valid_until' => $day(12), 'pieces' => [$piece('ডাইনিং টেবিল', 32000, 1, ['length' => '72', 'width' => '40', 'height' => '30']), $piece('চেয়ার', 4500, 6)]]));

                $at(-6, function () use ($make, $piece, $day, $userId) {
                    $making = $make(['name' => 'নমুনা ক্রেতা হাসান', 'mobile' => null, 'ready_on' => $day(9), 'note' => 'নমুনা অর্ডার', 'amount' => '15000', 'pieces' => [$piece('বক্স খাট', 48000, 1, ['length' => '84', 'width' => '72', 'wood' => 'সেগুন', 'design' => 'মাথার দিকে গোলাপ নকশা'])]]);
                    FurnitureOrders::fits($making, true, $userId);
                    FurnitureOrders::step($making, FurnitureOrder::MAKING);
                });

                $ready = $at(-15, fn () => $make(['name' => 'নমুনা ক্রেতা সালমা', 'ready_on' => $day(1), 'amount' => '8000', 'pieces' => [$piece('আলমারি', 26000, 1, ['length' => '48', 'width' => '20', 'height' => '78'])]]));
                $at(-1, fn () => FurnitureOrders::step($ready, FurnitureOrder::READY));

                $given = $at(-40, fn () => $make(['name' => 'নমুনা ক্রেতা জামাল', 'ready_on' => $day(-20), 'amount' => '10000', 'pieces' => [$piece('সোফা সেট', 40000, 1, ['finish' => 'হাতে পালিশ'])]]));
                $at(-20, function () use ($b, $given, $userId, $day) {
                    FurnitureMoney::bill($given, ['form_key' => (string) Str::uuid(), 'delivered' => true], $userId);
                    $rows = array_map(fn (int $paisa, int $i) => ['due_on' => $day(-20 + 30 * ($i + 1)), 'paisa' => $paisa], InstalmentMath::equal(SalesBook::openOn($given->fresh()->bill), 3), [0, 1, 2]);
                    SalePlans::make($b, ['form_key' => (string) Str::uuid(), 'sale_id' => (string) $given->fresh()->voucher_id, 'rows' => $rows, 'freq' => 'monthly', 'note' => 'নমুনা'], $userId);
                });
            } finally {
                Carbon::setTestNow($was);
            }
        });
    }

    /** What the demo has to have, for its test. @return array{orders: int, plans: int} */
    public static function count(Business $b): array
    {
        return ['orders' => FurnitureOrders::query($b)->count(), 'plans' => SalePlan::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->count()];
    }
}
