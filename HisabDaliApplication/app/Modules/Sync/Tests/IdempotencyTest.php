<?php

namespace App\Modules\Sync\Tests;

use App\Modules\Sync\Models\SyncReceipt;
use App\Modules\Sync\Support\Idempotency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M25.03 stored answers (FR-M25.03-01, -11, BR-M25.03-02). Written by
 * hand (not run yet).
 */
class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private function answer(string $uuid, string $status, ?string $code = null): array
    {
        return ['client_uuid' => $uuid, 'status' => $status, 'server_id' => null, 'version' => null,
            'error' => $code ? 'x' : null, 'conflict' => null, 'error_code' => $code,
            '_entity' => 'party', '_op' => 'create', '_payload_hash' => str_repeat('a', 64)];
    }

    public function test_a_final_answer_is_given_again(): void
    {
        ['business' => $business] = $this->signInOwner();
        $uuid = (string) Str::uuid7();

        Idempotency::remember($business, $uuid, $this->answer($uuid, 'rejected', 'VALIDATION_FAILED'));

        $seen = Idempotency::seen($business, $uuid);
        $this->assertSame('rejected', $seen['status']);
        $this->assertArrayNotHasKey('_entity', $seen);
        $this->assertSame('party', SyncReceipt::query()->where('client_uuid', $uuid)->value('entity'));
    }

    public function test_held_answers_are_not_replayed(): void
    {
        // MODULE_DISABLED, SERVER_ERROR … are tried again later (FR-M25.03-11).
        ['business' => $business] = $this->signInOwner();

        foreach (['MODULE_DISABLED', 'SERVER_ERROR', 'BUSINESS_SUSPENDED'] as $code) {
            $uuid = (string) Str::uuid7();
            Idempotency::remember($business, $uuid, $this->answer($uuid, 'rejected', $code));
            $this->assertNull(Idempotency::seen($business, $uuid), $code);
        }
    }

    public function test_the_first_final_answer_stays(): void
    {
        ['business' => $business] = $this->signInOwner();
        $uuid = (string) Str::uuid7();

        Idempotency::remember($business, $uuid, $this->answer($uuid, 'applied'));
        Idempotency::remember($business, $uuid, $this->answer($uuid, 'rejected', 'VALIDATION_FAILED'));

        $this->assertSame('applied', Idempotency::seen($business, $uuid)['status']);
    }

    public function test_old_answers_are_purged_after_30_days(): void
    {
        ['business' => $business] = $this->signInOwner();
        $old = (string) Str::uuid7();
        $new = (string) Str::uuid7();
        Idempotency::remember($business, $old, $this->answer($old, 'applied'));
        Idempotency::remember($business, $new, $this->answer($new, 'applied'));
        SyncReceipt::query()->where('client_uuid', $old)->update(['created_at' => now()->subDays(31), 'updated_at' => now()->subDays(31)]);

        $this->assertSame(1, Idempotency::purge());
        $this->assertNull(Idempotency::seen($business, $old));
        $this->assertNotNull(Idempotency::seen($business, $new));
    }
}
