<?php

namespace App\Modules\TailorOrders\Database\Seeders;

use App\Models\Business;
use App\Modules\TailorMeasures\Support\Garments;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorOrders\Support\OrderMoney;
use App\Modules\TailorOrders\Support\Orders;
use App\Modules\TailorWork\Support\Work;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M62.02 and M62.03, called by ClothGoods' ClothShopDemoSeeder inside the open shop: charges, measurements and four orders in different steps. People, figures and sums are invented. Does nothing when there are orders. Added by hand (batch 37). */
final class TailorDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (TailorOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        DB::transaction(function () use ($business, $userId) {
            Garments::start($business, $userId);
            $garments = Garments::of($business)->keyBy('key');

            // Sample charges in taka.
            foreach (['panjabi' => 450, 'pyjama' => 250, 'shirt' => 400, 'pants' => 450, 'salwar' => 250, 'kameez' => 450, 'blouse' => 350, 'borka' => 600] as $key => $taka) {
                $g = $garments[$key];
                $garments[$key] = Garments::save($business, $g, ['name_bn' => $g->name_bn, 'name_en' => $g->name_en, 'days' => $g->days, 'sort' => $g->sort, 'wage_paisa' => $taka * 100, 'places' => array_column($g->fields, 'key')], $userId);
            }

            $day = fn (int $ahead) => CarbonImmutable::now('Asia/Dhaka')->addDays($ahead)->toDateString();
            $line = fn (string $key, int $pieces, array $figures, array $more = []) => $more + ['garment_id' => (string) $garments[$key]->getKey(), 'pieces' => $pieces, 'figures' => $figures];
            $take = fn (string $name, string $mobile, array $lines, array $more = []) => Orders::create($business, $more + ['name' => $name, 'mobile' => $mobile, 'lines' => $lines, 'notes' => 'নমুনা তথ্য', 'form_key' => (string) Str::uuid(), 'own_figures' => true, 'own_price' => true], $userId);
            $panjabi = ['length' => '40', 'chest' => '42', 'shoulder' => '18', 'sleeve' => '24.5', 'collar' => '15.5'];
            $kameez = ['length' => '42', 'chest' => '38', 'waist' => '34', 'hip' => '40', 'shoulder' => '14.5', 'sleeve' => '18'];

            // Taken, nothing cut.
            $take('আবদুল মালেক (নমুনা)', '+8801911000671', [$line('panjabi', 2, $panjabi, ['cloth_words' => 'সাদা, পাঁচ গজ', 'swatch' => true]), $line('panjabi', 1, ['length' => '28', 'chest' => '30', 'shoulder' => '13'], ['for_whom' => 'ছেলে'])], ['trial_on' => $day(4), 'due_on' => $day(7), 'amount' => '500']);
            // Being sewn, the trial is today.
            $sewn = $take('শিউলি আক্তার (নমুনা)', '+8801911000672', [$line('kameez', 1, $kameez, ['model' => 'গোল গলা', 'sit' => 'একটু ঢিলা']), $line('salwar', 1, ['length' => '38', 'waist' => '34'])], ['trial_on' => $day(0), 'due_on' => $day(2), 'urgent' => true, 'urgent_paisa' => 10000]);
            self::steps($sewn, 3, $userId);
            // Ready.
            $ready = $take('জসিম উদ্দিন (নমুনা)', '+8801911000673', [$line('shirt', 2, ['length' => '29', 'chest' => '41', 'shoulder' => '17.5', 'sleeve' => '23'])], ['due_on' => $day(1), 'amount' => '300']);
            self::steps($ready, 3, $userId);
            // Handed over, a part of the money is left.
            $given = $take('রোকেয়া বেগম (নমুনা)', '+8801911000674', [$line('blouse', 2, ['length' => '15', 'chest' => '36'])], ['due_on' => $day(0), 'amount' => '200']);
            self::steps($given, 3, $userId);
            OrderMoney::deliver($given->refresh(), $given->pieces()->pluck('id')->map(fn ($id) => (string) $id)->all(), ['form_key' => (string) Str::uuid(), 'amount' => '300'], $userId);
        });
    }

    private static function steps(TailorOrder $order, int $times, string $userId): void
    {
        for ($i = 0; $i < $times; $i++) {
            Work::step($order, $order->pieces()->get()->mapWithKeys(fn (TailorPiece $p) => [(string) $p->getKey() => $p->step])->all(), $userId);
        }
    }
}
