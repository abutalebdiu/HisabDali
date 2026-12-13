<?php

namespace App\Modules\AppVersions\Tests;

use App\Support\Sync\ClientId;
use App\Support\Sync\ClientIdConflict;
use App\Support\Sync\HasClientId;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * M25.01 Server side of client-side IDs (App\Support\Sync\HasClientId,
 * FR-ID-02, FR-ID-03), checked on a fake model with its own table made in
 * the test: a retry never makes a second record, the same id with another
 * payload is ID_CONFLICT, the id is unique per business, web-made records
 * get one by themselves. Written by hand (not generated).
 */
class HasClientIdTest extends TestCase
{
    use RefreshDatabase;

    private string $business;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('fake_client_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('name', 80);
            $table->decimal('amount', 14, 2)->default(0);
            $table->date('on_date')->nullable();
            ClientId::addColumns($table, 'business_id', 'client_uuid', hash: true);
            $table->timestamps();
        });

        $this->business = (string) Str::uuid();
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['name' => 'কালিজিরা ধান', 'amount' => '12500.50', 'on_date' => '2026-12-07'], $changes);
    }

    public function test_a_new_client_id_makes_one_record(): void
    {
        $id = (string) Str::uuid7();

        $record = FakeClientRecord::findOrCreateByClientId($this->business, $id, $this->payload());

        $this->assertTrue($record->wasRecentlyCreated);
        $this->assertSame($id, $record->client_uuid);
        $this->assertSame($this->business, $record->business_id);
        $this->assertDatabaseCount('fake_client_records', 1);
    }

    public function test_the_same_op_sent_again_returns_the_first_record(): void
    {
        $id = (string) Str::uuid7();
        $first = FakeClientRecord::findOrCreateByClientId($this->business, $id, $this->payload());

        // Same values, typed differently: a number without the trailing zero, the id in capitals.
        $again = FakeClientRecord::findOrCreateByClientId($this->business, strtoupper($id), $this->payload(['amount' => 12500.5]));

        $this->assertFalse($again->wasRecentlyCreated);
        $this->assertSame($first->getKey(), $again->getKey());
        $this->assertDatabaseCount('fake_client_records', 1);
    }

    public function test_the_same_id_with_another_payload_is_an_id_conflict(): void
    {
        $id = (string) Str::uuid7();
        FakeClientRecord::findOrCreateByClientId($this->business, $id, $this->payload());

        try {
            FakeClientRecord::findOrCreateByClientId($this->business, $id, $this->payload(['name' => 'বিআর-২৮']));
            $this->fail('An ID_CONFLICT was expected.');
        } catch (ClientIdConflict $e) {
            $this->assertSame('ID_CONFLICT', $e->toError()['code']);
            $this->assertSame($id, $e->clientId);
        }

        $this->assertDatabaseCount('fake_client_records', 1);
    }

    public function test_without_a_hash_column_values_are_compared(): void
    {
        $id = (string) Str::uuid7();
        $first = FakeClientRecordNoHash::findOrCreateByClientId($this->business, $id, $this->payload());

        $again = FakeClientRecordNoHash::findOrCreateByClientId($this->business, $id, $this->payload(['amount' => '12500.5', 'on_date' => '2026-12-07']));
        $this->assertSame($first->getKey(), $again->getKey());

        $this->expectException(ClientIdConflict::class);
        FakeClientRecordNoHash::findOrCreateByClientId($this->business, $id, $this->payload(['amount' => '12600']));
    }

    public function test_the_client_id_is_unique_per_business_only(): void
    {
        $id = (string) Str::uuid7();
        $other = (string) Str::uuid();

        $a = FakeClientRecord::findOrCreateByClientId($this->business, $id, $this->payload());
        $b = FakeClientRecord::findOrCreateByClientId($other, $id, $this->payload());

        $this->assertNotSame($a->getKey(), $b->getKey());
        $this->assertTrue($b->wasRecentlyCreated);
        $this->assertNull(FakeClientRecord::findByClientId((string) Str::uuid(), $id));
    }

    public function test_the_database_refuses_a_second_row_with_the_same_client_id(): void
    {
        $id = (string) Str::uuid7();
        FakeClientRecord::findOrCreateByClientId($this->business, $id, $this->payload());

        $this->expectException(UniqueConstraintViolationException::class);

        $copy = new FakeClientRecord($this->payload());
        $copy->forceFill(['business_id' => $this->business, 'client_uuid' => $id])->save();
    }

    public function test_a_client_id_must_be_a_uuid(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FakeClientRecord::findOrCreateByClientId($this->business, 'op-1', $this->payload());
    }

    public function test_a_record_made_on_the_web_gets_a_client_id_by_itself(): void
    {
        $record = new FakeClientRecord($this->payload());
        $record->forceFill(['business_id' => $this->business])->save();

        $this->assertTrue(ClientId::isValid($record->client_uuid));
        $this->assertSame($record->getKey(), FakeClientRecord::findByClientId($this->business, $record->client_uuid)?->getKey());
    }

    public function test_the_payload_hash_ignores_key_order_and_number_format(): void
    {
        $this->assertSame(
            ClientId::hash(['name' => 'ইউরিয়া', 'amount' => '1250.50', 'lines' => [['qty' => '2.000']]]),
            ClientId::hash(['lines' => [['qty' => 2]], 'amount' => 1250.5, 'name' => 'ইউরিয়া']),
        );
        $this->assertNotSame(ClientId::hash(['amount' => '1250']), ClientId::hash(['amount' => '1251']));
        $this->assertSame(64, strlen(ClientId::hash([])));
    }
}

/** A fake model for the test: payload hash stored in client_hash. */
class FakeClientRecord extends Model
{
    use HasClientId;
    use HasUuids;

    protected $table = 'fake_client_records';

    protected $fillable = ['name', 'amount', 'on_date'];

    protected ?string $clientHashColumn = 'client_hash';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'on_date' => 'date'];
    }
}

/** The same table, comparing values instead of the stored hash. */
class FakeClientRecordNoHash extends FakeClientRecord
{
    protected ?string $clientHashColumn = null;
}
