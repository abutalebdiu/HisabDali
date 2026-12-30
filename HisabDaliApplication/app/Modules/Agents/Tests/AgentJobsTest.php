<?php

namespace App\Modules\Agents\Tests;

use App\Models\AuditLog;
use App\Models\Union;
use App\Models\Upazila;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Support\AgentJobs;
use App\Modules\Agents\Support\Agents;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Agents\Support\AgentZones;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\Delivery\Models\DeliveryClass;
use App\Modules\Delivery\Models\DeliveryCode;
use App\Modules\Delivery\Support\DeliveryClasses;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\Locations\Database\Seeders\LocationSeeder;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M19.06 Who can be asked, one or all, taking, the code for the goods, the door, not given, back to the seller, time limits, and who sees what. Added by hand (batch 17). */
class AgentJobsTest extends TestCase
{
    use AgentTestSetup, RefreshDatabase;

    public function test_from_the_offer_to_the_buyers_code_with_the_books_of_the_seller(): void
    {
        $this->withDoorCode();
        $agent = $this->agent();
        $order = $this->packed();
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee('সোহেল রানা (DA-00001)')->assertSee('ফি ৳৬০')->assertDontSee('value="agent"', false);
        $this->post(route('panel.seller_orders.hand_over', $order), ['carrier_kind' => 'agent', 'carrier_name' => 'কেউ'])->assertSessionHasErrors('carrier_kind');
        $this->post(route('panel.order_agent.offer', $order), ['agent_id' => 'x'])->assertSessionHasErrors('agent_id');
        $this->post(route('panel.order_agent.offer', $order), ['agent_id' => (string) $agent->id])->assertSessionHas('success');
        $this->post(route('panel.order_agent.offer', $order), ['agent_id' => 'all'])->assertSessionHas('error');
        $job = AgentJob::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['offered', 6000, 60000, 5000, 'district'], [$job->state, $job->fee_paisa, $job->collect_paisa, $job->milli_kg, $job->tier]);
        $this->assertSame(2, $this->heard((string) $agent->user_id, 'agent.for_agent'));

        // Before taking it: where and how much, not who.
        $this->asAgent($agent);
        $this->get(route('agent.home'))->assertOk()->assertSee('সাভার → ধামরাই')->assertSee('৳৬০০')->assertDontSee('করিম মিয়া')->assertDontSee($order->number);
        $this->get(route('agent.jobs.show', $job))->assertOk()->assertDontSee('করিম মিয়া')->assertDontSee('কলেজ রোড')->assertDontSee('01712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮')->assertDontSee($order->number);
        $this->post(route('agent.jobs.take', $job))->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->get(route('agent.jobs.show', $job))->assertOk()->assertSee('করিম মিয়া')->assertSee('বাসা ৫, কলেজ রোড')->assertSee('০১৭১২৩৪৫৬৭৮');
        $code = (string) $job->refresh()->fetch_code;
        $this->assertMatchesRegularExpression('/^\d{4}$/', $code);
        $this->get(route('agent.jobs.show', $job))->assertDontSee(strtr($code, array_combine(str_split('0123456789'), mb_str_split('০১২৩৪৫৬৭৮৯'))).'</p>', false);

        // The seller sees the code and says it when the goods are given.
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee('পণ্য দেওয়ার কোড')->assertSee(strtr($code, array_combine(str_split('0123456789'), mb_str_split('০১২৩৪৫৬৭৮৯'))));
        $this->assertGreaterThan(0, $this->heard($this->ownerId, 'agent.for_seller'));
        $this->asAgent($agent);
        $this->post(route('agent.jobs.fetched', $job), ['code' => $code === '0000' ? '1111' : '0000'])->assertSessionHasErrors('code');
        $this->assertSame([1, SellerOrder::PACKED], [$job->refresh()->wrong_tries, $order->refresh()->state]);
        $this->post(route('agent.jobs.fetched', $job), ['code' => strtr($code, array_combine(str_split('0123456789'), mb_str_split('০১২৩৪৫৬৭৮৯')))])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame([SellerOrder::HANDED_OVER, 'agent', 'সোহেল রানা (DA-00001)', 'with_agent', null], [$order->state, $order->carrier_kind, $order->carrier_name, $job->refresh()->state, $job->fetch_code]);

