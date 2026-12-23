<?php

namespace App\Modules\LaundryWork\Tests;

use App\Models\BusinessModule;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Tests\LaundrySetup;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryWork\Support\DayNews;
use App\Modules\LaundryWork\Support\Work;
use App\Modules\LaundryWork\Support\WorkReport;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/** M43.03 The pages of the work as people use them. Added by hand (batch 27). */
class WorkPagesTest extends TestCase
{
    use LaundrySetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
    }

    /** @return list<string> */
    private function pieces(LaundryOrder $order, int ...$no): array
    {
        return $order->pieces()->when($no !== [], fn ($q) => $q->whereIn('no', $no))->pluck('id')->all();
    }

    public function test_the_board_and_its_presses(): void
    {
        $this->get(route('panel.laundry_work.index'))->assertOk()->assertSee(__('laundry_work.empty'));
        $order = $this->laundryOrder();
        $this->get(route('panel.laundry_work.index'))->assertOk()->assertSee('৪টির ০টি তৈরি')->assertSee('রাশেদা বেগম')->assertSee(__('laundry_work.press.wash'))->assertDontSee('1711556677');
        $press = fn (string $step, array $more = []) => $this->post(route('panel.laundry_work.step', $order), ['step' => $step] + $more);
        $press('wash')->assertSessionHasNoErrors()->assertRedirect(route('panel.laundry_work.index').'#o-'.$order->id);
        // Pressed twice by two people: told, nothing changes.
        $press('wash', ['to' => 'show'])->assertSessionHas('success', __('laundry_work.done.there', ['order' => $order->number().' (রাশেদা বেগম)']))->assertRedirect(route('panel.laundry_work.show', $order));
        $press('fly')->assertSessionHasErrors('work');
        $this->get(route('panel.laundry_work.show', $order))->assertOk()->assertSee(__('laundry_work.at.wash'))->assertSee(__('laundry_work.history.undo'));
        $press('ready')->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_work.index'))->assertOk()->assertSee(__('laundry_work.groups.ready'))->assertSee('৪টির ৪টি তৈরি');
        $this->post(route('panel.laundry_work.undo', $order), ['move' => (string) Work::last($order)->id])->assertSessionHasNoErrors();
        $this->assertSame('active', $order->fresh()->state);
    }

    public function test_one_tag_after_the_other(): void
    {
        $order = $this->laundryOrder();
        $this->get(route('panel.laundry_work.scan', ['step' => 'iron']))->assertOk()->assertSee('name="step" value="iron"', false);
        $scan = fn (string $tag, string $step = 'iron') => $this->post(route('panel.laundry_work.scanned'), ['tag' => $tag, 'step' => $step]);
        $bangla = strtr($order->serial.'-2', array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
        $scan($bangla)->assertSessionHasNoErrors()->assertRedirect(route('panel.laundry_work.scan', ['step' => 'iron']));
        $this->assertSame('iron', $order->pieces()->where('no', 2)->value('step'));
        $scan($order->serial.'-2')->assertSessionHas('success', __('laundry_work.done.scan_there', ['tag' => $bangla, 'name' => 'শার্ট']));
        $this->get(route('panel.laundry_work.scan'))->assertOk()->assertSee(__('laundry_work.scan.mine'))->assertSee($bangla);
        $scan('999-1')->assertSessionHasErrors('tag');
        $scan('<b>')->assertSessionHasErrors('tag');
        $this->post(route('panel.laundry_work.scanned'), ['tag' => ['x'], 'step' => ['y']])->assertSessionHasErrors('tag');

        // Another laundry's tag does not exist here.
        ['business' => $other] = $this->signInOwner('laundry');
        $scan($order->serial.'-1')->assertSessionHasErrors('tag');
        $this->get(route('panel.laundry_work.show', $order))->assertNotFound();
        $this->post(route('panel.laundry_work.step', $order), ['step' => 'ready'])->assertNotFound();
        $this->get(route('panel.laundry_work.index'))->assertOk()->assertDontSee('রাশেদা');
        BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M43'], ['enabled' => false]);
        $this->freshAccess();
        $this->assertContains($this->get(route('panel.laundry_work.index'))->getStatusCode(), [302, 403, 404]);
    }

    public function test_ticked_pieces_and_one_that_cannot_be_found(): void
    {
        $order = $this->laundryOrder();
        $post = fn (string $what, array $pieces, array $more = []) => $this->post(route('panel.laundry_work.pieces', $order), ['what' => $what, 'pieces' => $pieces] + $more);
        $post('iron', $this->pieces($order, 1, 2))->assertSessionHasNoErrors();
        $post('missing', $this->pieces($order, 3), ['note' => 'শেলফে নেই'])->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_work.show', $order))->assertOk()->assertSee('শেলফে নেই')->assertSee(__('laundry_work.pieces.missing'))->assertSee(__('laundry_work.press.found'));
        $this->get(route('panel.laundry_work.index'))->assertOk()->assertSee(__('laundry_work.marked.title'));
        $post('iron', [])->assertSessionHasErrors('pieces');
        $post('sleep', $this->pieces($order, 1))->assertSessionHasErrors('what');
        $post('found', $this->pieces($order, 3))->assertSessionHasNoErrors();
        $this->assertSame('in', $order->pieces()->where('no', 3)->value('state'));
        $this->get(route('panel.laundry_orders.show', $order))->assertOk()->assertSee(__('laundry_work.steps_page'));
        $this->get(route('panel.laundry_pieces.index', ['q' => $order->serial.'-1']))->assertOk()->assertSee(__('laundry_work.press.iron'));
    }

    public function test_handing_over_with_the_bill_and_the_money(): void
    {
        $order = $this->laundryOrder();
        Work::ready($order, $this->laundryUserId);
        $this->get(route('panel.laundry_work.give', $order))->assertOk()->assertSee('৳২৪০')->assertSee(__('laundry_work.give.bill_now'));
        $form = ['pieces' => $this->pieces($order, 1, 2, 3), 'person' => 'করিম', 'form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $this->laundryCash, 'amount' => '২০০']]];
        $cash = $this->laundryBalance('1010');
        $this->post(route('panel.laundry_work.give.store', $order), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.laundry_work.show', $order));
        // The same form again changes nothing.
        $this->post(route('panel.laundry_work.give.store', $order), $form)->assertSessionHasNoErrors();
        $this->assertSame(['ready', 20000, 4000], [$order->fresh()->state, $this->laundryBalance('1010') - $cash, Bills::figures($order->fresh())['due']]);

        // The rest: the last piece and what was still owed (an empty sum is all of it).
        $this->get(route('panel.laundry_work.give', $order))->assertOk()->assertSee('৳৪০')->assertDontSee(__('laundry_work.give.bill_now'));
        $this->post(route('panel.laundry_work.give.store', $order), ['pieces' => $this->pieces($order, 4), 'form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $this->laundryCash, 'amount' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(['delivered', 24000, 0], [$order->fresh()->state, $this->laundryBalance('1010') - $cash, Bills::figures($order->fresh())['due']]);
        $this->get(route('panel.laundry_work.show', $order))->assertOk()->assertSee('করিম');
        $this->get(route('panel.laundry_work.give', $order))->assertOk()->assertSee(__('laundry_work.give.none'));
    }

    public function test_somebody_without_an_account_pays_all_or_gives_a_mobile(): void
    {
        $order = $this->laundryOrder(null, ['name' => 'পথচারী']);
        Work::ready($order, $this->laundryUserId);
        $form = fn (string $amount, array $more = []) => $more + ['pieces' => $this->pieces($order), 'form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $this->laundryCash, 'amount' => $amount]]];
        // Refused as a whole: no bill, no money, the clothes stay.
        $this->post(route('panel.laundry_work.give.store', $order), $form('100'))->assertSessionHasErrors()->assertRedirect(route('panel.laundry_work.give', $order));
        $this->assertSame(['ready', false], [$order->fresh()->state, $order->fresh()->isBilled()]);
        $this->get(route('panel.laundry_work.give', $order))->assertOk()->assertSee('name="new_mobile"', false);
        $this->post(route('panel.laundry_work.give.store', $order), $form('100', ['new_name' => 'পথচারী', 'new_mobile' => '০১৯১১০০০০৪৪']))->assertSessionHasNoErrors();
        $this->assertSame(['delivered', 14000], [$order->fresh()->state, Bills::figures($order->fresh())['due']]);
        $this->assertNotNull($order->fresh()->party_id);
    }

    public function test_who_may_do_what(): void
    {
        $order = $this->laundryOrder();
        $this->asLaundryStaff('viewer');
        $this->get(route('panel.laundry_work.index'))->assertOk()->assertDontSee(__('laundry_work.press.wash'));
        $this->get(route('panel.laundry_work.show', $order))->assertOk()->assertDontSee(__('laundry_work.each.help'));
        $this->post(route('panel.laundry_work.step', $order), ['step' => 'wash'])->assertForbidden();
        $this->get(route('panel.laundry_work.scan'))->assertForbidden();
        $this->get(route('panel.laundry_work.give', $order))->assertForbidden();
        $this->asLaundryStaff('data_entry');
        $this->post(route('panel.laundry_work.step', $order), ['step' => 'wash'])->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_work.settings'))->assertForbidden();
        $this->asLaundryStaff('manager');
        $this->get(route('panel.laundry_work.settings'))->assertOk();
    }

    public function test_the_steps_are_set(): void
    {
        $this->get(route('panel.laundry_work.settings'))->assertOk()->assertSee(__('laundry_work.steps.marks'));
        $put = fn (array $steps, array $more = []) => $this->put(route('panel.laundry_work.settings.save'), $more + ['steps' => $steps, 'uncollected_days' => '১০', 'trip_keep_months' => '৩']);
        $put(['wash' => '২', 'marks' => '১', 'iron' => '3', 'pack' => ''])->assertSessionHasNoErrors();
        $set = LaundrySettings::of($this->laundry->fresh());
        $this->assertSame([['marks', 'wash', 'iron'], 10, 3], [$set['work_steps'], $set['uncollected_days'], $set['trip_keep_months']]);
        $put(['wash' => '1', 'iron' => '1'])->assertSessionHasErrors('steps');
        $put(['wash' => '', 'iron' => ''])->assertSessionHasErrors('steps');
        $put(['fly' => '1'])->assertSessionHasErrors('steps');
        $put(['wash' => '1'], ['uncollected_days' => '0'])->assertSessionHasErrors('uncollected_days');
    }

    public function test_every_page_in_both_languages(): void
    {
        $this->laundry->forceFill(['name' => 'Clean Laundry'])->save();
        DB::table('parties')->where('id', $this->rasheda->id)->update(['name' => 'Rasheda']);
        $orders = [$late, $work, $lost, $ready, $given] = [$this->laundryOrder(null, ['due_on' => '2026-12-23', 'due_time' => '11:30', 'express' => true]), $this->laundryOrder(), $this->laundryOrder([$this->clothes($this->shirt, $this->washIron), $this->kilos('2.5', 2)]), $this->laundryOrder(), $this->laundryOrder()];
        $this->laundryOwner->forceFill(['name' => 'Owner'])->save();
        Work::press($work, 'iron', $this->laundryUserId);
        Work::press($lost, 'wash', $this->laundryUserId);
        Work::mark($lost->pieces()->first(), 'missing', 'not on the shelf', $this->laundryUserId);
        Work::ready($ready, $this->laundryUserId);
        Work::ready($given, $this->laundryUserId);
        Bills::create($given, [], $this->laundryUserId);
        Work::give($given, $this->pieces($given, 1), ['person' => 'Karim'], $this->laundryUserId);
        Work::undo($given, $this->laundryUserId);
        Work::give($given, $this->pieces($given), [], $this->laundryUserId);
        $this->laundryClock('2026-12-31 12:00');
        $this->asLaundryOwner();
        $pages = array_map(fn (string $r) => route('panel.laundry_work.'.$r), ['index', 'scan', 'uncollected', 'print', 'settings']);
        $pages[] = route('panel.laundry_work.index', ['group' => 'late']);
        $pages[] = route('panel.laundry_work.index', ['group' => 'tomorrow']);

        foreach ($orders as $order) {
            array_push($pages, route('panel.laundry_work.show', $order), route('panel.laundry_work.give', $order));
        }

        foreach (WorkReport::BY as $by) {
            $pages[] = route('panel.laundry_work.report', ['by' => $by]);
        }

        foreach (['bn', 'en'] as $locale) {
            $this->laundryOwner->forceFill(['locale' => $locale])->save();
            $this->actingAs($this->laundryOwner->fresh())->withSession(['locale' => $locale, CurrentBusiness::SESSION_KEY => $this->laundry->getKey()]);

            foreach ($pages as $url) {
                $html = (string) $this->get($url)->assertOk()->getContent();
                $body = (string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', substr($html, (int) strpos($html, '<body')));
                $this->assertDoesNotMatchRegularExpression('/\b(laundry_work|laundry_orders|laundry_prices|laundry_bills|reports)\.[a-z_]+/', strip_tags($body), $url);

                if ($locale === 'en') {
                    $main = preg_match('/<main\b.*<\/main>/s', $body, $m) === 1 ? $m[0] : $body;
                    // The money accounts are named in Bangla by the books.
                    $main = (string) preg_replace('/<select\b.*?<\/select>/s', '', $main);
                    $this->assertDoesNotMatchRegularExpression('/[\x{0985}-\x{09B9}]/u', strip_tags($main), $url);
                }

                // A mobile only where somebody is to be called.
                str_contains($url, 'uncollected') || str_contains($url, 'give') || $this->assertStringNotContainsString('1711556677', $body, $url);
            }
        }
    }

    public function test_the_report_counts_in_time_and_late(): void
    {
        $this->assertSame([], array_values(array_filter(ReportRegistry::errors(), fn ($e) => str_contains($e, 'service.laundry.work'))));
        $soon = $this->laundryOrder(null, ['due_on' => '2026-12-23', 'due_time' => '12:00']);
        $end = $this->laundryOrder(null, ['due_on' => '2026-12-23']);
        $this->laundryOrder();
        $this->laundryClock('2026-12-23 23:30');
        Work::ready($soon, $this->laundryUserId);
        Work::ready($end, $this->laundryUserId);
        Bills::create($end, [], $this->laundryUserId);
        Work::give($end, $this->pieces($end), [], $this->laundryUserId);
        $period = ReportPeriod::fromRequest(Request::create('/', 'GET', ['period' => 'today']));
        $day = WorkReport::report($this->laundry, $period, 'day');
        $this->assertSame(['taken' => 3, 'pieces' => 12, 'ready' => 2, 'in_time' => 1, 'late' => 1, 'share' => 50, 'delivered' => 1], $day['sums']);
        $this->assertCount(1, $day['rows']);
        $this->assertSame([[4, 1], [4, 1]], array_map(fn ($r) => [$r['pieces'], $r['orders']], WorkReport::report($this->laundry, $period, 'step')['rows']));
        $this->assertSame([0, 8, 4], array_values(array_diff_key(WorkReport::report($this->laundry, $period, 'member')['rows'][0], ['name' => 0])));
        $csv = $this->get(route('panel.laundry_work.report', ['by' => 'step', 'period' => 'today', 'export' => 'csv']))->assertOk();
        $this->assertStringContainsString(__('laundry_work.pieces.in'), (string) ($csv->baseResponse instanceof StreamedResponse ? $csv->streamedContent() : $csv->getContent()));
    }

    public function test_one_line_in_the_morning_without_names(): void
    {
        $this->laundryOrder(null, ['due_on' => '2026-12-24']);
        $this->laundryOrder(null, ['due_on' => '2026-12-24']);
        $this->laundryOrder(null, ['due_on' => '2026-12-23']);
        $viewer = $this->asLaundryStaff('viewer');
        $worker = $this->asLaundryStaff('data_entry');
        $all = fn () => Notification::query()->where('type', 'laundry.day')->where('channel', Notification::IN_APP)->get();
        $this->laundryClock('2026-12-24 07:07');
        $this->assertSame(0, DayNews::run());
        $this->laundryClock('2026-12-24 08:07');
        $this->assertSame(1, DayNews::run());
        DayNews::run();
        $this->assertEqualsCanonicalizing([(string) $this->laundryOwner->id, (string) $worker->id], $all()->pluck('user_id')->map(strval(...))->all());
        $this->assertNotContains((string) $viewer->id, $all()->pluck('user_id')->all());
        $this->assertSame(__('laundry_work.news.both', ['today' => '২', 'late' => '১'], 'bn'), $all()->first()->body);
    }

    public function test_the_tables_go_with_the_export_and_away_with_the_migration(): void
    {
        Work::ready($this->laundryOrder(), $this->laundryUserId);
        $sets = collect(ExportSets::business($this->laundry->fresh())['sets'])->keyBy('key');
        $this->assertCount(1, $sets['laundry_moves']['query']->get());
        $this->assertCount(4, $sets['laundry_move_pieces']['query']->get());
        (require glob(app_path('Modules/LaundryWork/Database/Migrations/*.php'))[0])->down();
        $this->assertFalse(Schema::hasTable('laundry_moves') || Schema::hasColumn('laundry_orders', 'ready_at'));
    }
}
