<?php

namespace App\Modules\DiagPatients\Tests;

use App\Modules\ChamberPatients\Models\ChamberPatientGate;
use App\Modules\ChamberPatients\Support\PatientGates;
use App\Modules\ChamberPatients\Tests\PatientSetup;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M77 A diagnostic centre for the tests of patients and papers:
 * $this->setUpCentre() in setUp(). $this->chamber is the centre and
 * $this->doctor its owner, so that patient(), asDoctor(), not() and clock() of
 * a chamber work here too. It is Tuesday 12 January 2027, 18:00 in Dhaka, the
 * gates are shut. Tests of a bill: A 500, B 300, C 1,200 taka, all invented.
 * Added by hand (batch 45).
 */
trait CentreSetup
{
    use PatientSetup;

    /** @var array<string, DiagTest> */
    protected array $tests = [];

    protected function setUpCentre(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock('2027-01-12 18:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->doctor, 'business' => $this->chamber] = $this->signInOwner('diagnostic');

        foreach (['A' => ['নমুনা টেস্ট ক', 50000], 'B' => ['নমুনা টেস্ট খ', 30000], 'C' => ['নমুনা টেস্ট গ', 120000]] as $key => [$name, $paisa]) {
            $this->tests[$key] = Tests::save($this->chamber, null, ['name' => $name, 'kind' => 'blood', 'hours' => 4, 'price_paisa' => $paisa, 'starts_on' => '2027-01-01'], $this->by());
        }
    }

    protected function openCentreGate(int $months = 24): ChamberPatientGate
    {
        $gate = PatientGates::open(['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2027-01-02', 'words' => 'টেস্টের নাম পাশে রেখে নাম রাখা যায়।', 'keep_months' => $months], $this->signInAdmin(), 'diagnostic');
        $this->asDoctor();

        return $gate;
    }

    /** @param array<string, mixed> $more */
    protected function bill(string $tests = 'AB', array $more = []): DiagBill
    {
        return Bills::write($this->chamber, $more + ['tests' => array_map(fn (string $k) => (string) $this->tests[$k]->getKey(), str_split($tests)), 'whole' => true, 'account_id' => $this->till(), 'form_key' => (string) Str::uuid()], $this->by(), true)->load('lines');
    }

    /** Ids of the lines of a bill, in the order of its tests. @return list<string> */
    protected function lines(DiagBill $bill): array
    {
        return $bill->lines()->pluck('id')->map(strval(...))->all();
    }

    /** Opens, and no word is missing. */
    protected function clear(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/@-])((chamber|diag)_[a-z_]+|ui|panel)\.[a-z_.]+(?![\w(\/])/', strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $page->getContent())));

        return $page;
    }

    /** Nothing in the change log, the notices, the sessions, the books, the bills and the messages says this. */
    protected function assertNowhereInCentre(string ...$words): void
    {
        $this->assertNowhere(...$words);

        foreach (['diag_bills', 'diag_messages', 'diag_bill_money', 'ledger_entries', 'ledger_lines', 'party_ledger'] as $table) {
            $all = DB::getSchemaBuilder()->hasTable($table) ? DB::table($table)->selectRaw("coalesce(string_agg(to_jsonb({$table})::text, ' '), '') as t")->value('t') : '';

            foreach ($words as $word) {
                $this->assertStringNotContainsString($word, $all, $table);
            }
        }
    }
}
