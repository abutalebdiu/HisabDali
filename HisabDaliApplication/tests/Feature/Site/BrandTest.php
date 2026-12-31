<?php

namespace Tests\Feature\Site;

use Tests\TestCase;

/** The logo (basket, bars, leaf), its files and the tagline. */
class BrandTest extends TestCase
{
    private const MARK = 'M334 98C286 100 264 76 262 40';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_mark_and_the_icons_stand_on_every_public_layout(): void
    {
        foreach (['home', 'login', 'shop.index', 'ads.index', 'admin.login'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee(self::MARK, false)
                ->assertSee('rel="apple-touch-icon"', false)
                ->assertDontSee('>হি</span>', false);
        }
    }

    public function test_the_tagline_shows_in_both_languages_and_when_a_link_is_shared(): void
    {
        foreach (['bn' => 'জীবনের সব হিসাব, এক ডালিতে।', 'en' => 'All of life\'s accounts, in one place.'] as $locale => $line) {
            $this->withSession(['locale' => $locale])->get(route('home'))->assertOk()
                ->assertSee($line)
                ->assertSee('<meta property="og:description" content="'.e($line).'">', false)
                ->assertSee('<meta property="og:image" content="'.asset('brand/share.png').'">', false);
            $this->withSession(['locale' => $locale])->get(route('site.about'))->assertOk()->assertSee($line);
        }
    }

    public function test_the_picture_files_are_there(): void
    {
        foreach (['favicon.ico', 'brand/icon.svg', 'brand/apple-touch-icon.png', 'brand/share.png'] as $file) {
            $this->assertGreaterThan(500, (int) @filesize(public_path($file)), $file);
        }
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path('brand/share.png')), 0, 2));
    }
}
