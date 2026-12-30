<?php

namespace App\Modules\DataRetention\Tests;

use App\Modules\DataRetention\Database\Seeders\DataClassSeeder;
use App\Modules\DataRetention\Models\DataClass;
use App\Modules\DataRetention\Support\Keepers;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M26.06 (batch 49) The register: every table named in a data class has a line that says what happens when its rows are old. A new table
 * that fails here gets its line in Support\Keepers.
 */
class KeepersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DataClassSeeder::class);
    }

    public function test_every_table_of_every_class_has_a_line(): void
    {
        $unknown = [];
        $there = DB::table('information_schema.tables')->whereRaw('table_schema = current_schema()')->pluck('table_name')->all();

        foreach (DataClass::query()->get() as $class) {
            foreach (array_intersect($class->tableList(), $there) as $table) {
                Keepers::of($class->key, $table)->kind === 'unknown' && $unknown[] = $class->key.'.'.$table;
            }
        }

        $this->assertSame([], $unknown);
    }

    public function test_every_line_stands_in_its_class_and_points_to_something_real(): void
    {
        $jobs = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description)->filter()->all();

        foreach (Keepers::lines() as $key => $lines) {
            $tables = DataClass::query()->where('key', $key)->sole()->tableList();

            foreach ($lines as $table => $keeper) {
                $this->assertContains($table, $tables, $key);

                match ($keeper->kind) {
                    'job' => $this->assertContains($keeper->by, $jobs, $table),
                    'with' => $this->assertArrayHasKey($keeper->by, $lines, $table),
                    'record', 'law' => $this->assertNotSame('retention_plan.reasons.'.$keeper->by, __('retention_plan.reasons.'.$keeper->by), $table),
                    'night', 'guarded' => $this->assertNotNull($keeper->day, $table),
                    default => $this->fail($table),
                };

                // The columns are there: every query of the line runs.
                if ($keeper->day !== null) {
                    $cut = now()->toImmutable();
                    $this->assertSame(0, $keeper->due($cut)->count() + $keeper->soon($cut, 30)->count() + $keeper->heldOf($cut)->count(), $table);
                }

                if ($keeper->kind === 'night') {
                    $this->assertSame('id', DB::selectOne("select a.attname from pg_index i join pg_attribute a on a.attrelid = i.indrelid and a.attnum = any(i.indkey) where i.indrelid = ?::regclass and i.indisprimary", [$table])->attname, $table);
                }
            }
        }
    }

    /** The rows of the books, of money and of people are never deleted by age: no line of this job stands on a class that is kept with its record or for the law. */
    public function test_this_job_deletes_only_messages_and_files_of_papers_thrown_away(): void
    {
        $night = collect(Keepers::lines())->flatMap(fn (array $lines, string $class) => collect($lines)->where('kind', 'night')->map(fn ($k) => $class.':'.$k->what)->values())->unique()->values()->all();
        $this->assertSame(['messages:delete', 'documents:clear'], $night);

        foreach (['vouchers', 'ledger_entries', 'stock_movements', 'payment_refunds'] as $table) {
            $this->assertSame('law', Keepers::of('financial_records', $table)->kind);
        }
    }

    /** What hangs on a table of this job by a key must go with it or lose the link, or its deletion would fail every night. */
    public function test_nothing_stops_the_deleting_of_a_table_of_this_job(): void
    {
        $tables = collect(Keepers::lines())->flatMap(fn (array $lines) => collect($lines)->where('kind', 'night')->whereNull('way')->keys())->all();
        $stops = DB::table('pg_constraint')->where('contype', 'f')->whereIn(DB::raw('confrelid::regclass::text'), $tables)->whereNotIn('confdeltype', ['c', 'n'])->selectRaw('conrelid::regclass::text as t')->pluck('t')->all();
        $this->assertSame([], $stops);
    }

    /** Emptying a link needs an index, or each deleted row reads the whole other table. */
    public function test_the_links_to_the_sms_have_an_index(): void
    {
        $slow = DB::select("select c.conrelid::regclass::text as t from pg_constraint c where c.contype = 'f' and c.confrelid = 'sms_messages'::regclass and not exists (select 1 from pg_index i where i.indrelid = c.conrelid and i.indkey[0] = c.conkey[1])");
        $this->assertSame([], array_column($slow, 't'));
    }
}
