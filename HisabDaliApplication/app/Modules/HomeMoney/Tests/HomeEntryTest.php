<?php

namespace App\Modules\HomeMoney\Tests;

use App\Models\Account;
use App\Models\Role;
use App\Models\Voucher;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\HomeMoney\Support\Entries;
use App\Modules\HomeMoney\Support\HomeBook;
use App\Modules\HomeMoney\Support\Receipts;
use App\Support\Access\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M52.01 Writing, finding, putting right and removing entries of a home. Added by hand (batch 32). */
class HomeEntryTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHome();
        Storage::fake((string) config('filesystems.default'));
    }

    private function send(array $more = []): array
    {
        return $more + ['kind' => 'expense', 'amount' => '250', 'heading' => $this->homeAccount('5130'), 'account_id' => $this->homeAccount('1010'), 'day' => 'today', 'form_key' => (string) Str::uuid()];
    }

    private function last(string $type = 'expense'): Voucher
    {
        return Voucher::query()->with('lines')->where('voucher_type', $type)->where('status', 'posted')->latest('created_at')->latest('id')->firstOrFail();
    }

    public function test_an_expense_in_bangla_digits_is_written_once_and_the_form_waits_for_the_next(): void
    {
        $form = $this->send(['amount' => '২৫০.৫০', 'words' => 'ডাক্তার দেখালাম', 'day' => 'yesterday']);
        $to = $this->post(route('panel.home_money.store'), $form)->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/panel/home_money/create?', (string) $to);
        $this->get($to)->assertOk()->assertSee('৳২৫০.৫০ খরচ লেখা হয়েছে (গতকাল)।')->assertSee('লেখাটা দেখুন');

        $v = $this->last();
        $this->assertSame([25050, 25050, '2026-12-23', 'ডাক্তার দেখালাম'], [$v->total_paisa, $v->paid_paisa, $v->voucher_date->format('Y-m-d'), $v->notes]);
        $this->assertStringNotContainsString('ডাক্তার', (string) DB::table('vouchers')->where('id', $v->id)->value('notes'));
        $this->assertSame([25050, 1000000 - 25050], [$this->homeBooks('5130'), $this->homeBooks('1010')]);

        // The same form once more, as a double press sends it.
        $this->followingRedirects()->post(route('panel.home_money.store'), $form)->assertSee('এটা আগেই লেখা হয়ে গেছে');
        $this->assertSame(25050, $this->homeBooks('5130'));
    }

    public function test_income_and_a_shopping_list_with_an_own_heading(): void
    {
        $this->post(route('panel.home_money.store'), $this->send(['kind' => 'income', 'amount' => '42,000', 'heading' => $this->homeAccount('4030'), 'account_id' => $this->homeAccount('1020')]))->assertSessionHasNoErrors();
        $this->assertSame(['in' => 42000_00, 'out' => 0], HomeBook::month($this->home, '2026-12'));

        $this->post(route('panel.home_money.store'), $this->send(['amount' => '300', 'heading' => '', 'new_heading' => 'বাগান', 'more' => [
            ['amount' => '১২০', 'heading' => $this->homeAccount('5170'), 'words' => 'ওষুধ'], ['amount' => '', 'heading' => ''], ['amount' => '80', 'heading' => '', 'words' => 'টব'],
        ]]))->assertSessionHasNoErrors();
        $v = $this->last();
        $own = Account::query()->where('name_bn', 'বাগান')->sole();
        $this->assertSame(500_00, $v->total_paisa);
        $this->assertSame([[(string) $own->id, 30000], [$this->homeAccount('5170'), 12000], [(string) $own->id, 8000]], $v->lines->where('line_kind', 'account')->map(fn ($l) => [$l->account_id, $l->amount_paisa])->values()->all());

        // The same name again is the same heading.
        $this->post(route('panel.home_money.store'), $this->send(['new_heading' => ' বাগান ']))->assertSessionHasNoErrors();
        $this->assertSame(1, Account::query()->where('name_bn', 'বাগান')->count());
        $this->get(route('panel.home_money.show', $v))->assertOk()->assertSee('বাগান, চিকিৎসা')->assertSee('টব')->assertSee('৳৫০০.০০');
    }

    public function test_what_is_wrong_is_told_and_nothing_is_written(): void
    {
        $url = route('panel.home_money.store');
        $this->post($url, $this->send(['amount' => '']))->assertSessionHasErrors('amount');
        $this->post($url, $this->send(['amount' => '-5']))->assertSessionHasErrors('amount');
        $this->post($url, $this->send(['heading' => '']))->assertSessionHasErrors('heading');
        $this->post($url, $this->send(['heading' => $this->homeAccount('4030')]))->assertSessionHasErrors('heading');
        $this->post($url, $this->send(['account_id' => $this->homeAccount('5130')]))->assertSessionHasErrors('account_id');
        $this->post($url, $this->send(['day' => 'other', 'other_day' => '2026-12-25']))->assertSessionHasErrors('other_day');
        $this->post($url, $this->send(['day' => 'other']))->assertSessionHasErrors('other_day');
        $this->post($url, $this->send(['more' => [['amount' => 'x']]]))->assertSessionHasErrors('more.0.amount');
        $this->assertSame(0, Voucher::query()->count());
        // What was typed is still there.
        $this->followingRedirects()->from(route('panel.home_money.create'))->post($url, $this->send(['amount' => '12x', 'words' => 'কলা']))->assertOk()->assertSee('value="12x"', false)->assertSee('কলা');
    }

    public function test_odd_values_are_refused_and_break_nothing(): void
    {
        $form = ['kind' => 'expense', 'amount' => '10', 'heading' => $this->homeAccount('5130'), 'account_id' => $this->homeAccount('1010'), 'day' => 'today', 'form_key' => (string) \Illuminate\Support\Str::uuid7()];
        $this->post(route('panel.home_money.store'), ['more' => [['amount' => ['a' => 'b']]]] + $form)->assertRedirect()->assertSessionHasErrors('more.0.amount');
        $this->assertSame(0, \App\Models\Voucher::query()->ofType('expense')->count());

        foreach (['99999999999999999999999', '-5', ['x' => 'y']] as $odd) {
            $this->post(route('panel.home_accounts.check.save', $this->homeAccount('1020')), ['actual' => $odd])->assertRedirect()->assertSessionHasErrors('actual');
        }
        $this->get(route('panel.home_accounts.move', ['way' => ['x' => 'y']]))->assertOk();
    }

    public function test_the_most_used_heading_comes_first_and_the_last_account_is_picked(): void
    {
        foreach (range(1, 3) as $n) {
            $this->homeEntry('expense', '5260', 10_00, '2026-12-2'.$n, '1030');
        }
        $this->homeEntry('expense', '5130', 10_00, '2026-06-01');
        $html = $this->get(route('panel.home_money.create'))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'value="'.$this->homeAccount('5120').'"'), strpos($html, 'value="'.$this->homeAccount('5260').'"'));
        $this->assertMatchesRegularExpression('/name="account_id" value="'.$this->homeAccount('1030').'"\s+checked/', $html);
        foreach (['ভাউচার', 'ডেবিট', 'মূলধন'] as $word) {
            $this->assertStringNotContainsString($word, strstr($html, '<main') ?: $html);
        }
    }

    public function test_an_entry_is_put_right_and_the_old_one_does_not_count(): void
    {
        $v = $this->homeEntry('expense', '5130', 500_00, '2026-12-20', '1010', 'চাল');
        $this->get(route('panel.home_money.edit', $v))->assertOk()->assertSee('value="৫০০"', false)->assertSee('চাল')->assertSee('2026-12-20');
        $form = $this->send(['amount' => '৫৫০', 'account_id' => $this->homeAccount('1030'), 'day' => 'other', 'other_day' => '2026-12-20', 'words' => 'চাল ও ডাল']);
        $to = $this->put(route('panel.home_money.update', $v), $form)->assertSessionHasNoErrors()->headers->get('Location');
        $new = $this->last();
        $this->assertSame([route('panel.home_money.show', $new), 'reversed', (string) $v->id], [$to, $v->refresh()->status, (string) $new->ref_voucher_id]);
        $this->assertSame([550_00, 1000000, -550_00], [$this->homeBooks('5130'), $this->homeBooks('1010'), $this->homeBooks('1030')]);
        $this->get(route('panel.home_money.show', $v))->assertOk()->assertSee('এই লেখাটা মুছে দেওয়া হয়েছে')->assertSee('ঠিক করা লেখাটা দেখুন');

        // Pressed twice: the same corrected entry, not a second one.
        $this->put(route('panel.home_money.update', $v), $form)->assertRedirect(route('panel.home_money.show', $new));
        $this->put(route('panel.home_money.update', $v), $this->send())->assertSessionHasErrors();
        $this->assertSame(550_00, $this->homeBooks('5130'));
    }

    public function test_an_entry_is_removed_with_a_tapped_reason(): void
    {
        $v = $this->homeEntry('expense', '5130', 500_00);
        $this->post(route('panel.home_money.undo', $v), [])->assertSessionHasErrors('why');
        $this->post(route('panel.home_money.undo', $v), ['why' => 'twice'])->assertSessionHasNoErrors()->assertRedirect(route('panel.home_money.show', $v));
        $this->assertSame(['reversed', 'একই জিনিস দুবার লেখা হয়েছিল', 0], [$v->refresh()->status, $v->reversal_reason, $this->homeBooks('5130')]);
        $this->post(route('panel.home_money.undo', $v), ['why' => 'twice'])->assertSessionHasErrors();

        $w = $this->homeEntry('expense', '5130', 10_00);
        $this->post(route('panel.home_money.undo', $w), ['why' => 'other', 'why_words' => 'না'])->assertSessionHasNoErrors();
        $this->assertSame('মুছে দেওয়া হলো: না', $w->refresh()->reversal_reason);
        $this->assertStringNotContainsString('মুছে দেওয়া হলো: না', (string) DB::table('audit_logs')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_who_only_writes_changes_the_own_entry_of_the_day_and_who_only_looks_nothing(): void
    {
        $old = $this->homeEntry('expense', '5130', 100_00);
        $this->signInStaff($this->home, 'data_entry');
        $role = $this->withKeys(['home.personal.money.view', 'home.personal.money.record']);
        $this->get(route('panel.home_money.show', $old))->assertOk()->assertDontSee('হ্যাঁ, মুছুন')->assertSee('নিজের লেখা যেদিন');
        $this->post(route('panel.home_money.undo', $old), ['why' => 'wrong'])->assertSessionHasErrors();
        $this->assertSame('posted', $old->refresh()->status);

        $this->post(route('panel.home_money.store'), $this->send(['amount' => '20']))->assertSessionHasNoErrors();
        $mine = $this->last();
        $this->homeClock('2026-12-25 09:00');
        $this->post(route('panel.home_money.undo', $mine), ['why' => 'wrong'])->assertSessionHasErrors();
        $this->homeClock('2026-12-24 23:30');
        $this->post(route('panel.home_money.undo', $mine), ['why' => 'wrong'])->assertSessionHasNoErrors();
        $this->assertSame('reversed', $mine->refresh()->status);
        $this->get(route('panel.home_accounts.create'))->assertForbidden();

        $role(['home.personal.money.view']);
        $this->get(route('panel.home_money.index'))->assertOk()->assertDontSee('খরচ লিখুন');
        $this->get(route('panel.home_money.create'))->assertForbidden();
        $this->post(route('panel.home_money.store'), $this->send())->assertForbidden();
        $role([]);
        $this->get(route('panel.home_money.index'))->assertForbidden();
        $this->get(route('panel.home_money.expenses', ['export' => 'xlsx']))->assertForbidden();
    }

    /** The role of the signed-in member holds these keys alone. @param list<string> $keys @return callable(list<string>): void */
    private function withKeys(array $keys): callable
    {
        $set = function (array $keys) {
            $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->home->getKey())->where('key', 'data_entry')->firstOrFail();
            DB::table('role_permissions')->where('role_id', $role->getKey())->delete();
            foreach ($keys as $key) {
                DB::table('role_permissions')->insert(['role_id' => $role->getKey(), 'permission' => $key] + (Schema::hasColumn('role_permissions', 'id') ? ['id' => (string) Str::uuid()] : []));
            }
            Access::flush();
        };
        $set($keys);

        return $set;
    }

    public function test_the_picture_of_a_receipt_is_kept_encrypted_and_goes_along_with_a_correction(): void
    {
        $this->post(route('panel.home_money.store'), $this->send(['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]))->assertSessionHasErrors('photo');
        $this->post(route('panel.home_money.store'), $this->send(['photo' => UploadedFile::fake()->image('r.png', 300, 200)]))->assertSessionHasNoErrors();
        $v = $this->last();
        $path = (string) DB::table('home_receipts')->where('voucher_id', $v->id)->value('path');
        $this->assertStringStartsNotWith("\xFF\xD8", (string) Receipts::disk()->get($path));
        $picture = $this->get(route('panel.home_money.photo', $v))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringStartsWith("\xFF\xD8", (string) $picture->getContent());

        $this->put(route('panel.home_money.update', $v), $this->send(['amount' => '260']))->assertSessionHasNoErrors();
        $new = $this->last();
        $this->assertTrue(Receipts::has($new));
        $this->get(route('panel.home_money.photo', $v))->assertNotFound();
        // A new picture takes the place of the old one, whose file goes.
        Entries::change($new, ['day' => '2026-12-24', 'account_id' => $this->homeAccount('1010'), 'words' => null, 'form_key' => (string) Str::uuid(), 'lines' => [['heading' => $this->homeAccount('5130'), 'paisa' => 100]]], $this->homeUserId, UploadedFile::fake()->image('n.jpg', 50, 50));
        $this->assertSame(1, DB::table('home_receipts')->count());

        ['business' => $other] = $this->signInOwner('personal');
        $this->get(route('panel.home_money.photo', $this->homeIdOf()))->assertNotFound();
        $this->get(route('panel.home_money.show', $new))->assertNotFound();
        $this->put(route('panel.home_money.update', $new), $this->send())->assertStatus(302);
    }

    private function homeIdOf(): string
    {
        return (string) DB::table('home_receipts')->value('voucher_id');
    }

    public function test_the_list_of_a_month_has_sums_filters_a_search_paper_and_a_file(): void
    {
        $this->homeEntry('expense', '5130', 500_00, '2026-12-20', '1010', 'চাল ও ডাল ৫ কেজি');
        $this->homeEntry('expense', '5170', 300_00, '2026-12-21', '1030', 'ওষুধ');
        $this->homeEntry('expense', '5130', 900_00, '2026-11-20');
        $page = $this->get(route('panel.home_money.expenses'))->assertOk()->assertSee('৳৮০০.০০')->assertSee('ওষুধ')->assertDontSee('৳৯০০.০০');
        $page->assertSee('ডিসেম্বর ২০২৬')->assertDontSee('এ ছাড়া অন্য পাতা থেকে');
        $this->get(route('panel.home_money.expenses', ['month' => '২০২৬-১১']))->assertSee('৳৯০০.০০');
        $this->get(route('panel.home_money.expenses', ['heading' => $this->homeAccount('5170')]))->assertSee('৳৩০০.০০')->assertDontSee('চাল ও ডাল');
        $this->get(route('panel.home_money.expenses', ['account' => $this->homeAccount('1010')]))->assertSee('চাল ও ডাল')->assertDontSee('ওষুধ');
        // Words are encrypted in the database and still found, whichever digits are typed.
        $this->get(route('panel.home_money.expenses', ['q' => '5 কেজি']))->assertSee('চাল ও ডাল')->assertSee('৳৫০০.০০')->assertDontSee('ওষুধ');
        $this->get(route('panel.home_money.expenses', ['q' => 'নেই']))->assertSee('এমন কিছু পাওয়া যায়নি');
        $this->get(route('panel.home_money.expenses', ['export' => 'pdf']))->assertOk()->assertSee('৳৮০০.০০')->assertSee('ওষুধ');
        $this->assertStringContainsString('spreadsheetml', (string) $this->get(route('panel.home_money.expenses', ['export' => 'xlsx']))->assertOk()->headers->get('Content-Type'));
        $this->get(route('panel.home_money.incomes', ['export' => 'exe']))->assertNotFound();
        $this->assertStringNotContainsString('ওষুধ', (string) DB::table('audit_logs')->where('event', 'home.personal.money.exported')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_the_first_page_of_a_new_book_shows_first_steps_and_later_the_day(): void
    {
        $this->get(route('panel.home_money.index'))->assertOk()->assertSee('শুরু করা যাক')->assertSee('৳৬০,০০০.০০');
        $this->homeEntry('income', '4030', 42000_00, '2026-12-02', '1020');
        $v = $this->homeEntry('expense', '5130', 500_00, '2026-12-24', '1010', 'মাছ');
        $this->get(route('panel.home_money.index'))->assertOk()->assertSee('৳১,০১,৫০০.০০')->assertSee('মাছ')->assertSee(route('panel.home_money.show', $v))->assertSee('দুই মিনিটে বাজেট বানান')->assertDontSee('শুরু করা যাক');
        $this->get(route('panel.home'))->assertOk()->assertSee('টাকা সরান')->assertSee('এখন কত টাকা আছে লিখুন');
        $this->get(route('panel.home_money.create', ['copy' => $v->id]))->assertOk()->assertSee('মাছ')->assertSee('value="৫০০"', false);
    }

    public function test_every_page_in_english_has_no_missing_words(): void
    {
        $v = $this->homeEntry('expense', '5130', 500_00);
        $this->homeOwner->forceFill(['locale' => 'en'])->save();
        app()->setLocale('en');
        $account = $this->homeAccount('1020');

        foreach ([['index'], ['create'], ['create', ['kind' => 'income']], ['expenses'], ['incomes'], ['show', $v], ['edit', $v], ['first_budget']] as $r) {
            $this->clean(route('panel.home_money.'.$r[0], $r[1] ?? []));
        }
        foreach (['index', 'create', 'start', 'move'] as $name) {
            $this->clean(route('panel.home_accounts.'.$name));
        }
        foreach (['show', 'edit', 'check'] as $name) {
            $this->clean(route('panel.home_accounts.'.$name, $account));
        }
    }

    private function clean(string $url): void
    {
        $html = (string) $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
        $text = strip_tags((string) preg_replace('/<script.*?<\/script>|<nav.*?<\/nav>|<header.*?<\/header>|<aside.*?<\/aside>/s', '', $html));
        $this->assertDoesNotMatchRegularExpression('/\b(home_money|home_accounts|budgets|ui|validation)\.[a-z_]+/', $text, $url);
        $this->assertDoesNotMatchRegularExpression('/:(amount|name|percent|limit|last|day|max)\b/', $text, $url);
    }
}
