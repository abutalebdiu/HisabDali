<?php

namespace App\Modules\MarketPrices\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceFile;
use App\Modules\MarketPrices\Models\PriceReporter;
use App\Modules\MarketPrices\Support\Markets;
use App\Modules\MarketPrices\Support\PriceFiles;
use App\Modules\MarketPrices\Support\Prices;
use App\Modules\MarketPrices\Support\PriceSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M29.01 The admin's pages: today, the quick sheet, files, deciding, markets, rules, and who may do what. */
class MarketPriceAdminTest extends TestCase
{
    use PriceTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedPrices();
    }

    private function file(string $text): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('dam.csv', $text);
    }

    private function send(string $text, array $with = []): TestResponse
    {
        return $this->from(route('admin.market_prices.file'))->post(route('admin.market_prices.file.save'), $with + ['file' => $this->file($text), 'form_key' => (string) Str::uuid()]);
    }

    public function test_today_shows_missing_markets_and_what_waits(): void
    {
        // Sits on Sundays only; today is a Wednesday.
        $this->markets['kaliakair']->forceFill(['days' => ['0']])->save();
        $this->price('savar', 1000);
        $teller = User::factory()->create(['name' => 'করিম মিয়া', 'mobile' => '+8801712345678']);
        $this->tell($teller, 5000);
        $this->signInAdmin();
        $html = $this->get(route('admin.market_prices.index'))->assertOk()->assertSee('ঘাট বাজার')->assertDontSee('বড় আড়ত')->assertSee('করিম মিয়া')
            ->assertSee('সাধারণত প্রতি মণ ৳১,০০০।')->assertDontSee('1712345678')->assertDontSee('১৭১২৩৪৫৬৭৮')->getContent();
        $this->assertStringContainsString(route('admin.market_prices.sheet', ['market' => $this->markets['dhamrai']->id]), $html);
    }

    public function test_the_quick_sheet_saves_shows_yesterday_and_keeps_the_old_row(): void
    {
        $this->price('savar', 1000, 1, 1100);
        $this->signInAdmin();
        $at = ['market' => $this->markets['savar']->id, 'day' => $this->today, 'kind' => 'wholesale'];
        $this->get(route('admin.market_prices.sheet', $at))->assertOk()->assertSee('৳১,০০০ – ৳১,১০০', false)->assertSee('২২-১২-২০২৬');
        $save = fn (array $rows, array $with = []) => $this->from(route('admin.market_prices.sheet', $at))->post(route('admin.market_prices.sheet.save'), $at + $with + ['rows' => $rows]);

        $save([$this->potato->id => ['low' => '১০৫০', 'high' => ''], $this->egg->id => ['low' => '', 'high' => '']])->assertSessionHasNoErrors()->assertRedirect(route('admin.market_prices.sheet', $at));
        $this->assertSame(['admin', 105000, 105000], MarketPrice::query()->where('day', $this->today)->get(['source', 'told_low_paisa', 'told_high_paisa'])->map(fn ($p) => array_values($p->only(['source', 'told_low_paisa', 'told_high_paisa'])))->sole());
        $this->get(route('admin.market_prices.sheet', $at))->assertSee('value="১০৫০"', false);
        // The same again writes nothing.
        $save([$this->potato->id => ['low' => '1050']]);
        $this->assertSame(2, MarketPrice::query()->count());
        $save([$this->potato->id => ['low' => '1060']]);
        $this->assertSame([3, 2], [MarketPrice::query()->count(), MarketPrice::query()->counting()->count()]);

        // One 0 too many is asked about first.
        $save([$this->potato->id => ['low' => '10600']])->assertSessionHasErrors(['rows.'.$this->potato->id.'.low', 'far_ok']);
        $this->assertSame(3, MarketPrice::query()->count());
        $save([$this->potato->id => ['low' => '10600']], ['far_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(4, MarketPrice::query()->count());

        // With one wrong row nothing is saved.
        $save([$this->egg->id => ['low' => '40'], $this->potato->id => ['low' => '1000', 'high' => '900']])->assertSessionHasErrors('rows.'.$this->potato->id.'.high');
        $save([$this->egg->id => ['low' => '', 'high' => '45']])->assertSessionHasErrors('rows.'.$this->egg->id.'.low');
        $save([])->assertSessionHas('error');
        $this->assertSame(4, MarketPrice::query()->count());
        $this->assertSame(3, AuditLog::query()->where('event', 'platform.market_price.sheet')->count());
    }

    public function test_an_untouched_row_of_the_sheet_stays_as_it_was_told(): void
    {
        $this->potato->forceFill(['unit' => 'kg'])->save();
        // ৳1,255 a maund is ৳31.375 a kg: the sheet shows 31.38.
        $row = Prices::put($this->markets['savar'], $this->potato, 'wholesale', $this->today, 125500, null, 'maund');
        $this->signInAdmin();
        $at = ['market' => $this->markets['savar']->id, 'day' => $this->today, 'kind' => 'wholesale'];
        $this->get(route('admin.market_prices.sheet', $at))->assertSee('value="৩১.৩৮"', false);
        $this->post(route('admin.market_prices.sheet.save'), $at + ['rows' => [$this->potato->id => ['low' => '৩১.৩৮'], $this->egg->id => ['low' => '45']]])->assertSessionHasNoErrors();
        $this->assertNull($row->refresh()->replaced_at);
        $this->assertSame(2, MarketPrice::query()->count());
    }

    public function test_the_sheet_shows_only_what_is_sold_there(): void
    {
        Markets::save($this->markets['savar'], [], [$this->egg->id]);
        $this->signInAdmin();
        $this->get(route('admin.market_prices.sheet', ['market' => $this->markets['savar']->id]))->assertOk()->assertSee('rows['.$this->egg->id.']', false)->assertDontSee('rows['.$this->potato->id.']', false);
        $this->get(route('admin.market_prices.sheet', ['market' => $this->markets['dhamrai']->id, 'day' => 'junk', 'kind' => 'junk']))->assertOk()->assertSee('rows['.$this->potato->id.']', false);
    }

    public function test_a_file_is_taken_whole_or_not_at_all(): void
    {
        $this->signInAdmin();
        $head = "তারিখ *,বাজার *,উপজেলা,পণ্য *,ধরন *,একক,কম দাম *,বেশি দাম\n";
        $this->send($head."২৩-১২-২০২৬,নয়াহাট,সাভার,আলু,পাইকারি,মণ,\"১,২০০\",১৩০০\n23/12/2026,নয়াহাট,,নেই এমন,পাইকারি,,10,\n99-99-2026,নয়াহাট,,egg,খুচরা,,10,\n23-12-2026,নয়াহাট,,egg,খুচরা,কেজি,10,\n23-12-2026,কোথাও না,,egg,খুচরা,,10,\n")
            ->assertRedirect(route('admin.market_prices.file'))->assertSessionHas('price_faults_count', 4);
        $this->assertSame([3, 4, 5, 6], array_column(session('price_faults'), 'row'));
        $this->assertSame(0, MarketPrice::query()->count() + PriceFile::query()->count());
        $this->get(route('admin.market_prices.file'))->assertOk()->assertSee('লাইন ৩:')->assertSee('নেই এমন');

        $good = $head."২৩-১২-২০২৬,নয়াহাট,সাভার,আলু,পাইকারি,মণ,\"১,২০০\",১৩০০\n2026-12-22,Savar market,,egg,retail,hali,48.5,\n";
        $this->send($good, ['look' => '1'])->assertSessionHas('success');
        $this->assertSame(0, MarketPrice::query()->count());
        $key = (string) Str::uuid();
        $this->send($good, ['form_key' => $key])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->send($good, ['form_key' => $key]);
        $this->send($good)->assertSessionHas('success');
        $this->assertSame([2, 2], [MarketPrice::query()->count(), PriceFile::query()->count()]);
        $this->assertDatabaseHas('market_prices', ['price_subject_id' => $this->egg->id, 'kind' => 'retail', 'day' => '2026-12-22', 'told_low_paisa' => 4850, 'low_milli' => 1212500, 'source' => 'file']);

        // Far from the usual: a fault until somebody says it is right.
        $far = $head."23-12-2026,ঘাট বাজার,,potato,wholesale,,12000,\n";
        $this->send($far)->assertSessionHas('price_far', 1);
        $this->assertSame(2, MarketPrice::query()->count());
        $this->send($far, ['far_ok' => '1'])->assertSessionHas('success');
        $this->assertSame(3, MarketPrice::query()->count());

        // Two rows of the same thing, a file without heads, one that is no table.
        $this->send($head."23-12-2026,নয়াহাট,,আলু,পাইকারি,মণ,1000,\n23-12-2026,নয়াহাট,,আলু,পাইকারি,কেজি,25,\n")->assertSessionHas('price_faults_count', 1);
        $this->send("ক,খ\n1,2\n")->assertSessionHasErrors('file');
        $this->send('')->assertSessionHasErrors('file');
    }

    public function test_the_template_is_understood_by_the_reader(): void
    {
        $this->signInAdmin();
        $text = $this->get(route('admin.market_prices.template'))->assertOk()->getContent();
        $path = tempnam(sys_get_temp_dir(), 'mp');
        file_put_contents($path, $text);
        $found = PriceFiles::look($path, 'csv');
        unlink($path);
        // Its one row names a market that is not there; the heads are all known.
        $this->assertCount(1, $found['faults']);
        $this->assertStringContainsString('নয়াহাট (নমুনা)', $found['faults'][0]['text']);
    }

    public function test_deciding_correcting_and_trusting(): void
    {
        $teller = User::factory()->create();
        $row = $this->tell($teller, 1000);
        $this->signInAdmin();
        $this->get(route('admin.market_prices.show', $row))->assertOk()->assertSee(__('market_prices.waits_for.first'));
        $this->post(route('admin.market_prices.refuse', $row), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.market_prices.approve', $row))->assertSessionHas('success');
        $this->assertSame('checked', $row->refresh()->state);
        $this->post(route('admin.market_prices.trust', $row), ['on' => 1])->assertSessionHas('success');
        $this->assertTrue(PriceReporter::query()->where('user_id', $teller->id)->exists());
        $this->post(route('admin.market_prices.correct', $row), ['low' => '২৫', 'high' => '২৬', 'unit' => 'kg', 'reason' => 'কেজির দাম ছিল'])->assertSessionHasNoErrors();
        $new = MarketPrice::query()->counting()->sole();
        $this->assertSame([2500, 'kg', 'admin'], [$new->told_low_paisa, $new->unit, $new->source]);
        $this->get(route('admin.market_prices.show', $new))->assertOk()->assertSee('প্রতি মণ ৳১,০০০');
        $this->post(route('admin.market_prices.refuse', $row), ['reason' => 'দেরিতে'])->assertSessionHas('error');
        $this->post(route('admin.market_prices.refuse', $new), ['reason' => 'ভুল বাজার'])->assertSessionHas('success');
        $this->get(route('admin.market_prices.list', ['state' => 'refused']))->assertOk()->assertSee('নয়াহাট');
        $this->get(route('admin.market_prices.list', ['state' => 'junk', 'market' => 'junk', 'subject' => ['x']]))->assertOk();
        // An audit row never says who told it.
        $this->assertStringNotContainsString($teller->name, AuditLog::query()->where('event', 'like', 'platform.market_price%')->where('event', 'not like', '%.reporter.%')->get()->toJson());
    }

    public function test_proposed_markets_are_taken_or_refused(): void
    {
        $user = User::factory()->create();
        $a = Markets::propose($user, ['name_bn' => 'শনির হাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id, 'days' => ['6']]);
        $b = Markets::propose($user, ['name_bn' => 'ভুল হাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id]);
        $this->signInAdmin();
        $this->get(route('admin.price_markets.index', ['state' => 'proposed']))->assertOk()->assertSee('শনির হাট');
        $this->put(route('admin.price_markets.update', $a), ['name_bn' => 'শনির হাট', 'type' => 'bazar', 'upazila_id' => $this->upazila->id, 'state' => 'active', 'position' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['proposed', 'bazar'], [$a->refresh()->state, $a->type]);
        $this->post(route('admin.price_markets.decide', $a), ['take' => 1])->assertSessionHas('success');
        $this->post(route('admin.price_markets.decide', $a), ['take' => 1])->assertSessionHas('error');
        $this->post(route('admin.price_markets.decide', $b), [])->assertSessionHasErrors('reason');
        $this->post(route('admin.price_markets.decide', $b), ['reason' => 'এমন হাট পাওয়া যায়নি'])->assertSessionHas('success');
        $this->assertSame(['active', 'refused'], [$a->refresh()->state, $b->refresh()->state]);
    }

    public function test_what_has_prices_is_not_deleted_and_its_unit_stays_in_the_family(): void
    {
        $this->price('savar', 1000);
        $this->signInAdmin();
        $this->delete(route('admin.price_markets.destroy', $this->markets['savar']))->assertSessionHas('error');
        $this->delete(route('admin.price_subjects.destroy', $this->potato))->assertSessionHas('error');
        $this->delete(route('admin.price_markets.destroy', $this->markets['dhamrai']))->assertSessionHas('success');
        $form = ['sort_of' => 'other', 'name_bn' => 'আলু', 'name_en' => 'Potato', 'unit' => 'piece', 'position' => 0, 'is_active' => 1];
        $this->put(route('admin.price_subjects.update', $this->potato), $form)->assertSessionHasErrors('unit');
        $this->put(route('admin.price_subjects.update', $this->potato), ['unit' => 'kg'] + $form)->assertSessionHasNoErrors();
    }

    public function test_the_rules_are_saved_and_a_service_that_is_not_there_stays_off(): void
    {
        $this->signInAdmin();
        $this->get(route('admin.market_prices.settings'))->assertOk();
        $form = ['reports_on' => '1'] + array_map(fn ($v) => (string) $v, array_intersect_key(PriceSettings::DEFAULTS, PriceSettings::RANGES));
        $this->put(route('admin.market_prices.settings.save'), ['daily_max' => '২০'] + $form)->assertSessionHasNoErrors();
        $this->assertSame([20, 1, 0], [PriceSettings::get('daily_max'), PriceSettings::get('reports_on'), PriceSettings::get('service_on')]);
        $this->put(route('admin.market_prices.settings.save'), ['service_on' => '1', 'far_low' => '100', 'window_days' => '30', 'lookback_days' => '10'] + $form)->assertSessionHasErrors(['service_on', 'far_low', 'window_days']);
    }

    public function test_who_may_do_what(): void
    {
        $row = $this->tell(User::factory()->create(['name' => 'গোপন নাম']), 1000);
        // Support looks, but does not change, decide or read names.
        $this->signInAdmin(['support']);
        $this->get(route('admin.market_prices.index'))->assertOk()->assertDontSee('গোপন নাম');
        $this->get(route('admin.market_prices.show', $row))->assertOk()->assertDontSee('গোপন নাম');
        $this->post(route('admin.market_prices.approve', $row))->assertForbidden();
        $this->post(route('admin.market_prices.sheet.save'), [])->assertForbidden();
        $this->post(route('admin.market_prices.file.save'), [])->assertForbidden();
        $this->put(route('admin.market_prices.settings.save'), [])->assertForbidden();
        $this->get(route('admin.price_markets.create'))->assertForbidden();
        $this->delete(route('admin.price_subjects.destroy', $this->potato))->assertForbidden();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.market_prices.index'))->assertForbidden();
    }

    public function test_every_page_in_english_has_all_words(): void
    {
        $this->price('savar', 1000, 1);
        $row = $this->tell(User::factory()->create(), 9000);
        $market = Markets::propose(User::factory()->create(), ['name_bn' => 'শনির হাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id]);
        $this->signInAdmin();
        $this->withSession(['locale' => 'en']);

        foreach ([route('admin.market_prices.index'), route('admin.market_prices.list'), route('admin.market_prices.show', $row), route('admin.market_prices.sheet', ['market' => $this->markets['savar']->id]), route('admin.market_prices.file'), route('admin.market_prices.settings'),
            route('admin.price_markets.index'), route('admin.price_markets.show', $market), route('admin.price_markets.edit', $market), route('admin.price_subjects.index'), route('admin.price_subjects.create')] as $url) {
            $text = strip_tags($this->get($url)->assertOk()->getContent());
            $this->assertDoesNotMatchRegularExpression('/\b(market_prices|price_markets|price_subjects|ui)\.[a-z_]+/', $text, $url);
        }
    }

    public function test_the_list_of_waiting_prices_does_not_ask_the_database_for_each(): void
    {
        $this->signInAdmin();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('admin.market_prices.list'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->price('savar', 1000);
        $one = $count();

        foreach (range(1, 6) as $back) {
            $this->price('dhamrai', 1000 + $back, $back);
        }

        $this->assertLessThanOrEqual($one, $count());
    }
}
