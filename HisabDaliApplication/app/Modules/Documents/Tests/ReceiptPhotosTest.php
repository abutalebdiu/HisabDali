<?php

namespace App\Modules\Documents\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Document;
use App\Models\Voucher;
use App\Modules\Documents\Support\RecordPhotos;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\PettyCash\Models\PettyCashBox;
use App\Modules\PettyCash\Support\PettyBoxes;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M13.13 the photo or PDF of a recurring bill, on the bill and on every voucher of it; M13.17 receipts of a settlement of a staff
 * advance, for a cost or for the whole, and of an expense out of the small cash box. Added by hand (batch 50).
 */
class ReceiptPhotosTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00', 'Asia/Dhaka'));
        $this->seed(UnitSeeder::class);
        ['user' => $user, 'business' => $this->business] = $this->signInOwner('retail');
        $this->userId = (string) $user->getKey();
        BusinessBooks::setUp($this->business);
        Posting::post($this->business, '2027-01-01', ['1010' => ['debit' => 10000000], '4090' => ['credit' => 10000000]], ['type' => 'test', 'id' => uniqid()], memo: 'আয়');
    }

    private function picture(int $w = 60): UploadedFile
    {
        return UploadedFile::fake()->image('IMG_'.$w.'.jpg', $w, 40);
    }

    private function pdf(string $name = 'x'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('01712345678 '.$name.'.pdf', "%PDF-1.4\n%".$name."\n%%EOF");
    }

    private function id(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    /** @return Collection<int, Document> */
    private function photos(string $type, string $id): Collection
    {
        return Document::query()->withoutGlobalScope('business')->active()->where('documentable_type', $type)->where('documentable_id', $id)->orderBy('created_at')->orderBy('id')->get();
    }

    private function run_(array $changes = []): RecurringBillRun
    {
        $bill = Bills::save($this->business, null, array_replace([
            'name' => 'দোকানের বিদ্যুৎ', 'bill_kind' => 'electricity', 'expense_account_id' => $this->id('5170'), 'party_id' => null,
            'frequency' => 'monthly', 'interval_days' => null, 'day_of_month' => 5, 'month_of_year' => null, 'starts_on' => '2027-01-01', 'ends_on' => null,
            'amount_kind' => 'fixed', 'amount_paisa' => 120000, 'estimated_paisa' => null, 'due_after_days' => 7, 'remind_before_days' => 3, 'auto_create' => 'draft',
            'payment_account_id' => $this->id('1010'), 'active' => true,
        ], $changes), $this->userId);
        BillScheduler::makeRuns($bill);

        return RecurringBillRun::query()->where('recurring_bill_id', $bill->id)->firstOrFail();
    }

    private function advance(): Voucher
    {
        $worker = new Party;
        $worker->forceFill(['business_id' => $this->business->id, 'name' => 'সুমন'])->save();
        $worker->roles()->create(['role_key' => 'worker']);

        return StaffCash::advance($this->business, ['party_id' => $worker->id, 'amount_paisa' => 200000, 'from_account_id' => $this->id('1010'), 'given_on' => '2027-01-03', 'purpose' => 'বাজার করা'], $this->userId);
    }

    private function settlement(): Voucher
    {
        return Voucher::query()->where('voucher_type', 'staff_settlement')->firstOrFail();
    }

    // ------------------------------------------------------------------ M13.13

    public function test_the_photo_of_a_bill_is_put_on_the_draft_and_follows_the_voucher_that_pays_it(): void
    {
        $run = $this->run_();
        $bag = 'photos_'.$run->getKey();

        // Before anybody paid: the paper came with the post.
        $this->post(route('panel.record_photos.store', ['bill_run', $run->getKey()]), ['photos' => [$this->picture()]])->assertSessionHasNoErrors();
        $this->get(route('panel.recurring_bills.runs.pay', $run))->assertOk()->assertSee('ছবি ১টা')->assertSee('বিলের ছবি বা PDF');

        $pay = ['amount' => '১,২০০', 'paid_on' => '2027-01-06', 'payment_account_id' => $this->id('1010')];
        $this->post(route('panel.recurring_bills.runs.pay.store', $run), $pay + ['photos' => [UploadedFile::fake()->create('a.docx', 5)]])->assertSessionHasErrors(['photos.0' => __('record_photos.errors.kind_pdf')]);
        $this->post(route('panel.recurring_bills.runs.pay.store', $run), $pay + ['photos' => [$this->pdf()]])->assertSessionHasNoErrors()->assertRedirect(route('panel.recurring_bills.show', $run->recurring_bill_id));

        $photos = $this->photos('bill_run', (string) $run->getKey());
        $this->assertSame([['photo', 'photo.jpg'], ['other', 'bill.pdf']], $photos->map(fn (Document $d) => [$d->kind, $d->original_name])->all());
        $voucher = Voucher::query()->where('voucher_type', 'expense')->firstOrFail();

        foreach ([route('panel.recurring_bills.show', $run->recurring_bill_id), route('panel.vouchers.show', $voucher), route('panel.expenses.show', $voucher)] as $page) {
            $this->get($page)->assertOk()->assertSee(route('panel.record_photos.show', $photos[0]))->assertSee('PDF ২')->assertDontSee('01712345678');
        }
        $this->get(route('panel.record_photos.show', $photos[1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Three for a bill.
        $this->post(route('panel.record_photos.store', ['bill_run', $run->getKey()]), ['photos' => [$this->picture(71), $this->picture(72)]])->assertSessionHasErrors(['photos' => 'এখানে সর্বোচ্চ ৩টা ছবি রাখা যায়।'], null, $bag);
        $this->post(route('panel.record_photos.store', ['bill_run', $run->getKey()]), ['photos' => [$this->picture(71)]])->assertSessionHasNoErrors();

        // The voucher taken back is left as it is; the bill waits again and keeps its photos.
        Vouchers::reverse($voucher, 'ভুল হিসাব থেকে দেওয়া হয়েছে');
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee(route('panel.record_photos.show', $photos[0]))->assertDontSee(__('record_photos.remove').'</summary>', false);
        $this->assertCount(3, $this->photos('bill_run', (string) $run->getKey()));
        $this->post(route('panel.recurring_bills.runs.pay.store', $run), $pay + ['photos' => [$this->picture(73)]])->assertSessionHasNoErrors();
        $this->assertStringContainsString('সর্বোচ্চ ৩টা', session('success'));
        $this->assertCount(3, $this->photos('bill_run', (string) $run->getKey()));
    }

    public function test_a_payment_that_is_refused_leaves_no_file_and_a_skipped_bill_takes_none(): void
    {
        $run = $this->run_(['auto_create' => 'payable', 'party_id' => tap(new Party, function (Party $p) {
            $p->forceFill(['business_id' => $this->business->id, 'name' => 'মালিক রফিক'])->save();
            $p->roles()->create(['role_key' => 'landlord']);
        })->id]);

        $this->post(route('panel.recurring_bills.runs.pay.store', $run), ['amount' => '5000', 'paid_on' => '2027-01-06', 'payment_account_id' => $this->id('1010'), 'photos' => [$this->picture()]])->assertSessionHasErrors('amount');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, Document::query()->count());

        $other = $this->run_(['name' => 'দোকানের পানি']);
        Bills::skip($other, $this->userId);
        $this->post(route('panel.record_photos.store', ['bill_run', $other->getKey()]), ['photos' => [$this->picture()]])->assertForbidden();
    }

    // ------------------------------------------------------------------ M13.17

    public function test_a_receipt_hangs_on_its_cost_and_one_photo_on_the_whole_settlement(): void
    {
        $advance = $this->advance();
        $this->get(route('panel.staff_cash.settle', $advance))->assertOk()->assertSee('name="lines[0][receipt]"', false)->assertSee('enctype="multipart/form-data"', false);
        $send = ['returned_amount' => '৫৫০', 'return_account_id' => $this->id('1010'), 'settled_on' => '2027-01-05', 'full' => '1'];

        // A receipt of a cost nobody wrote down.
        $this->post(route('panel.staff_cash.settle.store', $advance), $send + ['lines' => [['account_id' => $this->id('5120'), 'amount' => '1450'], ['account_id' => '', 'amount' => '', 'receipt' => $this->picture()]]])
            ->assertSessionHasErrors(['lines.1.receipt' => __('record_photos.errors.line_amount')]);

        // The empty row in the middle does not move the receipts. The same paper may stand for two costs.
        $this->post(route('panel.staff_cash.settle.store', $advance), $send + ['photos' => [$this->picture(90)], 'lines' => [
            ['account_id' => $this->id('5120'), 'amount' => '১,০০০', 'note' => 'ভ্যান ভাড়া'],
            ['account_id' => '', 'amount' => ''],
            ['account_id' => $this->id('5170'), 'amount' => '300', 'receipt' => $this->picture(61)],
            ['account_id' => $this->id('5160'), 'amount' => '150', 'receipt' => $this->picture(61)],
        ]])->assertSessionHasNoErrors()->assertRedirect(route('panel.staff_cash.index'));

        $ss = $this->settlement();
        $lines = $ss->lines()->where('line_kind', 'account')->where('side', 'debit')->orderBy('line_no')->get();
        $this->assertSame([100000, 30000, 15000, 55000], $lines->pluck('amount_paisa')->all());
        $photos = $this->photos('voucher', (string) $ss->getKey());
        $this->assertEqualsCanonicalizing([null, $lines[1]->id, $lines[2]->id], $photos->pluck('voucher_line_id')->all());
        $this->get(route('panel.vouchers.show', $ss))->assertOk()->assertSee('· ৳৩০০')->assertSee(route('panel.record_photos.show', $photos[0]));

        // Later, for the cost that has none; one for each; the money given back takes none.
        $to = route('panel.record_photos.store', ['voucher', $ss->getKey()]);
        $bag = 'photos_'.$ss->getKey();
        $this->post($to, ['line' => $lines[0]->id, 'photos' => [$this->picture(62)]])->assertSessionHasNoErrors();
        $this->post($to, ['line' => $lines[0]->id, 'photos' => [$this->picture(63)]])->assertSessionHasErrors(['photos' => __('record_photos.errors.one_a_line')], null, $bag);
        $this->post($to, ['line' => $lines[3]->id, 'photos' => [$this->picture(64)]])->assertSessionHasErrors('line', null, $bag);
        $this->post($to, ['photos' => array_map(fn (int $i) => $this->picture(100 + $i), range(1, 4))])->assertSessionHasNoErrors();
        $this->post($to, ['photos' => [$this->picture(110)]])->assertSessionHasErrors('photos', null, $bag);
        $this->assertSame(['line' => 3, 'whole' => 5], ['line' => $this->photos('voucher', $ss->id)->whereNotNull('voucher_line_id')->count(), 'whole' => $this->photos('voucher', $ss->id)->whereNull('voucher_line_id')->count()]);

        // An advance with nothing settled twice: the page of the advance leads to what was settled.
        Vouchers::reverse($ss, 'রসিদ মেলেনি, আবার লিখব');
        $this->post($to, ['photos' => [$this->picture(120)]])->assertForbidden();
        $this->get(route('panel.vouchers.show', $ss))->assertOk()->assertSee(route('panel.record_photos.show', $photos[0]))->assertDontSee(__('record_photos.add'));
        $this->get(route('panel.staff_cash.settle', $advance))->assertOk()->assertSee('ছবি ৮টা');
    }

    public function test_a_receipt_that_is_no_picture_tells_which_row_and_a_refused_settlement_leaves_no_file(): void
    {
        $advance = $this->advance();
        $path = tempnam(sys_get_temp_dir(), 'half');
        file_put_contents($path, substr($this->picture()->getContent(), 0, 30));
        $lines = [['account_id' => '', 'amount' => ''], ['account_id' => $this->id('5120'), 'amount' => '2000', 'receipt' => new UploadedFile($path, 'half.jpg', 'image/jpeg', null, true)]];

        $this->post(route('panel.staff_cash.settle.store', $advance), ['lines' => $lines, 'settled_on' => '2027-01-05'])->assertSessionHasErrors('lines.1.receipt');
        unlink($path);
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'staff_settlement')->count());

        try {
            RecordPhotos::during($this->business, [['file' => $this->picture()]], function () use ($advance) {
                StaffCash::settle($advance, ['lines' => [['account_id' => $this->id('5120'), 'amount_paisa' => 200000]], 'settled_on' => '2027-01-05'], $this->userId);

                return $this->settlement();
            }, function (Voucher $v) {
                RecordPhotos::add($v, [$this->picture(77)]);
                throw new \RuntimeException('later step');
            });
            $this->fail('went on');
        } catch (\RuntimeException $e) {
            $this->assertSame('later step', $e->getMessage());
        }
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'staff_settlement')->count());
        $this->assertSame(0, Document::query()->count());
    }

    public function test_an_expense_out_of_the_small_box_keeps_its_receipt_and_a_full_storage_never_stops_the_expense(): void
    {
        $member = (string) DB::table('memberships')->where('business_id', $this->business->id)->where('user_id', $this->userId)->value('id');
        $box = PettyBoxes::create($this->business, ['name' => 'দোকানের বাক্স', 'custodian_member_id' => $member, 'float_paisa' => 500000, 'low_alert_paisa' => null], $this->userId);
        PettyBoxes::topUp($box, ['from_account_id' => $this->id('1010'), 'amount_paisa' => 500000, 'date' => '2027-01-02'], $this->userId);
        $send = ['_form' => 1, 'voucher_date' => '2027-01-06', 'lines' => [['account_id' => $this->id('5170'), 'amount' => '২০০']], 'paid_in_full' => '1', 'full_account_id' => (string) $box->account_id];

        $this->get(route('panel.expenses.create'))->assertOk()->assertSee('name="photos[]"', false);
        $this->get(route('panel.incomes.create'))->assertOk()->assertDontSee('name="photos[]"', false);
        $this->post(route('panel.expenses.store'), $send + ['photos' => [$this->picture()]])->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'expense')->firstOrFail();
        $photo = $this->photos('voucher', (string) $voucher->getKey())->sole();
        $this->get(route('panel.expenses.show', $voucher))->assertOk()->assertSee(route('panel.record_photos.show', $photo));

        config(['hisabdali.documents.quota_bytes' => 10]);
        $this->travel(1)->minutes();
        $this->post(route('panel.expenses.store'), $send + ['photos' => [$this->picture(88)]])->assertSessionHasNoErrors();
        $this->assertStringContainsString(__('record_photos.left_out'), session('success'));
        $this->assertSame(2, Voucher::query()->where('voucher_type', 'expense')->count());
        $this->assertSame(1, Document::query()->count());
        $this->post(route('panel.record_photos.store', ['voucher', $voucher->getKey()]), ['photos' => [$this->picture(89)]])->assertSessionHasErrors(['photos' => __('record_photos.errors.full')], null, 'photos_'.$voucher->getKey());

        // A voucher of another kind takes none.
        $transfer = Voucher::query()->where('voucher_type', 'account_transfer')->firstOrFail();
        $this->post(route('panel.record_photos.store', ['voucher', $transfer->getKey()]), ['photos' => [$this->picture()]])->assertNotFound();
        $this->get(route('panel.vouchers.show', $transfer))->assertOk()->assertDontSee(__('record_photos.add'));
    }

    public function test_a_receipt_is_removed_with_a_reason_by_who_gave_it_that_day_or_who_may_take_a_voucher_back(): void
    {
        $this->signInStaff($this->business, 'data_entry');
        $send = ['_form' => 1, 'voucher_date' => '2027-01-06', 'lines' => [['account_id' => $this->id('5170'), 'amount' => '200']], 'paid_in_full' => '1', 'full_account_id' => $this->id('1010')];
        $this->post(route('panel.expenses.store'), $send + ['photos' => [$this->picture(), $this->picture(61)]])->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'expense')->firstOrFail();
        [$one, $two] = $this->photos('voucher', (string) $voucher->getKey())->all();
        $bag = 'photos_'.$voucher->getKey();

        $this->delete(route('panel.record_photos.destroy', $one), ['photo_reason' => ' '])->assertSessionHasErrors('photos', null, $bag);
        $this->delete(route('panel.record_photos.destroy', $one), ['photo_reason' => ['x']])->assertSessionHasErrors('photos', null, $bag);
        $this->delete(route('panel.record_photos.destroy', $one), ['photo_reason' => 'অন্য খরচের রসিদ'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->photos('voucher', (string) $voucher->getKey()));
        $log = DB::table('audit_logs')->where('event', 'core.document.document.archived')->latest('created_at')->first();
        $this->assertStringContainsString('অন্য খরচের রসিদ', json_encode($log, JSON_UNESCAPED_UNICODE).json_encode(json_decode($log->meta ?? '[]'), JSON_UNESCAPED_UNICODE));

        $this->travel(1)->days();
        $this->delete(route('panel.record_photos.destroy', $two), ['photo_reason' => 'ভুল রসিদ'])->assertForbidden();
        $this->get(route('panel.expenses.show', $voucher))->assertOk()->assertDontSee(route('panel.record_photos.destroy', $two).'" class="space-y-1"', false);

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.record_photos.show', $two))->assertOk();
        $this->post(route('panel.record_photos.store', ['voucher', $voucher->getKey()]), ['photos' => [$this->picture(66)]])->assertForbidden();

        // Somebody without the right on expenses, and somebody of another shop.
        DB::table('role_permissions')->where('permission', 'core.ledger.expense.view')->whereIn('role_id', DB::table('roles')->where('business_id', $this->business->id)->where('key', 'viewer')->select('id'))->delete();
        $this->freshAccess();
        $this->get(route('panel.record_photos.show', $two))->assertNotFound();
        $this->signInOwner('retail');
        $this->get(route('panel.record_photos.show', $two))->assertNotFound();
    }

    public function test_where_only_the_owner_takes_back_only_he_removes_an_older_receipt(): void
    {
        $send = ['_form' => 1, 'voucher_date' => '2027-01-06', 'lines' => [['account_id' => $this->id('5170'), 'amount' => '200']], 'paid_in_full' => '1', 'full_account_id' => $this->id('1010')];
        $this->post(route('panel.expenses.store'), $send + ['photos' => [$this->picture()]])->assertSessionHasNoErrors();
        $photo = $this->photos('voucher', (string) Voucher::query()->where('voucher_type', 'expense')->firstOrFail()->getKey())->sole();
        $owner = auth()->user();
        $page = route('panel.expenses.show', $photo->documentable_id);
        $button = 'action="'.route('panel.record_photos.destroy', $photo).'"';
        $this->signInStaff($this->business, 'data_entry');
        \App\Models\Role::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail()->syncPermissions(['core.business.profile.view', 'core.ledger.expense.view', 'core.ledger.expense.create', 'core.ledger.voucher.reverse']);
        $this->freshAccess();
        $this->get($page)->assertOk()->assertSee($button, false);
        $this->business->forceFill(['settings' => array_replace((array) $this->business->settings, ['reversal_needs_owner_approval' => true])])->save();
        $this->freshAccess();
        $this->get($page)->assertOk()->assertDontSee($button, false);
        $this->delete(route('panel.record_photos.destroy', $photo), ['photo_reason' => 'ভুল রসিদ'])->assertForbidden();
        $this->actingAs($owner);
        $this->freshAccess();
        $this->openBusinessAs($owner, $this->business);
        $this->delete(route('panel.record_photos.destroy', $photo), ['photo_reason' => 'ভুল রসিদ'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($photo->fresh()->isActive());
    }

    /** Two people at once could each see the last free place of the storage: the business is taken before it is counted. */
    public function test_the_storage_is_counted_by_one_at_a_time(): void
    {
        $run = $this->run_();
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql;
        });
        RecordPhotos::add($run, [$this->picture()]);
        $first = fn (string $part) => collect($sql)->search(fn (string $s) => str_contains($s, $part));
        $this->assertNotFalse($first('sum("size_bytes")'));
        $this->assertNotFalse($first('for no key update'));
        $this->assertLessThan($first('sum("size_bytes")'), $first('for no key update'));
    }

    public function test_a_file_of_two_kinds_leaves_only_the_picture(): void
    {
        $run = $this->run_();
        $bag = 'photos_'.$run->getKey();
        $to = route('panel.record_photos.store', ['bill_run', $run->getKey()]);
        $page = '<html><script>alert(1)</script></html>';
        $this->post($to, ['photos' => [UploadedFile::fake()->createWithContent('a.jpg', $this->picture()->getContent().$page)]])->assertSessionHasNoErrors();
        $kept = Storage::disk('local')->get($this->photos('bill_run', (string) $run->getKey())->sole()->file_path);
        $this->assertStringNotContainsString('script', $kept);

        foreach (['a.jpg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>', 'b.png' => $page, 'c.pdf' => $page, 'd.svg' => '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>', 'e.gif' => "GIF89a\1\0\1\0\0\0\0;"] as $name => $bytes) {
            // A real upload: the made-up one tells its kind from its name.
            file_put_contents($path = tempnam(sys_get_temp_dir(), 'odd'), $bytes);
            $this->post($to, ['photos' => [new UploadedFile($path, $name, 'image/jpeg', null, true)]])->assertSessionHasErrors(['photos.0'], null, $bag);
            unlink($path);
        }
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_the_forms_in_english_have_all_their_words(): void
    {
        $run = $this->run_();
        $advance = $this->advance();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        auth()->user()->forceFill(['locale' => 'en'])->save();

        foreach ([route('panel.recurring_bills.runs.pay', $run), route('panel.recurring_bills.show', $run->recurring_bill_id), route('panel.staff_cash.settle', $advance), route('panel.expenses.create')] as $page) {
            $this->get($page)->assertOk()->assertDontSee('record_photos.')->assertSee('hoto');
        }
    }

    public function test_a_file_that_is_no_photo_is_refused_in_plain_words_on_an_expense(): void
    {
        $this->from(route('panel.expenses.create'))->post(route('panel.expenses.store'), ['photos' => [UploadedFile::fake()->createWithContent('a.txt', 'x')]])
            ->assertSessionHasErrors(['photos.0' => 'শুধু ছবি (JPG, PNG বা WebP) বা PDF দেওয়া যায়।']);
    }
}
