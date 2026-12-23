<?php

namespace Tests\Feature\Site;

use App\Http\Middleware\ThrottleEachPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** One busy page does not shut another one (batch 22): "throttle:n,1" without a prefix counts each route for itself. */
class ThrottleEachPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware(['web', 'throttle:5,1'])->group(function () {
            Route::get('/t-busy', fn () => 'ok')->name('t.busy');
            Route::get('/t-quiet', fn () => 'ok')->name('t.quiet');
            Route::get('/t-plain', fn () => 'ok');
        });
        Route::middleware(['web', 'throttle:3,1,t-shared'])->group(function () {
            Route::get('/t-one', fn () => 'ok');
            Route::get('/t-two', fn () => 'ok');
        });
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_heavy_use_of_one_page_leaves_the_others_open(): void
    {
        foreach ([null, User::factory()->create()] as $user) {
            $user && $this->actingAs($user);

            for ($i = 0; $i < 5; $i++) {
                $this->get('/t-busy')->assertOk();
            }

            $this->get('/t-busy')->assertStatus(429);
            $this->get('/t-quiet')->assertOk()->assertHeader('X-RateLimit-Remaining', 4);
            $this->get('/t-plain')->assertOk();
        }
    }

    public function test_a_prefix_still_joins_pages_and_people_are_counted_apart(): void
    {
        $this->get('/t-one')->assertOk();
        $this->get('/t-one')->assertOk();
        $this->get('/t-two')->assertOk();
        $this->get('/t-two')->assertStatus(429);
        $this->actingAs(User::factory()->create())->get('/t-two')->assertOk();
    }

    public function test_real_pages_use_it(): void
    {
        $user = User::factory()->create();

        // 31 posts on a page that lets 30 through; the next page, which lets 10 through, still answers.
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($user)->post('/account/addresses', [])->assertStatus(302);
        }

        $this->actingAs($user)->post('/account/addresses', [])->assertStatus(429);
        $this->assertSame(ThrottleEachPage::class, app('router')->getMiddleware()['throttle']);
        $this->assertNotSame(429, $this->actingAs($user)->post('/password/change', [])->status());
    }
}
