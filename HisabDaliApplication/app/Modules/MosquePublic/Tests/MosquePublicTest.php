<?php

namespace App\Modules\MosquePublic\Tests;

use App\Models\AuditLog;
use App\Models\Role;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosquePublic\Models\MosquePublicAccount;
use App\Modules\MosquePublic\Support\Figures;
use App\Modules\MosquePublic\Support\PublicAccounts;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M48.06 Preparing, approving and taking back the public accounts in the panel. Added by hand (batch 30). */
class MosquePublicTest extends TestCase
{
    use MosquePublicSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPublic();
    }

    /** @param \Closure(): mixed $do */
    private function assertRefused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (CommunityException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('mosque_public.', $e->userMessage());
        }
    }

    public function test_a_month_from_the_books_to_the_page(): void
    {
        $this->get(route('panel.mosque_public.index'))->assertOk()->assertSee('নভেম্বর ২০২৬')->assertSee('মসজিদের QR কোড এখনো বানানো হয়নি')->assertDontSee('অক্টোবর ২০২৬');
        $this->get(route('panel.mosque_public.month', '2026-11'))->assertOk();
        $this->post(route('panel.mosque_public.store', '2026-11'), ['words' => 'আলহামদুলিল্লাহ', 'show_donors' => '1'])->assertSessionHasNoErrors();
        $draft = MosquePublicAccount::query()->sole();
        $this->assertSame([1, 'draft', 1100000, 400000, 700000, 0], [$draft->version, $draft->state, $draft->figures['in_total'], $draft->figures['out_total'], $draft->figures['closing'], $draft->figures['opening']]);
        $this->get(route('panel.mosque_public.show', $draft))->assertOk()->assertSee('রফিক মিয়া')->assertDontSee('সালাম')->assertSee('সভাপতি')->assertDontSee('হাজী মালেক');
        $this->get(route('panel.mosque_public.print', $draft))->assertOk()->assertSee('খসড়া: কমিটির অনুমোদন এখনো হয়নি')->assertDontSee('<svg', false);

        $form = ['decided_on' => '2026-12-04', 'posts' => ['president'], 'post_words' => 'উপদেষ্টা, কোষাধ্যক্ষ', 'seen' => PublicAccounts::seal($draft)];
        // Made by the same person: only with a yes.
        $this->from(route('panel.mosque_public.show', $draft))->post(route('panel.mosque_public.approve', $draft), $form)->assertSessionHasErrors('self');
        $this->followingRedirects()->from(route('panel.mosque_public.show', $draft))->post(route('panel.mosque_public.approve', $draft), $form)->assertOk()->assertSee('হিসাবটা আপনি নিজেই তৈরি করেছেন')->assertSee('value="2026-12-04"', false);
        $this->followRedirects = false;
        $this->assertTrue($draft->refresh()->isDraft());
        $this->post(route('panel.mosque_public.approve', $draft), $form + ['self' => '1'])->assertSessionHasNoErrors();
        $row = $draft->refresh();
        $this->assertSame(['published', ['president', 'উপদেষ্টা', 'treasurer'], '2026-12-04', $this->mosqueUserId], [$row->state, $row->posts, $row->decided_on->toDateString(), (string) $row->approved_by]);

        $code = $this->code();
        $this->get(route('panel.mosque_public.print', $row))->assertOk()->assertSee('<svg', false)->assertSee($code->numberText())->assertSee('রফিক মিয়া')->assertDontSee('সালাম')->assertDontSee('223344');
        $this->get(route('panel.mosque_public.index'))->assertOk()->assertSee('প্রকাশিত')->assertSee(route('qr.accounts', $code->token));
        $this->post(route('panel.mosque_public.withdraw', $row), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.mosque_public.withdraw', $row), ['reason' => 'খাতা মেলেনি'])->assertRedirect(route('panel.mosque_public.month', '2026-11'));
        $this->get(route('panel.mosque_public.month', '2026-11'))->assertSee('খাতা মেলেনি')->assertSee('তুলে নেওয়া');
        $this->assertRefused('not_published', fn () => PublicAccounts::withdraw($row, 'আবার', $this->mosqueUserId));

        // The log tells who did what and neither a sum nor a giver.
        $log = AuditLog::query()->where('event', 'like', 'community.mosque.public.%')->get();
        $this->assertSame(['community.mosque.public.prepared', 'community.mosque.public.published', 'community.mosque.public.withdrawn'], $log->pluck('event')->sort()->values()->all());
        $this->assertDoesNotMatchRegularExpression('/1100000|500000|রফিক|'.$this->agreed->id.'/u', (string) $log->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertArrayNotHasKey('donors', $row->toArray());
    }

    public function test_published_sums_stay_and_the_panel_tells_when_the_books_moved(): void
    {
        $gift = $this->give(120000, ['who' => 'known', 'party_id' => (string) $this->silent->id], '2026-11-25');
        $first = $this->publish($this->draft(['show_donors' => true, 'show_sums' => true]));
        $this->assertSame([], PublicAccounts::stale($this->mosque, collect([$first])));
        Carbon::setTestNow(Carbon::parse('2026-12-24 11:00', 'Asia/Dhaka')->utc());

        // An entry of December changes nothing in November.
        $this->spend(50000, '2026-12-10');
        $this->assertSame([], PublicAccounts::stale($this->mosque, collect([$first])));
        $this->spend(60000, '2026-11-28');
        $this->assertSame([(string) $first->id], PublicAccounts::stale($this->mosque, collect([$first])));
        $this->get(route('panel.mosque_public.index'))->assertSee('খাতার সঙ্গে মেলে না');
        $this->get(route('panel.mosque_public.show', $first))->assertOk()->assertSee('খাতার সঙ্গে মেলে না')->assertSee('৳৪,০০০');
        $code = $this->code();
        $this->asStranger(route('qr.accounts', $code->token))->assertSee('৳৪,০০০')->assertDontSee('মেলে না');

        // The old one stays on the page while the new one waits.
        $this->asMosqueOwner();
        $second = $this->draft(['show_donors' => true]);
        $this->assertSame([2, true], [$second->version, $first->refresh()->isPublished()]);
        $this->asStranger(route('qr.accounts', $code->token))->assertSee('৳৪,০০০')->assertDontSee('৳৪,৬০০');
        $this->asMosqueOwner();
        $this->publish($second);
        $this->assertSame(['replaced', 'published'], [$first->refresh()->state, $second->refresh()->state]);
        $this->asStranger(route('qr.accounts', $code->token))->assertSee('৳৪,৬০০')->assertSee('আগে প্রকাশ করা হিসাবের বদলে');
        $this->assertTrue($gift->exists);
    }

    public function test_the_opening_of_a_month_moves_with_an_older_entry_and_a_new_name_does_not(): void
    {
        $row = $this->publish($this->draft());
        DB::table('accounts')->where('business_id', $this->mosque->id)->where('code', '5979')->update(['name_bn' => 'সংস্কার ও রং']);
        $this->assertTrue(PublicAccounts::matches($this->mosque, $row));
        $this->give(10000, ['who' => 'nameless'], '2026-09-04');
        $this->assertFalse(PublicAccounts::matches($this->mosque, $row));
        $this->assertSame([(string) $row->id], PublicAccounts::stale($this->mosque, collect([$row])));
    }

    public function test_nothing_is_published_that_nobody_looked_at(): void
    {
        $draft = $this->draft();
        $seen = PublicAccounts::seal($draft);
        Carbon::setTestNow(now()->addMinutes(3));
        $again = $this->draft(['words' => 'নতুন কথা']);
        $this->assertSame((string) $draft->id, (string) $again->id);
        $this->assertRefused('other_draft', fn () => $this->publish($again, ['seen' => $seen]));
        $this->spend(10000);
        $this->assertRefused('changed', fn () => $this->publish($again));
        $this->get(route('panel.mosque_public.show', $again))->assertOk()->assertSee('প্রকাশের আগে নতুন করে তৈরি করুন')->assertDontSee('name="decided_on"', false);
        $this->publish($this->draft());
        $this->assertRefused('not_draft', fn () => $this->publish($again->refresh()));
    }

    public function test_the_day_the_posts_the_words_and_the_running_month(): void
    {
        $draft = $this->draft();
        foreach (['2026-11-29', '2026-12-24', ''] as $day) {
            $this->assertRefused('day', fn () => $this->publish($draft, ['decided_on' => $day]));
        }
        $this->assertRefused('posts', fn () => $this->publish($draft, ['posts' => ['নেই']]));
        $this->assertRefused('mobile', fn () => $this->publish($draft, ['post_words' => 'সভাপতি ০১৭১১২২৩৩৪৪']));
        $this->assertRefused('mobile', fn () => $this->draft(['words' => 'ফোন করুন ০১৭১১-২২৩৩৪৪']));
        $this->assertRefused('month', fn () => $this->draft([], '2027-01'));
        $this->assertRefused('month', fn () => $this->draft([], '2026-10'));
        $this->assertRefused('empty', function () {
            Donations::figures($this->mosque, '2026-11-01', '2026-11-30');
            ['business' => $other] = $this->signInOwner('mosque');
            PublicAccounts::prepare($other, '2026-12', [], (string) $other->owner_id);
        });
        $this->asMosqueOwner();
        $this->give(20000, ['who' => 'nameless'], '2026-12-18');
        $now = $this->draft([], '2026-12');
        $this->assertSame([700000, 20000], [$now->figures['opening'], $now->figures['in_total']]);
        $this->assertRefused('not_over', fn () => $this->publish($now, ['decided_on' => '2026-12-23']));
        $this->get(route('panel.mosque_public.show', $now))->assertOk()->assertSee('মাসটা এখনো চলছে')->assertDontSee('name="decided_on"', false);
        $this->post(route('panel.mosque_public.drop', $now))->assertRedirect();
        $this->assertSame('dropped', $now->refresh()->state);
        $this->assertSame(2, $this->draft([], '2026-12')->version);
    }

    public function test_who_prepares_and_who_approves(): void
    {
        $draft = $this->draft();
        // A manager prepares; the word of the committee is not the manager's until the owner gives it.
        $manager = $this->asMosqueStaff('manager');
        $this->get(route('panel.mosque_public.show', $draft))->assertOk()->assertSee('কমিটির অনুমোদন লেখার দায়িত্ব যাঁর')->assertDontSee('name="decided_on"', false);
        $this->post(route('panel.mosque_public.store', '2026-11'))->assertSessionHasNoErrors();
        $form = ['decided_on' => '2026-12-04', 'posts' => ['president'], 'seen' => PublicAccounts::seal($draft->refresh())];
        $this->post(route('panel.mosque_public.approve', $draft), $form)->assertForbidden();
        // Prepared by another: the owner needs no second yes.
        $this->asMosqueOwner();
        $this->post(route('panel.mosque_public.approve', $draft), $form)->assertSessionHasNoErrors();
        $this->assertSame([(string) $manager->getKey(), $this->mosqueUserId], [(string) $draft->refresh()->prepared_by, (string) $draft->approved_by]);

        // Only the approval, given to a role alone: may look and approve, not prepare.
        $this->asMosqueStaff('manager', ['community.mosque.public.prepare']);
        $this->get(route('panel.mosque_public.index'))->assertForbidden();
        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $this->mosque->id)->where('key', 'manager')->firstOrFail();
        $role->syncPermissions([...$role->permissionKeys(), 'community.mosque.public.approve']);
        $this->freshAccess();
        $this->get(route('panel.mosque_public.show', $draft))->assertOk()->assertSee('পাতা থেকে তুলে নিন');
        $this->post(route('panel.mosque_public.store', '2026-11'))->assertForbidden();

        $this->asMosqueStaff('data_entry');
        $this->get(route('panel.mosque_public.show', $draft))->assertForbidden();
        $this->get(route('panel.mosque_public.print', $draft))->assertForbidden();

        ['user' => $other] = $this->signInOwner('mosque');
        $this->get(route('panel.mosque_public.show', $draft))->assertNotFound();
        $this->post(route('panel.mosque_public.withdraw', $draft), ['reason' => 'x'])->assertNotFound();
        $this->assertTrue($draft->refresh()->isPublished());
        $this->assertNotNull($other);
    }

    public function test_one_published_and_one_draft_of_a_month(): void
    {
        $row = $this->publish($this->draft());
        $copy = collect($row->getAttributes())->except(['id', 'version'])->all();
        $this->expectException(QueryException::class);
        (new MosquePublicAccount)->forceFill(['version' => 9])->setRawAttributes(['version' => 9] + $copy)->save();
    }

    public function test_pay_is_one_line_and_what_has_no_heading_is_told(): void
    {
        $fund = fn (array $over) => $over + ['fund_id' => null, 'name' => 'সাধারণ', 'opening' => 0, 'in' => [], 'out' => [], 'moved_in' => 0, 'moved_out' => 0, 'closing' => 0];
        $head = fn (string $key, string $name, int $paisa) => ['key' => $key, 'code' => null, 'name' => $name, 'paisa' => $paisa];
        $bn = [$fund(['opening' => 1000, 'in' => [$head('a', 'দান', 500)], 'out' => [$head('pay', 'বেতন', 300)], 'moved_out' => 100, 'closing' => 1150]), $fund(['fund_id' => 'z', 'name' => 'যাকাত ০১৭১১২২৩৩৪৪', 'in' => [$head('a', 'দান', 200)], 'moved_in' => 100, 'closing' => 300])];
        $en = [$fund(['name' => 'General', 'in' => [$head('a', 'Donations', 500)], 'out' => [$head('pay', 'Pay', 300)]]), $fund(['name' => 'Zakat', 'in' => [$head('a', 'Donations', 200)]])];
        $f = Figures::build($bn, $en);
        $this->assertSame([['bn' => 'দান', 'en' => 'Donations', 'paisa' => 700], ['bn' => 'অন্যান্য', 'en' => 'Other', 'paisa' => 50]], $f['in']);
        $this->assertSame([['bn' => 'বেতন', 'en' => 'Pay', 'paisa' => 300]], $f['out']);
        $this->assertSame($f['closing'], $f['opening'] + $f['in_total'] - $f['out_total']);
        $this->assertSame('যাকাত', $f['funds'][1]['bn']);
        $this->assertTrue(Figures::same($f, json_decode(json_encode($f), true)));
        $this->assertSame(['৳১২,৫০০', '−৳১২,৫০০.৫০', '৳০'], [Figures::money(1250000), Figures::money(-1250050), Figures::money(0)]);
    }

    public function test_every_page_in_english_and_bangla_digits(): void
    {
        $this->post(route('panel.mosque_public.store', '2026-11'), ['words' => 'Thanks', 'show_donors' => '1', 'show_sums' => '1'])->assertSessionHasNoErrors();
        $draft = MosquePublicAccount::query()->sole();
        $pages = fn () => array_map(fn (string $url) => $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent(), [route('panel.mosque_public.index'), route('panel.mosque_public.month', '2026-11'), route('panel.mosque_public.show', $draft), route('panel.mosque_public.print', $draft)]);
        $all = $pages();
        $this->publish($draft);
        $this->code();
        foreach ([...$all, ...$pages()] as $html) {
            $this->assertDoesNotMatchRegularExpression('/mosque_public\.(?!index|month|show|print|store)[a-z_]+\.?[a-z_]*(?=[<\s"])/', (string) preg_replace('~(name|action|href)="[^"]*"~', '', $html));
            $this->assertStringNotContainsString('সালাম', $html);
            $this->assertStringNotContainsString('223344', $html);
        }
    }

    public function test_a_closed_mosque_of_a_deleted_owner_forgets_who_gave(): void
    {
        $row = $this->publish($this->draft(['show_donors' => true]));
        PublicAccounts::forget($this->mosqueUserId);
        $this->assertNotNull($row->refresh()->donors);
        DB::table('businesses')->where('id', $this->mosque->id)->update(['status' => 'closed']);
        PublicAccounts::forget($this->mosqueUserId);
        $this->assertSame([null, false], [$row->refresh()->donors, $row->show_donors]);
    }
}
