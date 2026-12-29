<?php

namespace App\Modules\ChamberFees\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\ChamberFees\Models\ChamberFee;
use App\Modules\ChamberFees\Models\ChamberFeeRate;
use App\Modules\ChamberFees\Support\FeeRates;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberFees\Support\VisitFeeSettings;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Home\Tests\Ids;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M76.02 The list of fees, taking, less, free, taking back, and what stays out of the books. Added by hand (batch 44). */
class ChamberFeeTest extends TestCase
{
    use ChamberSetup;
    use PageWalk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (ChamberException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return;
        }

        $this->fail('not refused: '.$reason);
    }

    public function test_the_list_of_fees_is_written_with_bangla_digits_and_hung_up(): void
    {
        $this->whole($this->get(route('panel.chamber_fee_rates.index')))->assertSee('আমরা কোনো ফি বলে দিই না');
        $this->whole($this->get(route('panel.chamber_fee_rates.print')))->assertSee('এখনো কোনো ফি লেখা হয়নি');
        $this->whole($this->get(route('panel.chamber_fee_rates.create', ['kind' => 'old'])));
        $send = fn (array $v) => $this->post(route('panel.chamber_fee_rates.store'), $v + ['kind' => 'new', 'amount' => '৮০০', 'starts_on' => '2027-01-01', 'within_days' => '']);
        $send([])->assertSessionHasNoErrors()->assertRedirect(route('panel.chamber_fee_rates.index'));
        $send([])->assertSessionHasErrors('starts_on');
        $send(['amount' => '১০০০', 'starts_on' => '2027-02-01'])->assertSessionHasNoErrors();
        $send(['kind' => 'old', 'amount' => '৫০০', 'within_days' => '৯০'])->assertSessionHasNoErrors();
        $send(['kind' => 'report', 'amount' => '-৫'])->assertSessionHasErrors('amount');
        $send(['kind' => 'report', 'amount' => ''])->assertSessionHasErrors('amount');
        $send(['kind' => 'report', 'amount' => '৯৯৯৯৯৯'])->assertSessionHasErrors('amount');
        $send(['kind' => 'x'])->assertSessionHasErrors('kind');

        // The newest that has begun counts; the one of February waits.
        $this->assertSame([80000, 50000, null], array_map(fn ($r) => $r?->amount_paisa, array_values(FeeRates::on($this->chamber, '2027-01-12'))));
        $this->assertSame(100000, FeeRates::on($this->chamber, '2027-02-01')['new']->amount_paisa);
        $page = $this->whole($this->get(route('panel.chamber_fee_rates.index')))->assertSee('সামনে চালু হবে')->assertSee('শেষ দেখানোর ৯০ দিনের মধ্যে');
        $page->assertSee(route('panel.chamber_fee_rates.create', ['kind' => 'report']));
        $this->whole($this->get(route('panel.chamber_fee_rates.print')))->assertSee('৳৮০০.০০')->assertDontSee('৳১,০০০.০০')->assertDontSee('রিপোর্ট দেখানো');

        $rate = ChamberFeeRate::query()->where('kind', 'old')->sole();
        $this->whole($this->get(route('panel.chamber_fee_rates.edit', $rate)));
        $this->put(route('panel.chamber_fee_rates.update', $rate), ['kind' => 'old', 'amount' => '০', 'starts_on' => '2027-01-01', 'within_days' => ''])->assertSessionHasNoErrors();
        $this->assertSame([0, null], [$rate->refresh()->amount_paisa, $rate->within_days]);
        $this->delete(route('panel.chamber_fee_rates.destroy', $rate))->assertRedirect();
        $this->assertSame(2, ChamberFeeRate::query()->count());
    }

    public function test_a_fee_is_taken_once_for_a_serial_and_nobody_is_named_in_the_books(): void
    {
        $this->rate();
        $serial = $this->serial();
        $this->whole($this->get(route('panel.chamber_fees.index')))->assertSee($serial->label());
        $this->whole($this->get(route('panel.chamber_fees.take', ['serial' => $serial->getKey()])))->assertSee('৳৮০০.০০');
        $key = (string) Str::uuid();
        $this->press($serial, ['form_key' => $key])->assertSessionHasNoErrors();
        $this->press($serial, ['form_key' => $key])->assertSessionHasNoErrors();
        $this->press($serial)->assertSessionHasErrors('form');

        $fee = ChamberFee::query()->sole();
        $this->assertSame([80000, 0, 80000, 1, null], [$fee->gross_paisa, $fee->less_paisa, $fee->paid_paisa, $fee->number, $fee->why]);
        $this->assertSame([800.0, -800.0], [$this->ledger('4998'), $this->ledger('1010')]);
        $voucher = Voucher::query()->sole();
        $this->assertSame(['chamber_fee', null, null], [$voucher->voucher_type, $voucher->party_id, $voucher->notes]);
        $this->assertStringStartsWith('HF', $voucher->number);
        $this->assertSame(0, DB::table('ledger_lines')->whereNotNull('party_id')->count());
        $this->assertSame(0, DB::table('parties')->where('business_id', $this->chamber->getKey())->count());

        $this->whole($this->get(route('panel.chamber_fees.receipt', $fee)))->assertSee($serial->plain())->assertSee('রসিদ ১');
        $this->whole($this->get(route('panel.chamber_fees.receipt.print', $fee)))->assertSee('রোগীর কপি')->assertSee('চেম্বারের কপি');
        $this->whole($this->get(route('panel.chamber_fees.receipt.print', [$fee, 'paper' => 'thermal80'])))->assertDontSee('চেম্বারের কপি');
        $this->get(route('panel.chamber_fees.take', ['serial' => $serial->getKey()]))->assertRedirect(route('panel.chamber_fees.receipt', $fee));
        $this->whole($this->get(route('panel.vouchers.show', $voucher)))->assertSee(route('panel.chamber_fees.receipt', $fee));

        // The change log says the serial, never the sum.
        $log = Ids::without(AuditLog::query()->withoutGlobalScopes()->where('event', 'like', '%fee.taken')->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString($serial->plain('bn'), $log);
        $this->assertStringNotContainsString('80000', $log);
        $this->assertStringNotContainsString('৮০০', $log);
        $html = view('chamber_fees::partials.of_serial', ['serial' => $serial])->render();
        $this->assertStringContainsString('৳৮০০.০০', $html);
    }

    public function test_less_needs_a_reason_and_somebody_who_may(): void
    {
        $this->rate();
        $this->rate('report', 0);
        [$a, $b, $c, $d] = [$this->serial(), $this->serial(), $this->serial(), $this->serial('report')];
        $this->press($a, ['taken' => '৫০০'])->assertSessionHasErrors('why');
        $this->press($a, ['taken' => '৯০০'])->assertSessionHasErrors('taken');
        $this->press($a, ['taken' => '৫০০', 'why' => 'poor'])->assertSessionHasNoErrors();
        // Nothing at all: a row and a receipt, but no voucher; also for a kind that is free on the list.
        $this->press($b, ['taken' => '০', 'why' => 'colleague', 'account_id' => ''])->assertSessionHasNoErrors();
        $this->press($d, ['account_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame([[50000, 30000, 'poor'], [0, 80000, 'colleague'], [0, 0, null]], ChamberFee::query()->orderBy('number')->get()->map(fn ($f) => [$f->paid_paisa, $f->less_paisa, $f->why])->all());
        $this->assertSame([1, 500.0], [Voucher::query()->count(), $this->ledger('4998')]);
        $free = VisitFees::of($b);
        $this->whole($this->get(route('panel.chamber_fees.receipt', $free)))->assertSee('এই ভিজিটে ফি নেওয়া হয়নি');
        $this->whole($this->get(route('panel.chamber_fees.receipt.print', $free)));
        $this->whole($this->get(route('panel.chamber_fees.index')))->assertSee('অসচ্ছল')->assertSee('ফি ছাড়া');
        $this->post(route('panel.chamber_fees.receipt.undo', $free), ['reason' => 'other'])->assertSessionHasNoErrors();
        $this->assertNull(VisitFees::of($b));

        // The desk: nothing less at the start, then what the owner allows.
        $this->press($c, ['account_id' => ''])->assertSessionHasErrors('account_id');
        $this->put(route('panel.chamber_fees.settings'), ['less_percent' => '১৫০'])->assertSessionHasErrors('less_percent');
        $this->asChamberStaff();
        $this->whole($this->get(route('panel.chamber_fees.take', ['serial' => $c->getKey()])))->assertSee('কম নেওয়ার অনুমতি আপনার নেই');
        $this->press($c, ['taken' => '৭৯৯', 'why' => 'known'])->assertSessionHasErrors('taken');
        $this->put(route('panel.chamber_fees.settings'), ['less_percent' => '১০০'])->assertForbidden();
        VisitFeeSettings::save($this->chamber, 25);
        $this->freshAccess();
        $this->press($c, ['taken' => '৫৯৯', 'why' => 'known'])->assertSessionHasErrors('taken');
        $this->press($c, ['taken' => '৬০০', 'why' => 'known'])->assertSessionHasNoErrors();
        $this->assertSame(20000, VisitFees::of($c)->less_paisa);
    }

    public function test_without_a_list_the_desk_writes_the_sum_and_a_visit_without_a_serial_gets_one(): void
    {
        $this->whole($this->get(route('panel.chamber_fees.take')))->assertSee('ফি ঠিক করা নেই');
        $this->press(null)->assertSessionHasErrors('taken');
        $key = (string) Str::uuid();
        $this->assertSame(0, ChamberSerial::query()->count());
        $this->press(null, ['taken' => '৭০০', 'form_key' => $key, 'sure' => '1'])->assertSessionHasNoErrors();
        $this->press(null, ['taken' => '৭০০', 'form_key' => $key, 'sure' => '1'])->assertSessionHasNoErrors();
        $serial = ChamberSerial::query()->sole();
        $this->assertSame(['new', 'waiting', 70000], [$serial->kind, $serial->state, VisitFees::of($serial)->paid_paisa]);
        // A refused fee takes its serial back with it.
        $this->rate('old', 400);
        $this->press(null, ['kind' => 'old', 'taken' => '৯০০', 'sure' => '1'])->assertSessionHasErrors('taken');
        $this->assertSame(1, ChamberSerial::query()->count());
        // Who may not give a serial may not do it here.
        $this->asChamberStaff(without: ['health.chamber.serial.record']);
        $this->whole($this->get(route('panel.chamber_fees.take')))->assertSee('নতুন সিরিয়াল দেওয়ার অনুমতি আপনার নেই');
        $this->press(null, ['kind' => 'old', 'sure' => '1'])->assertForbidden();
    }

    public function test_a_receipt_is_taken_back_here_or_on_the_page_of_vouchers(): void
    {
        $this->rate();
        $serial = $this->serial();
        $fee = $this->took($serial);
        $this->assertThrows(fn () => Serials::cancel($serial, 'patient', $this->by()), ChamberException::class);
        $this->post(route('panel.chamber_fees.receipt.undo', $fee), ['reason' => 'কিছু একটা'])->assertSessionHasErrors('reason');
        $this->post(route('panel.chamber_fees.receipt.undo', $fee), ['reason' => 'given_back'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0, null], [$this->ledger('4998'), $this->ledger('1010'), VisitFees::of($serial)]);
        $this->refused('undone', fn () => VisitFees::undo($fee, 'other', $this->by()));
        $this->whole($this->get(route('panel.chamber_fees.receipt', $fee)))->assertSee('এই রসিদ বাতিল করা হয়েছে');
        $this->whole($this->get(route('panel.chamber_fees.receipt.print', $fee)));

        $again = $this->took($serial);
        $this->assertSame(2, $again->number);
        Vouchers::reverse($again->voucher, 'ভুল হয়েছে', $this->by());
        $this->assertFalse($again->refresh()->stands());
        $this->took($serial, 600, ['less' => 0, 'kind' => 'old']);
        $this->assertSame(600.0, $this->ledger('4998'));
    }

    public function test_every_reason_of_the_list_is_long_enough_for_the_books(): void
    {
        $this->rate();
        $serial = $this->serial();

        foreach (VisitFees::UNDO as $why) {
            $fee = $this->took($serial);
            VisitFees::undo($fee, $why, $this->by());
            $this->assertFalse($fee->refresh()->stands(), $why);
        }

        $this->assertSame(0.0, $this->ledger('4998'));
    }

    public function test_what_was_not_taken_is_a_list_and_no_debt(): void
    {
        $this->rate();
        [$old, $longAgo] = [$this->serial(day: '2027-01-08'), $this->serial(day: '2027-01-02')];
        [$waiting, $gone, $paid] = [$this->serial(state: 'waiting'), $this->serial(state: 'absent'), $this->serial()];
        $this->took($paid);
        $this->assertSame([(string) $old->getKey()], VisitFees::unpaid($this->chamber, '2027-01-05', '2027-01-12')->pluck('id')->all());
        $this->whole($this->get(route('panel.chamber_fees.unpaid')))->assertSee($old->plain())->assertDontSee($longAgo->plain())->assertSee('হিসাবের খাতায় কারও নামে বাকি লেখা হয় না');
        $this->whole($this->get(route('panel.chamber_fees.index')))->assertSee(route('panel.chamber_fees.take', ['serial' => $waiting->getKey()]))->assertDontSee(route('panel.chamber_fees.take', ['serial' => $gone->getKey()]))->assertSee('আগের কয়েক দিনে ১ জনের');
        $this->assertSame(0.0, $this->ledger('1100'));
        $this->refused('serial_state', fn () => $this->took($gone));
        $this->refused('changed', fn () => $this->took($waiting, 700));
        $this->refused('day_later', fn () => $this->took($waiting, 800, ['day' => '2027-01-13']));

        // The list of the day of the visit counts, also when the money comes later.
        $this->rate('new', 900, '2027-01-10');
        $this->assertSame(80000, $this->took($old)->gross_paisa);
        $this->assertSame(90000, $this->took($waiting, 900)->gross_paisa);
        $this->assertCount(3, VisitFees::ofMany($this->chamber, [(string) $old->getKey(), (string) $waiting->getKey(), (string) $paid->getKey()]));
    }

    public function test_pages_are_for_who_has_the_key_and_for_this_chamber_only(): void
    {
        $this->rate();
        $serial = $this->serial();
        $fee = $this->took($serial);
        $this->asChamberStaff();
        $this->whole($this->get(route('panel.chamber_fees.receipt', $fee)))->assertDontSee(route('panel.chamber_fees.receipt.undo', $fee));
        $this->post(route('panel.chamber_fees.receipt.undo', $fee), ['reason' => 'other'])->assertForbidden();
        $this->get(route('panel.chamber_fee_rates.create'))->assertForbidden();
        $this->asChamberStaff('viewer');
        $this->get(route('panel.chamber_fees.index'))->assertForbidden();
        $this->assertSame('', trim(view('chamber_fees::partials.of_serial', ['serial' => $serial])->render()));
        $this->signInOwner('doctor');
        $this->get(route('panel.chamber_fees.receipt', $fee))->assertNotFound();
        $this->get(route('panel.chamber_fees.take', ['serial' => $serial->getKey()]))->assertNotFound();
        $this->post(route('panel.chamber_fees.take.store'), ['serial' => $serial->getKey(), 'kind' => 'new', 'form_key' => (string) Str::uuid()])->assertNotFound();
        $this->get(route('panel.chamber_fee_rates.edit', ChamberFeeRate::query()->withoutGlobalScope('business')->first()))->assertNotFound();
        $this->signInOwner('retail');
        $this->get(route('panel.chamber_fees.index'))->assertRedirect();
    }

    public function test_the_export_and_the_end_of_a_closed_chamber(): void
    {
        $this->rate();
        $this->took($this->serial());
        $sets = collect(ExportSets::business($this->chamber)['sets'])->keyBy('key');
        $this->assertSame(['ভিজিটের ফি ও রসিদ', 'বেতনের তালিকার মানুষ'], [$sets['chamber_fees']['bn'], $sets['mosque_staff']['bn']]);
        $this->assertArrayNotHasKey('mosque_things', $sets->all());
        // Only a chamber that is closed is forgotten; the books stay, and nobody is named in them.
        VisitFees::forget($this->by());
        $this->assertSame(1, ChamberFee::query()->count());
        DB::table('businesses')->where('id', $this->chamber->getKey())->update(['status' => 'closed']);
        VisitFees::forget($this->by());
        $this->assertSame([0, 800.0], [ChamberFee::query()->withoutGlobalScope('business')->count(), $this->ledger('4998')]);
    }

    public function test_every_link_and_form_in_both_languages(): void
    {
        $this->rate();
        $open = $this->serial();
        $fee = $this->took($this->serial('new'));
        $rate = ChamberFeeRate::query()->sole();
        $starts = [route('panel.chamber_fees.index'), route('panel.chamber_fees.unpaid'), route('panel.chamber_fees.take'), route('panel.chamber_fees.take', ['serial' => $open->getKey()]), route('panel.chamber_fees.receipt', $fee),
            route('panel.chamber_fee_rates.index'), route('panel.chamber_fee_rates.create'), route('panel.chamber_fee_rates.edit', $rate), route('panel.chamber_fee_rates.print')];
        // The paper speaks the language chosen for papers, not that of the page.
        $own = '#^/panel/chamber_fees(?!.*receipts/[0-9a-f-]+/print)#';

        foreach (['bn', 'en'] as $locale) {
            $this->doctor->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);
            $found = $this->walkPages($starts, $own, $locale, ['পরীক্ষার দোকান', $this->doctor->name], 60);
            $this->assertSame([], $found['faults']);
            $this->assertGreaterThanOrEqual(9, $found['pages']);
        }

        $this->assertSame([], $this->sendOddForms([route('panel.chamber_fees.take'), route('panel.chamber_fee_rates.create'), route('panel.chamber_fee_rates.index')]));
    }
}
