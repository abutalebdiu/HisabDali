<?php

namespace App\Modules\Home\Tests;

use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Modules\BankRecon\Models\BankRecon;
use App\Modules\BankRecon\Support\ReconBooks;
use App\Modules\CoreReports\Support\ExpenseReport;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Home\Support\Home;
use App\Modules\Home\Support\HomeWords;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Posting;
use App\Modules\PettyCash\Models\PettyCashBox;
use App\Modules\PettyCash\Support\PettyBoxes;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M52 The words of a home are encrypted in the database and read like before. Added by hand (batch 32). */
class HomeWordsTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    private const WORDS = 'হৃদরোগের ডাক্তার দেখালাম';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHome();
    }

    /** Everything the database holds of the words, as one text. */
    private function stored(): string
    {
        $out = '';
        foreach (['vouchers', 'voucher_lines', 'ledger_entries', 'ledger_lines', 'audit_logs'] as $table) {
            $out .= json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);
        }

        return $out;
    }

    public function test_no_words_of_a_home_stand_open_in_the_database(): void
    {
        $voucher = $this->homeEntry('expense', '5170', 800_00, words: self::WORDS);
        $this->assertSame(self::WORDS, $voucher->fresh()->notes);
        $this->assertStringNotContainsString('হৃদরোগ', $this->stored());
        $this->assertStringStartsWith(HomeWords::MARK, DB::table('vouchers')->where('id', $voucher->id)->value('notes'));
        // The sums stay: the books are added up from them.
        $this->assertSame(800_00, $this->homeBooks('5170'));

        Vouchers::reverse($voucher->fresh(), 'হৃদরোগের খরচ দুইবার লেখা হয়েছিল', $this->homeUserId);
        $this->assertStringNotContainsString('হৃদরোগ', $this->stored());
        $this->assertSame('হৃদরোগের খরচ দুইবার লেখা হয়েছিল', $voucher->fresh()->reversal_reason);
        $this->assertSame('হৃদরোগের খরচ দুইবার লেখা হয়েছিল', JournalEntry::withoutGlobalScope('business')->where('entry_kind', 'reversal')->sole()->reason);
    }

    public function test_the_words_are_found_shown_and_exported(): void
    {
        $voucher = $this->homeEntry('expense', '5170', 800_00, words: self::WORDS);
        $other = $this->homeEntry('expense', '5130', 300_00, words: 'মাছ ও সবজি ২ কেজি');
        $find = fn (string $q) => CategoryVouchers::query('expense', ['q' => $q])->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->assertSame([(string) $voucher->id], $find('ডাক্তার'));
        $this->assertSame([(string) $other->id], $find('2 কেজি'));
        $this->assertSame([], $find('নেই'));
        $this->assertSame([(string) $voucher->id], Voucher::query()->search('হৃদরোগ')->pluck('id')->map(fn ($id) => (string) $id)->all());
        $this->get(route('panel.expenses.show', $voucher))->assertOk()->assertSee(self::WORDS);

        $set = collect(ExportSets::business($this->home)['sets'] ?? ExportSets::business($this->home))->firstWhere('table', 'vouchers');
        $row = (array) DB::table('vouchers')->where('id', $voucher->id)->first();
        $this->assertSame(self::WORDS, ExportSets::clean($set, $row, 'business')['notes']);
    }

    /** Pages that read the books past the models: the words, never the code they are kept as. */
    public function test_pages_that_read_the_books_directly_show_words_and_no_code(): void
    {
        $this->homeEntry('expense', '5170', 800_00, money: '1020', words: self::WORDS);
        Posting::post($this->home, '2026-12-20', ['5170' => ['debit' => 70_00], '1020' => ['credit' => 70_00]], $this->homeOwner, memo: 'ওষুধের দোকান');
        $of = ['business_id' => $this->home->getKey(), 'account_id' => $this->homeAccount('1020')];

        $box = json_encode(PettyBoxes::history((new PettyCashBox)->forceFill($of), 10), JSON_UNESCAPED_UNICODE);
        $bank = json_encode(ReconBooks::openEntries((new BankRecon)->forceFill($of + ['starts_on' => '2026-12-01', 'ends_on' => '2026-12-24'])), JSON_UNESCAPED_UNICODE);
        $report = json_encode(ExpenseReport::build((string) $this->home->getKey(), '2026-12-01', '2026-12-24', ['group_by' => 'voucher'] + ExpenseReport::filters(request())), JSON_UNESCAPED_UNICODE);

        foreach ([$box, $bank, $report] as $page) {
            $this->assertStringNotContainsString(HomeWords::MARK, $page);
            $this->assertStringContainsString('ওষুধের দোকান', $page);
        }
    }

    public function test_another_business_keeps_its_words_as_before(): void
    {
        $this->assertTrue(Home::is($this->home));
        ['business' => $shop] = $this->signInOwner('retail');
        $this->assertFalse(Home::is($shop));
        $this->assertFalse(Home::is((string) $shop->getKey()));
        $this->home = $shop;
        $voucher = $this->homeEntry('expense', '5290', 100_00, words: 'চা নাস্তা');
        $this->assertSame('চা নাস্তা', DB::table('vouchers')->where('id', $voucher->id)->value('notes'));
        $this->assertSame([(string) $voucher->id], CategoryVouchers::query('expense', ['q' => 'নাস্তা'])->pluck('id')->map(fn ($id) => (string) $id)->all());
    }

    public function test_what_was_written_before_is_hidden_and_can_be_shown_again(): void
    {
        $voucher = $this->homeEntry('expense', '5170', 800_00, words: self::WORDS);
        $this->assertGreaterThan(0, HomeWords::convert(false));
        $this->assertSame(self::WORDS, DB::table('vouchers')->where('id', $voucher->id)->value('notes'));
        $this->assertGreaterThan(0, HomeWords::convert(true));
        $this->assertSame(0, HomeWords::convert(true));
        $this->assertStringNotContainsString('হৃদরোগ', $this->stored());
        // The guard of the books stands again (tgenabled O = on).
        $this->assertSame(['O'], DB::table('pg_trigger')->whereIn('tgname', ['ledger_entries_final', 'ledger_lines_final'])->distinct()->pluck('tgenabled')->all());
    }

    public function test_words_that_only_look_hidden_do_no_harm(): void
    {
        $voucher = $this->homeEntry('expense', '5130', 100_00, words: 'hw1:বাজার');
        $this->assertSame('hw1:বাজার', $voucher->fresh()->notes);
        $this->assertStringNotContainsString('বাজার', (string) DB::table('vouchers')->where('id', $voucher->id)->value('notes'));
    }
}
