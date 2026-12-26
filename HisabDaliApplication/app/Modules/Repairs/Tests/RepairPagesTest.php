<?php

namespace App\Modules\Repairs\Tests;

use App\Models\BusinessModule;
use App\Modules\Repairs\Database\Seeders\RepairDemo;
use App\Modules\Repairs\Models\RepairFault;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\Repairs\Support\Faults;
use App\Modules\Repairs\Support\RepairSettings;
use App\Modules\Serials\Support\Serials;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M63.03 The pages of a repair from the form to the receipt in both languages, wrong input, who sees what, another shop, the list of faults, the settings, the report and the demo. Added by hand (batch 38). */
class RepairPagesTest extends TestCase
{
    use RefreshDatabase;
    use RepairSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRepairs();
    }

    public function test_a_whole_repair_from_the_form_to_the_receipt(): void
    {
        $this->clean($this->get('/panel/repairs/create?q=রহিম'))->assertSee('রহিম উদ্দিন')->assertSee('ফোনের লক বা পাসওয়ার্ড এখানে লিখবেন না');
        $this->assertSame(['ডিসপ্লে', 'ব্যাটারি', 'চার্জ হয় না', 'পানি পড়েছে', 'সফটওয়্যার', 'অন্য'], Faults::of($this->shop)->pluck('name_bn')->all());
        $fault = (string) Faults::of($this->shop)->first()->getKey();
        $form = ['form_key' => (string) Str::uuid(), 'name' => 'হাবিব মোল্লা', 'mobile' => '০১৭১১৫৫৬৬০১', 'kind' => 'phone', 'model' => 'Redmi 9', 'colour' => 'নীল', 'imei' => '৩৫৬৯৩৮০৩৫৬৪৩৮০৯', 'fault_id' => $fault, 'fault' => 'পড়ে গিয়েছিল', 'marks' => ['scratch', 'glass'], 'on' => 'yes', 'came' => ['sim' => 'given', 'memory' => 'kept', 'cover' => ''], 'due_on' => '2026-12-28', 'paid' => '৩০০', 'account_id' => $this->cash, 'worker' => 'কামাল', 'warranty_days' => '১৫'];
        $this->post('/panel/repairs', $form)->assertSessionHasNoErrors();
        $this->post('/panel/repairs', $form)->assertRedirect();
        $ticket = RepairTicket::query()->withoutGlobalScope('business')->sole();
        $url = '/panel/repairs/'.$ticket->getKey();
        $work = '/panel/repair_work/'.$ticket->getKey();
        $this->assertSame(['হাবিব মোল্লা', '356938035643809', 15, 'কামাল', null], [$ticket->name(), $ticket->imei, $ticket->warranty_days, $ticket->worker_name, $ticket->price_paisa]);
        $this->assertEquals(['sim' => 'given', 'memory' => 'kept'], $ticket->came);
        $this->assertSame([0, 300, 0], $this->sums($ticket));

        $this->post($work.'/step', ['step' => 'taken'])->assertSessionHas('success');
        $this->post($work.'/step', ['step' => 'looked'])->assertSessionHasErrors('form');
        $this->clean($this->get($work))->assertSee('গ্রাহক দামে রাজি হলে');
        $this->post($url.'/price', ['price' => '২৫০০'])->assertSessionHasNoErrors();
        $this->clean($this->get($url))->assertSee('গ্রাহক কী বললেন');
        $this->post($url.'/yes', ['yes' => '1', 'agreed_on' => '2026-12-26', 'agreed_how' => 'phone'])->assertSessionHasNoErrors();
        $this->post($work.'/step', ['step' => 'agreed'])->assertSessionHas('success');
        $this->post($work.'/parts', ['item_id' => (string) $this->display->getKey(), 'qty' => '১'])->assertSessionHasNoErrors();
        $this->post($work.'/parts', ['name' => 'আঠা', 'qty' => '১', 'rate' => '৫০'])->assertSessionHasNoErrors();
        $this->post($work.'/step', ['step' => 'fixing', 'wait' => '1'])->assertSessionHas('success');
        $this->post($work.'/step', ['step' => 'parts'])->assertSessionHas('success');
        $this->post($work.'/note', ['worker' => 'কামাল', 'found' => 'কানেক্টর ঢিলা'])->assertSessionHas('success');

        // The number stands as on the phone itself, a price with its commas.
        $this->get($url.'/slip')->assertSee('356938035643809');
        $this->get($work)->assertSee(Display::money($this->display->sell_price));

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            foreach (['', '/slip', '/slip?paper=thermal80', '/tag', '/edit', '/cancel'] as $page) {
                $this->clean($this->get($url.$page));
            }
            foreach (['/panel/repairs', '/panel/repairs/create', '/panel/repairs/create?party='.$ticket->party_id, '/panel/repairs/settings', '/panel/repair_faults', '/panel/repair_faults/create', '/panel/repair_faults/'.$fault.'/edit', '/panel/repair_work', $work, '/panel/repair_sms', '/panel/repair_sms/settings'] as $page) {
                $this->clean($this->get($page));
            }
            foreach (['open', 'ready', 'waiting', 'today', 'delivered', 'cancelled'] as $tab) {
                $this->clean($this->get('/panel/repairs?tab='.$tab));
            }
        }

        $this->withSession(['locale' => 'bn']);
        // The slip: number, thing, what stays here, the day, the words of the shop; no mobile.
        $this->get($url.'/slip')->assertSee('Redmi 9')->assertSee('মেমোরি কার্ড')->assertSee('৩০ দিনের মধ্যে')->assertSee('পাসওয়ার্ড এখানে লিখবেন না')->assertDontSee('1711556601')->assertDontSee('০১৭১১৫৫৬৬০১');
        $this->get($url.'/tag')->assertSee('Redmi 9')->assertSee('৩৮০৯')->assertDontSee('৩৫৬৯৩৮')->assertDontSee('হাবিব');

        foreach (['হাবিব' => true, '1' => true, '356938035643809' => true, '3809' => true, '01711556601' => true, 'নেই' => false] as $words => $there) {
            $page = $this->clean($this->get('/panel/repairs?q='.urlencode((string) $words)));
            $there ? $page->assertSee('হাবিব মোল্লা') : $page->assertDontSee('হাবিব মোল্লা');
        }

        $this->put($url, array_diff_key($form, ['form_key' => 1, 'paid' => 1]) + ['model' => 'Redmi 9'])->assertSessionHasNoErrors();
        $this->assertSame([250000, 'Redmi 9'], [$ticket->refresh()->price_paisa, $ticket->model]);
        $this->post($work.'/step', ['step' => 'fixing'])->assertSessionHas('success');
        $this->clean($this->get($url.'/give'))->assertSee('মেমোরি কার্ড')->assertSee('৳২,৫০০')->assertDontSee('সিম,');
        $part = $ticket->parts()->whereNotNull('item_id')->sole();
        $give = ['form_key' => (string) Str::uuid(), 'work' => '১২৫০', 'rates' => [(string) $part->getKey() => '১২০০'], 'paid' => '২০০০', 'account_id' => $this->cash, 'rest' => 'back'];
        $this->post($url.'/give', $give)->assertSessionHasNoErrors();
        $this->post($url.'/give', $give)->assertRedirect();
        $this->assertSame([2500, 2300, 200], $this->sums($ticket));
        $bill = $ticket->bills()->sole();

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            foreach (['/panel/repairs/receipt/'.$bill->getKey(), '/panel/repairs/receipt/'.$bill->getKey().'?paper=thermal80', $url, '/panel/repairs/create?again='.$ticket->getKey(), $work] as $page) {
                $this->clean($this->get($page));
            }
            foreach (['day', 'worker', 'fault', 'state'] as $by) {
                $this->clean($this->get('/panel/repairs/report?by='.$by));
            }
        }

        $this->withSession(['locale' => 'bn']);
        $this->get('/panel/repairs/receipt/'.$bill->getKey())->assertSee('১০-০১-২০২৭')->assertDontSee('1711556601');
        $this->post($url.'/pay', ['form_key' => (string) Str::uuid(), 'paid' => '২০১'])->assertSessionHasErrors('paid');
        $this->post($url.'/pay', ['form_key' => (string) Str::uuid(), 'paid' => '২০০'])->assertSessionHas('success');
        $this->post('/panel/repairs/undo/'.$bill->getKey(), ['reason' => 'ভুল'])->assertSessionHas('success');
        $this->assertSame('ready', $ticket->refresh()->state);
        $this->post($url.'/told')->assertSessionHas('success');
        $this->assertSame('2026-12-26', $ticket->refresh()->told_on->toDateString());
        $this->post($url.'/cancel', ['reason' => 'ভুল টিকিট', 'rest' => 'later'])->assertSessionHas('success');
        $this->clean($this->get($url))->assertSee('৳২,৫০০');
        $this->post($url.'/settle', ['rest' => 'back', 'account_id' => $this->cash])->assertSessionHas('success');
        $this->assertSame([0, 0], [$this->balance('1010'), $this->income()]);
        $this->get('/panel/repairs/report?by=fault&export=xlsx')->assertOk();
        $this->assertStringNotContainsString('হাবিব', $this->get('/panel/repairs/report?by=worker&export=csv')->assertOk()->getContent());
    }

    public function test_wrong_input_goes_back_to_its_box(): void
    {
        $post = fn (array $more) => $this->post('/panel/repairs', $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->rahim->getKey(), 'kind' => 'phone', 'model' => 'A12', 'fault' => 'চলে না']);
        $post(['kind' => 'car'])->assertSessionHasErrors('kind');
        $post(['model' => ''])->assertSessionHasErrors('model');
        $post(['fault' => ''])->assertSessionHasErrors('fault');
        $post(['imei' => '১২'])->assertSessionHasErrors('imei');
        $post(['due_on' => '2026-12-01'])->assertSessionHasErrors('due_on');
        $post(['price' => 'abc'])->assertSessionHasErrors('price');
        $post(['price' => '৫০০', 'paid' => '৬০০'])->assertSessionHasErrors('paid');
        $post(['party_id' => null, 'name' => ''])->assertSessionHasErrors('name');
        $post(['party_id' => null, 'name' => 'অন্য লোক', 'mobile' => '০১৭১১৫৫৬৬৮৮'])->assertSessionHasErrors('same_person');
        $post(['model' => ['x'], 'marks' => 'y', 'came' => ['sim' => ['z']]])->assertSessionHasErrors();
        $this->assertSame(0, RepairTicket::query()->withoutGlobalScope('business')->count());

        foreach (['/panel/repairs/create', '/panel/repairs/create?again=x', '/panel/repairs/create?party[]=1', '/panel/repairs?q[]=1'] as $page) {
            $this->clean($this->get($page));
        }

        $this->from('/panel/repairs/create')->followingRedirects()->post('/panel/repairs', ['form_key' => (string) Str::uuid(), 'name' => 'x', 'kind' => 'phone', 'model' => ['a'], 'marks' => ['glass'], 'came' => ['sim' => ['z']]])->assertOk();
    }

    public function test_who_repairs_sees_no_customer_price_or_dues(): void
    {
        $ticket = $this->steps($this->ticket(['price_paisa' => 234500, 'amount' => '345', 'imei' => '356938035643809']), 1);
        $this->only(['commerce.phone_shop.repair.work']);
        $work = '/panel/repair_work/'.$ticket->getKey();

        foreach (['/panel/repair_work', $work, '/panel/repair_work?step=looked'] as $url) {
            $this->clean($this->get($url))->assertSee('Samsung A12')->assertDontSee('রহিম')->assertDontSee('২,৩৪৫')->assertDontSee('৩৪৫')->assertDontSee('1711556688')->assertDontSee('৳')->assertDontSee('৩৫৬৯৩৮');
        }

        foreach (['', '/'.$ticket->getKey(), '/'.$ticket->getKey().'/slip', '/create', '/report', '/settings'] as $page) {
            $this->get('/panel/repairs'.$page)->assertForbidden();
        }

        $this->get('/panel/repair_sms')->assertForbidden();
        $this->post($work.'/step', ['step' => 'looked'])->assertSessionHas('success');
        $this->post($work.'/parts', ['item_id' => (string) $this->display->getKey(), 'qty' => '1', 'rate' => '5'])->assertSessionHasErrors('rate');
        $this->post($work.'/parts', ['item_id' => (string) $this->display->getKey(), 'qty' => '1'])->assertSessionHasNoErrors();
        $this->get($work)->assertDontSee('৳');
        $this->post($work.'/fail', ['why' => ''])->assertSessionHasErrors('why');
        $this->post($work.'/fail', ['why' => 'বোর্ড নষ্ট'])->assertSessionHas('success');
        $this->post($work.'/back')->assertSessionHas('success');
        $this->delete('/panel/repair_work/parts/'.$ticket->parts()->sole()->getKey())->assertSessionHas('success');
        $this->post('/panel/repairs/'.$ticket->getKey().'/price', ['price' => '1'])->assertForbidden();

        // Who takes in and hands back does not call off, set rules or keep money; no cost in the report.
        $this->only(['commerce.phone_shop.repair.view', 'commerce.phone_shop.repair.create']);
        $url = '/panel/repairs/'.$ticket->getKey();
        $this->clean($this->get($url))->assertSee('রহিম');
        $this->get($url.'/cancel')->assertForbidden();
        $this->post($url.'/settle')->assertForbidden();
        $this->get('/panel/repairs/settings')->assertForbidden();
        $this->post('/panel/repair_faults', ['name_bn' => 'x'])->assertForbidden();
        $this->get('/panel/repair_work')->assertForbidden();
        $this->clean($this->get('/panel/repairs/report'))->assertDontSee('কেনা দাম');
        $this->get('/panel/repairs/report?export=csv')->assertStatus(403);
    }

    public function test_another_shop_sees_nothing_and_without_the_module_no_page_opens(): void
    {
        $ticket = $this->ticket();
        ['business' => $other] = $this->signInOwner('electronics');
        BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M63'], ['enabled' => true]);

        foreach (['/panel/repairs/'.$ticket->getKey(), '/panel/repairs/'.$ticket->getKey().'/slip', '/panel/repair_work/'.$ticket->getKey(), '/panel/repairs/'.$ticket->getKey().'/give'] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->get('/panel/repairs')->assertOk()->assertDontSee('রহিম');
        $this->post('/panel/repairs', ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->rahim->getKey(), 'kind' => 'phone', 'model' => 'A12', 'fault' => 'চলে না'])->assertSessionHasErrors();
        $this->asOwner();
        BusinessModule::query()->where('business_id', $this->shop->getKey())->where('module', 'M63')->update(['enabled' => false]);
        $this->shop->unsetRelations();
        $this->freshAccess();
        $this->assertNotSame(200, $this->get('/panel/repairs')->getStatusCode());
    }

    public function test_the_list_of_faults_and_the_rules(): void
    {
        $this->post('/panel/repair_faults', ['name_bn' => 'স্পিকার', 'name_en' => 'Speaker', 'sort' => '৭'])->assertSessionHasNoErrors();
        $row = RepairFault::query()->withoutGlobalScope('business')->sole();
        $this->assertSame(7, $row->sort);
        $this->post('/panel/repair_faults', ['name_bn' => 'স্পিকার'])->assertSessionHasErrors('name_bn');
        $this->post('/panel/repair_faults', ['name_bn' => ''])->assertSessionHasErrors('name_bn');
        $this->put('/panel/repair_faults/'.$row->getKey(), ['name_bn' => 'মাইক', 'sort' => '1'])->assertSessionHasNoErrors();
        $this->post('/panel/repair_faults/'.$row->getKey().'/turn', ['on' => '0'])->assertSessionHas('success');
        $this->clean($this->get('/panel/repair_faults?show=off'))->assertSee('মাইক');
        $this->post('/panel/repair_faults/'.$row->getKey().'/turn', ['on' => '1'])->assertSessionHas('success');

        $this->put('/panel/repairs/settings', ['warranty_days' => '৭৩১'])->assertSessionHasErrors('warranty_days');
        $this->put('/panel/repairs/settings', ['warranty_days' => '৭', 'collect_days' => '০', 'terms' => 'শুক্রবার বন্ধ'])->assertSessionHasNoErrors();
        $this->assertSame([0, 7, 0, 'শুক্রবার বন্ধ'], array_slice(array_values(RepairSettings::of($this->shop->fresh())), 0, 4));
        $this->asOwner();
        $ticket = $this->ticket(['price_paisa' => 0]);
        $this->get('/panel/repairs/'.$ticket->getKey().'/slip')->assertSee('শুক্রবার বন্ধ')->assertDontSee('দিনের মধ্যে নিয়ে');
    }

    public function test_the_ticket_says_when_the_thing_was_sold_here(): void
    {
        if (! class_exists(Serials::class)) {
            $this->markTestSkipped('Serials (M63.01) is not there.');
        }

        \App\Modules\PhoneGoods\Support\PhoneBook::put($this->shop, $this->display, ['kind' => 'phone', 'brand' => 'নমুনা', 'model' => 'A12', 'number_kind' => 'serial', 'warranty_by' => 'shop', 'warranty_months' => 6], $this->by);
        Serials::add($this->shop, $this->display, [['number' => 'SN-0001-77']], null, $this->by);
        $ticket = $this->ticket(['imei' => 'sn 0001 77']);
        $this->clean($this->get('/panel/repairs/'.$ticket->getKey()))->assertSee('এই নম্বর দোকানের খাতায় আছে।')->assertSee('এখন কোনো ওয়ারেন্টি চলছে না।');
        // Sold with a warranty of six months.
        $unit = Serials::find($this->shop, 'SN000177');
        \App\Modules\Sales\Support\SalesService::createSale($this->shop, ['party_id' => (string) $this->rahim->getKey(), 'voucher_date' => '2026-12-26', 'items' => [['item_id' => (string) $this->display->getKey(), 'unit_id' => (string) $this->display->base_unit_id, 'qty' => '1', 'rate' => '1200', 'stock_location_id' => \App\Modules\Sales\Support\SalesForms::defaultStore($this->shop), 'serials' => [(string) $unit->getKey()]]]], $this->by);
        $this->clean($this->get('/panel/repairs/'.$ticket->getKey()))->assertSee('এই দোকান থেকে বিক্রি হয়েছে')->assertSee('২৬')->assertSee('warranty_claims/create?warranty=', false);
        $this->clean($this->get('/panel/repairs/'.$this->ticket(['imei' => 'SN999999'])->getKey()))->assertDontSee('এই নম্বর দোকানের খাতায় আছে।');
    }

    public function test_the_demo_is_whole_and_comes_once(): void
    {
        RepairDemo::fill($this->shop, $this->by);
        RepairDemo::fill($this->shop, $this->by);
        $this->assertSame(['fixing', 'given', 'taken', 'told'], RepairTicket::query()->withoutGlobalScope('business')->orderBy('step')->pluck('step')->all());

        foreach (['/panel/repairs', '/panel/repairs?tab=delivered', '/panel/repair_work', '/panel/repair_sms', '/panel/repairs/report?by=state'] as $url) {
            $this->clean($this->get($url));
        }
    }
}
