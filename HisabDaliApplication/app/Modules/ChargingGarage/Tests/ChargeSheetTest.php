<?php

namespace App\Modules\ChargingGarage\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Support\ChargingException;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\ChargingGarage\Support\Rates;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M40.04 The list of a night and the books behind it. Added by hand (batch 26). */
class ChargeSheetTest extends TestCase
{
    use ChargingSetup;
    use RefreshDatabase;

    public function test_one_press_for_each_vehicle(): void
    {
        $this->prices();
        [$red, $blue, $green] = [$this->garageVehicle(), $this->garageVehicle('নীল', 'charge', 'জলিল'), $this->garageVehicle('সবুজ', 'charge', 'সোহেল')];
        $press = fn ($v, string $do) => $this->post(route('panel.charging.store'), ['night' => self::NIGHT, 'do' => $v->id.':'.$do])->assertSessionHasNoErrors()->assertRedirectContains(route('panel.charging.index', ['night' => self::NIGHT]));
        $this->get(route('panel.charging.index'))->assertOk()->assertSee('লাল ইজিবাইক')->assertSee('এখনো লেখা হয়নি: ৩টি')->assertSee('চার্জ ৳১২০.০০');
        $press($red, 'now');
        $press($blue, 'credit');
        $press($green, 'absent');

        $this->assertSame([12000, 12000, -24000], [$this->book('1010'), $this->book('1100', $blue->party_id), $this->book('4954')]);
        $this->assertSame(['charged', 'charged', 'absent'], ChargingLog::query()->orderBy('created_at')->pluck('state')->all());
        $this->assertSame(2, Voucher::query()->where('voucher_type', 'charge_bill')->count());
        $this->assertMatchesRegularExpression('/^BC-/', Voucher::query()->where('voucher_type', 'charge_bill')->first()->number);
        // Pressed again it is found done, not written twice.
        $press($red, 'now');
        $this->assertSame(3, ChargingLog::query()->count());
        // Another state for the same night is not written over in silence.
        $this->post(route('panel.charging.store'), ['night' => self::NIGHT, 'do' => $red->id.':absent'])->assertSessionHasErrors('rows.'.$red->id);
        $this->get(route('panel.charging.index'))->assertOk()->assertSee('লেখা হয়েছে: ৩টি')->assertDontSee('এখনো লেখা হয়নি');
    }

    public function test_all_ticked_with_one_press_and_a_voucher_for_each(): void
    {
        $this->prices();
        [$a, $unit, $month, $own] = [$this->garageVehicle(), $this->garageVehicle('হলুদ অটো', 'unit', 'বাবুল'), $this->garageVehicle('সাদা', 'month', 'মতিন'), $this->ownVehicle()];
        $form = ['night' => '২০২৬-১২-২২', 'all' => 'credit', 'picked' => [$a->id, $unit->id, $month->id, $own->id], 'rows' => [$unit->id => ['before' => '১০০', 'after' => '']]];
        // The one without a reading is refused, the others are written.
        $this->post(route('panel.charging.store'), $form)->assertSessionHasErrors(['rows.'.$unit->id, 'picked'])->assertSessionHas('success');
        $this->assertSame(3, ChargingLog::query()->count());
        $this->assertSame([12000, 0], [$this->book('1100', $a->party_id), $this->book('1100', $month->party_id)]);
        $this->assertSame([0, null], [ChargingLog::query()->where('charging_vehicle_id', $own->id)->sole()->amount_paisa, ChargingLog::query()->where('charging_vehicle_id', $own->id)->sole()->voucher_id]);

        $this->post(route('panel.charging.store'), ['picked' => [$unit->id], 'rows' => [$unit->id => ['before' => '১০০', 'after' => '১০৯.৫']]] + $form)->assertSessionHasNoErrors();
        $log = ChargingLog::query()->where('charging_vehicle_id', $unit->id)->sole();
        $this->assertSame([9.5, 14250, 14250], [$log->units, $log->amount_paisa, $this->book('1100', $unit->party_id)]);
        // The next night begins where this one ended.
        $this->clockAt('2026-12-23 20:00');
        $this->get(route('panel.charging.index'))->assertOk()->assertSee('value="১০৯.৫"', false);
        $this->post(route('panel.charging.store'), ['night' => self::NIGHT, 'all' => 'now'])->assertSessionHasErrors('picked');
    }

