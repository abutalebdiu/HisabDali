<?php

namespace App\Modules\DataRetention\Tests;

use App\Modules\DataRetention\Database\Seeders\DataClassSeeder;
use App\Modules\DataRetention\Models\DataClass;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M26.06 (batch 27) Every table with a mobile, an address or the name of a
 * person stands in the list of data classes. A new table that fails here
 * gets its name into DataClassSeeder, or, when nothing in it is about a
 * person, into KNOWN with the reason.
 */
class DataClassTablesTest extends TestCase
{
    use RefreshDatabase;

    /** Columns that are about a person. */
    private const ABOUT = '(mobile|phone|email|address|(^|_)nid|birth|guardian|prospect|customer_name|person_name|full_name|buyer_name|holder_name|sender_|receiver|recipient|name_enc|passport)';

    /** Not the thing itself: whose it is, sums, moments and switches. */
    private const NOT = '(_id|_paisa|_at|_verified|show_phone)$';

    /** Tables with such a column that hold nothing about a person => why. */
    private const KNOWN = [];

    /** Names in the list whose table is not made yet: the change feed of the SRS (SyncCursor stands in for it). */
    private const PLANNED = ['sync_changes'];

    public function test_every_table_with_personal_data_is_in_a_data_class(): void
    {
        $this->seed(DataClassSeeder::class);
        $listed = DataClass::query()->get()->flatMap(fn (DataClass $c) => array_map('trim', explode(',', (string) $c->tables)))->filter()->unique();
        $there = DB::table('information_schema.tables')->where('table_schema', 'public')->where('table_type', 'BASE TABLE')->pluck('table_name');
        $personal = DB::table('information_schema.columns')->where('table_schema', 'public')->whereIn('table_name', $there)
            ->whereRaw('column_name ~ ?', [self::ABOUT])->whereRaw('column_name !~ ?', [self::NOT])->distinct()->orderBy('table_name')->pluck('table_name');

        $this->assertSame([], $personal->diff($listed)->diff(array_keys(self::KNOWN))->values()->all());
        $this->assertContains('party_links', $listed->all());
        // No name of a table that is not there, or that is there no more.
        $this->assertSame([], $listed->diff($there)->diff(self::PLANNED)->values()->all());
    }

    public function test_a_database_from_before_gets_the_new_names_and_keeps_what_the_admin_wrote(): void
    {
        $this->seed(DataClassSeeder::class);
        $class = DataClass::query()->where('key', 'account')->sole();
        $class->forceFill(['tables' => 'users, memberships', 'retention_months' => 7])->save();
        $this->seed(DataClassSeeder::class);
        $class->refresh();
        $this->assertSame(7, $class->retention_months);
        $this->assertStringStartsWith('users, memberships, ', $class->tables);
        $this->assertStringContainsString('party_links', $class->tables);
    }
}
