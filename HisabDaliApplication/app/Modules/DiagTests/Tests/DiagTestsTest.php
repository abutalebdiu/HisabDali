<?php

namespace App\Modules\DiagTests\Tests;

use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\DiagBills\Tests\DiagSetup;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\DiagTests\Support\Tests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M77.01 The list of tests: prices from a day on, many at once, the paper for the wall, who may do what. Added by hand (batch 45). */
class DiagTestsTest extends TestCase
{
    use DiagSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    private function priceOn(DiagTest $test, string $day): ?int
    {
        return (Tests::pricesOn($this->centre, $day)[(string) $test->getKey()] ?? null)?->amount_paisa;
    }

    public function test_a_test_is_written_with_bangla_digits_and_a_price_counts_from_its_day(): void
    {
        $this->post(route('panel.diag_tests.store'), ['name' => '  নমুনা   রক্ত ', 'kind' => 'blood', 'price' => '৪৫০.৫০', 'hours' => '২৪', 'short_name' => '', 'starts_on' => ''])->assertSessionHasNoErrors()->assertRedirect(route('panel.diag_tests.index'));
        $test = DiagTest::query()->sole();
        $this->assertSame(['নমুনা রক্ত', 24, true, null], [$test->name, $test->hours, $test->active, $test->short_name]);
        $this->assertSame([45050, null], [$this->priceOn($test, '2027-01-20'), $this->priceOn($test, '2027-01-19')]);

        // A new price from the first of the next month; the one of today stays.
        $form = ['name' => 'নমুনা রক্ত', 'kind' => 'blood', 'hours' => '24'];
        $this->put(route('panel.diag_tests.update', $test), $form + ['price' => '500', 'starts_on' => '২০২৭-০২-০১'])->assertSessionHasNoErrors();
        $this->assertSame([45050, 50000], [$this->priceOn($test, '2027-01-31'), $this->priceOn($test, '2027-02-01')]);
        $this->whole($this->get(route('panel.diag_tests.index')))->assertSee('৪৫০.৫০')->assertSee('৫০০');
        $this->whole($this->get(route('panel.diag_tests.edit', $test)))->assertSee(__('diag_tests.buttons.later_off'));
        $this->delete(route('panel.diag_tests.later', $test))->assertRedirect();
        $this->assertSame(45050, $this->priceOn($test, '2027-02-01'));

        // The same price again writes no row; another one on the same day puts that row right.
        $this->put(route('panel.diag_tests.update', $test), $form + ['price' => '450.50', 'starts_on' => '']);
        $this->put(route('panel.diag_tests.update', $test), $form + ['price' => '460', 'starts_on' => '']);
        $this->assertSame([46000, 1], [$this->priceOn($test, '2027-01-20'), DB::table('diag_test_prices')->count()]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'health.diagnostic.test.added')->count());
    }

    public function test_refusals_and_names_in_use(): void
    {
        $test = $this->diagTest('CBC');
        $this->post(route('panel.diag_tests.store'), ['name' => 'cbc', 'kind' => 'blood', 'price' => '10'])->assertSessionHasErrors('name');
        $this->post(route('panel.diag_tests.store'), ['name' => '', 'kind' => 'illness', 'price' => '-1', 'hours' => '0'])->assertSessionHasErrors(['name', 'kind', 'price', 'hours']);
        $this->post(route('panel.diag_tests.store'), ['name' => ['a'], 'kind' => ['blood'], 'price' => ['1']])->assertSessionHasErrors(['name', 'kind', 'price']);
        $this->post(route('panel.diag_tests.store'), ['name' => 'বড়', 'kind' => 'blood', 'price' => '1000001'])->assertSessionHasErrors('price');
        $this->assertSame(1, DiagTest::query()->count());

        // Out of use: not on the list, but its name is still taken.
        $this->post(route('panel.diag_tests.active', $test), ['on' => 0])->assertRedirect();
        $this->get(route('panel.diag_tests.index')); // the words that say it is done name it once
        $this->get(route('panel.diag_tests.index'))->assertDontSee('CBC')->assertSee('all=1', false);
        $this->get(route('panel.diag_tests.index', ['all' => 1]))->assertSee('CBC');
        $this->expectException(ChamberException::class);
        $this->diagTest('cbc');
    }

    public function test_many_at_once_with_a_look_first(): void
    {
        $this->diagTest('CBC', 400);
        $this->diagTest('RBS', 100);
        $text = "CBC, ৪৫০\nRBS\t100\nনমুনা টেস্ট ৩, 1,200 টাকা\nT3 T4 = 900/-\nVitamin B-12 - ৳ 1500.50\nদাম নেই\n\nt3 t4, 5\n, 40";
        $states = array_column(Tests::read($this->centre, $text), 'state');
        $this->assertSame(['price', 'same', 'new', 'new', 'new', 'bad', 'twice', 'bad'], $states);
        $this->whole($this->post(route('panel.diag_tests.many.look'), ['lines' => $text, 'kind' => 'blood']))->assertSee('T3 T4')->assertSee(__('diag_tests.many.save', ['n' => '৪']));
        $this->assertSame(2, DiagTest::query()->count());
        $this->put(route('panel.diag_tests.many.store'), ['lines' => $text, 'kind' => 'other'])->assertRedirect(route('panel.diag_tests.index'))->assertSessionHas('success', __('diag_tests.done.many', ['new' => '৩', 'price' => '১']));
        $now = collect(Tests::pricesOn($this->centre, '2027-01-20'))->mapWithKeys(fn ($p) => [$p->test->name => $p->amount_paisa])->sortKeys()->all();
        $this->assertSame(['CBC' => 45000, 'RBS' => 10000, 'T3 T4' => 90000, 'Vitamin B-12' => 150050, 'নমুনা টেস্ট ৩' => 120000], $now);
        // Sent twice: nothing new.
        $this->assertSame(['new' => 0, 'price' => 0], Tests::many($this->centre, $text, 'other', $this->by()));
        $this->assertSame('blood', DiagTest::query()->where('name', 'CBC')->value('kind'));
        $this->post(route('panel.diag_tests.many.look'), ['lines' => '', 'kind' => 'blood'])->assertSessionHasErrors('lines');
    }

    public function test_the_list_for_the_wall_and_the_pages_in_english(): void
    {
        $this->diagTest('Zeta', 400);
        $this->diagTest('Alpha', 700, 'xray', 2);
        $this->diagTest('Later', 900, 'xray', null, '2027-03-01');
        app()->setLocale('en');
        $en = fn (string $route, array $with = []) => $this->whole($this->withSession(['locale' => 'en'])->get(route($route, $with)));
        $en('panel.diag_tests.print')->assertSeeInOrder([__('diag_tests.options.kind.blood'), 'Zeta', __('diag_tests.options.kind.xray'), 'Alpha'])->assertDontSee('Later');
        $en('panel.diag_tests.index');
        $en('panel.diag_tests.index', ['q' => 'alph', 'kind' => 'xray'])->assertSee('Alpha')->assertDontSee('Zeta');
        $en('panel.diag_tests.index', ['q' => 'nothing']);
        $en('panel.diag_tests.create');
        $en('panel.diag_tests.many');
    }

    public function test_who_may_do_what_and_other_centres(): void
    {
        $test = $this->diagTest();
        $this->asCentreStaff('viewer');
        $this->get(route('panel.diag_tests.index'))->assertOk()->assertDontSee(route('panel.diag_tests.create'));
        $this->get(route('panel.diag_tests.create'))->assertForbidden();
        $this->put(route('panel.diag_tests.update', $test), ['name' => 'x', 'kind' => 'blood', 'price' => 1])->assertForbidden();

        $this->signInOwner('diagnostic');
        $this->get(route('panel.diag_tests.edit', $test))->assertNotFound();
        $this->post(route('panel.diag_tests.active', $test), ['on' => 0])->assertNotFound();
        $this->get(route('panel.diag_tests.index'))->assertOk()->assertDontSee('নমুনা রক্ত');
        $this->signInOwner('doctor');
        $this->get(route('panel.diag_tests.index'))->assertRedirect();
    }
}
