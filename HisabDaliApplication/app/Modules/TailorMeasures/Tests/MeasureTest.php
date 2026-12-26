<?php

namespace App\Modules\TailorMeasures\Tests;

use App\Models\AuditLog;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorMeasures\Models\TailorMeasure;
use App\Modules\TailorMeasures\Support\Figures;
use App\Modules\TailorMeasures\Support\Garments;
use App\Modules\TailorMeasures\Support\Measures;
use App\Modules\TailorOrders\Tests\TailorSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M62.02 Measurements: halves and Bangla digits, encrypted, the last five, an order keeps its own copy, erased when asked and after two years, who may see them; the list of clothes. Added by hand (batch 37). */
class MeasureTest extends TestCase
{
    use RefreshDatabase;
    use TailorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTailor();
    }

    private function measure(string $length, string $who = '', string $day = '2026-12-26'): TailorMeasure
    {
        return Measures::save($this->shop, $this->malek, $this->panjabi, $who, Figures::of($this->panjabi, ['length' => $length, 'chest' => '42']), $day, $this->by);
    }

    public function test_figures_are_read_in_halves_quarters_and_bangla_digits(): void
    {
        foreach (['40' => 160, '40.5' => 162, '৪০.৫' => 162, '40½' => 162, '৪০½' => 162, '40 1/2' => 162, '15¼' => 61, '15.75' => 63, '৪০ ইঞ্চি' => 160, '½' => 2, '40.50' => 162] as $typed => $quarters) {
            $this->assertSame($quarters, Figures::parse((string) $typed), (string) $typed);
        }
        foreach (['40.3', 'চল্লিশ', '40½.5', '-3', '401/2', '4.1.2', ''] as $typed) {
            $this->assertNull(Figures::parse($typed), $typed);
        }

        $this->assertSame(['৪০½', '১৫¼', '½', '৪০'], array_map(Figures::show(...), [162, 61, 2, 160]));
    }

    public function test_they_are_encrypted_the_last_five_stay_and_the_log_has_no_figure(): void
    {
        foreach (range(1, 7) as $i) {
            $this->measure((string) (40 + $i), '', '2026-12-'.(10 + $i));
        }
        $this->measure('47', '', '2026-12-17');
        $rows = Measures::of($this->shop, (string) $this->malek->getKey());
        $this->assertSame([188, 184, 180, 176, 172], $rows->map(fn ($r) => $r->figures['places'][0]['q'])->all());
        $this->measure('30', 'ছেলে');
        $this->assertCount(2, Measures::latest($this->shop, (string) $this->malek->getKey()));

        $raw = (string) DB::table('tailor_measures')->value('figures');
        $this->assertStringNotContainsString('chest', $raw);
        $this->assertStringNotContainsString('figures', $rows->first()->toJson());
        $logs = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'commerce.tailoring.measure.%')->get();
        $this->assertNotEmpty($logs);
        $this->assertStringNotContainsString('chest', $logs->toJson());
        $this->assertDoesNotMatchRegularExpression('/"(places|figures|q)"/', $logs->toJson());
    }

    public function test_an_order_keeps_its_own_copy_and_starts_with_the_last_ones(): void
    {
        $this->measure('40');
        $order = $this->order([$this->sew($this->panjabi), $this->sew($this->panjabi, 1, ['for_whom' => 'ছেলে', 'figures' => ['length' => '৩০.৫'], 'sit' => 'ঢিলা']), $this->sew($this->pyjama)]);
        $this->assertSame([['লম্বা', '৪০'], ['বুক', '৪২']], Figures::rows($order->lines[0]->figures));
        $this->assertSame([['লম্বা', '৩০½']], Figures::rows($order->lines[1]->figures));
        $this->assertNull($order->lines[2]->figures);
        $this->assertSame('ঢিলা', Measures::last($this->shop, (string) $this->malek->getKey(), (string) $this->panjabi->getKey(), 'ছেলে')->figures['sit']);
        $this->measure('44');
        $this->assertSame('৪০', Figures::rows($order->lines()->first()->figures)[0][1]);
        $this->assertStringNotContainsString('chest', (string) DB::table('tailor_order_lines')->orderBy('position')->value('figures'));

        // Erased when he asks: what is being sewn keeps its copy until it is given.
        $done = $this->steps($this->order([$this->sew($this->panjabi)]));
        $this->give($done);
        Measures::erase($this->shop, $this->malek);
        $this->assertSame(0, TailorMeasure::query()->withoutGlobalScope('business')->count());
        $this->assertNull($done->lines()->first()->figures);
        $this->assertNotNull($order->lines()->first()->figures);
        $this->steps($order);
        $this->give($order);
        Measures::purge();
        $this->assertNull($order->lines()->first()->figures);
    }

    public function test_after_two_years_without_an_order_they_go(): void
    {
        $this->measure('40');
        $other = $this->customer('সেলিনা বেগম', '+8801711556688');
        Measures::save($this->shop, $other, $this->pyjama, '', Figures::of($this->pyjama, ['length' => '38']), null, $this->by);
        $this->clock('2028-06-01 11:00');
        $this->order([$this->sew($this->pyjama)]);
        $this->clock('2028-12-27 11:00');
        $this->assertSame(1, Measures::purge());
        $this->assertSame([(string) $this->malek->getKey()], TailorMeasure::query()->withoutGlobalScope('business')->pluck('party_id')->all(), 'he ordered since');
    }

    public function test_the_pages_with_bangla_digits_and_only_for_who_may(): void
    {
        $url = '/panel/tailor_measures/'.$this->malek->getKey();
        $this->clean($this->get($url.'/create?garment='.$this->panjabi->getKey()));
        $this->post($url, ['garment_id' => (string) $this->panjabi->getKey(), 'figures' => ['length' => '৪০.৫', 'chest' => '৪২']])->assertRedirect($url);
        $this->clean($this->get($url))->assertSee('৪০½')->assertDontSee('1711556677');
        $this->post($url, ['garment_id' => (string) $this->panjabi->getKey(), 'figures' => ['length' => '৪০.৩']])->assertSessionHasErrors('figures.length');
        $this->post($url, ['garment_id' => (string) $this->panjabi->getKey(), 'figures' => []])->assertSessionHasErrors('figures');
        $row = TailorMeasure::query()->withoutGlobalScope('business')->sole();
        $this->clean($this->get('/panel/tailor_measures/slip/'.$row->getKey()))->assertSee('৪০½')->assertDontSee('1711556677');
        $this->clean($this->get('/panel/tailor_measures?q=মালেক'))->assertSee('আবদুল মালেক');

        foreach (['', '/create?garment='.$this->panjabi->getKey()] as $more) {
            $this->clean($this->withSession(['locale' => 'en'])->get($url.$more));
        }
        $this->clean($this->get('/panel/tailor_settings'));
        $this->clean($this->get('/panel/tailor_garments/'.$this->panjabi->getKey().'/edit'));

        // A new customer: a name that is there needs a number.
        $this->post('/panel/tailor_measures/customer', ['name' => 'আবদুল মালেক'])->assertSessionHasErrors('name');
        $this->post('/panel/tailor_measures/customer', ['name' => 'অন্য জন', 'mobile' => '০১৭১১৫৫৬৬৭৭'])->assertSessionHasErrors('same_person');
        $this->post('/panel/tailor_measures/customer', ['name' => 'নতুন একজন', 'mobile' => '০১৭১১৫৫৬৬৯৯'])->assertRedirect();

        // Who takes orders without the right to see figures.
        $order = $this->order([$this->sew($this->panjabi)]);
        $this->only(['commerce.tailoring.order.view', 'commerce.tailoring.order.create', 'commerce.tailoring.work.manage']);
        $this->get($url)->assertForbidden();
        $this->get('/panel/tailor_measures/slip/'.$row->getKey())->assertForbidden();
        $this->get('/panel/tailor_work/'.$order->getKey().'/slip')->assertForbidden();

        foreach (['/panel/tailor_orders/'.$order->getKey(), '/panel/tailor_work/'.$order->getKey(), '/panel/tailor_orders/create?party='.$this->malek->getKey(), '/panel/tailor_orders/'.$order->getKey().'/memo'] as $page) {
            $this->clean($this->get($page))->assertDontSee('৪০½')->assertDontSee('40.5');
        }

        // Another shop does not find them.
        ['business' => $other] = $this->signInOwner('clothing');
        \App\Models\BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M62'], ['enabled' => true]);
        $this->get($url)->assertNotFound();
        $this->get('/panel/tailor_measures/slip/'.$row->getKey())->assertNotFound();
        $this->delete($url)->assertNotFound();
        $this->assertSame(1, TailorMeasure::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_list_of_clothes(): void
    {
        // The three of the setup stand; the rest of the list comes with one press, without prices.
        $this->post('/panel/tailor_garments/start')->assertRedirect('/panel/tailor_garments');
        $all = Garments::of($this->shop);
        $this->assertCount(8, $all);
        $this->assertSame(0, Garments::start($this->shop, $this->by));
        $this->assertNull($all->firstWhere('key', 'borka')->wage_paisa);

        $this->post('/panel/tailor_garments', ['name_bn' => 'কোট', 'wage' => '১,২০০', 'days' => '১০', 'places' => ['length'], 'own_places' => 'কলারের চওড়া, বুক'])->assertRedirect();
        $coat = TailorGarment::query()->withoutGlobalScope('business')->where('name_bn', 'কোট')->sole();
        $this->assertSame([120000, 10, ['লম্বা', 'বুক', 'কলারের চওড়া']], [$coat->wage_paisa, $coat->days, collect($coat->fields)->sortBy(fn ($f) => ['length' => 0, 'chest' => 1][$f['key']] ?? 2)->pluck('bn')->values()->all()]);
        $this->post('/panel/tailor_garments', ['name_bn' => 'কোট', 'days' => '3', 'places' => ['length']])->assertSessionHasErrors('name_bn');
        $this->post('/panel/tailor_garments', ['name_bn' => 'টুপি', 'days' => '3'])->assertSessionHasErrors('places');
        $this->post('/panel/tailor_garments/'.$coat->getKey().'/turn', ['on' => '0'])->assertRedirect();
        $this->assertFalse($coat->refresh()->active);
        $this->clean($this->get('/panel/tailor_garments?show=off'))->assertSee('কোট');
        $this->clean($this->withSession(['locale' => 'en'])->get('/panel/tailor_garments'));
        $this->put('/panel/tailor_settings', ['measure_months' => '১২', 'closed_days' => ['5'], 'day_orders' => '৪', 'fitting_days' => '৭', 'terms' => 'নিজের কথা'])->assertRedirect();
        $this->assertSame([12, [5], 4, 7], array_values(array_intersect_key(\App\Modules\TailorMeasures\Support\TailorSettings::of($this->shop->fresh()), ['measure_months' => 1, 'closed_days' => 1, 'day_orders' => 1, 'fitting_days' => 1])));
    }

    /** The session is a plain table: what comes back into a refused form lies there encrypted. */
    public function test_a_refused_form_keeps_the_figures_only_sealed(): void
    {
        $kept = function (): string {
            $old = (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('৩৭.৫', $old);
            $this->assertStringNotContainsString('37.5', $old);
            $this->assertStringNotContainsString('খুব ঢিলা', $old);

            return $old;
        };
        $url = '/panel/tailor_measures/'.$this->malek->getKey();
        $this->measure('40');
        $typed = ['garment_id' => (string) $this->panjabi->getKey(), 'figures' => ['length' => '৩৭.৫', 'chest' => ''], 'sit' => 'খুব ঢিলা'];

        // Refused by the rules, and by the service.
        foreach ([['measured_on' => 'x'], ['measured_on' => '2027-02-01'], ['figures' => ['length' => '৩৭.৫', 'chest' => '৪০.৩']]] as $wrong) {
            $this->from($url.'/create')->post($url, $wrong + $typed)->assertRedirect($url.'/create')->assertSessionHasErrors();
            $kept();
            $this->clean($this->get($url.'/create?garment='.$this->panjabi->getKey()))->assertSee('value="৩৭.৫"', false)->assertSee('খুব ঢিলা')->assertDontSee('value="৪২"', false);
            $kept();
        }

        // The form of an order: rules, service, another row, and a change.
        $line = ['garment_id' => (string) $this->panjabi->getKey(), 'figures' => ['length' => '৩৭.৫'], 'sit' => 'খুব ঢিলা', 'model' => 'কলার গোল'];
        $form = ['form_key' => (string) \Illuminate\Support\Str::uuid(), 'party_id' => (string) $this->malek->getKey(), 'lines' => [$line]];

        foreach ([['paid' => 'x'], ['due_on' => '2026-12-01'], ['more' => '1'], ['lines' => [['cloth' => 'shop', 'cloth_item_id' => (string) $this->cloth->getKey(), 'cloth_qty' => '5000'] + $line]]] as $wrong) {
            $this->from('/panel/tailor_orders/create')->post('/panel/tailor_orders', $wrong + $form)->assertRedirect('/panel/tailor_orders/create');
            $this->assertStringContainsString('কলার গোল', $kept());
            $this->clean($this->get('/panel/tailor_orders/create'))->assertSee('value="৩৭.৫"', false)->assertSee('খুব ঢিলা')->assertSee('কলার গোল');
        }

        $order = $this->order([$this->sew($this->panjabi)]);
        $edit = '/panel/tailor_orders/'.$order->getKey();
        $this->from($edit.'/edit')->put($edit, ['due_on' => '2026-12-01', 'lines' => [(string) $order->lines[0]->getKey() => ['figures' => ['length' => '৩৭.৫'], 'sit' => 'খুব ঢিলা']]])->assertRedirect($edit.'/edit');
        $kept();
        $this->clean($this->get($edit.'/edit'))->assertSee('value="৩৭.৫"', false);

        // What cannot be opened leaves the boxes as they were.
        $this->withSession(['_old_input' => ['figures_sealed' => 'x']])->get($url.'/create?garment='.$this->panjabi->getKey())->assertOk();
    }

    public function test_the_words_on_orders_go_with_the_account_of_the_owner(): void
    {
        $order = $this->order([$this->sew($this->panjabi, 1, ['for_whom' => 'ছেলে', 'figures' => ['length' => '30'], 'model' => 'কলার গোল'])], ['notes' => 'বিয়ের কাপড়']);
        \App\Modules\TailorWork\Support\Work::worker($order, [(string) $order->pieces()->first()->getKey()], 'কামাল');
        $words = fn () => (string) json_encode([DB::table('tailor_orders')->get(), DB::table('tailor_order_lines')->get(), DB::table('tailor_pieces')->get()], JSON_UNESCAPED_UNICODE);
        \App\Modules\TailorOrders\Support\Orders::forget($this->by);
        $this->assertStringContainsString('কামাল', $words(), 'the shop is open');
        $this->shop->forceFill(['status' => 'closed'])->save();
        \App\Modules\TailorOrders\Support\Orders::forget($this->by);
        $this->assertDoesNotMatchRegularExpression('/কামাল|ছেলে|কলার গোল|বিয়ের/u', $words());
        $this->assertSame(45000, (int) DB::table('tailor_orders')->value('sewing_paisa'));
    }

    /** Orders, pieces and bills of another shop, by their ids. */
    public function test_another_shop_opens_nothing_of_an_order(): void
    {
        $order = $this->steps($this->order([$this->sew($this->panjabi, 2, ['figures' => ['length' => '40']])]), 3, [1]);
        $bill = $this->give($order, [1]);
        $piece = $order->pieces()->first();
        $line = $order->lines()->first();
        ['business' => $other] = $this->signInOwner('clothing');
        \App\Models\BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M62'], ['enabled' => true]);

        foreach (['tailor_orders/'.$order->getKey(), 'tailor_orders/'.$order->getKey().'/memo', 'tailor_orders/'.$order->getKey().'/edit', 'tailor_orders/'.$order->getKey().'/cancel', 'tailor_work/'.$order->getKey(), 'tailor_work/'.$order->getKey().'/slip',
            'tailor_deliveries/'.$order->getKey(), 'tailor_deliveries/receipt/'.$bill->getKey(), 'tailor_garments/'.$this->panjabi->getKey().'/edit', 'tailor_measures/'.$this->malek->getKey().'/create'] as $page) {
            $this->assertSame(404, $this->get('/panel/'.$page)->getStatusCode(), $page);
        }

        $key = ['form_key' => (string) \Illuminate\Support\Str::uuid()];
        foreach (['tailor_orders/'.$order->getKey().'/pay' => $key + ['paid' => '1'], 'tailor_orders/'.$order->getKey().'/cancel' => $key + ['reason' => 'ভুল লেখা'], 'tailor_orders/'.$order->getKey().'/settle' => $key + ['back' => '1'], 'tailor_work/'.$order->getKey().'/step' => ['steps' => [(string) $piece->getKey() => 'new']],
            'tailor_work/piece/'.$piece->getKey().'/back' => [], 'tailor_work/piece/'.$piece->getKey().'/trial' => ['fits' => '1'], 'tailor_deliveries/piece/'.$piece->getKey().'/fitting' => ['what' => 'x'], 'tailor_deliveries/undo/'.$bill->getKey() => [], 'tailor_deliveries/'.$order->getKey() => $key + ['pieces' => [(string) $piece->getKey()]],
            'tailor_sms/consent/'.$this->malek->getKey() => ['yes' => '1'], 'tailor_garments/'.$this->panjabi->getKey().'/turn' => ['on' => '0']] as $page => $data) {
            $this->assertSame(404, $this->post('/panel/'.$page, $data)->getStatusCode(), $page);
        }

        $this->assertNotNull($line->refresh()->figures);
    }
}