        // At the door: the buyer's code.
        $door = (string) DeliveryCode::query()->withoutGlobalScopes()->where('seller_order_id', $order->id)->sole()->code;
        $this->post(route('agent.jobs.delivered', $job), ['proof_code' => $door === '9999' ? '8888' : '9999'])->assertSessionHasErrors('proof_code');
        $this->assertSame(1, DeliveryCode::query()->withoutGlobalScopes()->sole()->wrong_tries);
        $this->post(route('agent.jobs.delivered', $job), ['proof_code' => $door])->assertSessionHasNoErrors()->assertSessionHas('status');
        $order->refresh();
        $this->assertSame([SellerOrder::DELIVERED, 'due', 'delivered', 6000, 'due'], [$order->state, $order->payment_state, $job->refresh()->state, $job->earned_paisa, $job->fee_state]);
        $this->assertSame([60000, 'carried', 'agent', 'code'], [SellerOrders::leftToPay($this->business, $order), CodRecords::of($order)->state, CodRecords::of($order)->carrier_kind, DeliveryCode::query()->withoutGlobalScopes()->sole()->proof]);
        $this->assertSame([95, 0], $this->stock());
        $this->assertSame((string) $this->business->id, (string) $order->sale->business_id);
        $this->assertSame((string) $agent->user_id, (string) $order->steps()->where('action', 'delivered')->value('user_id'));
        foreach (['commerce.seller.agent_job.taken', 'commerce.seller.agent_job.fetched', 'commerce.seller.order.delivered'] as $event) {
            $this->assertSame([(string) $this->business->id, (string) $agent->user_id], AuditLog::query()->withoutGlobalScopes()->where('event', $event)->get()->map(fn ($l) => [(string) $l->business_id, (string) $l->actor_user_id])->sole(), $event);
        }

