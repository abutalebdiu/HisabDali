<?php

namespace App\Modules\CoopMembers\Tests;

use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CoopMembers\Models\CoopGroup;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Groups;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49.01 The pages of members, fee and shares: forms in Bangla digits, who sees what, paper and file, English. Added by hand (batch 30). */
class CoopMemberPagesTest extends TestCase
{
    use CoopSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
    }

    private function rules(array $more = []): void
    {
        CoopSettings::save($this->coop, $more + ['kind' => 'unregistered', 'fee_paisa' => 50_00, 'share_prices' => [['from' => '2026-01-01', 'paisa' => 100_00]]]);
    }

    private function buy(int $member, int $count): Voucher
    {
        return Shares::take($this->coop, $this->members[$member], ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'key' => (string) Str::uuid(), 'count' => $count], $this->coopUserId);
    }

    public function test_a_member_is_written_and_changed(): void
    {
        $this->post(route('panel.coop_members.groups.store'), ['name' => 'উত্তর পাড়া', 'collect_day' => '৫'])->assertSessionHasNoErrors();
        $group = CoopGroup::query()->sole();
        $this->get(route('panel.coop_members.create'))->assertOk()->assertSee('পরের নম্বর (৬)')->assertSee('উত্তর পাড়া (শুক্রবার)')->assertSee('জাতীয় পরিচয়পত্রের নম্বর বা ছবি এখানে লাগে না');
        $this->post(route('panel.coop_members.store'), ['name' => 'মো: হাসান আলী', 'mobile' => '০১৭১১-০০০৫৫৫', 'number' => '১২', 'guardian' => 'মো: আলী', 'occupation' => 'রিকশাচালক', 'nominee_name' => 'হাসনা বেগম', 'nominee_relation' => 'স্ত্রী', 'nominee_share' => 'পুরোটা',
            'introducer_id' => (string) $this->members[1]->getKey(), 'group_id' => (string) $group->getKey(), 'sms_ok' => '1', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $party = Party::query()->where('mobile', '+8801711000555')->sole();
        $row = Members::row($party);
        $this->assertSame([12, 'মোঃ আলী', 'হাসনা বেগম', true, '2026-12-23', $this->coopUserId], [Members::number($party), $row->guardian, $row->nominee_name, $row->sms_ok, $row->sms_ok_on->toDateString(), (string) $row->sms_ok_by]);
        $this->get(route('panel.coop_members.show', $party))->assertOk()->assertSee('সদস্য নম্বর ১২')->assertSee('রিকশাচালক')->assertSee('হাসনা বেগম, স্ত্রী, পুরোটা')->assertSee('আব্দুল করিম')->assertSee('২৩-১২-২০২৬ তারিখে লিখেছেন');
        $this->get(route('panel.coop_members.index', ['group' => (string) $group->getKey()]))->assertOk()->assertSee('মোঃ হাসান আলী')->assertDontSee('রহিমা বেগম');
        $this->get(route('panel.coop_members.index', ['q' => '১২']))->assertSee('মোঃ হাসান আলী')->assertDontSee('রহিমা বেগম');
        $this->get(route('panel.coop_members.edit', $party))->assertOk();
        $this->put(route('panel.coop_members.update', $party), ['name' => 'মোঃ হাসান আলী', 'number' => '১২', 'occupation' => 'দোকানদার', 'group_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['দোকানদার', false, null], [($row = Members::row($party))->occupation, $row->sms_ok, $row->group_id]);
        $this->put(route('panel.coop_members.update', $party), ['name' => 'মোঃ হাসান আলী', 'introducer_id' => (string) $party->getKey()])->assertSessionHasErrors('introducer_id');
        // What was written of a person is not in the change log, only that it was.
        $this->assertSame(0, DB::table('audit_logs')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '') || coalesce(changes::text, '')) ~ 'রিকশাচালক|হাসনা|1711000555'")->count());
    }

    public function test_many_at_once_and_one_of_the_party_list(): void
    {
        $data = ['people' => "কামাল হোসেন, ০১৭১১০০০৫৬১\nভুল ৯৯, ০১৭১১", 'since' => '2026-01-01', 'form_key' => (string) Str::uuid()];
        $this->get(route('panel.coop_members.many'))->assertOk();
        $this->post(route('panel.coop_members.many.store'), $data)->assertOk()->assertSee('১ জনকে তালিকায় তুলুন');
        $this->post(route('panel.coop_members.many.store'), $data + ['save' => '1'])->assertRedirect(route('panel.coop_members.many'));
        $this->assertCount(6, Members::active($this->coop));
        $other = new Party(['name' => 'শাহানা পারভীন', 'mobile' => '+8801711000562']);
        $other->forceFill(['business_id' => $this->coop->getKey()])->save();
        $other->roles()->create(['role_key' => 'customer']);
        $this->get(route('panel.coop_members.pick'))->assertOk()->assertSee('শাহানা পারভীন')->assertDontSee('কামাল হোসেন');
        $this->get(route('panel.coop_members.show', $other))->assertNotFound();
        $this->post(route('panel.coop_members.store'), ['party_id' => (string) $other->getKey()])->assertSessionHasNoErrors();
        $this->assertTrue(Members::isActive($other));
        $this->assertFalse(Members::row($other)->sms_ok);
        $this->assertSame('৭. শাহানা পারভীন', Members::options($this->coop)[(string) $other->getKey()]);
    }

    public function test_the_rules_are_asked_once_and_start_empty(): void
    {
        $this->get(route('panel.coop_members.index'))->assertOk()->assertSee('সমিতিটা কী ধরনের, একবার বলে দিন');
        $this->assertSame([null, [], null], [CoopSettings::of($this->coop)['fee_paisa'], CoopSettings::of($this->coop)['share_prices'], CoopSettings::of($this->coop)['kind']]);
        $this->get(route('panel.coop_members.settings'))->assertOk()->assertSee('শুরুতে সব খালি');
        $this->put(route('panel.coop_members.settings.update'), ['kind' => 'registered', 'reg_number' => '১২৩/ঢাকা', 'reg_on' => '2020-01-01', 'fee' => '৫০', 'price' => '১০০', 'price_from' => '2026-12-01', 'shares_least' => '১', 'shares_most' => '২০', 'share_parts' => '1'])->assertSessionHasNoErrors();
        $this->put(route('panel.coop_members.settings.update'), ['kind' => 'registered', 'fee' => '৫০', 'price' => '১২০', 'price_from' => '2027-01-01', 'shares_least' => '১', 'shares_most' => '২০'])->assertSessionHasNoErrors();
        $s = CoopSettings::of($this->coop->refresh());
        $this->assertSame([50_00, [['from' => '2026-12-01', 'paisa' => 100_00], ['from' => '2027-01-01', 'paisa' => 120_00]], 1, 20, false], [$s['fee_paisa'], array_map(fn ($p) => ['from' => $p['from'], 'paisa' => $p['paisa']], $s['share_prices']), $s['shares_least'], $s['shares_most'], $s['share_parts']]);
        $this->put(route('panel.coop_members.settings.update'), ['price' => '90', 'price_from' => '2026-12-15'])->assertSessionHasErrors('price_from');
        $this->put(route('panel.coop_members.settings.update'), ['shares_least' => '5', 'shares_most' => '2'])->assertSessionHasErrors('shares_most');
        $this->get(route('panel.coop_members.settings'))->assertOk()->assertSee('ধারা ১৫')->assertSee('০১-১২-২০২৬ থেকে ৳১০০');
        CoopSettings::save($this->coop, ['kind' => 'unregistered']);
        $this->get(route('panel.coop_members.settings'))->assertSee('এমআরএ')->assertDontSee('ধারা ৯');
        $this->coop->forceFill(['name' => 'নমুনা সমবায় সমিতি'])->save();
        $this->get(route('panel.coop_members.settings'))->assertSee('ধারা ৯');
    }

    public function test_money_is_taken_with_a_receipt_and_taken_back(): void
    {
        $this->rules();
        $party = $this->members[2];
        $this->get(route('panel.coop_members.take', $party))->assertOk()->assertSee('ফি বাকি আছে ৳৫০')->assertSee('একটি ৳১০০');
        $form = ['fee' => '৫০', 'count' => '৩', 'account_id' => $this->coopCash, 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.coop_members.take.store', $party), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.coop_members.take.store', $party), $form)->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'coop_join')->sole();
        $this->assertSame([350_00, 3], [(int) $voucher->total_paisa, Shares::figures($party)['count']]);
        $this->get(route('panel.coop_members.receipt', $voucher))->assertOk()->assertSee('রহিমা বেগম')->assertSee('তিনশত পঞ্চাশ')->assertSee('৩৫০');
        $this->get(route('panel.coop_members.receipt', [$voucher, 'paper' => 'thermal80']))->assertOk();
        $this->get(route('panel.coop_members.show', $party))->assertOk()->assertSee('৩ টি শেয়ার')->assertSee('ভর্তি ফি, শেয়ার কেনা');
        $this->get(route('panel.coop_members.certificate', $party))->assertOk()->assertSee('নমুনা সঞ্চয় সমিতি-এর ৩ টি শেয়ারের মালিক');
        $this->get(route('panel.coop_members.certificate', $this->members[1]))->assertRedirect(route('panel.coop_members.show', $this->members[1]));
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee(route('panel.coop_members.show', $party));
        $this->post(route('panel.coop_members.take.store', $party), ['count' => '1', 'form_key' => (string) Str::uuid(), 'fee' => '10', 'account_id' => $this->coopCash, 'day' => '2026-12-23'])->assertSessionHasErrors('fee');
        $this->get(route('panel.coop_members.shares'))->assertOk()->assertSee('সমিতির মোট শেয়ার ৩ টি');
        $this->get(route('panel.coop_members.shares', ['print' => 1]))->assertOk()->assertSee('রহিমা বেগম');
        $this->get(route('panel.coop_members.shares', ['export' => 'xlsx']))->assertOk();
        $this->post(route('panel.coop_members.receipt.undo', $voucher), ['reason' => 'ভুল মানুষের নামে লেখা হয়েছিল'])->assertSessionHas('success');
        $this->assertSame([0, 0, 0], [Shares::figures($party)['count'], $this->coopBooks('3060'), $this->coopBooks('4977')]);
        $this->get(route('panel.coop_members.receipt', $voucher))->assertOk()->assertSee('বাতিল');
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'community.association.%')->where('summary', 'like', '%৩৫০%')->count());
    }

    public function test_handing_over_giving_back_and_the_old_book(): void
    {
        $this->rules(['kind' => 'registered']);
        $this->buy(1, 3);
        $this->get(route('panel.coop_members.hand', $this->members[1]))->assertOk()->assertSee('রহিমা বেগম');
        $form = ['to' => (string) $this->members[2]->getKey(), 'count' => '২', 'day' => '2026-12-23', 'approved_on' => '2026-12-20', 'approved_words' => 'মাসিক সভা', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.coop_members.hand.store', $this->members[1]), ['approved_words' => ''] + $form)->assertSessionHasErrors('approved_words');
        $this->post(route('panel.coop_members.hand.store', $this->members[1]), $form)->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'coop_join')->where('party_id', $this->members[2]->getKey())->sole();
        $this->get(route('panel.coop_members.receipt', $voucher))->assertOk()->assertSee('মাসিক সভা')->assertSee('আব্দুল করিম')->assertSee('কোনো টাকা আসেনি বা যায়নি');
        $this->get(route('panel.coop_members.show', $this->members[1]))->assertSee('রহিমা বেগম-কে দেওয়া');
        $back = ['count' => '১', 'account_id' => $this->coopCash, 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()];
        $this->get(route('panel.coop_members.back', $this->members[1]))->assertOk()->assertSee('ধারা ১৫');
        $this->post(route('panel.coop_members.back.store', $this->members[1]), $back + ['yes' => '1'])->assertSessionHasErrors('count');
        CoopSettings::save($this->coop, ['kind' => 'unregistered']);
        $this->followingRedirects()->post(route('panel.coop_members.back.store', $this->members[1]), $back)->assertOk()->assertSee('হ্যাঁ, টাকা ফেরত দিচ্ছি');
        $this->post(route('panel.coop_members.back.store', $this->members[1]), $back + ['yes' => '1']);
        $this->assertSame([0, 2], [Shares::figures($this->members[1])['count'], Shares::figures($this->members[2])['count']]);
        $this->post(route('panel.coop_members.old.store', $this->members[3]), ['old_count' => '৫', 'old_paid' => '৪৫০', 'old_day' => '2026-12-01', 'old_key' => (string) Str::uuid()]);
        $this->assertSame([5, 450_00], [Shares::figures($this->members[3])['count'], Shares::figures($this->members[3])['paisa']]);
    }

    public function test_nobody_leaves_while_something_is_open(): void
    {
        $this->rules();
        $voucher = $this->buy(1, 1);
        $show = route('panel.coop_members.show', $this->members[1]);
        $this->get($show)->assertOk()->assertSee('আগে এগুলো মেটাতে হবে')->assertSee(route('panel.coop_members.hand', $this->members[1]));
        $this->post(route('panel.coop_members.end', $this->members[1]), ['day' => '2026-12-23'])->assertRedirect($show)->assertSessionHasErrors('end');
        $this->assertTrue(Members::isActive($this->members[1]));
        // Nor from the list of parties.
        $this->post(route('panel.parties.archive', $this->members[1]))->assertSessionHas('error');
        $this->post(route('panel.parties.role_close', [$this->members[1], 'member']));
        $this->assertTrue(Members::isActive($this->members[1]));
        Vouchers::reverse($voucher, 'ভুল করে লেখা হয়েছিল', $this->coopUserId);
        $this->post(route('panel.coop_members.end', $this->members[1]), ['day' => '2026-12-23', 'reason' => 'এলাকা ছেড়েছেন'])->assertSessionHasNoErrors();
        $this->assertFalse(Members::isActive($this->members[1]));
        $this->get($show)->assertOk()->assertSee('এলাকা ছেড়েছেন');
        $this->post(route('panel.coop_members.take.store', $this->members[1]), ['count' => '1', 'form_key' => (string) Str::uuid(), 'account_id' => $this->coopCash, 'day' => '2026-12-23'])->assertSessionHas('error');
        $this->post(route('panel.coop_members.resume', $this->members[1]))->assertSessionHas('success');
        $this->assertSame([true, 1], [Members::isActive($this->members[1]), Members::number($this->members[1])]);
    }

    public function test_groups_are_put_away_and_come_back(): void
    {
        $this->post(route('panel.coop_members.groups.store'), ['name' => 'বাজার'])->assertSessionHasNoErrors();
        $group = CoopGroup::query()->sole();
        Members::update($this->coop, $this->members[1], ['group_id' => (string) $group->getKey()], $this->coopUserId);
        $this->get(route('panel.coop_members.groups'))->assertOk()->assertSee('১ জন');
        $this->post(route('panel.coop_members.groups.store'), ['name' => 'বাজার'])->assertSessionHasErrors('name');
        $this->put(route('panel.coop_members.groups.update', $group), ['name' => 'বাজার পাড়া', 'collect_day' => '1'])->assertSessionHasNoErrors();
        $this->post(route('panel.coop_members.groups.archive', $group))->assertSessionHas('success');
        $this->assertNull(Members::row($this->members[1])->group_id);
        $this->post(route('panel.coop_members.groups.store'), ['name' => 'বাজার পাড়া'])->assertSessionHasNoErrors();
        $this->assertNull(CoopGroup::query()->sole()->archived_at);
    }

    public function test_who_may_see_and_do_what(): void
    {
        $this->rules();
        $voucher = $this->buy(1, 1);
        // Collects and writes members, sees no rules, hands nothing over and takes nothing back; without M10 there is no mobile.
        $this->asCoopStaff('data_entry', ['core.party.party.view', 'core.report.report.export']);

        foreach ([route('panel.coop_members.index'), route('panel.coop_members.show', $this->members[1]), route('panel.coop_members.print'), route('panel.coop_members.shares')] as $url) {
            $this->assertDoesNotMatchRegularExpression('/1711000501|১৭১১০০০৫০১/u', $this->get($url)->assertOk()->assertSee('আব্দুল করিম')->getContent(), $url);
        }

        $this->get(route('panel.coop_members.take', $this->members[1]))->assertOk()->assertDontSee('আগের খাতার শেয়ার');
        $this->get(route('panel.coop_members.print', ['mobiles' => 1]))->assertForbidden();
        $this->get(route('panel.coop_members.print', ['export' => 'xlsx']))->assertForbidden();
        foreach (['settings' => [], 'hand' => [$this->members[1]], 'back' => [$this->members[1]]] as $page => $with) {
            $this->get(route('panel.coop_members.'.$page, $with))->assertForbidden();
        }
        $this->post(route('panel.coop_members.receipt.undo', $voucher), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertForbidden();
        $this->asCoopStaff('viewer');
        $this->get(route('panel.coop_members.index'))->assertForbidden();
        $this->get(route('panel.coop_members.receipt', $voucher))->assertForbidden();
    }

    public function test_another_business_and_the_module_switched_off(): void
    {
        $this->rules();
        $voucher = $this->buy(1, 1);
        BusinessModule::query()->updateOrCreate(['business_id' => $this->coop->getKey(), 'module' => 'M49'], ['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.coop_members.index'))->getStatusCode());
        $other = BusinessSetup::create($this->coopOwner, ['name' => 'আরেক সমিতি', 'type' => 'cooperative', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->withSession([CurrentBusiness::SESSION_KEY => $other->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->coopOwner, $other);
        $this->get(route('panel.coop_members.index'))->assertOk()->assertDontSee('আব্দুল করিম');
        foreach (['show', 'edit', 'take', 'hand', 'certificate'] as $page) {
            $this->get(route('panel.coop_members.'.$page, $this->members[1]))->assertNotFound();
        }
        $this->get(route('panel.coop_members.receipt', $voucher))->assertNotFound();
    }

    public function test_every_page_in_english_without_missing_words(): void
    {
        $this->rules();
        $voucher = $this->buy(1, 6);
        $this->buy(2, 1);
        Members::update($this->coop, $this->members[1], ['group_id' => (string) Groups::save($this->coop, null, 'বাজার', 5)->getKey(), 'sms_ok' => true], $this->coopUserId);

        foreach (['registered', 'unregistered', 'licence'] as $kind) {
            CoopSettings::save($this->coop, ['kind' => $kind]);

            foreach (['bn', 'en'] as $lang) {
                $this->withSession(['locale' => $lang]);

                foreach ([['index'], ['create'], ['pick'], ['many'], ['groups'], ['settings'], ['print'], ['shares'], ['show', $this->members[1]], ['edit', $this->members[1]], ['take', $this->members[1]], ['hand', $this->members[1]], ['back', $this->members[1]], ['certificate', $this->members[1]], ['receipt', $voucher]] as $page) {
                    $html = $this->get(route('panel.coop_members.'.$page[0], $page[1] ?? []))->assertOk()->getContent();
                    $this->assertDoesNotMatchRegularExpression('/\b(coop_members|community_people)\.[a-z_]+/', strip_tags($html), $lang.' '.$page[0]);
                }
            }
        }
    }

    public function test_an_older_member_of_the_party_list_has_no_row_and_is_a_member(): void
    {
        $party = new Party(['name' => 'পুরোনো সদস্য']);
        $party->forceFill(['business_id' => $this->coop->getKey()])->save();
        $party->roles()->create(['role_key' => 'member']);
        $this->get(route('panel.coop_members.index'))->assertSee('১ জনের সদস্য নম্বর নেই');
        $this->post(route('panel.coop_members.numbers'))->assertSessionHas('success');
        $this->assertSame([6, false], [People::row($party)->number, Members::row($party)->exists]);
        $this->get(route('panel.coop_members.show', $party))->assertOk();
    }
}
