<?php

namespace App\Modules\Parties\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\NumberChange\Support\MobileChange;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyLink;
use App\Modules\Parties\Support\PartyLinkException;
use App\Modules\Parties\Support\PartyLinks;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M10.03 Link a party to a platform account. Hand-written; not run in the
 * build sandbox. The page tests need the key core.party.party.link in
 * Permissions::rows() (batch 8 report).
 */
class PartyLinkTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
    }

    private function party(string $mobile = '+8801712345678', string $name = 'করিম মিয়া'): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();

        return $party;
    }

    private function karim(string $mobile = '+8801712345678'): User
    {
        return User::factory()->create(['name' => 'করিম মিয়া', 'mobile' => $mobile]);
    }

    public function test_request_accept_confirm_links_the_party(): void
    {
        $party = $this->party();
        $karim = $this->karim();

        $link = PartyLinks::request($party, true, $this->owner['user']->id);
        $this->assertSame(PartyLink::PENDING, $link->status);
        $this->assertTrue(DB::table('notifications')->where('user_id', $karim->id)->where('type', 'party.link_request')->exists());

        $this->assertCount(1, PartyLinks::forUser($karim)['requests']);
        PartyLinks::accept($link, $karim);
        $this->assertSame('accepted', PartyLinks::state($party)['state']);
        $this->assertSame('করিম মিয়া', PartyLinks::state($party)['user_name']);

        PartyLinks::confirm($link, $this->owner['user']->id);
        $this->assertSame(PartyLink::LINKED, $link->fresh()->status);
        $this->assertSame((string) $karim->id, (string) DB::table('parties')->where('id', $party->id)->value('linked_user_id'));
    }

    public function test_a_number_without_an_account_gets_the_same_answer(): void
    {
        $link = PartyLinks::request($this->party('+8801799999999'), true, $this->owner['user']->id);

        $this->assertSame(PartyLink::PENDING, $link->status);
        $this->assertSame(0, DB::table('notifications')->where('type', 'party.link_request')->count());
    }

    public function test_a_refusal_looks_like_waiting_to_the_business(): void
    {
        $party = $this->party();
        $karim = $this->karim();
        $link = PartyLinks::request($party, true, $this->owner['user']->id);

        PartyLinks::refuse($link, $karim);

        $this->assertSame('pending', PartyLinks::state($party)['state']);
        $this->assertFalse(DB::table('notifications')->where('user_id', $this->owner['user']->id)->where('type', 'party.link_accepted')->exists());

        $link->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->assertSame('no_answer', PartyLinks::state($party)['state']);
    }

    public function test_another_number_cannot_answer(): void
    {
        $link = PartyLinks::request($this->party(), true, $this->owner['user']->id);
        $stranger = $this->karim('+8801811111111');

        $this->expectException(PartyLinkException::class);
        PartyLinks::accept($link, $stranger);
    }

    public function test_second_request_and_daily_limit_are_refused(): void
    {
        $party = $this->party();
        PartyLinks::request($party, true, $this->owner['user']->id);

        try {
            PartyLinks::request($party, true, $this->owner['user']->id);
            $this->fail('a second request was accepted');
        } catch (PartyLinkException $e) {
            $this->assertSame('link_pending', $e->rule);
        }

        config(['hisabdali.party_links.requests_per_day' => 1]);
        $this->expectException(PartyLinkException::class);
        PartyLinks::request($this->party('+8801712000000', 'মতিন'), true, $this->owner['user']->id);
    }

    public function test_one_account_links_to_one_party_per_business(): void
    {
        $karim = $this->karim();
        $first = $this->party();
        $link = PartyLinks::request($first, true, $this->owner['user']->id);
        PartyLinks::accept($link, $karim);
        PartyLinks::confirm($link, $this->owner['user']->id);

        $second = $this->party('+8801712345678', 'করিম (দোকান)');
        $other = new PartyLink;
        $other->forceFill(['business_id' => $this->business->id, 'party_id' => $second->id, 'mobile_hash' => PartyLinks::partyHash($second),
            'status' => PartyLink::ACCEPTED, 'user_id' => $karim->id, 'expires_at' => now()->addDay()])->save();

        $this->expectException(PartyLinkException::class);
        PartyLinks::confirm($other, $this->owner['user']->id);
    }

    public function test_the_linked_person_sees_only_their_account_while_allowed(): void
    {
        $party = $this->party();
        $karim = $this->karim();
        $link = PartyLinks::request($party, true, $this->owner['user']->id);
        PartyLinks::accept($link, $karim);
        PartyLinks::confirm($link, $this->owner['user']->id);

        Posting::post($this->business, now()->toDateString(), ['1100' => ['debit' => 200000], '4010' => ['credit' => 200000]],
            ['type' => 'test', 'id' => (string) \Illuminate\Support\Str::uuid()], ['party_id' => $party->id]);

        $data = PartyLinks::statement($link->fresh(), $karim);
        $this->assertSame(200000, $data['net']);
        $this->assertCount(1, $data['rows']);

        PartyLinks::allowStatement($link->fresh(), false);
        $this->expectException(PartyLinkException::class);
        PartyLinks::statement($link->fresh(), $karim);
    }

    public function test_the_job_expires_old_requests_and_ends_links_after_a_number_change(): void
    {
        $party = $this->party();
        $karim = $this->karim();
        $old = PartyLinks::request($this->party('+8801712000001', 'মজিদ'), true, $this->owner['user']->id);
        $old->forceFill(['expires_at' => now()->subMinute()])->save();

        $link = PartyLinks::request($party, true, $this->owner['user']->id);
        PartyLinks::accept($link, $karim);
        PartyLinks::confirm($link, $this->owner['user']->id);
        $party->forceFill(['mobile' => '+8801712999999'])->save();

        $done = PartyLinks::expireDue();

        $this->assertSame(1, $done['expired']);
        $this->assertSame(1, $done['ended']);
        $this->assertSame('number_changed', $link->fresh()->end_reason);
        $this->assertNull(DB::table('parties')->where('id', $party->id)->value('linked_user_id'));
    }

    public function test_the_pages_send_and_answer_a_request(): void
    {
        $party = $this->party();
        $karim = $this->karim();

        $this->post(route('panel.party_links.store', $party), ['allow_statement' => '1'])->assertSessionHas('success');
        $link = PartyLink::withoutGlobalScope('business')->where('party_id', $party->id)->firstOrFail();

        $this->actingAs($karim)->get(route('account.party_links.index'))->assertOk()->assertSee('করিম মিয়া');
        $this->actingAs($karim)->post(route('account.party_links.accept', $link->id))->assertRedirect(route('account.party_links.index'));
        $this->assertSame(PartyLink::ACCEPTED, $link->fresh()->status);
    }

    // ------------------------------------------------------------------ the account gets another number (batch 26)

    /** @return array{0: Party, 1: User, 2: PartyLink} */
    private function linked(): array
    {
        $party = $this->party();
        $karim = $this->karim();
        $link = PartyLinks::request($party, true, $this->owner['user']->id);
        PartyLinks::accept($link, $karim);

        return [$party, $karim, PartyLinks::confirm($link, $this->owner['user']->id)];
    }

    private function told(): int
    {
        return DB::table('notifications')->where('type', 'party.link_number')->where('channel', 'in_app')->count();
    }

    public function test_a_new_number_of_the_account_pauses_the_link_until_the_business_has_looked(): void
    {
        [$party, $karim, $link] = $this->linked();
        $this->assertFalse(PartyLinks::state($party)['paused']);
        $this->assertSame(0, PartyLinks::statement($link, $karim)['net']);

        $this->assertNull(MobileChange::changeNow($karim, '+8801812000001'));

        // Paused at once: nothing is shown, the business is told once, without a number.
        $karim->refresh();
        $this->actingAs($karim)->get(route('account.party_links.statement', $link->id))->assertRedirect(route('account.party_links.index'))->assertSessionHas('error');
        $this->get(route('account.party_links.index'))->assertOk()->assertSee(__('party_links.mine.paused'))->assertDontSee(route('account.party_links.statement', $link->id));
        $this->assertSame(1, $this->told());
        $this->assertStringNotContainsString('1812000001', json_encode(DB::table('notifications')->where('type', 'party.link_number')->get()));
        $this->assertSame(['expired' => 0, 'ended' => 0], PartyLinks::expireDue());
        $this->assertSame(1, $this->told());
        $this->assertSame(PartyLink::LINKED, $link->fresh()->status);

        // The business: the page says it, without the new number.
        $this->actingAs($this->owner['user'])->withSession([CurrentBusiness::SESSION_KEY => $this->business->getKey()]);
        $this->freshAccess();
        $this->get(route('panel.parties.show', $party))->assertOk()->assertSee(__('party_links.same_person'))->assertDontSee('1812000001')->assertDontSee('১৮১২০০০০০১');
        $this->post(route('panel.party_links.same', $party), ['link_id' => $link->id])->assertSessionHas('success');
        $this->get(route('panel.parties.show', $party))->assertOk()->assertDontSee(__('party_links.same_person'));
        $this->assertFalse(PartyLinks::state($party)['paused']);
        $this->assertSame(0, PartyLinks::statement($link->fresh(), $karim)['net']);

        // The next new number asks again.
        $karim->forceFill(['mobile' => '+8801812000002'])->save();
        $this->assertTrue(PartyLinks::paused($link->fresh()));
        PartyLinks::expireDue();
        $this->assertSame(2, $this->told());
    }

    public function test_the_new_holder_of_the_old_number_sees_nothing_of_the_link(): void
    {
        [, $karim, $link] = $this->linked();
        $this->assertNull(MobileChange::changeNow($karim, '+8801812000001'));
        $new = $this->karim();

        $this->assertCount(0, PartyLinks::forUser($new)['linked']);
        $this->actingAs($new)->get(route('account.party_links.statement', $link->id))->assertRedirect(route('account.party_links.index'))->assertSessionHas('error');
        $this->expectException(PartyLinkException::class);
        PartyLinks::statement($link->fresh(), $new);
    }

    public function test_the_new_number_written_on_the_party_makes_the_two_one_again(): void
    {
        [$party, $karim, $link] = $this->linked();
        $this->assertNull(MobileChange::changeNow($karim, '+8801812000001'));
        $party->forceFill(['mobile' => '+8801812000001'])->save();

        $state = PartyLinks::state($party->fresh());
        $this->assertSame(['linked', false], [$state['state'], $state['paused']]);
        $this->assertSame(0, PartyLinks::statement($link->fresh(), $karim->fresh())['net']);

        // Any other number of the party ends it, as before.
        $party->forceFill(['mobile' => '+8801712999999'])->save();
        $this->assertSame('none', PartyLinks::state($party->fresh())['state']);
        $this->assertSame('number_changed', $link->fresh()->end_reason);
    }

    public function test_only_those_who_may_link_answer_and_only_for_a_proved_number(): void
    {
        [$party, $karim, $link] = $this->linked();
        $karim->forceFill(['mobile' => '+8801812000001', 'mobile_verified_at' => null])->save();
        $this->assertTrue(PartyLinks::paused($link->fresh()));
        $this->post(route('panel.party_links.same', $party), ['link_id' => $link->id])->assertSessionHas('error', __('party_links.msg.number_unproved', ['party_name' => $party->name]));

        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.party_links.same', $party), ['link_id' => $link->id])->assertForbidden();
        $this->signInOwner('retail');
        $this->post(route('panel.party_links.same', $party), ['link_id' => $link->id])->assertNotFound();
        $this->assertTrue(PartyLinks::paused($link->fresh()));
    }
}