        // Over: the buyer is nobody the agent knows any more.
        $this->get(route('agent.jobs.show', $job))->assertOk()->assertSee('পাওনা')->assertDontSee('করিম মিয়া')->assertDontSee('কলেজ রোড')->assertDontSee('০১৭১২৩৪৫৬৭৮');
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee('ক্রেতাকে দিয়েছেন। ফি ৳৬০');
    }

    public function test_all_are_asked_and_the_first_has_it(): void
    {
        [$a, $b, $c] = [$this->agent('আলম'), $this->agent('বাবু'), $this->agent('চঞ্চল')];
        $job = AgentJobs::offer($this->business, $this->packed(), null, $this->ownerId);
        $this->assertSame(3, $job->offers()->count());
        $this->asAgent($c);
        $this->post(route('agent.jobs.refuse', $job))->assertRedirect(route('agent.home'));
        $this->get(route('agent.jobs.show', $job))->assertNotFound();
        $this->asAgent($a);
        $this->post(route('agent.jobs.take', $job))->assertSessionHasNoErrors();
        $this->asAgent($b);
        $this->get(route('agent.home'))->assertOk()->assertSee('এখন নতুন কাজ নেই');
        $this->post(route('agent.jobs.take', $job))->assertNotFound();
        $this->assertSame([(string) $a->id, ['missed', 'no', 'taken']], [(string) $job->refresh()->delivery_agent_id, $job->offers()->orderBy('state')->pluck('state')->all()]);

        // Nobody wants the next one, then one is taken and given up.
        $job = AgentJobs::offer($this->business, $order = $this->packed(1), null, $this->ownerId);
        foreach ([$a, $b, $c] as $agent) {
            AgentJobs::refuse($agent, $job, 'দূরে');
        }
        $this->assertSame('refused', $job->refresh()->state);
        $job = $this->taken($b, $order);
        $this->asAgent($b);
        $this->post(route('agent.jobs.give_up', $job))->assertSessionHasErrors('reason');
        $this->post(route('agent.jobs.give_up', $job), ['reason' => 'মোটরসাইকেল নষ্ট'])->assertSessionHasNoErrors();
        $this->assertSame(['given_up', SellerOrder::PACKED], [$job->refresh()->state, $order->refresh()->state]);
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee('মোটরসাইকেল নষ্ট');
    }

    public function test_only_agents_who_fit_are_offered(): void
    {
        $order = $this->packed();
        $ok = $this->agent('ঠিক আছে');
        $onlySavar = $this->agent('শুধু সাভার', ['zones' => ['সাভার' => []]]);
        $foot = $this->agent('হেঁটে', ['transport' => 'foot']);
        $poor = $this->agent('কম টাকা', ['cash' => 500]);
        $resting = $this->agent('ছুটিতে');
        Agents::rest($resting, true);
        $paused = $this->agent('থামানো');
        Agents::decide($paused, 'pause', 'অভিযোগ', $this->ownerId);
        $names = fn () => AgentJobs::choices($this->business, $order->refresh())['agents']->map(fn ($r) => $r->agent->name)->sort()->values()->all();
        $this->assertSame(['ঠিক আছে', 'হেঁটে'], $names());

        // Heavier than somebody on foot can carry, and more for each kilo above five.
        $heavy = $this->packed(8);
        $this->assertSame([['ঠিক আছে'], 7500], [AgentJobs::choices($this->business, $heavy)['agents']->map(fn ($r) => $r->agent->name)->all(), AgentJobs::choices($this->business, $heavy)['route']['fee_paisa']]);

        // One job at a time; the seller's own people and the buyer never.
        $busy = $this->agent('ব্যস্ত', ['jobs' => 1]);
        $this->taken($busy, $this->packed(1));
        $owner = $this->agent('মালিক');
        $owner->forceFill(['user_id' => $this->ownerId])->save();
        $this->assertSame(['ঠিক আছে', 'হেঁটে'], $names());

        // Another district, pesticide-like goods and a switched-off service: nobody.
        $far = $this->packed(1, ['district' => 'gazipur', 'upazila' => 'কালিয়াকৈর']);
        $this->assertNull(AgentJobs::choices($this->business, $far)['route']);
        DeliveryClass::query()->create(['key' => 'normal', 'name_bn' => 'সাধারণ', 'name_en' => 'Normal', 'agent' => 'no', 'sort' => 1, 'apart' => []]);
        DeliveryClasses::forget();
        $this->assertSame([], $names());
        $this->assertSame(['own', 'courier', 'other'], DeliveryClasses::carriers($order));
        DeliveryClass::query()->update(['agent' => 'yes']);
        DeliveryClasses::forget();
        $this->assertNotSame([], $names());
        AgentSettings::fake(['enabled' => 0]);
        $this->assertSame([], $names());
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertDontSee('কাজটা নিতে বলুন');
    }

    public function test_a_union_in_the_address_counts(): void
    {
        $this->seed(LocationSeeder::class);
        $dhamrai = Upazila::findByDistrictKey('dhaka', 'ধামরাই');
        foreach ([['কুল্লা', 'Kulla'], ['সোমভাগ', 'Sombhag']] as [$bn, $en]) {
            // Since batch 50 the seeder brings all unions; this name in English is what the test looks for.
            Union::query()->updateOrCreate(['upazila_id' => $dhamrai->id, 'type' => 'union', 'name_bn' => $bn], ['name_en' => $en]);
        }
        $agent = $this->agent('কুল্লার লোক', ['zones' => ['সাভার' => [], 'ধামরাই' => ['কুল্লা ইউনিয়ন']]]);
        $this->assertSame(['কুল্লা', null, 'সোমভাগ'], [AgentZones::unionIn('dhaka', 'ধামরাই', 'গ্রাম কেলিয়া, কুল্লা ইউনিয়ন'), AgentZones::unionIn('dhaka', 'ধামরাই', 'কলেজ রোড'), AgentZones::unionIn('dhaka', 'ধামরাই', 'Sombhag Bazar')]);
        $this->assertCount(1, AgentJobs::choices($this->business, $this->packed(1, ['address' => 'গ্রাম কেলিয়া, কুল্লা']))['agents']);
        $this->assertCount(0, AgentJobs::choices($this->business, $this->packed(1, ['address' => 'সোমভাগ বাজার']))['agents']);
        // Not known: the seller is told to look.
        $this->assertCount(1, AgentJobs::choices($this->business, $order = $this->packed(1))['agents'][0]->unions);
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee('ঠিকানাটা মিলিয়ে নিন');
    }

    public function test_without_a_code_a_picture_and_a_reason(): void
    {
        $this->withDoorCode();
        $agent = $this->agent();
        $job = $this->carried($agent);
        $this->asAgent($agent);
        $this->get(route('agent.jobs.show', $job))->assertOk()->assertSee('ক্রেতার কোড লিখুন');
        $this->post(route('agent.jobs.delivered', $job))->assertSessionHasErrors(['photo', 'proof_code']);
        $this->post(route('agent.jobs.delivered', $job), ['proof_why' => 'ফোন বন্ধ ছিল'])->assertSessionHasErrors('photo');
        $this->post(route('agent.jobs.delivered', $job), ['photo' => $this->picture()])->assertSessionHasErrors('proof_code');
        $this->post(route('agent.jobs.delivered', $job), ['photo' => $this->picture(), 'proof_why' => 'ফোন বন্ধ ছিল'])->assertSessionHasNoErrors();
        $this->assertSame(['delivered', 'why'], [$job->refresh()->state, DeliveryCode::query()->withoutGlobalScopes()->sole()->proof]);
        $this->get(route('agent.jobs.photo', $job))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // The seller sees the picture, another agent, another shop and a visitor do not.
        $url = route('panel.order_agent.photo', [$job->seller_order_id, $job]);
        $this->asSeller();
        $this->get($url)->assertOk();
        $other = $this->agent('অন্য জন');
        $this->asAgent($other);
        $this->get(route('agent.jobs.photo', $job))->assertNotFound();
        $this->get(route('agent.jobs.show', $job))->assertNotFound();
        $stranger = $this->seller();
        $this->backAs($stranger);
        $this->get($url)->assertNotFound();
        $this->post(route('panel.order_agent.withdraw', $job->seller_order_id))->assertNotFound();
        $this->signInAdmin(['support']);
        $this->get(route('admin.delivery_agents.photo', [$agent, $job]))->assertForbidden();
        $this->signInAdmin(['operations']);
        $this->get(route('admin.delivery_agents.show', $agent))->assertOk()->assertSee(route('admin.delivery_agents.photo', [$agent, $job]))->assertDontSee('করিম মিয়া');
        $this->get(route('admin.delivery_agents.photo', [$agent, $job]))->assertOk();
        $this->get(route('admin.delivery_agents.photo', [$other, $job]))->assertNotFound();
    }

    public function test_not_given_three_times_goes_back_and_the_seller_confirms(): void
    {
        ShopRules::fake(['door_code' => false, 'delivery_tries' => 2]);
        AgentSettings::fake(['enabled' => 1, 'back_percent' => 50]);
        $agent = $this->agent();
        $order = $this->packed(8);
        $job = $this->carried($agent, $order);
        $this->asAgent($agent);
        $this->post(route('agent.jobs.not_given', $job), ['try_reason' => 'away'])->assertSessionHasErrors('next_on');
        $this->post(route('agent.jobs.not_given', $job), ['try_reason' => 'away', 'next_on' => now('Asia/Dhaka')->addDay()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('with_agent', $job->refresh()->state);
        $this->post(route('agent.jobs.not_given', $job), ['try_reason' => 'no_answer', 'try_note' => 'তিনবার ফোন'])->assertSessionHasNoErrors();
        $this->assertSame(['returning', 'away', SellerOrder::HANDED_OVER], [$job->refresh()->state, $job->back_kind, $order->refresh()->state]);
        $this->get(route('agent.jobs.show', $job))->assertOk()->assertSee('পণ্য বিক্রেতাকে ফেরত দিন');

        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $order))->assertOk()->assertSee('পণ্য ফেরত আনছেন')->assertSee('তিনবার ফোন')->assertDontSee('name="try_reason"', false);
        $this->post(route('panel.seller_orders.came_back', $order), ['kind' => 'away', 'reason' => 'পাওয়া যায়নি'])->assertSessionHas('success');
        // Half of ৳75, whole taka.
        $this->assertSame(['returned', 3700, 'due', 0], [$job->refresh()->state, $job->earned_paisa, $job->fee_state, $job->collect_paisa]);
        $this->assertSame([[100, 0], 'nothing'], [$this->stock(), CodRecords::of($order)->state]);
    }

    public function test_the_buyer_does_not_want_it_and_no_fee_for_that_at_the_start(): void
    {
        $agent = $this->agent();
        $job = $this->carried($agent);
        $this->asAgent($agent);
        $this->post(route('agent.jobs.bring_back', $job), ['kind' => 'seller', 'reason' => 'x'])->assertSessionHasErrors(['kind', 'reason']);
        $this->post(route('agent.jobs.bring_back', $job), ['kind' => 'buyer', 'reason' => 'দাম বেশি মনে হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame('returning', $job->refresh()->state);
        SellerOrders::cameBack($this->business, $job->order, 'ফেরত', [], $this->ownerId, 'buyer');
        $this->assertSame(['returned', 0, 'none'], [$job->refresh()->state, $job->earned_paisa, $job->fee_state]);
    }

    public function test_time_limits_taking_back_and_another_way(): void
    {
        $agent = $this->agent();
        $job = AgentJobs::offer($this->business, $order = $this->packed(), (string) $agent->id, $this->ownerId);
        $this->assertSame(['offers' => 0, 'fetches' => 0], AgentJobs::run());
        $this->travel(4)->hours();
        $this->asAgent($agent);
        $this->get(route('agent.home'))->assertOk()->assertSee('এখন নতুন কাজ নেই');
        $this->post(route('agent.jobs.take', $job))->assertSessionHasErrors('agent');
        $this->assertSame(['offers' => 1, 'fetches' => 0], AgentJobs::run());
        $this->assertSame('late', $job->refresh()->state);

        $job = $this->taken($agent, $order);
        $this->travel(25)->hours();
        $this->assertSame(['offers' => 0, 'fetches' => 1], AgentJobs::run());
        $this->assertSame(['late', null, SellerOrder::PACKED], [$job->refresh()->state, $job->fetch_code, $order->refresh()->state]);

        // The seller takes it back, or simply sends it another way.
        $job = $this->taken($agent, $order);
        $this->asSeller();
        $this->post(route('panel.order_agent.withdraw', $order))->assertSessionHas('success');
        $this->assertSame('withdrawn', $job->refresh()->state);
        $job = $this->taken($agent, $order);
        $this->post(route('panel.seller_orders.hand_over', $order), ['carrier_kind' => 'own'])->assertSessionHas('success');
        $this->assertSame(['withdrawn', 'own'], [$job->refresh()->state, $order->refresh()->carrier_kind]);

        // A cancelled order takes its job along.
        $job = $this->taken($agent, $order = $this->packed(1));
        SellerOrders::cancel($this->business, $order, 'ক্রেতা চান না', null, 'buyer');
        $this->assertSame(['withdrawn', 'ক্রেতা চান না'], [$job->refresh()->state, $job->over_why]);
        $this->asAgent($agent);
        $this->get(route('agent.jobs.show', $job))->assertOk()->assertDontSee('করিম মিয়া');
        $this->post(route('agent.jobs.fetched', $job), ['code' => '1234'])->assertSessionHasErrors('agent');
    }

    public function test_the_code_for_the_goods_locks_and_the_seller_takes_a_new_one(): void
    {
        $agent = $this->agent();
        $job = $this->taken($agent);
        $wrong = (string) $job->fetch_code === '0000' ? '1111' : '0000';
        $this->asAgent($agent);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('agent.jobs.fetched', $job), ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post(route('agent.jobs.fetched', $job), ['code' => (string) $job->fetch_code])->assertSessionHasErrors('code');
        $this->get(route('agent.jobs.show', $job))->assertOk()->assertSee('বিক্রেতাকে নতুন কোড নিতে বলুন');
        $staff = $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.seller_orders.show', $job->seller_order_id))->assertOk()->assertDontSee('পণ্য দেওয়ার কোড');
        $this->post(route('panel.order_agent.code', $job->seller_order_id))->assertForbidden();
        $this->asSeller();
        $this->post(route('panel.order_agent.code', $job->seller_order_id))->assertSessionHas('success');
        $this->asAgent($agent);
        $this->post(route('agent.jobs.fetched', $job), ['code' => (string) $job->refresh()->fetch_code])->assertSessionHasNoErrors();
        $this->assertSame('with_agent', $job->refresh()->state);
    }

    public function test_the_buyer_sees_who_brings_it_and_pays_nothing_more(): void
    {
        $this->withDoorCode();
        $agent = $this->agent();
        $buyer = $this->asBuyer();
        $this->add('5');
        $part = $this->place(600)->parts()->withoutGlobalScope('business')->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        $job = $this->carried($agent, SellerOrders::pack($this->business, $part, $this->ownerId));
        $this->asBuyer($buyer);
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee('সোহেল রানা (DA-00001)')->assertSee('আপনার কোড');
        $this->assertNotNull(DoorCodes::forBuyer($part->refresh()));
        // An agent never carries what they bought.
        $agent->forceFill(['user_id' => $buyer->id])->save();
        $this->add('1');
        $own = $this->place(160)->parts()->withoutGlobalScope('business')->sole();
        SellerOrders::accept($this->business, $own, $this->ownerId);
        $this->assertCount(0, AgentJobs::choices($this->business, SellerOrders::pack($this->business, $own, $this->ownerId))['agents']);
        $this->assertSame('with_agent', $job->refresh()->state);
    }

    /** Review of batch 50: with all unions on the list many have the name of their upazila, which most addresses end with. */
    public function test_the_name_of_the_upazila_is_not_taken_for_a_union(): void
    {
        $this->seed(LocationSeeder::class);
        $this->assertNull(AgentZones::unionIn('dhaka', 'সাভার', 'বাড়ি ৫, কলেজ রোড, সাভার, ঢাকা'));
        $this->assertNull(AgentZones::unionIn('barguna', 'আমতলী', 'Main Road, Amtali'));
        $this->assertSame(['আমতলী', 'আমতলী'], [AgentZones::unionIn('barguna', 'আমতলী', 'আমতলী ইউনিয়ন, আমতলী'), AgentZones::unionIn('barguna', 'আমতলী', 'Amtali Union')]);

        // A union got another name: the agent's own words and the address may say the old one.
        Union::query()->where('name_bn', 'কুল্লা')->sole()->update(['name_bn' => 'নতুন কুল্লা']);
        $agent = $this->agent('কুল্লার লোক', ['zones' => ['সাভার' => [], 'ধামরাই' => ['কুল্লা ইউনিয়ন']]]);
        $this->assertCount(1, AgentJobs::choices($this->business, $this->packed(1, ['address' => 'গ্রাম কেলিয়া, কুল্লা']))['agents']);
    }
}
