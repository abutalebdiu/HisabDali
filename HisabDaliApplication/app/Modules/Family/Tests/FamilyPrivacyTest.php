<?php

namespace App\Modules\Family\Tests;

use App\Models\Voucher;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Family\Support\Levels;
use App\Modules\Ledger\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M53.01 The heart of a family's book: nobody reads more than the head
 * allowed. Every page of the panel that can be opened by an address, with and
 * without an id in it, is opened as each of the two lower levels and looked
 * through for sums, words, balances and names that are not theirs. Added by
 * hand (batch 32).
 */
class FamilyPrivacyTest extends TestCase
{
    use FamilySetup;
    use RefreshDatabase;

    /** @var array<string, Voucher> */
    private array $cost = [];

    private string $party;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFamily();

        $this->cost = [
            'common' => $this->familyCost('5130', 1111_11, null, 'যৌথ-বাজার'),
            'unmarked' => $this->homeEntry('expense', '5110', 1222_22, '2026-12-23', '1010', 'কারেন্ট-বিল'),
            'head' => $this->familyCost('5170', 2345_67, $this->head, 'প্রধানের-গোপন'),
            'full' => $this->familyCost('5200', 3444_44, $this->member[Levels::FULL], 'রাশেদার-গোপন', '1020'),
            'shared' => $this->familyCost('5120', 455_55, $this->member[Levels::OWN_SHARED], 'সোহেলের-নিজের'),
            'own' => $this->familyCost('5190', 566_66, $this->member[Levels::OWN], 'মিতালির-নিজের'),
            'child' => $this->familyCost('5190', 677_77, $this->child, 'ঝুমঝুমির-স্কুল'),
            'income' => $this->homeEntry('income', '4030', 78888_88, '2026-12-01', '1020', 'বেতন-গোপন'),
        ];
        $this->cost['pocket'] = FamilyCosts::cost($this->home, FamilyRights::mine(), ['head' => $this->homeAccount('5170'), 'paisa' => 899_99, 'day' => '2026-12-24', 'words' => 'পকেট-গোপন', 'from' => 'pocket', 'pocket_of' => (string) $this->member[Levels::FULL]->id, 'for' => (string) $this->head->id], $this->homeUserId);
        $this->cost['give'] = FamilyCosts::give($this->home, FamilyRights::mine(), ['account' => $this->homeAccount('1010'), 'paisa' => 1755_55, 'day' => '2026-12-24', 'words' => 'দেওয়া-গোপন', 'by' => (string) $this->member[Levels::FULL]->id], $this->homeUserId);
        // Batch 33: money from abroad, a budget of the year and a tick on a common cost.
        $remit = \App\Modules\FamilyRemits\Support\Remits::record($this->home, FamilyRights::mine(), ['day' => '2026-12-02', 'account' => $this->homeAccount('1020'), 'paisa' => 4321_09, 'incentive_paisa' => null, 'member_id' => (string) $this->member[Levels::LOOK]->id, 'party_id' => null, 'words' => 'বিদেশের-গোপন', 'country' => 'দেশ-গোপন'], $this->homeUserId);
        \App\Modules\FamilyRemits\Support\RemitUses::tick($this->home, (string) $this->cost['common']->id, $this->homeUserId);
        $this->cost['abroad'] = $remit->voucher;
        \App\Modules\FamilyYear\Support\YearPlans::save($this->home, null, ['starts_on' => '2026-01-01', 'words' => 'বছরের-গোপন', 'lines' => [['account_id' => $this->homeAccount('5170'), 'member_id' => null, 'paisa' => 8642_00, 'months' => [], 'words' => null]]], $this->homeUserId);
        $this->party = (string) $this->homeParty('গোপন-মহাজন', '+8801711000977')->getKey();
    }

    // ------------------------------------------------------------- every page

    public function test_no_page_tells_the_lowest_level_anything_but_the_own_costs(): void
    {
        $this->crawl(Levels::OWN, ['common', 'unmarked', 'head', 'full', 'shared', 'child', 'income', 'pocket', 'give', 'abroad'], ['বছরের-গোপন', 'দেশ-গোপন', '8,642', '৮,৬৪২', 'ঝুমঝুমি', 'সোহেল', 'গোপন-মহাজন', '01711000977', '1711000977']);
    }

    public function test_no_page_tells_the_common_level_what_is_not_common_or_own(): void
    {
        $this->crawl(Levels::OWN_SHARED, ['head', 'full', 'own', 'child', 'income', 'pocket', 'give', 'abroad'], ['বছরের-গোপন', 'দেশ-গোপন', '8,642', '৮,৬৪২', 'ঝুমঝুমি', 'মিতালি', 'গোপন-মহাজন', '01711000977', '1711000977']);
    }

    public function test_the_two_upper_levels_open_the_books(): void
    {
        foreach ([null, Levels::FULL, Levels::LOOK] as $level) {
            $this->as($level);

            foreach (['panel.home', 'panel.expenses.index', 'panel.incomes.index', 'panel.vouchers.index', 'panel.budgets.index', 'panel.reports.index', 'panel.family_members.index', 'panel.home_money.index', 'panel.home_accounts.index', 'panel.home_savings.index', 'panel.home_lending.index', 'panel.home_reports.index'] as $page) {
                Route::has($page) && $this->get(route($page))->assertOk();
            }
            $level === null || ! Route::has('panel.home_tax.index') || $this->get(route('panel.home_tax.index'))->assertForbidden();
            $this->get(route('panel.vouchers.show', $this->cost['head']))->assertOk()->assertSee('প্রধানের-গোপন');
            $this->get(route('panel.family_costs.index'))->assertOk()->assertSee('ঝুমঝুমির-স্কুল')->assertSee('রাশেদার-গোপন')->assertSee('রাশেদা নিজের পকেট থেকে দিয়েছেন');
        }
    }

    public function test_who_only_looks_cannot_write_anywhere(): void
    {
        $this->as(Levels::LOOK);
        $before = Voucher::query()->withoutGlobalScope('business')->count();

        $this->get(route('panel.family_costs.index'))->assertOk()->assertDontSee(route('panel.family_costs.create'));
        foreach (['panel.family_costs.create', 'panel.family_costs.give', 'panel.family_costs.marks', 'panel.family_costs.shares', 'panel.expenses.create', 'panel.incomes.create', 'panel.family_members.create'] as $page) {
            $this->get(route($page))->assertForbidden();
        }
        $this->post(route('panel.family_costs.store'), $this->costForm())->assertForbidden();
        $this->post(route('panel.expenses.store'), [])->assertForbidden();
        $this->post(route('panel.family_costs.undo', $this->cost['head']), ['why' => 'wrong'])->assertForbidden();
        $this->post(route('panel.family_members.level', $this->member[Levels::LOOK]), ['level' => Levels::FULL])->assertForbidden();
        $this->assertSame($before, Voucher::query()->withoutGlobalScope('business')->count());

        // Not one key of this level writes something.
        foreach (Levels::keys(Levels::LOOK) as $key) {
            $this->assertMatchesRegularExpression('/\.(view|export)$/', $key);
        }
    }

    /** Every way of writing in the panel is tried: a member of a lower level gets no further than the costs of the family. */
    public function test_lower_levels_can_send_nothing_to_other_pages(): void
    {
        foreach ([Levels::OWN, Levels::OWN_SHARED] as $level) {
            $this->as($level);
            $passed = [];

            foreach (Route::getRoutes() as $route) {
                $method = array_values(array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']))[0] ?? null;

                if ($method === null || ! str_starts_with($route->uri(), 'panel/') || str_starts_with((string) $route->getName(), 'panel.family_costs.')) {
                    continue;
                }

                $this->freshAccess();
                $answer = $this->json($method, url(preg_replace('/\{[^}]+\}/', (string) $this->cost['head']->id, $route->uri())));
                // A module that is off sends the reader to the front page.
                in_array($answer->status(), [403, 404, 405, 429], true) || ($answer->status() === 302 && $answer->headers->get('Location') === route('panel.home')) || $passed[$answer->status().' '.mb_substr(strip_tags((string) $answer->getContent()), 0, 120)." {$route->getName()}"] = (string) $route->getName();
            }

            $this->assertSame([], array_keys(array_diff($passed, self::OPEN_WRITES)), 'Pages that let a member of a family send something. Look at what they do for somebody who may see only a part, then add them to OPEN_WRITES.');
        }
        $this->assertSame(2345_67, (int) $this->cost['head']->refresh()->total_paisa);
        $this->assertTrue($this->cost['head']->isPosted());
    }

    /** Ways of writing that everybody who may open the panel has: which business is open, help, feedback, the own notices. */
    private const OPEN_WRITES = ['panel.switch', 'panel.feedback.store', 'panel.api_help.feedback_store', 'panel.help.vote', 'panel.notifications.preferences_update', 'panel.notifications.read_all',
        'panel.api_notifications.read_all', 'panel.api_notifications.preferences_update', 'panel.api_notifications.push_token',
        // Look at the form first and ask for the right afterwards: test_forms_that_ask_for_the_right_late.
        'panel.data_exports.store', 'panel.schedules.store', 'panel.api_sync_push'];

    public function test_forms_that_ask_for_the_right_late(): void
    {
        foreach ([Levels::OWN, Levels::OWN_SHARED] as $level) {
            $this->as($level);
            $before = Voucher::query()->withoutGlobalScope('business')->count();
            $this->post(route('panel.data_exports.store'), ['format' => 'xlsx', 'language' => 'bn', 'verification_token' => '123456'])->assertForbidden();
            $this->post(route('panel.schedules.store'), ['schedule_type' => 'reminder', 'title' => 'বিল দিন', 'freq' => 'once', 'starts_on' => '2026-12-28'])->assertForbidden();

            foreach ([['entity' => 'expense', 'op' => 'create', 'data' => ['voucher_date' => '2026-12-24', 'lines' => [['account_id' => $this->homeAccount('5130'), 'amount_paisa' => 100]], 'payments' => [['account_id' => $this->homeAccount('1020'), 'amount_paisa' => 100]]]],
                ['entity' => 'party', 'op' => 'create', 'data' => ['name' => 'নতুন মানুষ', 'roles' => ['customer']]],
                ['entity' => 'expense', 'op' => 'reverse', 'id' => (string) $this->cost['head']->id, 'data' => ['reason' => 'ভুল লেখা হয়েছিল তাই']]] as $change) {
                $said = $this->postJson(route('panel.api_sync_push'), ['device_uuid' => 'test-device', 'changes' => [$change + ['client_uuid' => (string) \Illuminate\Support\Str::uuid7(), 'client_time' => now()->toIso8601String()]]]);
                $this->assertStringNotContainsString('"applied"', (string) $said->getContent());
            }

            $this->assertSame($before, Voucher::query()->withoutGlobalScope('business')->count());
            $this->assertSame(1, DB::table('parties')->where('business_id', $this->home->id)->count());
            $this->assertTrue($this->cost['head']->refresh()->isPosted());
        }
    }

    // ------------------------------------------------------------- the phone

    public function test_the_phone_gets_nothing_of_the_books(): void
    {
        $user = $this->as(Levels::LOOK);
        $this->homeClock('2026-12-24 11:30');
        $this->assertCount(5, \App\Modules\Sync\Support\SyncScope::rows($this->home, $user, 'member', null, 500)['rows']);

        foreach ([Levels::OWN, Levels::OWN_SHARED] as $level) {
            $user = $this->as($level);
            $this->homeClock('2026-12-24 11:30');

            foreach (\App\Modules\Sync\Support\SyncEntities::keys() as $entity) {
                $page = \App\Modules\Sync\Support\SyncScope::rows($this->home, $user, $entity, null, 500);
                $json = json_encode($page['rows'], JSON_UNESCAPED_UNICODE);

                foreach ([...$this->secrets(['common', 'unmarked', 'head', 'full', 'child', 'income', 'pocket', 'give']), 'ঝুমঝুমি', 'রাশেদা', 'আব্বাস', 'গোপন-মহাজন', '1711000977', '1711000801'] as $secret) {
                    $this->assertStringNotContainsString($secret, (string) $json, "{$entity} for {$level}");
                }
                if (in_array($entity, ['voucher', 'journal_entry', 'ledger_entry', 'account', 'party', 'schedule', 'budget'], true) || str_starts_with($entity, 'family')) {
                    $this->assertSame([], $page['rows'], "{$entity} for {$level}");
                }
            }
        }
    }

    /** Notices: whatever this family is told by the app goes to who sees the books, never to the lower levels. */
    public function test_no_notice_about_the_books_reaches_the_lower_levels(): void
    {
        $lower = [(string) $this->member[Levels::OWN]->membership->user_id, (string) $this->member[Levels::OWN_SHARED]->membership->user_id];
        $asked = 0;

        foreach (array_keys((array) config('hisabdali.notifications.types')) as $type) {
            // Batch 33 (M53.05): "the summary of last month is ready" is meant for every member; it names no sum and nobody.
            if ($type === 'family.summary') {
                continue;
            }
            $entry = \App\Modules\Notifications\Support\NotifySettings::type($type) ?? null;

            if ($entry !== null && ($entry['permission'] ?? null) !== null) {
                $asked++;
                $this->assertSame([], array_intersect($lower, array_map('strval', array_keys(\App\Modules\Notifications\Support\Audience::resolve($this->home, null, $entry)))), $type);
            }
        }
        $this->assertGreaterThan(10, $asked);

        // One for real: a limit of a budget is passed by a cost of the daughter.
        \App\Modules\Budgets\Support\Budgets::save($this->home, '2026-12', null, ['whole' => 1000_00], null, $this->homeUserId);
        $this->as(Levels::OWN);
        $this->post(route('panel.family_costs.store'), $this->costForm(['sum' => '9000', 'family_for' => $this->member[Levels::OWN]->id]))->assertSessionHasNoErrors();
        \App\Modules\Budgets\Support\Alerts::run();
        $told = DB::table('notifications')->where('business_id', $this->home->id)->pluck('user_id')->map(fn ($id) => (string) $id)->all();
        $this->assertContains($this->homeUserId, $told);
        $this->assertSame([], array_intersect($lower, $told));
    }

    // ------------------------------------------------------------- the costs page itself

    public function test_each_level_reads_its_part_of_the_month(): void
    {
        $this->as(Levels::OWN);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee('মিতালির-নিজের')->assertSee(Money::show(566_66))->assertSee('আমার খরচ')->assertDontSee('যৌথ খরচ');
        $this->get(route('panel.family_costs.index', ['for' => 'common']))->assertOk()->assertDontSee('যৌথ-বাজার')->assertSee('মিতালির-নিজের');
        $this->get(route('panel.family_costs.index', ['for' => $this->head->id]))->assertOk()->assertDontSee('প্রধানের-গোপন');

        $this->as(Levels::OWN_SHARED);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee('যৌথ-বাজার')->assertSee('কারেন্ট-বিল')->assertSee('সোহেলের-নিজের')->assertSee(Money::show(1111_11 + 1222_22 + 455_55));
        $this->get(route('panel.family_costs.index', ['for' => $this->child->id]))->assertOk()->assertDontSee('ঝুমঝুমির-স্কুল');
    }

    public function test_the_page_of_somebody_elses_cost_is_not_there(): void
    {
        foreach ([Levels::OWN => ['common', 'unmarked', 'head', 'full', 'shared', 'child', 'pocket', 'give', 'income'], Levels::OWN_SHARED => ['head', 'full', 'own', 'child', 'pocket', 'give', 'income']] as $level => $hidden) {
            $this->as($level);

            foreach ($hidden as $key) {
                $this->get(route('panel.family_costs.edit', $this->cost[$key]))->assertNotFound();
                $this->post(route('panel.family_costs.undo', $this->cost[$key]), ['why' => 'wrong'])->assertNotFound();
                $this->put(route('panel.family_costs.update', $this->cost[$key]), $this->costForm())->assertNotFound();
                $this->get(route('panel.vouchers.show', $this->cost[$key]))->assertForbidden();
                $this->assertTrue($this->cost[$key]->refresh()->isPosted());
            }
        }
    }

    public function test_reports_and_files_hold_only_the_readers_part(): void
    {
        $this->as(Levels::OWN);
        $paper = $this->get(route('panel.family_costs.print'))->assertOk()->assertSee('মিতালির-নিজের');
        $sheet = $this->text($this->get(route('panel.family_costs.export'))->assertOk());
        $this->assertStringContainsString('566.66', $sheet);

        foreach ($this->secrets(['common', 'unmarked', 'head', 'full', 'shared', 'child', 'income', 'pocket', 'give']) as $secret) {
            $paper->assertDontSee($secret);
            $this->assertStringNotContainsString($secret, $sheet);
        }

        $this->as(Levels::OWN_SHARED);
        $sheet = $this->text($this->get(route('panel.family_costs.export', ['for' => $this->head->id]))->assertOk());
        $this->assertStringContainsString('1111.11', $sheet);
        $this->assertStringNotContainsString('2345.67', $sheet);
    }

    public function test_savings_tax_and_lost_loans_stay_out_of_the_common_costs_until_marked(): void
    {
        \App\Modules\Ledger\Support\SystemAccounts::ensure($this->home, '5974');
        $entry = \App\Modules\Ledger\Support\Posting::post($this->home, '2026-12-24', ['5974' => ['debit' => 6543_21], '1010' => ['credit' => 6543_21]], $this->child);
        $this->assertNotNull($entry);

        $this->as(Levels::OWN_SHARED);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertDontSee(Money::show(6543_21))->assertSee(Money::show(1111_11 + 1222_22 + 455_55));
        $this->as(null);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee(Money::show(6543_21));
    }

    public function test_who_can_see_my_costs(): void
    {
        $this->as(Levels::OWN);
        $this->get(route('panel.family_members.rights'))->assertOk()->assertSee('রাশেদা')->assertSee('আব্বাস')->assertDontSee('সোহেল')->assertDontSee('ঝুমঝুমি');
        $this->get(route('panel.family_members.index'))->assertForbidden();
        $this->get(route('panel.family_members.show', $this->head))->assertForbidden();
    }

    /** What stands in the tables, the change log and the notices says no word, name of a bank or sum in plain letters. */
    public function test_words_and_sums_are_not_in_the_log_or_the_notices(): void
    {
        foreach (['audit_logs', 'notifications', 'family_marks'] as $table) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                continue;
            }
            $all = (string) json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);

            foreach (['গোপন', 'নিজের-', 'যৌথ-বাজার'] as $secret) {
                $this->assertStringNotContainsString($secret, $all, $table);
            }
            foreach (['pocket', 'give'] as $key) {
                $this->assertStringNotContainsString((string) $this->cost[$key]->total_paisa, $all, $table);
            }
        }
        $this->assertStringNotContainsString('গোপন', (string) json_encode(DB::table('vouchers')->get(['notes']), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('গোপন', (string) json_encode(DB::table('ledger_entries')->get(['description']), JSON_UNESCAPED_UNICODE));
    }

    /** What a member of a lower level can open at all: the costs of the family, help, the own notices, places, and pages that list only what the person's own rights open. */
    private const OPEN_PAGES = ['panel.api_menu', 'panel.family_costs.index', 'panel.family_costs.print', 'panel.family_costs.export', 'panel.family_costs.create', 'panel.family_costs.give', 'panel.family_members.rights',
        // Batch 33 (M53.05): the summary of a month holds only the reader's part (FamilySummary\Tests).
        'panel.family_summary.index', 'panel.family_summary.print', 'panel.family_summary.export',
        'panel.api_forms.index', 'panel.help.index', 'panel.feedback.index', 'panel.feedback.create', 'panel.api_help.bundle', 'panel.api_help.feedback', 'panel.locations.api_search', 'panel.notifications.index', 'panel.notifications.preferences',
        'panel.api_notifications.index', 'panel.api_notifications.preferences', 'panel.tasks.index', 'panel.profit_loss.combined', 'panel.reports.index', 'panel.api_sync_pull', 'panel.api_sync_status'];

    // ------------------------------------------------------------- inside

    /** @param list<string> $hidden costs the level may not read @param list<string> $names */
    private function crawl(string $level, array $hidden, array $names): void
    {
        $secrets = [...$this->secrets($hidden), ...$names];

        // What is in the cash, the bank and all of it together.
        foreach ([$this->homeBooks('1010'), $this->homeBooks('1020'), $this->homeBooks('1010') + $this->homeBooks('1020')] as $paisa) {
            array_push($secrets, ...self::ways($paisa));
        }

        $this->as($level);
        $leaks = [];
        $opened = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! \Illuminate\Support\Str::startsWith($route->uri(), ['panel', 'api', 'account'])) {
                continue;
            }

            foreach ($this->addresses($route) as $address) {
                $this->freshAccess();
                $response = $this->get($address);

                if ($response->status() !== 200) {
                    $this->assertNotSame(500, $response->status(), $address);

                    continue;
                }

                $opened[(string) $route->getName()] = true;
                $text = $this->text($response);

                foreach ($secrets as $secret) {
                    if (str_contains($text, $secret)) {
                        $leaks[] = "{$route->getName()} ({$address}): {$secret}";
                    }
                }
            }
        }

        $this->assertSame([], $leaks, "Pages that tell {$level} too much:\n".implode("\n", $leaks));
        $this->assertArrayHasKey('panel.family_costs.index', $opened);
        // New pages that open for such a member are looked at first and then added here.
        $this->assertSame([], array_values(array_filter(array_diff(array_keys($opened), self::OPEN_PAGES), fn (string $name) => str_starts_with($name, 'panel.'))), 'Pages without a permission of their own');
    }

    /** The addresses of a route: as it is, or with the ids of things of this family. @return list<string> */
    private function addresses(OneRoute $route): array
    {
        $names = $route->parameterNames();

        if ($names === []) {
            return array_map(fn (string $q) => url($route->uri()).$q, ['', ...(str_contains($route->uri(), 'search') ? ['?q='.urlencode('গোপন'), '?q=2345'] : [])]);
        }
        if (count($names) > 1) {
            return [];
        }

        $entry = (string) DB::table('ledger_entries')->where('voucher_id', $this->cost['head']->id)->value('id');
        $ids = match (true) {
            in_array($names[0], ['voucher', 'expense', 'sale', 'purchase', 'collection', 'income'], true) => [(string) $this->cost['head']->id, (string) $this->cost['income']->id],
            str_contains(strtolower($names[0]), 'party') || in_array($names[0], ['customer', 'supplier'], true) => [$this->party],
            str_contains(strtolower($names[0]), 'account') => [$this->homeAccount('1010'), $this->homeAccount('5170')],
            $names[0] === 'entry' => [$entry],
            $names[0] === 'familyMember' => [(string) $this->child->id],
            $names[0] === 'membership' => [(string) $this->member[Levels::FULL]->membership_id],
            default => [(string) $this->cost['head']->id],
        };

        return array_map(fn (string $id) => url(preg_replace('/\{[^}]+\}/', $id, $route->uri())), $ids);
    }

    /** @param list<string> $keys @return list<string> */
    private function secrets(array $keys): array
    {
        $out = [];

        foreach ($keys as $key) {
            array_push($out, ...self::ways((int) $this->cost[$key]->total_paisa));
            $out[] = (string) $this->cost[$key]->notes;
        }

        return $out;
    }

    /** A sum as pages, files and the phone may write it. @return list<string> */
    private static function ways(int $paisa): array
    {
        $shown = str_replace('৳', '', Money::show($paisa));

        return array_values(array_unique([$shown, strtr($shown, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9))), number_format($paisa / 100, 2, '.', ''), (string) $paisa]));
    }

    private function text(TestResponse $response): string
    {
        $body = $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse || $response->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? $response->streamedContent() : (string) $response->getContent();

        if (! str_starts_with($body, 'PK')) {
            return $body;
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'fam');
        file_put_contents($path, $body);
        $zip = new \ZipArchive;
        $zip->open($path);
        $text = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $text .= $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($path);

        return $text;
    }
}
