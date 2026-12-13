<?php

namespace App\Modules\Help\Tests;

use App\Modules\Help\Database\Seeders\HelpSeeder;
use App\Modules\Help\Models\AppHelpArticle;
use App\Modules\Help\Support\Feedbacks;
use App\Modules\Help\Support\HelpMarkup;
use App\Modules\Help\Support\HelpVersion;
use App\Modules\Help\Support\Screens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M01.07 The rules behind the pages: allowed markup (BR-02), the page list,
 * the helpful share (BR-06), the mobile-number check in replies, and the
 * seeder (published articles and the five-step welcome tour, run twice
 * without doubling). Written by hand.
 */
class HelpRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowed_markup(): void
    {
        $this->assertSame([], HelpMarkup::problems("## ধাপ\n\n- এক\n- দুই\n\n**মোটা** লেখা আর [সিঙ্ক](app://sync) লিংক।"));
        $this->assertSame([], HelpMarkup::problems('[নীতিমালা](https://hisabdali.com/privacy)'));
        $this->assertSame(['image'], HelpMarkup::problems('![ছবি](https://hisabdali.com/a.png)'));
        $this->assertContains('html', HelpMarkup::problems('<script>alert(1)</script>'));
        $this->assertSame(['table'], HelpMarkup::problems("| ক | খ |\n|---|---|"));
        $this->assertSame(['link'], HelpMarkup::problems('[এখানে](https://example.com/x)'));
        $this->assertSame(['link'], HelpMarkup::problems('[এখানে](http://hisabdali.com/x)'));
        $this->assertSame(['markup'], HelpMarkup::problems('এই **বোতাম** চাপুন', 'tour_step'));
        $this->assertSame([], HelpMarkup::problems('এই বোতাম চাপুন', 'tour_step'));
    }

    public function test_pages(): void
    {
        $this->assertTrue(Screens::valid('PG-A39'));
        $this->assertTrue(Screens::valid('PG-W13'));
        $this->assertFalse(Screens::valid('PG-X01'));
        $this->assertContains('PG-A39', Screens::screensFor('PG-W13'));
        $this->assertSame('PG-A39 · বিক্রি', Screens::label('PG-A39', 'bn'));
    }

    public function test_helpful_share_needs_enough_votes(): void
    {
        $this->assertNull(AppHelpArticle::helpfulShare(2, 1, 5));
        $this->assertSame(66.7, AppHelpArticle::helpfulShare(4, 2, 5));
        $this->assertSame(100.0, AppHelpArticle::helpfulShare(5, 0, 5));
    }

    public function test_full_mobile_numbers_are_found(): void
    {
        $this->assertTrue(Feedbacks::hasFullMobile('ফোন দিন 01711222333'));
        $this->assertTrue(Feedbacks::hasFullMobile('ফোন দিন +880 1711-222333'));
        $this->assertTrue(Feedbacks::hasFullMobile('ফোন দিন ০১৭১১ ২২২৩৩৩'));
        $this->assertFalse(Feedbacks::hasFullMobile('শেষে ৩৩৩ এমন নম্বরে ফোন করেছিলাম'));
        $this->assertFalse(Feedbacks::hasFullMobile('মেমো নম্বর 1234567890123'));
    }

    public function test_the_seeder_adds_articles_and_the_welcome_tour_once(): void
    {
        $this->seed(HelpSeeder::class);

        $count = AppHelpArticle::query()->count();
        $version = HelpVersion::current();

        $this->assertSame(count(HelpSeeder::articles()) + 5, $count);
        $this->assertSame(5, AppHelpArticle::query()->published()->where('tour_key', 'first_run')->count());
        $this->assertTrue(AppHelpArticle::query()->where('key', 'sale.credit_or_part')->sole()->isPublished());

        foreach ([...HelpSeeder::articles(), ...HelpSeeder::tour()] as $row) {
            foreach (['body_bn', 'body_en'] as $field) {
                $this->assertSame([], HelpMarkup::problems($row[$field], $row['kind']), $row['key'].' '.$field);
            }
        }

        $this->seed(HelpSeeder::class);
        $this->assertSame($count, AppHelpArticle::query()->count());
        $this->assertSame($version, HelpVersion::current());
    }
}
