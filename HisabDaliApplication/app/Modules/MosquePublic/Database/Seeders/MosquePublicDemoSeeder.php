<?php

namespace App\Modules\MosquePublic\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\MosquePublic\Support\Months;
use App\Modules\MosquePublic\Support\PublicAccounts;
use App\Modules\MosquePublic\Support\PublicPage;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrFields;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * M48.06 Local demo: the last two months of "নমুনা জামে মসজিদ" are published, the
 * QR code of the mosque is on and shows them. Called by MosqueDemoSeeder after
 * the donations and costs, with the mosque open. Safe to run again. Added by
 * hand (batch 30).
 */
class MosquePublicDemoSeeder extends Seeder
{
    /** Called as fill(): this seeder has nothing to do alone. */
    public function run(): void {}

    public static function fill(Business $business, string $by): void
    {
        if (PublicAccounts::query($business)->exists()) {
            return;
        }

        $first = CarbonImmutable::parse(Months::current().'-01');

        foreach ([2, 1] as $back) {
            $ym = $first->subMonths($back)->format('Y-m');

            try {
                $draft = PublicAccounts::prepare($business, $ym, ['words' => __('mosque_public.demo_words', [], 'bn'), 'show_donors' => true, 'show_sums' => $back === 1], $by);
                PublicAccounts::approve($draft, ['decided_on' => min(CarbonImmutable::parse(Months::last($ym))->addDays(5)->toDateString(), CommunitySettings::today()),
                    'posts' => ['president', 'secretary', 'treasurer'], 'post_words' => PublicAccounts::posts($business) === [] ? 'সভাপতি' : null, 'seen' => PublicAccounts::seal($draft->refresh()), 'self' => true], $by);
            } catch (CommunityException) {
                // Nothing in the books of that month.
            }
        }

        BusinessModule::query()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M35'], ['enabled' => true]);
        $code = PublicPage::current($business) ?? QrCodes::make($business, $business, $by);
        QrCodes::show($code, [QrFields::MOSQUE_ACCOUNTS => true] + QrFields::of($code));
    }
}
