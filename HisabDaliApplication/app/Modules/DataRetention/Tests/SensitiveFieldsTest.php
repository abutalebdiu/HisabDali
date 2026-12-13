<?php

namespace App\Modules\DataRetention\Tests;

use App\Support\Audit\Audit;
use App\Support\Security\EncryptsSensitive;
use App\Support\Security\SensitiveData;
use App\Support\Security\SensitiveFields;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * M26.01 Sensitive data encryption (SensitiveFields, SensitiveData,
 * EncryptedWithHash, EncryptsSensitive), checked on a fake model with its
 * own table: nothing readable in the database (AC-M26.01-01), lookup by
 * hash whatever digits were typed (AC-M26.01-02), last 4 kept, columns
 * hidden from JSON and the audit diff, export masking, key rotation
 * (AC-M26.01-04). Written by hand.
 */
class SensitiveFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['hisabdali.security.sensitive_fields' => [
            'fake_people' => [
                'mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask'],
                'nid' => ['kind' => 'nid', 'hash' => true, 'last4' => true, 'export' => 'drop'],
                'bank_account' => ['kind' => 'bank_account', 'hash' => false, 'last4' => true, 'export' => 'plain'],
            ],
        ]]);
        config(['hisabdali.security.data_key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        config(['hisabdali.security.previous_keys' => []]);
        config(['hisabdali.security.lookup_key' => 'base64:'.base64_encode(str_repeat('l', 32))]);
        SensitiveData::flush();

        Schema::create('fake_people', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            foreach (['mobile', 'nid'] as $field) {
                $table->text("{$field}_enc")->nullable();
                $table->string("{$field}_hash", 64)->nullable()->unique();
                $table->string("{$field}_last4", 4)->nullable();
            }
            $table->text('bank_account_enc')->nullable();
            $table->string('bank_account_last4', 4)->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        SensitiveData::flush();
        parent::tearDown();
    }

    private function person(array $values = []): FakePerson
    {
        return FakePerson::create(array_replace(['name' => 'রহিম উদ্দিন', 'mobile' => '০১৭১১-০০০০০১', 'nid' => '1990 2612 3456 7890', 'bank_account' => '0123-4567-8901'], $values));
    }

    public function test_values_are_encrypted_hashed_and_kept_as_last_4(): void
    {
        $person = $this->person();
        $row = (array) DB::table('fake_people')->where('id', $person->id)->first();

        // AC-M26.01-01: no plain value in any column.
        foreach ($row as $value) {
            $this->assertDoesNotMatchRegularExpression('/(\+8801|01)[3-9]\d{8}/', (string) $value);
            $this->assertStringNotContainsString('19902612', (string) $value);
        }

        $this->assertStringStartsWith('k:', $row['mobile_enc']);
        $this->assertSame('0001', $row['mobile_last4']);
        $this->assertSame('7890', $row['nid_last4']);
        $this->assertSame('8901', $row['bank_account_last4']);
        $this->assertSame(64, strlen($row['mobile_hash']));

        $fresh = FakePerson::findOrFail($person->id);
        $this->assertSame('+8801711000001', $fresh->mobile);
        $this->assertSame('1990 2612 3456 7890', $fresh->nid);
        $this->assertSame('•••••••0001', $fresh->maskedSensitive('mobile'));
        $this->assertSame('••••7890', $fresh->maskedSensitive('nid'));
    }

    public function test_lookup_by_hash_whatever_digits_were_typed(): void
    {
        $person = $this->person();

        // AC-M26.01-02.
        $this->assertSame($person->id, FakePerson::whereSensitive('mobile', '+8801711000001')->first()?->id);
        $this->assertSame($person->id, FakePerson::whereSensitive('mobile', '01711000001')->first()?->id);
        $this->assertSame($person->id, FakePerson::whereSensitive('nid', '১৯৯০২৬১২৩৪৫৬৭৮৯০')->first()?->id);
        $this->assertNull(FakePerson::whereSensitive('mobile', '01711000002')->first());

        $this->expectException(\InvalidArgumentException::class);
        FakePerson::whereSensitive('bank_account', '0123')->first(); // no hash column
    }

    public function test_an_empty_value_clears_all_columns(): void
    {
        $person = $this->person(['nid' => null]);
        $row = DB::table('fake_people')->where('id', $person->id)->first();

        $this->assertNull($row->nid_enc);
        $this->assertNull($row->nid_hash);
        $this->assertNull($row->nid_last4);
        $this->assertNull($person->fresh()->nid);
    }

    public function test_encrypted_and_hash_columns_never_reach_json_or_the_audit_diff(): void
    {
        $person = $this->person();
        $json = $person->fresh()->toArray();

        $this->assertArrayNotHasKey('mobile_enc', $json);
        $this->assertArrayNotHasKey('mobile_hash', $json);
        $this->assertArrayNotHasKey('mobile', $json);

        $person->mobile = '01811000002';
        $person->save();
        $diff = Audit::diff($person);

        $this->assertArrayNotHasKey('mobile_enc', $diff);
        $this->assertArrayNotHasKey('mobile_hash', $diff);
        $this->assertSame(['0001', '0002'], $diff['mobile_last4']);
    }

    public function test_exports_mask_drop_or_keep_as_the_list_says(): void
    {
        $row = ['name' => 'রহিম', 'mobile' => '+8801711000001', 'nid' => '19902612345678', 'bank_account' => '012345678901', 'mobile_enc' => 'k:x', 'mobile_hash' => 'abc'];

        $out = SensitiveFields::forExport('fake_people', $row);
        $this->assertSame(['name' => 'রহিম', 'mobile' => '•••••••0001', 'bank_account' => '••••8901'], $out);

        // The person's own data export (M26.07) may show "plain" fields.
        $own = SensitiveFields::forExport('fake_people', $row, ownData: true);
        $this->assertSame('012345678901', $own['bank_account']);
        $this->assertSame('•••••••0001', $own['mobile']);
    }

    public function test_rotation_reads_old_and_new_keys(): void
    {
        $old = $this->person();
        $oldKeyId = SensitiveData::keyIdOf(DB::table('fake_people')->where('id', $old->id)->value('mobile_enc'));

        // K2 becomes current, K1 moves to the previous keys (BR-M26.01-05).
        config(['hisabdali.security.data_key' => 'base64:'.base64_encode(str_repeat('b', 32))]);
        config(['hisabdali.security.previous_keys' => ['base64:'.base64_encode(str_repeat('a', 32))]]);
        SensitiveData::flush();

        $new = $this->person(['mobile' => '01911000003', 'nid' => null]);

        $this->assertNotSame($oldKeyId, SensitiveData::currentKeyId());
        $this->assertSame(SensitiveData::currentKeyId(), SensitiveData::keyIdOf(DB::table('fake_people')->where('id', $new->id)->value('mobile_enc')));
        $this->assertSame('+8801711000001', FakePerson::findOrFail($old->id)->mobile);
        $this->assertSame('+8801911000003', FakePerson::findOrFail($new->id)->mobile);

        // Lookups do not depend on the data key.
        $this->assertSame($old->id, FakePerson::whereSensitive('mobile', '01711000001')->first()?->id);
    }

    public function test_the_list_and_normalization(): void
    {
        $this->assertTrue(SensitiveFields::isSensitive('fake_people', 'nid'));
        $this->assertFalse(SensitiveFields::isSensitive('fake_people', 'name'));
        $this->assertSame(['mobile_enc', 'mobile_hash', 'nid_enc', 'nid_hash', 'bank_account_enc'], SensitiveFields::storedColumns('fake_people'));
        $this->assertSame('+8801711000001', SensitiveFields::normalize('mobile', '০১৭১১-০০০০০১'));
        $this->assertSame('012345678901', SensitiveFields::normalize('bank_account', '0123-4567-8901'));
        $this->assertSame(
            SensitiveData::lookupHash('mobile', '01711000001'),
            SensitiveData::lookupHash('mobile', '+880 1711-000001'),
        );
        $this->assertNull(SensitiveData::lookupHash('mobile', ''));
    }
}

/** A fake model for the test: mobile, NID and bank account from the list in config. */
class FakePerson extends Model
{
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'fake_people';

    protected $fillable = ['name', 'mobile', 'nid', 'bank_account'];
}