    public function test_after_one_press_the_page_goes_on_with_the_next_and_keeps_what_was_typed(): void
    {
        $this->prices();
        [$a, $b, $c] = [$this->garageVehicle('A', 'charge', 'কামাল'), $this->garageVehicle('B', 'unit', 'জামাল'), $this->garageVehicle('C', 'charge', 'হাসান')];
        $form = ['night' => self::NIGHT, 'picked' => [$c->id], 'rows' => [$b->id => ['before' => '10', 'after' => '19']]];
        $this->post(route('panel.charging.store'), ['do' => $a->id.':now'] + $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.charging.index', ['night' => self::NIGHT]).'#v-'.$b->id)->assertSessionHasInput('rows', $form['rows'])->assertSessionHasInput('picked', [$c->id]);
        $this->post(route('panel.charging.store'), ['do' => $c->id.':now'] + $form)->assertRedirect(route('panel.charging.index', ['night' => self::NIGHT]).'#written');
    }

    public function test_prices_by_vehicle_kind_and_day_with_parking(): void
    {
        $this->prices();
        $red = $this->garageVehicle();
        $small = $this->garageVehicle('রিকশা ৭', 'charge', 'জলিল', ['kind' => 'erickshaw']);
        $by = (string) $this->user->id;
        Rates::set($this->business, ChargingRate::CHARGE, 'erickshaw', null, '2026-12-01', 8000, $by);
        Rates::set($this->business, ChargingRate::CHARGE, null, (string) $red->id, '2026-12-22', 10000, $by);
        Rates::set($this->business, ChargingRate::NIGHT, null, null, '2026-12-22', 2000, $by);

        $this->assertSame([12000, 12000], [($old = $this->write($red, [], '2026-12-21'))->amount_paisa, $old->rate_paisa]);
        $log = $this->write($red);
        $this->assertSame([10000, 2000, 12000], [$log->charge_paisa, $log->parking_paisa, $log->amount_paisa]);
        $this->assertSame(['লাল ইজিবাইক, ২২-১২-২০২৬ রাতের চার্জ', 'লাল ইজিবাইক, ২২-১২-২০২৬ রাতে রাখার ভাড়া'], $log->voucher->lines()->where('line_kind', 'account')->orderBy('line_no')->pluck('description')->all());
        $this->assertSame(10000, $this->write($small)->amount_paisa);
        $this->assertSame([2000, 'parked'], [($p = $this->write($this->garageVehicle('কালো', 'charge', 'হাসান'), ['state' => 'parked']))->amount_paisa, $p->state]);
        // An empty price of its own ends it: the one for all counts again; what is written keeps its price.
        Rates::set($this->business, ChargingRate::CHARGE, null, (string) $red->id, '2026-12-23', null, $by);
        $this->clockAt('2026-12-23 20:00');
        $this->assertSame([14000, 12000], [$this->write($red, [], '2026-12-23')->amount_paisa, $log->fresh()->amount_paisa]);
    }

    public function test_another_sum_needs_a_reason_and_no_price_a_sum(): void
    {
        $red = $this->garageVehicle();
        $this->refused('no_price', fn () => $this->write($red));
        $this->assertSame([null, 9000], [($log = $this->write($red, ['amount' => 9000], '2026-12-20'))->listPaisa(), $log->amount_paisa]);
        $this->prices();
        $this->refused('reason', fn () => $this->write($red, ['amount' => 10000]));
        $this->refused('free_reason', fn () => $this->write($red, ['amount' => 0]));
        $this->refused('paid_more', fn () => $this->write($red, ['paid' => 20000]));
        $this->refused('account', fn () => $this->write($red, ['account_id' => (string) Str::uuid()]));
        $free = $this->write($red, ['amount' => 0, 'reason' => 'পুরনো গ্রাহক'], '2026-12-21');
        $this->assertNull($free->voucher_id);

        $log = $this->write($red, ['amount' => 10000, 'reason' => 'অর্ধেক চার্জ', 'paid' => 4000]);
        $this->assertSame([4000, 6000, 6000], [$log->paidPaisa(), $log->duePaisa(), $this->book('1100', $red->party_id)]);
        $this->assertSame(1, AuditLog::query()->where('event', 'transport.charging.log.other_sum')->where('subject_id', $log->id)->count());
    }

    public function test_readings_and_units_are_looked_at(): void
    {
        $this->prices();
        $v = $this->garageVehicle('হলুদ', 'unit');
        $this->refused('units', fn () => $this->write($v, ['before' => 100000]));
        $this->refused('both_readings', fn () => $this->write($v, ['after' => 100000]));
        $this->refused('reading_less', fn () => $this->write($v, ['before' => 100000, 'after' => 100000]));
        $this->refused('units_many', fn () => $this->write($v, ['before' => 0, 'after' => 201000]));
        $this->assertSame(15000, $this->write($v, ['units' => 10000])->amount_paisa);
        // One paid by the charge can have its units written too, for the electricity.
        $this->assertSame([12000, 8.0], [($log = $this->write($this->garageVehicle(), ['before' => 5000, 'after' => 13000]))->amount_paisa, $log->units]);
        $this->assertStringNotContainsString('ইউনিট', (string) $log->voucher->lines()->where('line_kind', 'account')->value('description'));
    }

    public function test_a_vehicle_that_comes_once_pays_at_once(): void
    {
        $this->prices();
        $this->post(route('panel.charging.logs.store'), $this->logForm(null, ['name' => 'অচেনা অটো', 'kind' => 'auto', 'paid_by' => 'credit']))->assertSessionHasErrors('paid_by');
        $this->post(route('panel.charging.logs.store'), $form = $this->logForm(null, ['name' => 'অচেনা অটো', 'kind' => 'auto']))->assertSessionHasNoErrors();
        // The same form sent twice writes it once.
        $this->post(route('panel.charging.logs.store'), $form)->assertSessionHasNoErrors();
        $log = ChargingLog::query()->sole();
        $this->assertSame([null, null, 12000, 0], [$log->party_id, $log->charging_vehicle_id, $this->book('1010'), $this->book('1100')]);
        $this->get(route('panel.charging.logs.show', $log))->assertOk()->assertSee('একবার আসা গাড়ি');
        $this->post(route('panel.charging.logs.store'), $this->logForm(null))->assertSessionHasErrors('name');
    }

    public function test_a_second_time_in_one_night(): void
    {
        $this->prices();
        $red = $this->garageVehicle();
        $this->write($red);
        $this->post(route('panel.charging.logs.store'), $this->logForm($red))->assertSessionHasErrors('state');
        $this->from(route('panel.charging.create', ['vehicle' => $red->id]))->followingRedirects()->post(route('panel.charging.logs.store'), $this->logForm($red))->assertOk()->assertSee('আগেই আছে')->assertSee('name="again"', false);
        $this->post(route('panel.charging.logs.store'), $this->logForm($red, ['again' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([1, 2], ChargingLog::query()->orderBy('turn')->pluck('turn')->all());
        // The database holds it as well.
        $this->expectException(UniqueConstraintViolationException::class);
        $twin = ChargingLog::query()->first()->replicate(['voucher_id']);
        $twin->forceFill(['form_key' => (string) Str::uuid()])->save();
    }

    public function test_it_is_taken_back_with_its_voucher_from_either_page(): void
    {
        $this->prices();
        $red = $this->garageVehicle();
        $log = $this->write($red, ['paid_by' => 'credit']);
        $this->post(route('panel.charging.logs.undo', $log), ['reason' => 'না'])->assertSessionHasErrors('reason');
        $this->post(route('panel.charging.logs.undo', $log), ['reason' => $this->reason()])->assertSessionHasNoErrors();
        $this->assertTrue($log->fresh()->isUndone());
        $this->assertSame([0, 0], [$this->book('1100', $red->party_id), $this->book('4954')]);
        $this->post(route('panel.charging.logs.undo', $log), ['reason' => $this->reason()])->assertSessionHasErrors('reason');

        // Reversed on the page of the voucher, the night is free again too.
        $second = $this->write($red);
        $this->get(route('panel.vouchers.show', $second->voucher_id))->assertOk()->assertSee('লাল ইজিবাইক, ২২-১২-২০২৬ রাতের চার্জ');
        Vouchers::reverse($second->voucher, $this->reason(), (string) $this->user->id);
        $this->assertSame([true, $this->reason(), (string) $this->user->id], [$second->fresh()->isUndone(), $second->fresh()->undo_reason, (string) $second->fresh()->undone_by]);
        $this->assertSame(1, $this->write($red)->turn);
    }

    public function test_a_night_is_corrected(): void
    {
        $this->prices();
        $red = $this->garageVehicle();
        $log = $this->write($red);
        $this->get(route('panel.charging.logs.edit', $log))->assertOk()->assertSee('ঠিক করুন');
        $form = $this->logForm(null, ['state' => 'charged', 'paid_by' => 'part', 'paid' => '৫০', 'amount' => '১০০', 'reason' => 'কম চার্জ', 'why' => $this->reason()]);
        $this->put(route('panel.charging.logs.update', $log), ['why' => ''] + $form)->assertSessionHasErrors('why');
        $this->put(route('panel.charging.logs.update', $log), $form)->assertSessionHasNoErrors();
        $this->put(route('panel.charging.logs.update', $log), $form)->assertSessionHasNoErrors();
        $new = ChargingLog::query()->standing()->sole();
        $this->assertSame([10000, 5000, 1], [$new->amount_paisa, $new->paidPaisa(), $new->turn]);
        $this->assertSame([5000, 5000, -10000], [$this->book('1010'), $this->book('1100', $red->party_id), $this->book('4954')]);
        // A refused change leaves the old one as it was.
        $this->put(route('panel.charging.logs.update', $new), $this->logForm(null, ['amount' => '90', 'why' => $this->reason()]))->assertSessionHasErrors('reason');
        $this->assertFalse($new->fresh()->isUndone());
    }

    public function test_nights_that_cannot_be_written(): void
    {
        $this->prices('2026-11-01');
        $red = $this->garageVehicle();
        $this->refused('future', fn () => $this->write($red, [], '2026-12-23'));
        $this->refused('too_old', fn () => $this->write($red, [], '2026-12-14'));
        $this->business->forceFill(['lock_date' => '2026-12-20'])->save();
        $this->refused('locked', fn () => $this->write($red, [], '2026-12-20'));
        $this->get(route('panel.charging.index', ['night' => '2026-12-20']))->assertOk()->assertSee('খাতা বন্ধ')->assertDontSee('name="do"', false);
        $this->assertSame(12000, $this->write($red, [], '2026-12-21')->amount_paisa);
    }

    public function test_in_the_morning_the_night_before_opens(): void
    {
        $this->clockAt('2026-12-22 08:00');
        $this->assertSame('2026-12-21', ChargingSettings::night($this->business));
        $this->clockAt('2026-12-22 12:00');
        $this->assertSame('2026-12-22', ChargingSettings::night($this->business));
        $this->business->forceFill(['lock_date' => '2026-12-21'])->save();
        $this->clockAt('2026-12-22 08:00');
        $this->assertSame('2026-12-22', ChargingSettings::night($this->business));
    }

    public function test_the_list_asks_the_database_the_same_for_many(): void
    {
        $this->prices();
        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(route('panel.charging.index'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->write($this->garageVehicle('ক', 'charge', 'কামাল'));
        $this->garageVehicle('খ', 'unit', 'খালেক');
        $count();
        $few = $count();

        foreach (range(1, 6) as $n) {
            $v = $this->garageVehicle('গাড়ি '.$n, $n % 2 ? 'charge' : 'unit', 'মানুষ '.chr(64 + $n));
            $n > 3 && $this->write($v, ['units' => 5000]);
        }

        $this->assertLessThanOrEqual($few + 1, $count());
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (ChargingException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('charging.errors', $e->userMessage());
        }
    }
}
