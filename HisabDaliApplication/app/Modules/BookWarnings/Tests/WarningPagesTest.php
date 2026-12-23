<?php

namespace App\Modules\BookWarnings\Tests;

use App\Models\Role;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Support\Finders\CashFinder;
use App\Modules\BookWarnings\Support\Finders\Finder;
use App\Modules\BookWarnings\Support\Looks;
use App\Modules\BookWarnings\Support\Warnings;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\DataExports\Support\ExportSets;
use App\Support\Access\Access;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M36.06 The list, the answers, who sees what, the settings, the night with its one notice, the card, and the speed. Added by hand (batch 24). */
class WarningPagesTest extends TestCase
{
    use RefreshDatabase;
    use WarningTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->open();
    }

    /** One of each topic a shop has: an expense twice, and cash below zero. */
    private function some(): void
    {
        $this->spend('5110', 1500);
        $this->spend('5110', 1500);
    }

    private function list(array $query = []): string
    {
        return route('panel.book_warnings.index', $query);
    }

    /** @param list<string> $without */
    private function manager(array $without = []): void
    {
        $role = Role::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', 'manager')->firstOrFail();
        $role->permissions()->whereIn('permission', $without)->delete();
        $this->signInStaff($this->business, 'manager');
    }

    public function test_the_button_looks_the_page_tells_and_the_two_answers(): void
    {
        $this->some();
        $this->get($this->list())->assertOk()->assertSee('এখনো একবারও দেখা হয়নি')->assertSee('মিলিয়ে দেখার মতো কিছু নেই');
        $this->post(route('panel.book_warnings.look'))->assertRedirect($this->list())->assertSessionHas('success', 'দেখা হয়েছে। নতুন ২টি মিলিয়ে দেখার আছে।');

        $w = $this->warning('expense_twice');
        $this->get($this->list())->assertOk()->assertSee('একই খরচ দুইবার')->assertSee('খাতায় নগদ শূন্যের নিচে')->assertSee('>নতুন<', false)->assertSee(route('panel.expenses.show', $w->voucher_id), false)
            ->assertSee('বিদ্যুৎ বিল খাতের জন্য এমন কিছু ৯০ দিন আর জানাবেন না')->assertSee('শেষ দেখা হয়েছে ২০-১২-২০২৬, ১২:০০');
        $this->assertSame(BookWarning::SEEN, $w->fresh()->state);
        $this->get($this->list(['topic' => 'cash']))->assertOk()->assertDontSee('একই খরচ দুইবার লেখা হয়ে')->assertSee('হাতের টাকা শূন্যের নিচে হয় না');

        // Being put right: it stays until it is.
        $this->from($this->list())->post(route('panel.book_warnings.settle', $w), ['state' => 'wrong', 'note' => ' দুইবার চাপ পড়েছে '])->assertRedirect($this->list())->assertSessionHas('success');
        $this->assertSame([BookWarning::WRONG, 'দুইবার চাপ পড়েছে', (string) $this->user->getKey()], [$w->fresh()->state, $w->fresh()->note, $w->fresh()->settled_by]);
        $this->get($this->list())->assertSee('ঠিক করা বাকি')->assertSee('ঠিক করা হয়েছে');

        $this->post(route('panel.book_warnings.settle', $w), ['state' => 'ok'])->assertSessionHas('success');
        $this->get($this->list(['topic' => 'expense']))->assertDontSee('দুইবার লেখা আছে');
        $this->get($this->list(['show' => 'done']))->assertOk()->assertSee('দুইবার লেখা আছে')->assertSee('ঠিক আছে বলেছেন')->assertSee('আবার তালিকায় আনুন');
        $this->post(route('panel.book_warnings.again', $w))->assertSessionHas('success');
        $this->assertSame([BookWarning::SEEN, null], [$w->fresh()->state, $w->fresh()->settled_by]);

        $this->post(route('panel.book_warnings.settle', $w), ['state' => 'gone'])->assertSessionHasErrors('state');
        $this->post(route('panel.book_warnings.settle', $w), ['state' => 'ok', 'note' => str_repeat('ক', 201)])->assertSessionHasErrors('note');
        $log = DB::table('audit_logs')->where('event', 'core.report.warning.settled')->get();
        $this->assertCount(2, $log);
        $this->assertStringNotContainsString('চাপ পড়েছে', $log->toJson(JSON_UNESCAPED_UNICODE));

        // The voucher was reversed meanwhile.
        DB::table('book_warnings')->where('id', $w->getKey())->update(['gone_at' => now()]);
        $this->post(route('panel.book_warnings.settle', $w), ['state' => 'ok'])->assertSessionHas('error', 'এটা এর মধ্যে মিটে গেছে।');
    }

    public function test_the_button_works_a_few_times_an_hour(): void
    {
        foreach (range(1, 6) as $i) {
            $this->post(route('panel.book_warnings.look'))->assertSessionHas('success');
        }
        $this->post(route('panel.book_warnings.look'))->assertSessionHas('error', 'একটু আগেই দেখা হয়েছে। ৬০ মিনিট পরে আবার চাপুন।');
        // Another business has its own count.
        $this->signInOwner('retail');
        $this->post(route('panel.book_warnings.look'))->assertSessionHas('success');
    }

    public function test_a_person_sees_only_what_is_about_pages_the_person_may_open(): void
    {
        $this->some();
        $this->look();
        $w = $this->warning('expense_twice');
        $cash = $this->warning('cash_below');

        $this->manager(['core.ledger.expense.view']);
        $this->get($this->list())->assertOk()->assertDontSee('একই খরচ দুইবার')->assertDontSee('৳১,৫০০')->assertSee('শূন্যের নিচে');
        $this->assertSame(BookWarning::FRESH, $w->fresh()->state);
        $this->post(route('panel.book_warnings.settle', $w), ['state' => 'ok'])->assertNotFound();
        $this->post(route('panel.book_warnings.again', $w))->assertNotFound();
        $this->post(route('panel.book_warnings.settle', $cash), ['state' => 'ok'])->assertSessionHas('success');

        // A viewer looks on; the settings and the answers are for who manages them. Who types data sees none of it.
        $this->signInStaff($this->business, 'viewer');
        $this->get($this->list())->assertOk()->assertSee('একই খরচ দুইবার')->assertDontSee('ভুল ছিল, ঠিক করছি');
        $this->post(route('panel.book_warnings.settle', $w), ['state' => 'ok'])->assertForbidden();
        $this->get(route('panel.book_warnings.settings'))->assertForbidden();
        $this->put(route('panel.book_warnings.settings.save'), ['level' => 'loose'])->assertForbidden();
        $this->signInStaff($this->business, 'data_entry');
        $this->get($this->list())->assertForbidden();
        $this->post(route('panel.book_warnings.look'))->assertForbidden();
    }

    public function test_another_business_finds_nothing_of_it(): void
    {
        $this->some();
        $this->look();
        $w = $this->warning('expense_twice');
        Warnings::settle($w, BookWarning::OK, null, true, null);
        $mute = DB::table('book_warning_mutes')->value('id');

        $this->signInOwner('retail');
        $this->get($this->list(['show' => 'done']))->assertOk()->assertDontSee('দুইবার লেখা আছে');
        $this->post(route('panel.book_warnings.settle', $w), ['state' => 'ok'])->assertNotFound();
        $this->delete(route('panel.book_warnings.unmute', $mute))->assertNotFound();
        $this->assertSame(1, DB::table('book_warning_mutes')->count());
    }

    public function test_the_settings_and_what_was_muted(): void
    {
        $this->some();
        $this->look();
        $this->post(route('panel.book_warnings.settle', $this->warning('expense_twice')), ['state' => 'ok', 'mute' => '1'])->assertSessionHas('success', 'ঠিক আছে। এমন কিছু আপাতত আর জানানো হবে না।');
        $this->get(route('panel.book_warnings.settings'))->assertOk()->assertSee('একই খরচ দুইবার: বিদ্যুৎ বিল')->assertSee('২০-০৩-২০২৭ পর্যন্ত')->assertSee('name="stock"', false);

        $this->put(route('panel.book_warnings.settings.save'), ['level' => 'x'])->assertSessionHasErrors('level');
        $this->put(route('panel.book_warnings.settings.save'), ['level' => 'strict', 'expense' => '1', 'notice' => '1'])->assertSessionHasNoErrors();
        $set = WarningSettings::of($this->business->fresh());
        // There are no drivers here, so their switch was not on the form and stays.
        $this->assertSame([1, 1, 0, 0, 1, 'strict'], [$set['expense'], $set['deposit'], $set['stock'], $set['cash'], $set['notice'], $set['level']]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'core.report.warning.settings')->count());
        $this->get($this->list())->assertSee('এখন বন্ধ রাখা আছে: মজুদ, নগদ টাকা')->assertDontSee('খাতায় নগদ শূন্যের নিচে');

        $this->delete(route('panel.book_warnings.unmute', DB::table('book_warning_mutes')->value('id')))->assertSessionHas('success');
        $this->assertSame(0, DB::table('book_warning_mutes')->count());
    }

    public function test_the_night_looks_where_something_was_written_and_tells_once_a_day(): void
    {
        ['business' => $quiet] = $this->signInOwner('retail');
        $this->manager(['core.ledger.expense.view']);
        $this->some();
        $this->clock('2026-12-21 02:00');
        $this->assertSame([1, 2, 2, 0], array_values(Looks::run()));
        $this->assertDatabaseMissing('book_warning_looks', ['business_id' => $quiet->getKey()]);

        $said = DB::table('notifications')->where('type', 'book.warning')->where('channel', 'in_app')->pluck('body', 'user_id');
        // The owner hears of both, the manager who may not see expenses of one; no sum, no name.
        $this->assertSame('খরচ ১টি, নগদ টাকা ১টি। খুলে একবার মিলিয়ে নিন, ঠিক থাকলে "ঠিক আছে" চাপুন।', $said[(string) $this->user->getKey()]);
        $this->assertSame(['নগদ টাকা ১টি। খুলে একবার মিলিয়ে নিন, ঠিক থাকলে "ঠিক আছে" চাপুন।'], $said->except((string) $this->user->getKey())->values()->all());
        $this->assertSame('হিসাবে ২টি জিনিস মিলিয়ে দেখুন', DB::table('notifications')->where('user_id', $this->user->getKey())->value('title'));
        $this->assertDatabaseCount('sms_messages', 0);

        // The same night again, and more found by the button: no second word that day.
        $this->assertSame([0, 0, 0, 0], array_values(Looks::run()));
        $this->clock('2026-12-21 11:00');
        $this->spend('5160', 700, '2026-12-21');
        $this->spend('5160', 700, '2026-12-21');
        $this->assertSame(1, $this->look());
        $this->clock('2026-12-22 02:00');
        $this->assertSame(1, Looks::run()['told']);
        $this->clock('2026-12-23 02:00');
        $this->assertSame([0, 0, 0, 0], array_values(Looks::run()));

        // Switched off: looked at, not told.
        $this->rules(['notice' => 0]);
        $this->spend('5170', 700, '2026-12-23');
        $this->spend('5170', 700, '2026-12-23');
        $this->clock('2026-12-24 02:00');
        $this->assertSame([1, 1, 0, 0], array_values(Looks::run()));
    }

    public function test_one_business_that_fails_does_not_hold_up_the_night(): void
    {
        $this->some();
        $bad = $this->business;
        ['business' => $this->business, 'user' => $this->user] = $this->signInOwner('retail');
        $this->some();
        DB::table('businesses')->where('id', $bad->getKey())->update(['settings' => json_encode(['book_warnings' => ['level' => 'usual']])]);
        $this->app->bind(CashFinder::class, fn () => new class($bad) implements Finder
        {
            public function __construct(private $bad) {}

            public function find($business, array $n, $since): array
            {
                return $business->is($this->bad) ? throw new \RuntimeException('x') : [];
            }
        });
        $this->clock('2026-12-21 02:00');
        $done = Looks::run();
        $this->assertSame([1, 1], [$done['looked'], $done['failed']]);
        // Tried once this night, and again the next.
        $this->assertSame(0, Looks::run()['failed']);
        $this->clock('2026-12-22 02:00');
        $this->assertSame(1, Looks::run()['failed']);
    }

    public function test_the_card_of_the_dashboard(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertDontSee('একই খরচ দুইবার');
        $this->some();
        $this->look();
        $this->get(route('panel.home'))->assertOk()->assertSee('মিলিয়ে দেখুন')->assertSee('একই খরচ দুইবার')->assertSee('মোট ২টি মিলিয়ে দেখার আছে');
        $this->manager(['core.ledger.expense.view']);
        $this->get(route('panel.home'))->assertOk()->assertDontSee('একই খরচ দুইবার')->assertSee('মোট ১টি মিলিয়ে দেখার আছে');
    }

    public function test_every_page_in_both_languages_with_every_kind(): void
    {
        $account = $this->account('5110');
        $v = $this->spend('5110', 100);
        $day = '2026-12-20';
        $facts = ['usual' => 100, 'months' => 6, 'entries' => 5, 'own' => false, 'written' => $day, 'days' => 40, 'window' => 7, 'short' => 3, 'asked' => 5, 'paid' => 3, 'ran' => 11, 'average' => 5, 'others' => 2, 'count' => 12, 'qty' => '3', 'counted' => 5, 'book' => 9, 'times' => 2, 'cost' => 9, 'net' => 5, 'stock' => 7, 'ledger' => 9, 'balance' => -5];

        foreach (Arr::flatten(BookWarning::KINDS) as $i => $kind) {
            DB::table('book_warnings')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->business->getKey(), 'topic' => BookWarning::topicOf($kind), 'kind' => $kind, 'unique_key' => 'x'.$i, 'account_id' => $account, 'voucher_id' => $v->getKey(), 'day' => $day,
                'amount_paisa' => 100, 'facts' => json_encode($facts), 'state' => ['new', 'wrong', 'ok'][$i % 3], 'settled_at' => $i % 3 === 0 ? null : now(), 'found_at' => now(), 'cash_count_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('business_modules')->where('business_id', $this->business->getKey())->whereIn('module', ['M37', 'M38'])->delete();
        foreach (['M37', 'M38'] as $module) {
            DB::table('business_modules')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->business->getKey(), 'module' => $module, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        // What needs the page of a thing is tried in its own test.
        DB::table('book_warnings')->whereIn('kind', ['cash_count', 'vehicle_low'])->delete();
        DB::table('book_warning_mutes')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->business->getKey(), 'kind' => 'expense_high', 'subject_id' => $account, 'until' => '2027-01-01', 'created_at' => now(), 'updated_at' => now()]);

        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach ([$this->list(), $this->list(['show' => 'done']), $this->list(['topic' => 'stock']), route('panel.book_warnings.settings'), route('panel.home')] as $url) {
                $html = $this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\bbook_warnings\.[a-z_]+/', preg_replace('#/panel/book_warnings[^"\s]*|panel\.book_warnings\.\w+#', '', $html), $locale.' '.$url);
                $this->assertStringNotContainsString('চুরি', $html);
                $this->assertDoesNotMatchRegularExpression('/(theft|stole|stolen)/i', strip_tags($html));
                // A value nobody filled in.
                $this->assertDoesNotMatchRegularExpression('/[^\w:]:(name|amount|day|usual|months|entries|window|short|asked|paid|count|qty|store|times|cost|net|stock|ledger|balance|one|two|written|days|list|time)\b/', strip_tags($html), $locale.' '.$url);
            }
        }

        $this->withSession(['locale' => 'en'])->get($this->list(['topic' => 'expense']))->assertSee('Electricity')->assertSee('Please check the amount');
        $keys = fn (string $l) => array_keys(Arr::dot(require app_path('Modules/BookWarnings/lang/'.$l.'/book_warnings.php')));
        $this->assertSame($keys('bn'), $keys('en'));
        $this->assertStringNotContainsString('—', file_get_contents(app_path('Modules/BookWarnings/lang/bn/book_warnings.php')).file_get_contents(app_path('Modules/BookWarnings/lang/en/book_warnings.php')));
    }

    public function test_the_list_asks_the_database_as_often_for_twenty_as_for_two(): void
    {
        $count = function (): int {
            $n = 0;
            DB::listen(function () use (&$n) {
                $n++;
            });
            $this->get($this->list())->assertOk();

            return $n;
        };
        $this->some();
        $this->look();
        $this->get($this->list());
        $few = $count();

        foreach (['5120', '5130', '5150', '5160', '5170', '5180', '5190'] as $code) {
            $this->spend($code, 1500);
            $this->spend($code, 1500);
        }
        $this->look();
        $this->get($this->list());
        $this->assertLessThanOrEqual($few + 2, $count());
    }

    public function test_the_copy_of_a_business_has_them_and_old_ones_go(): void
    {
        $this->some();
        $this->look();
        $this->assertContains('book_warnings', array_column(ExportSets::business($this->business)['sets'], 'key'));

        Warnings::settle($this->warning('expense_twice'), BookWarning::OK, null, false, null);
        $this->clock('2028-01-05 03:00');
        $this->assertSame(1, Warnings::forgetOld());
        $this->assertSame(['cash_below'], $this->kinds());
    }

    public function test_the_two_rights_are_there_for_the_roles_that_need_them(): void
    {
        $roles = Permissions::templates();
        foreach (['core.report.warning.view' => ['manager', 'viewer'], 'core.report.warning.manage' => ['manager']] as $key => $has) {
            $this->assertSame($has, array_values(array_filter(array_keys($roles), fn (string $r) => in_array($key, $roles[$r], true))));
        }
        $this->assertTrue(Access::allows('core.report.warning.manage'));
    }
}
