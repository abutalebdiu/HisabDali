<?php

namespace App\Modules\BankRecon\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Voucher;
use App\Modules\BankRecon\Models\BankRecon;
use App\Modules\BankRecon\Models\BankReconMatch;
use App\Modules\BankRecon\Support\ReconBooks;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Cheques\Models\Cheque;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * M13.16 Bank reconciliation: a statement from a file or typed, the two
 * balances, doubles, matching one to one and one to many (nothing posted),
 * entries for charges and interest after a yes, an open cheque shown,
 * finishing, the lock, opening again, the sheet, other businesses and
 * permissions. Added by hand (batch 15); takes the place of the generated
 * test.
 */
class BankReconTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        $this->bank = MoneyAccounts::create($this->business, 'bank', 'সোনালী ব্যাংক চলতি', 'Sonali current', '0012345678', $this->owner['user']->id);
    }

    private function day(int $offset): string
    {
        return now('Asia/Dhaka')->addDays($offset)->toDateString();
    }

    /** Money into (+) or out of (-) the bank in the books. */
    private function book(int $offset, int $paisa, string $memo = 'নগদ জমা'): JournalLine
    {
        $entry = Posting::post($this->business, $this->day($offset), [
            ['account' => (string) $this->bank->id, $paisa > 0 ? 'debit' : 'credit' => abs($paisa)],
            ['account' => '3010', $paisa > 0 ? 'credit' : 'debit' => abs($paisa)],
        ], ['type' => 'test', 'id' => uniqid()], memo: $memo);

        return JournalLine::withoutGlobalScope('business')->where('entry_id', $entry->id)->where('account_id', $this->bank->id)->sole();
    }

    private function start(string $opening, string $closing, int $from = -20, int $to = -1): BankRecon
    {
        $this->post(route('panel.bank_recon.store'), ['account_id' => $this->bank->id, 'starts_on' => $this->day($from), 'ends_on' => $this->day($to), 'opening' => $opening, 'closing' => $closing])
            ->assertSessionHasNoErrors()->assertRedirect();

        return BankRecon::withoutGlobalScope('business')->orderByDesc('id')->firstOrFail();
    }

    private function type(BankRecon $recon, int $offset, string $way, string $amount, string $details = '', string $ref = ''): \App\Modules\BankRecon\Models\BankReconLine
    {
        $this->post(route('panel.bank_recon.line', $recon), ['happened_on' => $this->day($offset), 'way' => $way, 'amount' => $amount, 'details' => $details, 'ref' => $ref])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return $recon->lines()->reorder('line_no', 'desc')->firstOrFail();
    }

    private function csv(array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('statement.csv', implode("\n", array_map(fn ($r) => implode(',', array_map(fn ($c) => '"'.$c.'"', $r)), $rows)));
    }

    /** A small Excel file with the text in its cells, as banks write it. */
    private function xlsx(string $path, array $rows): void
    {
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
        $zip->addFromString('xl/workbook.xml', "<workbook xmlns=\"{$ns}\" xmlns:r=\"{$rel}\"><sheets><sheet name=\"A\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', "<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$rel}/worksheet\" Target=\"worksheets/sheet1.xml\"/></Relationships>");
        $xml = '';

        foreach ($rows as $r => $cells) {
            $xml .= '<row r="'.($r + 1).'">';

            foreach ($cells as $c => $cell) {
                $xml .= $cell === '' ? '' : '<c r="'.chr(65 + $c).($r + 1).'" t="inlineStr"><is><t>'.$cell.'</t></is></c>';
            }

            $xml .= '</row>';
        }

        $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet xmlns=\"{$ns}\"><sheetData>{$xml}</sheetData></worksheet>");
        $zip->close();
    }

    private function heading(string $id): string
    {
        return (string) Account::query()->where('code', $id)->value('id');
    }

    public function test_a_statement_with_bangla_digits_and_a_wrong_one(): void
    {
        $this->get(route('panel.bank_recon.index'))->assertOk();
        $this->get(route('panel.bank_recon.create'))->assertOk()->assertSee('সোনালী ব্যাংক চলতি');
        $recon = $this->start('৫,০০০', '-২৫০.৫০');
        $this->assertSame([500000, -25050, 'open'], [$recon->opening_paisa, $recon->closing_paisa, $recon->state]);
        $this->get(route('panel.bank_recon.show', $recon))->assertOk();
        $this->get(route('panel.bank_recon.edit', $recon))->assertOk();
        $this->get(route('panel.bank_recon.index'))->assertOk()->assertSee($recon->periodText());

        $form = ['account_id' => $this->bank->id, 'starts_on' => $this->day(-5), 'ends_on' => $this->day(0), 'opening' => '0', 'closing' => '0'];
        $this->post(route('panel.bank_recon.store'), $form)->assertSessionHasErrors('starts_on');
        $this->post(route('panel.bank_recon.store'), ['starts_on' => $this->day(1), 'ends_on' => $this->day(2)] + $form)->assertSessionHasErrors('starts_on');
        $this->post(route('panel.bank_recon.store'), ['starts_on' => $this->day(-500), 'ends_on' => $this->day(-100)] + $form)->assertSessionHasErrors('ends_on');
        $this->post(route('panel.bank_recon.store'), ['opening' => 'abc'] + $form)->assertSessionHasErrors('opening');
        // Cash has no statement.
        $this->post(route('panel.bank_recon.store'), ['account_id' => $this->heading('1010')] + $form)->assertSessionHasErrors('account_id');
        $this->assertSame(1, BankRecon::query()->count());

        $this->put(route('panel.bank_recon.update', $recon), ['starts_on' => $this->day(-20), 'ends_on' => $this->day(-1), 'opening' => '100', 'closing' => '200'])->assertSessionHasNoErrors();
        $this->assertSame(20000, $recon->fresh()->closing_paisa);
        $this->delete(route('panel.bank_recon.destroy', $recon))->assertRedirect(route('panel.bank_recon.index'));
        $this->assertSame(0, BankRecon::query()->count());
    }

    public function test_a_csv_file_with_the_columns_chosen(): void
    {
        $recon = $this->start('5000', '5490');
        $d = fn (int $o) => now('Asia/Dhaka')->addDays($o)->format('d/m/Y');
        $file = $this->csv([
            ['Sonali Bank PLC', '', '', '', '', ''], ['Txn Date', 'Particulars', 'Cheque No', 'Withdrawal', 'Deposit', 'Balance'],
            [$d(-10), 'CASH DEPOSIT', '', '', '2,000.00', '7,000.00'], [$d(-9), 'CHQ PAID', '0012345', '1,500.00', '', '5,500.00'],
            [$d(-9), 'SMS CHARGE', '', '10.00', '', '5,490.00'], [$d(3), 'LATER', '', '10.00', '', '5,480.00'],
        ]);
        $this->post(route('panel.bank_recon.upload', $recon), ['file' => $file])->assertSessionHasNoErrors()->assertRedirect(route('panel.bank_recon.columns', $recon));
        $this->assertSame(0, $recon->lines()->count());
        $this->get(route('panel.bank_recon.columns', $recon))->assertOk()->assertSee('CHQ PAID')->assertViewHas('header', 2);
        $this->get(route('panel.bank_recon.columns', [$recon, 'header' => 1]))->assertOk();
        $this->get(route('panel.bank_recon.show', $recon))->assertOk()->assertSee(__('bank_recons.file_waits'));

        $map = ['date' => '0', 'details' => '1', 'ref' => '2', 'out' => '3', 'in' => '4', 'amount' => '', 'side' => '', 'balance' => '5'];
        $this->post(route('panel.bank_recon.read', $recon), ['header' => 2, 'map' => ['in' => '', 'out' => ''] + $map])->assertSessionHasErrors('map');
        $this->post(route('panel.bank_recon.read', $recon), ['header' => 2, 'map' => ['date' => ''] + $map])->assertSessionHasErrors('map.date');
        $this->post(route('panel.bank_recon.read', $recon), ['header' => 2, 'map' => ['in' => '3'] + $map])->assertSessionHasErrors('map');
        $this->post(route('panel.bank_recon.read', $recon), ['header' => 2, 'map' => $map])->assertSessionHasNoErrors()->assertRedirect(route('panel.bank_recon.show', $recon));

        $recon->refresh();
        $this->assertSame([200000, -150000, -1000], $recon->lines()->orderBy('line_no')->pluck('amount_paisa')->all());
        $this->assertNull($recon->staged);
        $this->assertSame('period', $recon->left_out[0]['why']);
        $this->assertSame(0, ReconBooks::figures($recon)['sum_off']);
        $this->get(route('panel.bank_recon.show', $recon))->assertOk()->assertSee('SMS CHARGE')->assertSee(__('bank_recons.sum_good'));

        // The same file again: every line is a double and finishing waits.
        $file = $this->csv([['Txn Date', 'Particulars', 'Cheque No', 'Withdrawal', 'Deposit', 'Balance'], [$d(-10), 'CASH DEPOSIT', '', '', '2,000.00', '7,000.00'], [$d(-10), 'CASH DEPOSIT', '', '', '2,000.00', '9,000.00']]);
        $this->post(route('panel.bank_recon.upload', $recon), ['file' => $file])->assertSessionHasNoErrors();
        $this->post(route('panel.bank_recon.read', $recon), ['header' => 1, 'map' => $map])->assertSessionHasNoErrors();
        $doubles = $recon->lines()->where('is_double', true)->get();
        // The second one has another balance: a payment of its own.
        $this->assertSame([700000], $doubles->pluck('balance_paisa')->all());
        $this->get(route('panel.bank_recon.show', $recon))->assertOk()->assertSee(__('bank_recons.doubles.title'));
        $this->post(route('panel.bank_recon.finish', $recon), ['finish_note' => 'কিছু বাকি'])->assertSessionHasErrors('finish_note');
        $this->delete(route('panel.bank_recon.line_remove', [$recon, $doubles[0]]))->assertSessionHas('success');
        $this->assertSame(4, $recon->lines()->count());
    }

    public function test_an_excel_file_is_read_and_a_bad_one_refused(): void
    {
        $recon = $this->start('0', '100');
        $this->post(route('panel.bank_recon.upload', $recon), ['file' => UploadedFile::fake()->create('a.pdf', 10)])->assertSessionHasErrors('file');
        $this->post(route('panel.bank_recon.upload', $recon), ['file' => UploadedFile::fake()->createWithContent('a.xlsx', 'not a zip')])->assertSessionHasErrors('file');
        $this->post(route('panel.bank_recon.upload', $recon), [])->assertSessionHasErrors('file');

        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        $this->xlsx($path, [['Date', 'Details', 'Debit', 'Credit'], [$this->day(-3), 'জমা', '', '১০০']]);
        $this->post(route('panel.bank_recon.upload', $recon), ['file' => new UploadedFile($path, 'st.xlsx', null, null, true)])->assertSessionHasNoErrors();
        $this->post(route('panel.bank_recon.read', $recon), ['header' => 1, 'map' => ['date' => 0, 'details' => 1, 'out' => 2, 'in' => 3]])->assertSessionHasNoErrors();
        $this->assertSame([10000], $recon->lines()->pluck('amount_paisa')->all());
        @unlink($path);

        // Dropped before it was read.
        $this->post(route('panel.bank_recon.upload', $recon), ['file' => $this->csv([['Date', 'Amount'], ['x', 'y']])])->assertSessionHasNoErrors();
        $this->post(route('panel.bank_recon.read', $recon), ['header' => 1, 'map' => ['date' => 0, 'amount' => 1]])->assertSessionHasErrors('map');
        $this->delete(route('panel.bank_recon.drop', $recon))->assertSessionHas('success');
        $this->assertNull($recon->fresh()->staged);
    }

    public function test_matching_by_proposal_and_by_hand_posts_nothing(): void
    {
        $cash = $this->book(-10, 200000);
        $a = $this->book(-8, 30000);
        $b = $this->book(-8, 20000);
        $entries = JournalEntry::withoutGlobalScope('business')->count();
        $recon = $this->start('0', '2500');
        $one = $this->type($recon, -9, 'in', '২,০০০');
        $two = $this->type($recon, -7, 'in', '500');

        $page = $this->get(route('panel.bank_recon.show', $recon))->assertOk();
        $suggestions = $page->viewData('suggestions');
        $this->assertSame([['one', true], ['sum', false]], array_map(fn ($s) => [$s['why'], $s['sure']], $suggestions));

        $this->post(route('panel.bank_recon.match', $recon), [])->assertSessionHas('error');
        $this->post(route('panel.bank_recon.match', $recon), ['pairs' => ["{$one->id}|{$cash->id}"]])->assertSessionHas('success');
        // Again, or not equal, or only one side: refused.
        $this->post(route('panel.bank_recon.match', $recon), ['pairs' => ["{$one->id}|{$cash->id}"]])->assertSessionHas('error');
        $this->post(route('panel.bank_recon.match_by_hand', $recon), ['line_ids' => [$two->id], 'entry_ids' => [$a->id]])->assertSessionHas('error');
        $this->post(route('panel.bank_recon.match_by_hand', $recon), ['line_ids' => [$two->id]])->assertSessionHas('error');
        $this->post(route('panel.bank_recon.match_by_hand', $recon), ['line_ids' => [$two->id], 'entry_ids' => [$cash->id]])->assertSessionHas('error');
        $this->post(route('panel.bank_recon.match_by_hand', $recon), ['line_ids' => [$two->id], 'entry_ids' => [$a->id, $b->id]])->assertSessionHas('success');

        $this->assertSame(2, BankReconMatch::query()->count());
        $this->assertSame($entries, JournalEntry::withoutGlobalScope('business')->count());
        $figures = ReconBooks::figures($recon->fresh());
        $this->assertSame([0, 0, 0, 0], [$figures['only_books'], $figures['only_bank'], $figures['off'], $figures['sum_off']]);
        $this->delete(route('panel.bank_recon.line_remove', [$recon, $two]))->assertSessionHas('error');

        $match = BankReconMatch::query()->whereHas('lines', fn ($q) => $q->whereKey($two->id))->sole();
        $this->delete(route('panel.bank_recon.undo', [$recon, $match->id]))->assertSessionHas('success');
        $this->assertNull($two->fresh()->bank_recon_match_id);
        $this->assertSame(50000, ReconBooks::figures($recon->fresh())['only_bank']);
    }

    public function test_charge_and_interest_are_written_only_when_asked(): void
    {
        $recon = $this->start('0', '35');
        $charge = $this->type($recon, -5, 'out', '১৫', 'Account maintenance charge');
        $interest = $this->type($recon, -4, 'in', '50', 'Interest credit');
        $vouchers = Voucher::withoutGlobalScope('business')->count();
        $this->get(route('panel.bank_recon.show', $recon))->assertOk()->assertSee(__('bank_recons.hints.charge'))->assertSee(__('bank_recons.hints.interest'));
        $this->assertSame($vouchers, Voucher::withoutGlobalScope('business')->count());

        $category = ['expense' => $this->heading('5220'), 'income' => $this->heading('4090')];
        $this->post(route('panel.bank_recon.entries', $recon), ['line_ids' => [$charge->id, $interest->id], 'category_id' => $category])->assertSessionHas('error');
        $this->post(route('panel.bank_recon.entries', $recon), ['line_ids' => [$charge->id], 'category_id' => ['expense' => $this->heading('4090')]])->assertSessionHas('error');
        $this->assertSame($vouchers, Voucher::withoutGlobalScope('business')->count());

        $this->post(route('panel.bank_recon.entries', $recon), ['line_ids' => [$charge->id], 'category_id' => $category])->assertSessionHas('success');
        $this->post(route('panel.bank_recon.entries', $recon), ['line_ids' => [$interest->id], 'category_id' => $category])->assertSessionHas('success');
        // Pressed twice: nothing more.
        $this->post(route('panel.bank_recon.entries', $recon), ['line_ids' => [$interest->id], 'category_id' => $category])->assertSessionHas('error');

        $made = Voucher::withoutGlobalScope('business')->orderBy('voucher_date')->get()->take(-2)->values();
        $this->assertSame([['expense', $this->day(-5)], ['income', $this->day(-4)]], $made->map(fn ($v) => [$v->voucher_type, $v->voucher_date->toDateString()])->all());
        $figures = ReconBooks::figures($recon->fresh());
        $this->assertSame([3500, 0, 0, 0], [$figures['books'], $figures['only_books'], $figures['only_bank'], $figures['off']]);
        $this->assertSame(2, BankReconMatch::query()->where('how', BankReconMatch::MADE)->count());
    }

    public function test_a_cheque_done_at_the_bank_is_shown_not_cleared(): void
    {
        $party = new Party(['name' => 'নাসির পাইকার']);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);
        $this->post(route('panel.cheques.store'), ['direction' => 'received', 'party_id' => $party->id, 'bank_name' => 'ডাচ-বাংলা ব্যাংক', 'cheque_no' => '১২৩৪৫৬৭', 'cheque_date' => $this->day(-8), 'entry_date' => $this->day(-9), 'amount' => '25000', 'money_account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $cheque = Cheque::query()->sole();

        $recon = $this->start('0', '25000');
        $this->type($recon, -6, 'in', '25000', 'CLEARING 1234567');
        $this->type($recon, -6, 'out', '25000', 'CLEARING OUT');
        $page = $this->get(route('panel.bank_recon.show', $recon))->assertOk()->assertSee(route('panel.cheques.show', $cheque), false);
        $this->assertCount(1, $page->viewData('cheques'));
        $this->assertSame('pending', $cheque->fresh()->status);
    }

    public function test_finishing_locks_and_a_reason_opens_again(): void
    {
        $line = $this->book(-10, 100000);
        $this->book(-2, 5000, 'পথে আছে');
        $recon = $this->start('0', '1000');
        $this->post(route('panel.bank_recon.finish', $recon), ['finish_note' => 'কিছু নেই'])->assertSessionHasErrors('finish_note');
        $one = $this->type($recon, -10, 'in', '900');
        $this->post(route('panel.bank_recon.finish', $recon), ['finish_note' => 'ফারাক আছে'])->assertSessionHasErrors('finish_note');
        $this->delete(route('panel.bank_recon.line_remove', [$recon, $one]));
        $one = $this->type($recon, -10, 'in', '1000');
        // A line of the bank is left: words are needed.
        $this->post(route('panel.bank_recon.finish', $recon), [])->assertSessionHasErrors('finish_note');
        $this->post(route('panel.bank_recon.match', $recon), ['pairs' => ["{$one->id}|{$line->id}"]])->assertSessionHas('success');
        $this->post(route('panel.bank_recon.finish', $recon), [])->assertSessionHasNoErrors()->assertSessionHas('success');

        $recon->refresh();
        $this->assertSame('done', $recon->state);
        $this->assertSame(5000, $recon->sheet['figures']['only_books']);
        $this->get(route('panel.bank_recon.show', $recon))->assertOk()->assertSee('পথে আছে');
        $this->post(route('panel.bank_recon.line', $recon), ['happened_on' => $this->day(-9), 'way' => 'in', 'amount' => '5'])->assertSessionHas('error');
        $this->delete(route('panel.bank_recon.undo', [$recon, $one->fresh()->bank_recon_match_id]))->assertSessionHas('error');
        $this->delete(route('panel.bank_recon.destroy', $recon))->assertSessionHas('error');
        $this->get(route('panel.bank_recon.edit', $recon))->assertRedirect();
        $this->put(route('panel.bank_recon.update', $recon), ['starts_on' => $this->day(-20), 'ends_on' => $this->day(-1), 'opening' => '1', 'closing' => '2'])->assertSessionHasErrors();
        $this->assertSame(100000, $recon->fresh()->closing_paisa);

        // An entry written later into those days does not change the finished sheet.
        $this->book(-3, 700);
        $this->get(route('panel.bank_recon.sheet', $recon))->assertOk()->assertSee('পথে আছে');
        $this->assertSame(5000, $recon->fresh()->sheet['figures']['only_books']);
        $csv = $this->get(route('panel.bank_recon.csv', $recon))->assertOk()->streamedContent();
        $this->assertStringContainsString('পথে আছে', $csv);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $this->post(route('panel.bank_recon.reopen', $recon), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.bank_recon.reopen', $recon), ['reason' => 'একটা চেক বাদ ছিল'])->assertSessionHas('success');
        $this->assertTrue($recon->fresh()->isOpen());
        $this->assertSame(1, BankReconMatch::query()->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.ledger.bank_recon.reopened']);
    }

    public function test_the_next_month_takes_what_was_left_and_the_first_cannot_be_opened_under_it(): void
    {
        $late = $this->book(-12, 4000, 'পরে ক্লিয়ার');
        $first = $this->start('0', '0', -20, -10);
        $this->post(route('panel.bank_recon.finish', $first), [])->assertSessionHasNoErrors();
        $this->get(route('panel.bank_recon.create', ['account' => $this->bank->id]))->assertOk()->assertViewHas('next', ['starts_on' => $this->day(-9), 'opening_paisa' => 0]);

        $second = $this->start('0', '40', -9, -1);
        $line = $this->type($second, -8, 'in', '40');
        $this->post(route('panel.bank_recon.match', $second), ['pairs' => ["{$line->id}|{$late->id}"]])->assertSessionHas('success');
        $figures = ReconBooks::figures($second->fresh());
        $this->assertSame([0, 0, 0], [$figures['only_books'], $figures['only_bank'], $figures['off']]);
        $this->post(route('panel.bank_recon.finish', $second), [])->assertSessionHasNoErrors();
        $this->post(route('panel.bank_recon.reopen', $first), ['reason' => 'ভুল ছিল'])->assertSessionHas('error');
    }

    public function test_an_entry_and_its_reversal_cancel_out_unless_it_was_matched(): void
    {
        $this->travelTo(now('Asia/Dhaka')->startOfDay()->addHours(12));
        $gone = $this->book(-6, 9000);
        Posting::reverse(JournalEntry::withoutGlobalScope('business')->findOrFail($gone->entry_id), 'ভুল করে লেখা হয়েছিল');
        $recon = $this->start('0', '0', -20, 0);
        $figures = ReconBooks::figures($recon);
        $this->assertSame([0, 0, 0], [$figures['books'], $figures['only_books'], $figures['off']]);
        $this->assertCount(0, ReconBooks::openEntries($recon));

        $kept = $this->book(-6, 7000);
        $line = $this->type($recon, -6, 'in', '70');
        $this->post(route('panel.bank_recon.match', $recon), ['pairs' => ["{$line->id}|{$kept->id}"]])->assertSessionHas('success');
        Posting::reverse(JournalEntry::withoutGlobalScope('business')->findOrFail($kept->entry_id), 'ভুল করে লেখা হয়েছিল');
        // At the bank it did happen: the reversal is what the books have too much.
        $this->assertSame(-7000, ReconBooks::figures($recon->fresh())['only_books']);
        $this->get(route('panel.bank_recon.show', $recon))->assertOk()->assertSee(__('bank_recons.left.reversal'));
    }

    public function test_another_business_and_people_without_the_right(): void
    {
        $recon = $this->start('0', '10');
        $line = $this->type($recon, -5, 'in', '10');

        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.bank_recon.match', $recon), ['pairs' => []])->assertForbidden();
        $this->post(route('panel.bank_recon.finish', $recon), [])->assertForbidden();

        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.bank_recon.show', $recon))->assertOk();
        $this->post(route('panel.bank_recon.line', $recon), ['happened_on' => $this->day(-5), 'way' => 'out', 'amount' => '3'])->assertSessionHas('success');
        $this->post(route('panel.bank_recon.entries', $recon), ['line_ids' => [$line->id]])->assertForbidden();
        $this->post(route('panel.bank_recon.finish', $recon), [])->assertForbidden();

        $other = $this->signInOwner('retail');
        BusinessBooks::setUp($other['business']);
        $this->get(route('panel.bank_recon.show', $recon))->assertNotFound();
        $this->get(route('panel.bank_recon.csv', $recon))->assertNotFound();
        $this->post(route('panel.bank_recon.store'), ['account_id' => $this->bank->id, 'starts_on' => $this->day(-20), 'ends_on' => $this->day(-1), 'opening' => '0', 'closing' => '0'])->assertSessionHasErrors('account_id');

        // Another business's entry cannot be tied to one's own line.
        $foreign = $this->bank;
        $mine = MoneyAccounts::create($other['business'], 'bank', 'আমার ব্যাংক', 'Mine', '1', $other['user']->id);
        $this->bank = $mine;
        $own = $this->start('0', '10');
        $ownLine = $this->type($own, -5, 'in', '10');
        $this->bank = $foreign;
        $entry = $this->book(-5, 1000);
        $this->post(route('panel.bank_recon.match', $own), ['pairs' => ["{$ownLine->id}|{$entry->id}"]])->assertSessionHas('error');
        $this->assertSame(0, BankReconMatch::withoutGlobalScope('business')->count());
    }
}
