<?php

namespace App\Modules\AiCredits\Database\Seeders;

use App\Modules\AiCredits\Models\AiCreditPack;
use Illuminate\Database\Seeder;

/**
 * M32.07 The starting AI credit packs. The plan has no prices for AI credit:
 * these are proposals to be confirmed by the product owner, and the admin
 * can change every one at /admin/ai_credit_packs. Bigger packs cost less per
 * credit (৳১.০০ down to about ৳০.৬৪). Safe for every environment. Running it
 * again adds nothing (matched by credits) and never changes a price the
 * admin set.
 */
class AiCreditPackSeeder extends Seeder
{
    /** credits, bonus, name bn, name en, price in paisa, sort */
    public const PACKS = [
        [100, 0, '১০০ ক্রেডিট', '100 credits', 10000, 10],
        [300, 0, '৩০০ ক্রেডিট', '300 credits', 27000, 20],
        [1000, 50, '১,০০০ ক্রেডিট', '1,000 credits', 80000, 30],
        [3000, 300, '৩,০০০ ক্রেডিট', '3,000 credits', 210000, 40],
    ];

    public function run(): void
    {
        foreach (self::PACKS as [$credits, $bonus, $bn, $en, $paisa, $sort]) {
            if (AiCreditPack::query()->where('credits', $credits)->exists()) {
                continue;
            }

            $pack = new AiCreditPack(['name_bn' => $bn, 'name_en' => $en, 'credits' => $credits, 'bonus_credits' => $bonus, 'sort' => $sort]);
            $pack->forceFill(['price_paisa' => $paisa, 'status' => AiCreditPack::ACTIVE])->save();
        }
    }
}
