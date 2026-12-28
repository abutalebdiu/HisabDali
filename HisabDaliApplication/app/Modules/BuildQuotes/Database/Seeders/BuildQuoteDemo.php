<?php

namespace App\Modules\BuildQuotes\Database\Seeders;

use App\Models\Business;
use App\Models\Unit;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildQuotes\Support\Quotes;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\SiteCredits\Support\Sites;
use Illuminate\Support\Str;

/** M64.05 For the demo shop of building materials: a quotation for a house that waits, one that became an order, one that was not taken. Invented, marked নমুনা; once only. Called by HardwareDemoSeeder. Added by hand (batch 39). */
final class BuildQuoteDemo
{
    public static function fill(Business $b, string $by): void
    {
        $goods = BuildGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->orderBy('created_at')->get()->keyBy('kind');

        // Its quotations may be there from an earlier run whose table was rolled back.
        if (Quotes::query($b)->exists() || Quotation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists() || ! $goods->has('rod') || ! $goods->has('cement') || ! $goods->has('brick')) {
            return;
        }

        $units = Unit::query()->whereIn('key', ['ton', 'bag', 'thousand'])->pluck('id', 'key');
        $lines = fn (array $of) => array_map(fn (array $l) => ['what' => $goods[$l[0]]->item_id.':'.$units[$l[1]], 'qty' => $l[2], 'rate' => null, 'discount' => $l[3] ?? null], $of);
        $quote = fn (array $data) => Quotes::save($b, null, $data + ['form_key' => (string) Str::uuid(), 'hold_days' => 7, 'carrying' => 'open', 'reprice' => true, 'note' => 'নমুনা'], $by)->quotation;
        $sites = Sites::open($b);

        $wait = $quote(['site_id' => $sites->isEmpty() ? null : (string) $sites->first()->getKey(), 'prospect_name' => $sites->isEmpty() ? 'করিম কন্ট্রাক্টর (নমুনা)' : null, 'work' => '৬ তলা ভবন (নমুনা)', 'carrying' => 'with_us', 'hire' => '6000', 'loading' => 'ওঠানো আমাদের, নামানো গ্রাহকের', 'lines' => $lines([['rod', 'ton', '5', '2000'], ['cement', 'bag', '600'], ['brick', 'thousand', '20']])]);
        Quotations::markSent($wait, 'print', $by);
        $won = $quote(['prospect_name' => 'সেলিম মিয়া (নমুনা)', 'work' => 'দোকানঘর (নমুনা)', 'carrying' => 'own', 'lines' => $lines([['cement', 'bag', '80'], ['brick', 'thousand', '4']])]);
        Quotations::markSent($won, 'print', $by);
        Quotations::accept($won, $by);
        Quotations::order($b, $won, $by);
        $lost = $quote(['prospect_name' => 'হাবিব উল্লাহ (নমুনা)', 'work' => 'সীমানা দেয়াল (নমুনা)', 'lines' => $lines([['brick', 'thousand', '8']])]);
        Quotations::reject($lost, 'অন্য দোকানে কম দামে পেয়েছেন (নমুনা)', $by);
    }
}
