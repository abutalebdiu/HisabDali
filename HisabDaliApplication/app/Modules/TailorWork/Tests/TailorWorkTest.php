<?php

namespace App\Modules\TailorWork\Tests;

use App\Modules\Notifications\Models\Notification;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorOrders\Support\OrderMoney;
use App\Modules\TailorOrders\Tests\TailorSetup;
use App\Modules\TailorWork\Support\Board;
use App\Modules\TailorWork\Support\DayNews;
use App\Modules\TailorWork\Support\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M62.03 The steps of the work, the trial, one step back, a fitting without a new charge, the board, the morning notice, and what who sews may see. Added by hand (batch 37). */
class TailorWorkTest extends TestCase
{
    use RefreshDatabase;
    use TailorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTailor();
    }

    private function piece(TailorOrder $order, int $no = 1): TailorPiece
    {
        return $order->pieces()->where('no', $no)->sole();
    }

    private function refused(string $key, \Closure $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$key);
        } catch (TailorException $e) {
            $this->assertSame($key, $e->reason());
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }

    public function test_steps_with_a_trial_one_back_and_twice_pressed(): void
    {
        $order = $this->order([$this->sew($this->panjabi, 2)], ['trial_on' => '2026-12-30']);
        $seen = [(string) $this->piece($order)->getKey() => 'new'];
        Work::step($order, $seen, $this->by);
        $this->refused('moved', fn () => Work::step($order, $seen, $this->by));
        $this->assertSame(['cut', 'active'], [$this->piece($order)->step, $order->refresh()->state]);
        Work::back($this->piece($order));
        $this->assertSame(['new', 'planned'], [$this->piece($order)->step, $order->refresh()->state]);
        $this->refused('nothing_back', fn () => Work::back($this->piece($order)));

        $this->steps($order, 3);
        $this->assertSame(['trial', 'trial'], $order->pieces()->pluck('step')->all());
        $this->refused('what', fn () => Work::trial($this->piece($order), false, ' ', $this->by));
        Work::trial($this->piece($order), false, 'হাতা আধা ইঞ্চি ছোট', $this->by);
        Work::trial($this->piece($order, 2), true, null, $this->by);
        $this->assertSame(['fix', 'done', 'হাতা আধা ইঞ্চি ছোট'], [$this->piece($order)->step, $this->piece($order, 2)->step, $this->piece($order)->fix_note]);
        $this->assertSame('active', $order->refresh()->state);
        $this->steps($order, 1, [1]);
        $this->assertSame(['ready', true], [$order->state, $order->ready_at !== null]);

        // Without a trial day a sewn piece is ready.
        $this->assertSame('ready', $this->steps($this->order([$this->sew($this->pyjama)]))->state);
    }

    public function test_a_fitting_costs_nothing_and_ends_after_the_days_of_the_shop(): void
    {
        $order = $this->steps($this->order([$this->sew($this->panjabi, 2)]));
        $this->refused('not_given', fn () => Work::fitting($this->piece($order), 'কোমর ঢিলা', $this->by));
        $this->give($order, null, ['amount' => '900']);
        $before = $this->income();
        $this->clock('2027-01-05 11:00');
        Work::fitting($this->piece($order), 'কোমর ঢিলা', $this->by);
        $this->assertSame(['fix', 'active', 1], [$this->piece($order)->step, $order->refresh()->state, $this->piece($order)->back_count]);
        $this->assertSame([900, 900, 0], $this->sums($order));
        $this->steps($order, 1, [1]);
        $this->assertSame('ready', $order->state);
        $this->assertNull($this->give($order, [1]), 'no new bill');
        $this->assertSame([$before, 'delivered', 1], [$this->income(), $order->refresh()->state, $order->bills()->count()]);
        $this->clock('2027-01-12 11:00');
        $this->refused('fitting_late', fn () => Work::fitting($this->piece($order), 'কোমর ঢিলা', $this->by));
    }

    public function test_the_board_and_the_morning_notice_without_names(): void
    {
        $this->order(more: ['trial_on' => '2026-12-26']);
        $this->order(more: ['due_on' => '2026-12-26']);
        $this->order(more: ['due_on' => '2026-12-27']);
        $late = $this->order(more: ['due_on' => '2026-12-26']);
        $late->forceFill(['due_on' => '2026-12-24', 'taken_on' => '2026-12-20'])->save();
        $counts = fn (array $keys, bool $delivery = false) => array_map(fn ($g) => $g['count'], Board::groups($this->shop, $keys, null, $delivery));
        $this->assertSame(['trial_late' => 0, 'trial_today' => 1, 'late' => 1, 'today' => 1, 'tomorrow' => 1, 'later' => 0], $counts(Board::WORK));
        $this->assertSame(['late' => 1, 'today' => 1, 'tomorrow' => 1, 'ready' => 0], $counts(Board::DELIVERY, true));
        $this->assertSame(12, Board::steps($this->shop)['new']);

        $all = fn () => Notification::query()->where('type', 'tailor.day')->where('channel', Notification::IN_APP)->get();
        $this->clock('2026-12-26 07:30');
        $this->assertSame(0, DayNews::run());
        $this->clock('2026-12-26 08:09');
        $this->assertSame(1, DayNews::run());
        DayNews::run();
        $this->assertCount(1, $all());
        $words = json_encode($all()->first()->getAttributes(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('মালেক', $words);
    }

    public function test_who_sews_sees_no_price_mobile_or_dues(): void
    {
        $order = $this->order([$this->sew($this->panjabi, 1, ['figures' => ['length' => '40.5'], 'model' => 'বোতাম কাঠের'])], ['trial_on' => '2026-12-26']);
        $this->only(['commerce.tailoring.work.manage', 'commerce.tailoring.measure.view']);

        foreach (['/panel/tailor_work', '/panel/tailor_work/'.$order->getKey(), '/panel/tailor_work/'.$order->getKey().'/slip'] as $url) {
            $this->clean($this->get($url))->assertSee('আবদুল মালেক')->assertSee('বোতাম কাঠের')->assertDontSee('৪৫০')->assertDontSee('1711556677');
        }

        $this->get('/panel/tailor_work/'.$order->getKey())->assertSee('৪০½');

        foreach (['/panel/tailor_orders', '/panel/tailor_orders/'.$order->getKey(), '/panel/tailor_deliveries', '/panel/tailor_sms', '/panel/tailor_orders/'.$order->getKey().'/memo'] as $url) {
            $this->assertSame(403, $this->get($url)->getStatusCode(), $url);
        }

        $piece = $this->piece($order);
        $this->post('/panel/tailor_work/'.$order->getKey().'/step', ['one' => (string) $piece->getKey(), 'steps' => [(string) $piece->getKey() => 'new']])->assertSessionHas('success');
        $this->post('/panel/tailor_work/'.$order->getKey().'/worker', ['pieces' => [(string) $piece->getKey()], 'worker' => 'কামাল'])->assertSessionHas('success');
        $this->post('/panel/tailor_work/'.$order->getKey().'/step', ['pieces' => [(string) $piece->getKey()], 'steps' => [(string) $piece->getKey() => 'cut']])->assertSessionHas('success');
        $this->post('/panel/tailor_work/piece/'.$piece->getKey().'/trial', ['fits' => '0'])->assertSessionHasErrors('what');
        $this->post('/panel/tailor_work/piece/'.$piece->getKey().'/trial', ['fits' => '0', 'what' => 'লম্বা কমান'])->assertSessionHas('success');
        $this->assertSame(['fix', 'কামাল', 'লম্বা কমান'], array_values($piece->refresh()->only(['step', 'worker_name', 'fix_note'])));
        $this->post('/panel/tailor_work/piece/'.$piece->getKey().'/back')->assertSessionHas('success');
        $this->post('/panel/tailor_deliveries/'.$order->getKey(), ['form_key' => (string) Str::uuid(), 'pieces' => [(string) $piece->getKey()]])->assertForbidden();
        $this->clean($this->get('/panel/tailor_work?step=sew'))->assertSee('কামাল');
    }

    public function test_the_pages_of_a_delivery_from_the_form_to_the_receipt(): void
    {
        $order = $this->steps($this->order([$this->sew($this->panjabi, 2)], ['amount' => '100']));
        $this->clean($this->get('/panel/tailor_deliveries'))->assertSee('আবদুল মালেক')->assertDontSee('1711556677');
        $this->clean($this->get($url = '/panel/tailor_deliveries/'.$order->getKey()))->assertSee('৳৮০০');
        $piece = (string) $this->piece($order)->getKey();
        $this->post($url, ['form_key' => (string) Str::uuid(), 'pieces' => []])->assertSessionHasErrors('pieces');
        $form = ['form_key' => (string) Str::uuid(), 'pieces' => [$piece], 'paid' => '৩৫০', 'account_id' => $this->cash];
        $this->post($url, $form)->assertRedirect('/panel/tailor_orders/'.$order->getKey());
        $this->post($url, $form)->assertRedirect('/panel/tailor_orders/'.$order->getKey());
        $this->assertSame([900, 450, 450], $this->sums($order));
        $bill = $order->bills()->sole();

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);

            foreach (['/panel/tailor_deliveries/receipt/'.$bill->getKey(), '/panel/tailor_orders/'.$order->getKey(), $url, '/panel/tailor_deliveries', '/panel/tailor_work', '/panel/tailor_work/'.$order->getKey()] as $page) {
                $this->clean($this->get($page));
            }
        }

        $this->post('/panel/tailor_deliveries/piece/'.$piece.'/fitting', ['what' => 'হাতা ছোট'])->assertSessionHas('success');
        $this->post('/panel/tailor_deliveries/undo/'.$bill->getKey(), ['reason' => 'ভুল'])->assertSessionHas('success');
        $this->assertSame([900, 450, 450], $this->sums($order));
        $this->assertSame(0, $this->income());
        $this->assertSame(45000, OrderMoney::figures($order)['free']);

        // Another shop cannot touch it.
        ['business' => $other] = $this->signInOwner('clothing');
        \App\Models\BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M62'], ['enabled' => true]);

        foreach (['/panel/tailor_deliveries/'.$order->getKey(), '/panel/tailor_deliveries/receipt/'.$bill->getKey(), '/panel/tailor_orders/'.$order->getKey(), '/panel/tailor_work/'.$order->getKey()] as $page) {
            $this->get($page)->assertNotFound();
        }

        $this->post('/panel/tailor_work/piece/'.$piece.'/back')->assertNotFound();
    }
}
