<?php

namespace App\Modules\PressEstimates\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressEstimates\Support\Estimates;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\Rates;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Vat\Models\VatRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M46.02 The pages of estimates and the quotation made from one. Added by hand (batch 28). */
class EstimatePagesTest extends TestCase
{
    use EstimateHelp;
    use PressSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress();
    }

    public function test_an_estimate_is_worked_out_looked_at_and_saved_with_bangla_digits(): void
    {
        $this->get(route('panel.press_estimates.create'))->assertOk()->assertSee('কী ছাপা হবে?')->assertSee('ভিজিটিং কার্ড');

        foreach (PressEstimate::KINDS as $kind) {
            $this->get(route('panel.press_estimates.create', ['kind' => $kind]))->assertOk()->assertSee('name="quantities[2]"', false);
        }

        $form = $this->leafletForm();
        $this->post(route('panel.press_estimates.store'), ['look' => '1'] + $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.press_estimates.create', ['kind' => 'leaflet']).'#result');
        $this->assertSame(0, PressEstimate::query()->count());
        $this->get(route('panel.press_estimates.create', ['kind' => 'leaflet']))->assertOk()->assertSee('৳৫,৯৩৯.০০')->assertSee('৳৮,২৭৮.০০')->assertSee('৪,৭৫১')->assertSee('name="typed[q][1][cost][paper_main]"', false)->assertSee('name="typed_for"', false);
        $this->post(route('panel.press_estimates.store'), $form)->assertSessionHasNoErrors();
        // Sent twice: one estimate.
        $this->post(route('panel.press_estimates.store'), $form)->assertSessionHasNoErrors();
        $row = PressEstimate::query()->sole();
        $this->assertSame([1, 'শাপলা স্কুল', [['qty' => 1000, 'price' => 593900, 'vat' => 0], ['qty' => 2000, 'price' => 827800, 'vat' => 0]]], [$row->serial, $row->customer(), $row->prices()]);
        $this->get(route('panel.press_estimates.show', $row))->assertOk()->assertSee('ভর্তি লিফলেট')->assertSee('৮.৫ × ১১ ইঞ্চি, অফসেট ৮০ জিএসএম, ৪+৪ রং, লেমিনেশন, কাটিং')->assertSee('৳৫,৯৩৯.০০')->assertSee('৳৪,৭৫১.০০');
        $this->get(route('panel.press_estimates.index', ['q' => 'লিফলেট']))->assertOk()->assertSee('৳৫,৯৩৯.০০')->assertDontSee('৪,৭৫১');
        $this->get(route('panel.press_estimates.index', ['q' => '১']))->assertSee('ভর্তি লিফলেট');
        $this->get(route('panel.press_estimates.index', ['q' => 'নেই']))->assertDontSee('ভর্তি লিফলেট');
    }

    public function test_the_known_size_and_what_has_to_be_written(): void
    {
        $this->post(route('panel.press_estimates.store'), ['width' => '', 'height' => '', 'preset' => 'a4'] + $this->leafletForm())->assertSessionHasNoErrors();
        $row = PressEstimate::query()->sole();
        $this->assertSame(['210', '297', 'mm'], [$row->data['width'], $row->data['height'], $row->data['unit']]);
        $this->assertStringContainsString('২১০ × ২৯৭ মিমি', $row->spec()->size());
        $this->post(route('panel.press_estimates.store'), ['form_key' => $this->key(), 'kind' => 'book'])->assertSessionHasErrors(['name', 'unit', 'width', 'quantities', 'pages', 'parts']);
        $this->post(route('panel.press_estimates.store'), ['kind' => 'book', 'pages' => '9', 'has_cover' => '1'] + $this->leafletForm())->assertSessionHasErrors(['parts.cover.paper_id', 'parts.cover.machine_id']);
        $this->post(route('panel.press_estimates.store'), ['own' => [['name' => 'গাড়ি', 'amount' => '']]] + $this->leafletForm())->assertSessionHasErrors('own.0.amount');
        $this->post(route('panel.press_estimates.store'), ['width' => '40', 'height' => '40'] + $this->leafletForm())->assertSessionHasErrors('parts.main.machine_id');
    }

    public function test_figures_written_by_hand_go_with_their_size_and_quantity(): void
    {
        $row = $this->estimate();
        $form = array_diff_key($this->leafletForm(), ['form_key' => 1]);
        $typed = ['typed_for' => $row->result['shape'], 'typed_qty' => ['1000', '2000'], 'typed' => ['parts' => ['main' => ['ups' => '', 'plates' => '৪']], 'q' => [['price' => '৫,৫০০', 'cost' => ['labour' => '']], ['sheets' => ['main' => '']]]]];
        $this->get(route('panel.press_estimates.edit', $row))->assertOk()->assertSee('name="typed[q][0][price]"', false)->assertSee($row->result['shape']);
        $this->put(route('panel.press_estimates.update', $row), $typed + $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.press_estimates.show', $row));
        $row->refresh();
        $this->assertSame([550000, true, 4], [$row->result['options'][0]['price'], $row->result['options'][0]['price_typed'], $row->result['parts']['main']['plates']]);
        $this->get(route('panel.press_estimates.show', $row))->assertSee('হাতে লেখা');
        // The page of the saved estimate shows what was written by hand, so that it is not lost.
        $this->get(route('panel.press_estimates.edit', $row))->assertSee('value="5500"', false);

        // Another quantity: that price belonged to 1,000. It is shown first, not saved.
        $this->put(route('panel.press_estimates.update', $row), ['quantities' => ['1500', '2000']] + $typed + $form)->assertRedirect(route('panel.press_estimates.edit', $row).'#result')->assertSessionHas('press_let_go');
        $this->assertSame(550000, $row->refresh()->result['options'][0]['price']);
        // Another paper: nothing written by hand counts any more.
        $this->put(route('panel.press_estimates.update', $row), ['gap' => '0'] + $typed + $form)->assertSessionHas('press_let_go');
        $this->get(route('panel.press_estimates.edit', $row))->assertOk()->assertSee('আগের হাতে লেখা অঙ্ক আর ধরা হয়নি')->assertDontSee('value="5500"', false);
    }

    public function test_a_missing_rate_is_named_with_a_link_and_nothing_is_saved(): void
    {
        $paper = Rates::save($this->press, 'papers', null, ['name' => 'নতুন কাগজ', 'width' => '23', 'height' => '36', 'price_per' => 'ream']);
        $form = $this->leafletForm();
        $form['parts']['main']['paper_id'] = (string) $paper->getKey();
        $this->post(route('panel.press_estimates.store'), $form)->assertSessionHas('error');
        $this->get(route('panel.press_estimates.create', ['kind' => 'leaflet']))->assertOk()->assertSee('নতুন কাগজ, ২৩ × ৩৬ ইঞ্চি: কাগজের দাম')->assertSee(route('panel.press_papers.edit', $paper), false);
        $this->assertSame(0, PressEstimate::query()->count());
        // Paper of the customer costs nothing, so nothing is missing.
        $form['parts']['main']['own_paper'] = '1';
        $this->post(route('panel.press_estimates.store'), $form)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertStringContainsString('(কাস্টমারের কাগজ)', PressEstimate::query()->sole()->spec()->paper());
    }

    public function test_costs_are_not_in_the_page_without_the_right(): void
    {
        $row = $this->estimate(['design_paisa' => null]);
        $own = $this->estimate(['typed' => ['parts' => [], 'q' => [0 => ['price' => 600000]]]]);
        $this->asPressStaff('data_entry');
        $html = $this->get(route('panel.press_estimates.show', $row))->assertOk()->assertSee(Money::show($row->prices()[0]['price']))->assertDontSee('খরচ ও লাভ')->getContent();

        foreach ($row->result['options'][0]['costs'] as $line) {
            $line['key'] === 'finish_1' || $this->assertStringNotContainsString(Money::show($line['paisa']), $html, $line['key']);
        }

        $this->assertStringNotContainsString(Money::show($row->result['options'][0]['cost']), $html);
        // Costs, a price and a profit that are sent all the same do not count.
        $form = ['profit' => '1', 'typed' => ['q' => [['price' => '10', 'cost' => ['labour' => '1']]]]] + $this->leafletForm();
        $this->post(route('panel.press_estimates.store'), ['look' => '1'] + $form);
        $this->get(route('panel.press_estimates.create', ['kind' => 'leaflet']))->assertSee('৳৫,৯৩৯.০০')->assertDontSee('typed[q][0][cost]', false)->assertDontSee('৪,৭৫১')->assertDontSee('name="profit"', false);
        $this->post(route('panel.press_estimates.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(593900, PressEstimate::query()->orderByDesc('serial')->first()->prices()[0]['price']);
        // An estimate with a price written by who may is not reckoned anew by who may not.
        $this->get(route('panel.press_estimates.edit', $own))->assertRedirect(route('panel.press_estimates.show', $own))->assertSessionHas('error');
        $this->put(route('panel.press_estimates.update', $own), array_diff_key($this->leafletForm(), ['form_key' => 1]))->assertSessionHas('error');
        $this->assertSame(600000, $own->refresh()->prices()[0]['price']);
        // The change log says no cost and no profit.
        $this->assertSame(0, AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'service.press.estimate%')->where(fn ($q) => $q->whereRaw("changes::text like '%cost%'")->orWhereRaw("meta::text like '%cost%'"))->count());

        $this->asPressStaff('viewer');
        $this->post(route('panel.press_estimates.store'), $form)->assertForbidden();
    }

    public function test_a_quotation_is_made_once_and_the_estimate_stays_as_it_was(): void
    {
        $row = $this->estimate();
        $this->post(route('panel.press_estimates.quote', $row), [])->assertSessionHasErrors('options');
        $this->post(route('panel.press_estimates.quote', $row), ['options' => ['1']])->assertSessionHasNoErrors();
        $this->post(route('panel.press_estimates.quote', $row), ['options' => ['0']])->assertSessionHasNoErrors();
        $q = Quotation::query()->with('lines')->sole();
        $this->assertSame([(string) $q->getKey(), [1]], [(string) $row->refresh()->quotation_id, $row->quoted_options]);
        $line = $q->lines->sole();
        // ৳8,278 for 2,000 is ৳4.139 each: no whole paisa, so one line of 1.
        $this->assertSame([827800, '1.000', 827800, (string) $this->school->getKey()], [$q->total_paisa, $line->qty, $line->rate_paisa, (string) $q->party_id]);
        $this->assertSame('ভর্তি লিফলেট, ২০০০টা: ৮.৫ × ১১ ইঞ্চি, অফসেট ৮০ জিএসএম, ৪+৪ রং, লেমিনেশন, কাটিং', str_replace('২,০০০', '২০০০', $line->description));
        $this->assertSame('ছাপার কাজ', Item::query()->findOrFail($line->item_id)->name);
        // Both pages name the other one.
        $this->get(route('panel.press_estimates.show', $row))->assertOk()->assertSee($q->number)->assertSee('কাস্টমার রাজি হলে');
        $this->get(route('panel.quotations.show', $q))->assertOk()->assertSee(route('panel.press_estimates.show', $row), false)->assertDontSee('press_jobs/create', false);
        // It can no longer be changed or deleted, until the quotation is cancelled.
        $this->get(route('panel.press_estimates.edit', $row))->assertRedirect()->assertSessionHas('error');
        $this->delete(route('panel.press_estimates.destroy', $row))->assertSessionHas('error');
        Quotations::cancel($q, 'ভুল দাম', $this->pressUserId);
        $this->get(route('panel.press_estimates.edit', $row))->assertOk();
        $this->post(route('panel.press_estimates.quote', $row), ['options' => ['0', '1', '7']])->assertSessionHasNoErrors();
        $this->assertSame([2, 1421700], [Quotation::query()->count(), Quotation::query()->where('status', 'draft')->sole()->total_paisa]);
    }

    public function test_two_products_of_a_customer_go_into_one_quotation(): void
    {
        $one = $this->estimate();
        $q = Estimates::quote($this->press, $one, [0], [], $this->pressUserId);
        $two = $this->estimate(['name' => 'ভিজিটিং কার্ড', 'kind' => 'card', 'width' => '3.5', 'height' => '2']);
        $this->get(route('panel.press_estimates.show', $two))->assertOk()->assertSee('আগের কোটেশনে যোগ করবেন?')->assertSee($q->number);
        $stranger = $this->estimate([], ['party_id' => (string) $this->pressCustomer('অন্য কেউ')->getKey()]);
        $this->get(route('panel.press_estimates.show', $stranger))->assertDontSee($q->number);
        $this->post(route('panel.press_estimates.quote', $stranger), ['options' => ['0'], 'into' => (string) $q->getKey()])->assertSessionHasErrors('into');
        $this->post(route('panel.press_estimates.quote', $two), ['options' => ['1'], 'into' => (string) $q->getKey()])->assertSessionHasNoErrors();
        $q = Quotation::query()->with('lines')->sole();
        $this->assertSame([2, $one->prices()[0]['price'] + $two->prices()[1]['price']], [$q->lines->count(), $q->total_paisa]);
        $this->assertSame([[(string) $one->getKey(), 0], [(string) $two->getKey(), 1]], $q->lines->map(fn ($l) => [(string) ($b = Estimates::behind($q, $l))[0]->getKey(), $b[1]])->all());
        $this->get(route('panel.quotations.show', $q))->assertOk()->assertSee($one->number())->assertSee($two->refresh()->number());
    }

    public function test_an_even_price_is_a_line_by_the_piece_and_a_prospect_is_enough(): void
    {
        $row = $this->estimate(['quantities' => [1000], 'typed' => ['parts' => [], 'q' => [0 => ['price' => 600000]]]], ['party_id' => null]);
        $this->assertNull($row->customer());
        $this->post(route('panel.press_estimates.quote', $row), ['options' => ['0']])->assertSessionHasErrors('customer_name');
        $this->post(route('panel.press_estimates.quote', $row), ['options' => ['0'], 'customer_name' => 'করিম', 'mobile' => '০১৭১১০০০৪৬৯'])->assertSessionHasNoErrors();
        $q = Quotation::query()->with('lines')->sole();
        $this->assertSame([null, 'করিম', '+8801711000469', '1000.000', 600, 600000], [$q->party_id, $q->prospect_name, $q->prospect_mobile, $q->lines[0]->qty, $q->lines[0]->rate_paisa, $q->total_paisa]);
        $this->assertSame('করিম', $row->refresh()->customer());
        $this->assertSame(0, Voucher::query()->withoutGlobalScopes()->where('voucher_type', 'sale')->count());
    }

    public function test_without_quotations_there_is_no_button_and_no_way(): void
    {
        $row = $this->estimate();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->press->getKey(), 'module' => 'M12'], ['enabled' => false]);
        $this->press->unsetRelations();
        $this->asPressOwner();
        $this->get(route('panel.press_estimates.show', $row))->assertOk()->assertDontSee('কোটেশন বানান');
        $this->post(route('panel.press_estimates.quote', $row), ['options' => ['0']])->assertForbidden();
    }

    public function test_a_copy_takes_the_answers_with_the_rates_of_today(): void
    {
        $row = $this->estimate(['typed' => ['parts' => [], 'q' => [0 => ['price' => 100]]]]);
        Rates::save($this->press, 'papers', $this->offset, ['name' => 'অফসেট', 'gsm' => 80, 'width' => '23', 'height' => '36', 'price_per' => 'ream', 'price_paisa' => 400000]);
        $this->assertSame(200000, $row->refresh()->rates['papers'][(string) $this->offset->getKey()]['price_paisa']);
        $this->get(route('panel.press_estimates.create', ['like' => $row->getKey()]))->assertOk()->assertSee('value="৮.৫"', false)->assertDontSee('typed[q]', false);
        // A paper that is off the list stays in the list of the estimate that uses it, and is gone from a new one.
        Rates::setActive($this->offset, false);
        $this->get(route('panel.press_estimates.edit', $row))->assertOk()->assertSee('অফসেট ৮০');
        $this->get(route('panel.press_estimates.create', ['kind' => 'leaflet']))->assertOk()->assertDontSee('অফসেট ৮০');
        $this->delete(route('panel.press_estimates.destroy', $row))->assertRedirect(route('panel.press_estimates.index'));
        $this->assertSame(0, PressEstimate::query()->count());
    }

    public function test_a_known_mobile_is_that_customer(): void
    {
        $this->post(route('panel.press_estimates.store'), ['party_id' => '', 'customer_name' => 'শাপলা  স্কুল', 'mobile' => '০১৭১১০০০৪৬১'] + $this->leafletForm())->assertSessionHasNoErrors();
        $this->assertSame((string) $this->school->getKey(), PressEstimate::query()->sole()->party_id);
        $this->post(route('panel.press_estimates.store'), ['party_id' => '', 'customer_name' => 'অন্য কেউ', 'mobile' => '01711000461'] + $this->leafletForm())->assertSessionHasErrors('customer_name');
    }

    public function test_the_vat_of_a_quotation_is_shown_beside_the_price(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->press->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $this->press->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => false]] + (array) $this->press->settings])->save();
        $row = $this->estimate();
        Estimates::quote($this->press, $row, [0], [], $this->pressUserId);
        $this->assertGreaterThan(0, $vat = $row->refresh()->prices()[0]['vat']);
        $this->assertSame($vat, Quotation::query()->sole()->vat_paisa);
        $this->get(route('panel.press_estimates.show', $row))->assertSee('ভ্যাটসহ');
    }

    public function test_nobody_sees_estimates_of_another_press(): void
    {
        $row = $this->estimate();
        ['business' => $other] = $this->signInOwner('printing');
        $this->get(route('panel.press_estimates.show', $row))->assertNotFound();
        $this->post(route('panel.press_estimates.quote', $row), ['options' => ['0']])->assertNotFound();
        $this->get(route('panel.press_estimates.create', ['like' => $row->getKey()]))->assertOk()->assertDontSee('ভর্তি লিফলেট');
        $this->get(route('panel.press_estimates.index'))->assertOk()->assertDontSee('ভর্তি লিফলেট');
        $this->expectException(PressException::class);
        Estimates::save($other, null, $this->leaflet(), ['form_key' => $this->key()], $this->pressUserId, true);
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        PressSettings::save($this->press, ['labour_job_paisa' => null]);
        $row = $this->estimate(['typed' => ['parts' => [], 'q' => [0 => ['price' => 100], 1 => ['price' => 100]]], 'carriage_paisa' => 100, 'own' => [['name' => 'x', 'paisa' => 1]]]);
        $this->withSession(['locale' => 'en']);

        foreach ([route('panel.press_estimates.index'), route('panel.press_estimates.create'), route('panel.press_estimates.create', ['kind' => 'book']), route('panel.press_estimates.create', ['kind' => 'memo']), route('panel.press_estimates.show', $row), route('panel.press_estimates.edit', $row)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/press_(rates|estimates|jobs)\.[a-z]/', (string) preg_replace('/(name|href|action)="[^"]*"/', '', $html), $url);
            $this->assertDoesNotMatchRegularExpression('/@(if|else|end|allowed|foreach|include|unless|php|error|class)/', $html, $url);
        }
    }
}
