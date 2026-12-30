<?php

namespace App\Modules\LaunchReview\Tests;

use App\Models\AdminMfa;
use App\Models\Setting;
use App\Models\User;
use App\Modules\LaunchReview\Models\LaunchFinding;
use App\Modules\LaunchReview\Models\LaunchReview;
use App\Modules\LaunchReview\Support\LaunchChecks;
use App\Modules\LaunchReview\Support\LaunchException;
use App\Modules\LaunchReview\Support\LaunchFindings;
use App\Modules\LaunchReview\Support\LaunchReviews;
use App\Modules\LaunchReview\Support\ShopDoor;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\SystemHealth\Models\BackupRun;
use App\Modules\SystemHealth\Models\RestoreTest;
use App\Modules\SystemHealth\Support\Heartbeat;
use App\Support\Auth\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** M26.05 The security review before launch: what the server sees, points, findings, two signatures, and the shop's door. Added by hand (batch 18). */
class LaunchReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        config(['hisabdali.payment_security.scan' => []]);
        $this->other = $this->lock($this->signInAdmin());
        $this->admin = $this->lock($this->signInAdmin());
    }

    protected function tearDown(): void
    {
        LaunchChecks::fake([]);
        $this->app['env'] = 'testing';
        parent::tearDown();
    }

    private function lock(User $user): User
    {
        (new AdminMfa)->forceFill(['user_id' => $user->getKey(), 'secret' => Totp::newSecret(), 'confirmed_at' => now(), 'recovery_codes' => []])->save();
        // Not the password of the factory, which stands in the project's files.
        $user->forceFill(['password' => 'Nobody-knows-'.$user->mobile])->save();

        return $user;
    }

    private function as(User $user): static
    {
        $this->actingAs($user, 'admin');
        $this->freshAccess();

        return $this;
    }

    private function code(?User $user = null): string
    {
        $row = AdminMfa::query()->findOrFail(($user ?? $this->admin)->id);
        $row->forceFill(['last_used_step' => null])->save();

        return Totp::code($row->secret, Totp::step());
    }

    /** A server on which everything is right. */
    private function real(): void
    {
        LaunchChecks::fake(['stand_ins' => [], 'sample_pages' => []]);
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'app.url' => 'https://hisabdali.com', 'session.secure' => true, 'session.encrypt' => true, 'hisabdali.online_payments.test_gateway' => false, 'app.key' => 'base64:'.base64_encode(hash('sha256', 'x', true)),
            // Batch 49: here the hosting makes the backups; this server's own one and its second place are looked at in SystemHealth\Tests\ServerBackupTest.
            'hisabdali.system_health.backup.on' => false,
            'hisabdali.storefront.sample_products' => false, 'filesystems.default' => 'local', 'logging.channels.stack.channels' => ['single'], 'logging.channels.single.level' => 'warning']);

        foreach (['terms', 'privacy', 'refund'] as $type) {
            (new PolicyDocument)->forceFill(['doc_type' => $type, 'version' => '1.0', 'title_bn' => 'ক', 'title_en' => 'A', 'body_bn' => 'ক', 'body_en' => 'A', 'status' => PolicyDocument::PUBLISHED, 'published_at' => now(), 'lawyer_name' => 'আইনজীবী', 'lawyer_on' => now()->toDateString()])->save();
        }

        // Batch 49 (M26.06): a super admin has switched the deleting of old data on.
        \App\Models\Setting::query()->updateOrCreate(['key' => \App\Modules\DataRetention\Support\RetentionMode::KEY], ['value' => ['mode' => 'real']]);
        $this->beats();
    }

    private function beats(): void
    {
        Heartbeat::beat('scheduler');
        (new BackupRun)->forceFill(['kind' => 'base', 'status' => 'ok', 'backup_label' => 'b-'.uniqid(), 'source' => 'hosting', 'started_at' => now()->subHour(), 'finished_at' => now()->subHour()])->save();
        (new RestoreTest)->forceFill(['kind' => 'monthly_auto', 'environment' => 'isolated', 'backup_label' => 'b-1', 'restore_point' => now()->subHour(), 'status' => 'passed', 'started_at' => now()->subHour(), 'finished_at' => now()->subMinutes(30)])->save();
    }

    private function tickAll(): void
    {
        foreach (LaunchChecks::points() as $point) {
            LaunchReviews::point($point, true, 'দেখা হয়েছে, ঠিক আছে', (string) $this->admin->id);
        }
    }

    private function pass(): LaunchReview
    {
        LaunchReviews::start((string) $this->admin->id);
        $this->tickAll();
        LaunchReviews::sign((string) $this->admin->id);

        return LaunchReviews::sign((string) $this->other->id);
    }

    /** @return list<string> keys of the checks that are not right */
    private function red(): array
    {
        return array_column(array_filter(LaunchChecks::all(), fn (array $c) => ! $c['ok']), 'key');
    }

    /** @param array<string, mixed> $over */
    private function finding(array $over = []): LaunchFinding
    {
        return LaunchFindings::write($over + ['area' => 'access', 'severity' => 'high', 'title' => 'অন্যের অর্ডার খোলে', 'detail' => 'ঠিকানা বদলে অন্যের অর্ডার দেখা গেছে', 'owner_id' => (string) $this->admin->id, 'due_on' => null], (string) $this->admin->id);
    }

    private function why(callable $do): ?string
    {
        try {
            $do();
        } catch (LaunchException $e) {
            $this->assertStringNotContainsString('launch_review.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    public function test_a_server_where_everything_is_right_has_nothing_red(): void
    {
        $this->real();
        $this->assertSame([], $this->red());
    }

    public function test_the_doors_of_this_app_are_all_guarded_and_a_bad_one_is_seen(): void
    {
        // What the code itself decides must be right on every computer.
        $this->assertSame([], array_values(array_map(fn (array $c) => [$c["key"], $c["values"]], array_filter(LaunchChecks::all(), fn (array $c) => ! $c["ok"] && in_array($c["key"], ["csrf", "brakes", "admin_doors", "account_doors", "headers", "private_disk", "encrypted"], true)))));

        Route::post('open-form', fn () => 'ok')->middleware('web')->name('bad.form');
        Route::get('admin/open', fn () => 'ok')->middleware(['web', 'admin.access'])->name('admin.open');
        Route::get('account/open', fn () => 'ok')->middleware('web')->name('account.open');
        Route::getRoutes()->refreshNameLookups();
        config(['filesystems.disks.local.serve' => true]);
        DB::table('admin_mfa')->where('user_id', $this->other->id)->update(['secret' => 'PLAINSECRET']);
        $bad = collect(LaunchChecks::all())->where('ok', false)->keyBy('key');
        $this->assertSame(['bad.form'], $bad['brakes']['values']['list']);
        $this->assertSame(['admin.open'], $bad['admin_doors']['values']['list']);
        $this->assertSame(['account.open'], $bad['account_doors']['values']['list']);
        $this->assertSame(['local'], $bad['private_disk']['values']['list']);
        $this->assertSame(['admin_mfa.secret'], $bad['encrypted']['values']['list']);
    }

    public function test_sample_passwords_missing_two_step_and_what_only_looks_real(): void
    {
        $this->admin->forceFill(['password' => 'hisab1234'])->save();
        $bare = $this->signInAdmin(['content']);
        $bad = collect(LaunchChecks::all())->where('ok', false)->keyBy('key');
        $this->assertContains($this->admin->name, $bad['known_passwords']['values']['list']);
        $this->assertSame([$bare->name], $bad['two_step']['values']['list']);
        $this->assertSame('critical', $bad['stand_ins']['severity']);
        $this->assertArrayHasKey('sample_pages', $bad);
        $this->assertArrayHasKey('samples', $bad);

        // Every check has its words in both languages.
        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach (LaunchChecks::all() as $check) {
                foreach (['title', 'bad', 'fix'] as $part) {
                    $this->assertDoesNotMatchRegularExpression('/(launch_review|payment_security)\.|:list|:count|:need/', LaunchChecks::words($check, $part), $check['key'].' '.$part);
                }
            }
        }
    }

    public function test_passed_only_with_all_points_no_grave_finding_and_two_admins(): void
    {
        $this->real();
        $me = (string) $this->admin->id;
        $this->assertSame('none', $this->why(fn () => LaunchReviews::sign($me)));
        LaunchReviews::start($me);
        $this->assertSame('running', $this->why(fn () => LaunchReviews::start($me)));
        $this->assertSame('not_ready', $this->why(fn () => LaunchReviews::sign($me)));
        $this->tickAll();
        $finding = $this->finding();
        $this->assertSame([['grave', 1]], LaunchReviews::missing(LaunchReviews::running()));
        LaunchFindings::fixed($finding, 'নিজের অর্ডার ছাড়া ৪০৪ দেয়', $me);
        // Put right, but nobody else has looked.
        $this->assertSame('not_ready', $this->why(fn () => LaunchReviews::sign($me)));
        $this->assertSame('own', $this->why(fn () => LaunchFindings::confirm($finding, 'আমি নিজেই দেখেছি', $me)));
        LaunchFindings::confirm($finding, 'অন্য ফোনে দেখেছি, খোলে না', (string) $this->other->id);

        LaunchReviews::sign($me);
        $this->assertSame('same', $this->why(fn () => LaunchReviews::sign($me)));
        $this->assertFalse(LaunchReviews::passes());
        $this->assertSame(1, Notification::query()->where('user_id', $this->other->id)->where('type', 'launch.for_admin')->where('channel', 'in_app')->count());
        // A point changed after the first signature: it has to be signed again.
        LaunchReviews::point('server', false, 'ডাটাবেসের পোর্ট খোলা', $me);
        $this->assertNull(LaunchReviews::running()->sign1_at);
        LaunchReviews::point('server', true, 'এখন পোর্ট বন্ধ আছে', $me);
        LaunchReviews::sign($me);
        LaunchReviews::sign((string) $this->other->id);
        $this->assertTrue(LaunchReviews::passes());
        $this->assertSame('passed', $this->why(fn () => LaunchReviews::point('server', true, 'আবার লিখছি এখানে', $me)));

        $this->travel(181)->days();
        $this->assertFalse(LaunchReviews::passes());
    }

    public function test_an_old_look_of_the_server_is_not_signed(): void
    {
        $this->real();
        LaunchReviews::start((string) $this->admin->id);
        $this->tickAll();
        $this->travel(25)->hours();
        $this->assertSame([['check', 1]], LaunchReviews::missing(LaunchReviews::running()));
    }

    public function test_critical_and_high_are_never_accepted_not_even_by_the_table(): void
    {
        $me = (string) $this->admin->id;
        $high = $this->finding();
        $this->assertSame('grave', $this->why(fn () => LaunchFindings::accept($high, 'এভাবেই থাকুক আপাতত', $me)));
        $low = $this->finding(['severity' => 'low']);
        $this->assertSame(['LF-00001', 'LF-00002'], [$high->number, $low->number]);
        $this->assertSame(now('Asia/Dhaka')->addDays(7)->toDateString(), $high->due_on->toDateString());
        $this->assertSame('accepted', LaunchFindings::accept($low, 'ক্ষতি খুব কম, পরে দেখব', $me)->state);
        // Worse than thought: open again. Down is refused.
        $change = fn (string $severity) => LaunchFindings::change($low->refresh(), ['severity' => $severity, 'owner_id' => $me, 'due_on' => '2027-05-01']);
        $this->assertSame(['critical', 'open'], [$change('critical')->severity, $low->refresh()->state]);
        $this->assertSame('lower', $this->why(fn () => $change('low')));

        $this->expectException(QueryException::class);
        DB::table('launch_findings')->where('id', $high->id)->update(['state' => 'accepted', 'closed_at' => now()]);
    }

    public function test_findings_of_the_server_open_and_close_by_themselves(): void
    {
        $this->real();
        config(['app.debug' => true]);
        LaunchReviews::start((string) $this->admin->id);
        $finding = LaunchFinding::query()->where('check_key', 'debug')->sole();
        $this->assertSame(['server', 'critical', 'open'], [$finding->source, $finding->severity, $finding->state]);
        $this->assertSame('server', $this->why(fn () => LaunchFindings::fixed($finding, 'বন্ধ করা হয়েছে এখন', (string) $this->admin->id)));
        LaunchReviews::check((string) $this->admin->id);
        $this->assertSame(1, LaunchFinding::query()->where('check_key', 'debug')->count());
        config(['app.debug' => false]);
        LaunchReviews::check((string) $this->admin->id);
        $this->assertSame('fixed', $finding->refresh()->state);
        // The same again later is a new one.
        config(['app.debug' => true]);
        LaunchReviews::check((string) $this->admin->id);
        $this->assertSame(2, LaunchFinding::query()->where('check_key', 'debug')->count());
    }

    public function test_after_passing_a_high_finding_holds_it_and_a_critical_one_ends_it(): void
    {
        $this->real();
        $review = $this->pass();
        $high = $this->finding();
        $this->assertSame([false, null], [LaunchReviews::passes(), $review->refresh()->ended_at]);
        LaunchFindings::fixed($high, 'ঠিক করে দেওয়া হয়েছে', (string) $this->admin->id);
        LaunchFindings::confirm($high, 'দেখেছি এখন ঠিক আছে', (string) $this->other->id);
        $this->assertTrue(LaunchReviews::passes());

        // The daily look finds it by itself, and the admins hear.
        config(['app.debug' => true]);
        $this->beats();
        LaunchReviews::daily();
        $this->assertSame(['finding', false], [$review->refresh()->ended_why, LaunchReviews::passes()]);
        $this->assertGreaterThanOrEqual(1, Notification::query()->where('user_id', $this->admin->id)->where('type', 'launch.for_admin')->where('body', 'like', '%মারাত্মক%')->count());
        $this->app['env'] = 'testing';
        $this->assertSame(0, LaunchReviews::daily());
    }

    public function test_the_shop_is_opened_to_everybody_only_when_the_review_counts(): void
    {
        $this->real();
        // Forms are sent without a token here, which only a test may do.
        $this->app['env'] = 'testing';
        $shop = fn (string $state, ?string $code = null) => $this->as($this->admin)->post(route('admin.launch_review.shop'), ['state' => $state, 'reason' => 'উদ্বোধনের দিন', 'code' => $code ?? $this->code()]);

        // As before: it works, but search engines stay away.
        $this->get(route('shop.index'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $shop('open')->assertSessionHasErrors('review');
        $this->assertSame(ShopDoor::TRIAL, ShopDoor::state());
        $shop('closed', '000000')->assertSessionHasErrors('code');
        $shop('closed')->assertSessionHasNoErrors();
        $this->assertSame(ShopDoor::CLOSED, ShopDoor::state());

        $this->app['env'] = 'production';
        $this->pass();
        $this->app['env'] = 'testing';
        $shop('open')->assertSessionHasNoErrors();
        $this->assertSame(ShopDoor::OPEN, ShopDoor::state());
        $this->get(route('shop.index'))->assertOk()->assertHeaderMissing('X-Robots-Tag');
        // It does not close by itself; the page says so.
        $this->finding(['severity' => 'critical']);
        $this->get(route('shop.index'))->assertOk();
        $this->get(route('admin.launch_review.index'))->assertOk()->assertSee(__('launch_review.shop.held'));
    }

    public function test_a_closed_shop_shows_visitors_nothing_but_lets_orders_be_followed(): void
    {
        Setting::query()->updateOrCreate(['key' => ShopDoor::KEY], ['value' => ['state' => 'closed', 'at' => now()->toIso8601String(), 'by' => null]]);
        $this->app['auth']->guard('admin')->logout();
        $this->app['auth']->shouldUse('web');

        foreach (['shop.index', 'shop.products', 'shop.cart', 'shop.checkout', 'search'] as $route) {
            $this->get(route($route))->assertStatus(503)->assertSee(__('launch_review.closed.title'))->assertHeader('X-Robots-Tag', 'noindex');
        }

        $this->post(route('shop.cart.add'), ['slug' => 'x', 'qty' => '1'])->assertStatus(503);
        $this->get(route('shop.order_status'))->assertOk();
        $this->get(route('home'))->assertOk();
        $this->actingAs(User::factory()->create(), 'web')->get(route('shop.index'))->assertStatus(503);
        // Who works in a business sees it, and so do the admins.
        $this->signInOwner();
        $this->get(route('shop.index'))->assertOk();
        auth('web')->logout();
        $this->as($this->admin)->get(route('shop.index'))->assertOk();
    }

    public function test_every_page_carries_the_security_headers(): void
    {
        foreach ([route('home'), route('login'), route('shop.index')] as $url) {
            $this->get($url)->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        // A stricter word of a page stays.
        $this->get(route('admin.launch_review.index'))->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_the_pages_in_both_languages_and_the_forms(): void
    {
        $this->post(route('admin.launch_review.start'))->assertSessionHasNoErrors()->assertRedirect();
        $review = LaunchReviews::running();
        $this->post(route('admin.launch_review.point'), ['point' => 'server', 'ok' => '1', 'note' => 'ছোট'])->assertSessionHasErrors('note');
        $this->post(route('admin.launch_review.point'), ['point' => 'server', 'ok' => '0', 'note' => 'ফায়ারওয়াল এখনো বসেনি'])->assertSessionHasNoErrors();
        $this->post(route('admin.launch_review.sign'), ['agree' => '1', 'code' => $this->code()])->assertSessionHasErrors('review');
        $this->post(route('admin.launch_review.findings.store'), ['area' => 'talk', 'severity' => 'medium', 'title' => 'নাম পরীক্ষা <b>', 'detail' => 'বিস্তারিত লেখা এখানে আছে', 'owner_id' => (string) $this->other->id])->assertSessionHasNoErrors();
        $finding = LaunchFinding::query()->where('source', 'person')->sole();
        $server = LaunchFinding::query()->where('source', 'server')->first();
        $this->put(route('admin.launch_review.findings.update', $server), ['severity' => $server->severity, 'owner_id' => (string) $this->admin->id, 'due_on' => '2027-01-20'])->assertSessionHasNoErrors();
        $this->assertSame((string) $this->admin->id, (string) $server->refresh()->owner_id);

        foreach (['bn', 'en'] as $locale) {
            foreach ([route('admin.launch_review.index'), route('admin.launch_review.show', $review), route('admin.launch_review.settings'), route('admin.launch_review.findings.index', ['show' => 'all']),
                route('admin.launch_review.findings.create'), route('admin.launch_review.findings.show', $finding), route('admin.launch_review.findings.show', $server)] as $url) {
                $page = $this->withSession(['locale' => $locale])->get($url)->assertOk()->assertDontSee('<b>"', false);
                $this->assertDoesNotMatchRegularExpression('/\b(launch_review|payment_security|system_health|ui)\.[a-z_]+/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $page->getContent())), $url);
            }
        }

        $this->post(route('admin.launch_review.findings.step', [$finding, 'fixed']), ['note' => 'লেখা ঠিক করা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame('fixed', $finding->refresh()->state);
        $this->put(route('admin.launch_review.settings.save'), ['valid_days' => '৯০', 'due_critical' => '1', 'due_high' => '৫', 'due_medium' => '30', 'due_low' => '90', 'reason' => 'ছোট করা হলো', 'code' => $this->code()])->assertSessionHasNoErrors();
        $this->assertSame(90, Setting::query()->find('launch_review.settings')->value['valid_days']);
        $this->post(route('admin.launch_review.end'), ['reason' => 'অনেক কিছু বদলেছে', 'code' => $this->code()])->assertSessionHasNoErrors();
        $this->assertSame('hand', $review->refresh()->ended_why);
    }

    public function test_who_may_do_what(): void
    {
        $this->signInAdmin(['content']);
        $this->get(route('admin.launch_review.index'))->assertForbidden();
        $this->signInAdmin(['operations']);
        $this->get(route('admin.launch_review.index'))->assertOk();
        $this->post(route('admin.launch_review.start'))->assertSessionHasNoErrors();
        $this->post(route('admin.launch_review.sign'), ['agree' => '1', 'code' => '1'])->assertForbidden();
        $this->post(route('admin.launch_review.shop'), ['state' => 'closed'])->assertForbidden();
        $low = $this->finding(['severity' => 'low']);
        $this->post(route('admin.launch_review.findings.accept', $low), ['note' => 'এভাবেই থাকুক আপাতত'])->assertForbidden();
    }
}
