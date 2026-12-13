<?php

namespace App\Modules\Sync\Tests;

use App\Modules\Sync\Middleware\IdempotentRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M25.03 online duplicate guard for web saves (FR-ID-04, FR-M25.03-05/-06).
 * Written by hand (not run yet). A throw-away route counts how often the
 * save really runs.
 */
class IdempotentRequestTest extends TestCase
{
    use RefreshDatabase;

    private int $runs = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth', IdempotentRequest::class])->post('/_test/idempotent', function () {
            $this->runs++;

            return request()->expectsJson()
                ? response()->json(['data' => ['id' => 'v-'.$this->runs]], 201)
                : redirect('/_test/done')->with('success', 'সংরক্ষণ হয়েছে');
        });
        Route::middleware(['web', 'auth', IdempotentRequest::class.':required'])->post('/_test/idempotent-required', fn () => response()->json(['ok' => true]));
    }

    public function test_a_double_click_saves_once(): void
    {
        $this->signInOwner();
        $key = (string) Str::uuid7();

        $this->post('/_test/idempotent', ['_idempotency_key' => $key, 'amount' => '৫০০'])->assertRedirect('/_test/done');
        $this->post('/_test/idempotent', ['_idempotency_key' => $key, 'amount' => '৫০০'])->assertRedirect('/_test/done')->assertSessionHas('success');

        $this->assertSame(1, $this->runs);
    }

    public function test_a_json_resend_gets_the_kept_answer(): void
    {
        $this->signInOwner();
        $key = (string) Str::uuid7();

        $first = $this->postJson('/_test/idempotent', ['amount' => 500], ['Idempotency-Key' => $key])->assertCreated();
        $again = $this->postJson('/_test/idempotent', ['amount' => 500], ['Idempotency-Key' => $key])->assertOk();

        $this->assertSame($first->json('data.id'), $again->json('data.id'));
        $this->assertTrue($again->json('meta.replayed'));
        $this->assertSame(1, $this->runs);
    }

    public function test_the_same_key_with_other_data_is_refused(): void
    {
        $this->signInOwner();
        $key = (string) Str::uuid7();

        $this->postJson('/_test/idempotent', ['amount' => 500], ['Idempotency-Key' => $key])->assertCreated();
        $this->postJson('/_test/idempotent', ['amount' => 700], ['Idempotency-Key' => $key])
            ->assertStatus(409)->assertJsonPath('error.code', 'ID_CONFLICT');

        $this->assertSame(1, $this->runs);
    }

    public function test_a_required_key_must_be_sent(): void
    {
        $this->signInOwner();

        $this->postJson('/_test/idempotent-required', ['amount' => 500])->assertStatus(422);
        $this->postJson('/_test/idempotent-required', ['amount' => 500], ['Idempotency-Key' => (string) Str::uuid7()])->assertOk();
    }

    public function test_without_a_key_the_form_works_as_before(): void
    {
        $this->signInOwner();

        $this->post('/_test/idempotent', ['amount' => '৫০০']);
        $this->post('/_test/idempotent', ['amount' => '৫০০']);

        $this->assertSame(2, $this->runs);
    }
}
