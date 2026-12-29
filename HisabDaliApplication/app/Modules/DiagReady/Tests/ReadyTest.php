<?php

namespace App\Modules\DiagReady\Tests;

use App\Models\AuditLog;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagBills\Support\DiagBillSettings;
use App\Modules\DiagPatients\Tests\CentreSetup;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\EduStudents\Tests\PageWalk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M77.05 Papers of a centre: ready, handed over, put right, the lists, money owed. Added by hand (batch 45). */
class ReadyTest extends TestCase
{
    use CentreSetup;
    use PageWalk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    /** @param array<string, mixed> $data */
    private function press(string $step, DiagBill $bill, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.diag_ready.index'))->post(route('panel.diag_ready.'.$step, $bill), $data + ['bill' => (string) $bill->getKey()]);
    }

    public function test_ready_and_handed_over_by_test_and_all_at_once(): void
    {
        $bill = $this->bill('ABC');
        [$a, $b, $c] = $this->lines($bill);
        $papers = fn () => Ready::papers(Ready::find($this->chamber, (string) $bill->getKey()));
        $this->clear($this->get(route('panel.diag_ready.index')))->assertSee($bill->label())->assertSee('নমুনা টেস্ট খ')->assertSee('সব প্রস্তুত');
        $this->press('mark', $bill)->assertSessionHasErrors('papers');
        $this->press('mark', $bill, ['lines' => [$a]])->assertSessionHasNoErrors();
        $this->assertSame('part', $papers());
        // In both lists: something is missing, something can be collected.
        $this->assertSame(['waiting' => 1, 'late' => 0, 'ready' => 1], Ready::counts($this->chamber));
        $this->press('hand', $bill, ['lines' => [$a, $b], 'how' => 'self'])->assertSessionHasErrors('papers');
        $this->press('hand', $bill, ['all' => '1'])->assertSessionHasErrors('how');
        $this->press('hand', $bill, ['all' => '1', 'how' => 'neighbour'])->assertSessionHasErrors('how');
        $this->press('hand', $bill, ['all' => '1', 'how' => 'slip'])->assertSessionHasNoErrors();
        $this->assertSame([['slip', true], [null, false], [null, false]], $bill->lines()->get()->map(fn ($l) => [$l->handed_how, $l->handed_at !== null])->all());
        $this->press('mark', $bill, ['all' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $papers());

        // A slip put right: not one that is handed over already.
        $this->press('unmark', $bill, ['lines' => [$a]])->assertSessionHasErrors('papers');
        $this->press('unmark', $bill, ['lines' => [$c]])->assertSessionHasNoErrors();
        $this->assertSame('part', $papers());
        $this->press('mark', $bill, ['all' => '1']);
        $this->press('hand', $bill, ['all' => '1', 'how' => 'self'])->assertSessionHasNoErrors();
        $this->press('hand', $bill, ['all' => '1', 'how' => 'self'])->assertSessionHasNoErrors();
        $this->assertSame('handed', $papers());
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('event', 'health.diagnostic.papers.handed')->count());
        $this->clear($this->get(route('panel.diag_ready.index', ['list' => 'handed'])))->assertSee($bill->label())->assertSee('রসিদ দেখিয়ে অন্য কেউ');

        // Taken back on the same day, not later.
        $this->press('undo', $bill, ['all' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $papers());
        $this->press('hand', $bill, ['all' => '1', 'how' => 'self']);
        $this->clock('2027-01-13 00:30');
        $this->press('undo', $bill, ['lines' => [$a]])->assertSessionHasErrors('papers');
        $this->assertSame('handed', $papers());
        $this->clock('2027-01-20 10:00');
        $this->clear($this->get(route('panel.diag_ready.index', ['list' => 'handed'])))->assertDontSee($bill->label());
        // By its number a bill is found in every state, in Bangla digits too.
        $this->clear($this->get(route('panel.diag_ready.index', ['n' => '১'])))->assertSee($bill->label());
        $this->clear($this->get(route('panel.diag_ready.index', ['n' => '99'])))->assertSee('এই নম্বরে কোনো বিল নেই');

        // The change log has the number of the bill, never a test.
        $this->assertStringNotContainsString('নমুনা টেস্ট', (string) DB::table('audit_logs')->where('event', 'like', 'health.diagnostic.papers.%')->selectRaw("string_agg(to_jsonb(audit_logs)::text, ' ') as t")->value('t'));
    }

    public function test_late_ones_stand_first_and_what_is_taken_back_stands_nowhere(): void
    {
        $slow = $this->bill('A', ['ready_by' => '2027-01-14 20:00']);
        $late = $this->bill('AB', ['ready_by' => '2027-01-12 17:00']);
        $gone = $this->bill('C');
        $this->assertSame([$late->number, $gone->number, $slow->number], Ready::waiting($this->chamber)->pluck('number')->all());
        $this->clear($this->get(route('panel.diag_ready.index')))->assertSeeInOrder([$late->label(), 'সময় পার হয়েছে', $gone->label(), $slow->label()]);
        Bills::cancel($gone, ['why' => 'not_done', 'account_id' => $this->till(), 'form_key' => (string) Str::uuid()], $this->by());
        Bills::drop($late->lines[1], ['account_id' => $this->till(), 'form_key' => (string) Str::uuid()], $this->by());
        $this->assertSame([$late->number, $slow->number], Ready::waiting($this->chamber)->pluck('number')->all());
        $this->not('gone', fn () => Ready::mark($this->chamber, $gone, null, $this->by()));
        $this->not('gone', fn () => Ready::mark($this->chamber, $late, [(string) $late->lines[1]->getKey()], $this->by()));
        Ready::mark($this->chamber, $late, null, $this->by());
        $this->assertSame('ready', Ready::papers(Ready::find($this->chamber, (string) $late->getKey())));
        $this->assertSame(['waiting' => 1, 'late' => 0, 'ready' => 1], Ready::counts($this->chamber));
    }

    public function test_by_test_papers_of_many_bills_are_ticked_at_once(): void
    {
        [$one, $two, $three] = [$this->bill('AB'), $this->bill('A'), $this->bill('B')];
        $page = route('panel.diag_ready.index', ['by' => 'test']);
        $this->clear($this->get($page))->assertSee('নমুনা টেস্ট ক')->assertSee($two->label());
        $this->from($page)->post(route('panel.diag_ready.many'), [])->assertSessionHasErrors('papers');
        $this->from($page)->post(route('panel.diag_ready.many'), ['lines' => [$this->lines($one)[0], $this->lines($two)[0]]])->assertSessionHasNoErrors()->assertRedirect($page);
        $this->assertSame(['part', 'ready', 'waiting'], array_map(fn (DiagBill $b) => Ready::papers(Ready::find($this->chamber, (string) $b->getKey())), [$one, $two, $three]));
        $this->clear($this->get($page))->assertDontSee('নমুনা টেস্ট ক');
    }

    public function test_money_that_is_owed_is_asked_about_and_never_stops_the_papers(): void
    {
        $bill = $this->bill('AB', ['whole' => false, 'paid' => 30000]);
        Ready::mark($this->chamber, $bill, null, $this->by());
        $this->clear($this->get(route('panel.diag_ready.index', ['list' => 'ready'])))->assertSee('৫০০')->assertSee('টাকা নিন')->assertSee('টাকা বাকি রেখেই');
        $this->assertTrue($this->not('owed', fn () => Ready::hand($this->chamber, $bill, null, 'self', $this->by()))->asks);
        $this->press('hand', $bill, ['all' => '1', 'how' => 'self'])->assertSessionHasErrors('sure');
        $this->press('hand', $bill, ['all' => '1', 'how' => 'self', 'sure' => '1'])->assertSessionHasNoErrors();
        $this->press('undo', $bill, ['all' => '1']);

        // Off: nothing is said.
        DiagBillSettings::save($this->chamber, ['owed' => 'off']);
        $this->clear($this->get(route('panel.diag_ready.index', ['list' => 'ready'])))->assertDontSee('টাকা বাকি রেখেই');
        $this->press('hand', $bill, ['all' => '1', 'how' => 'self'])->assertSessionHasNoErrors();
        $this->assertSame(50000, Bills::owed($bill->refresh()));
    }

    public function test_walls_and_permissions(): void
    {
        $bill = $this->bill('AB');
        $line = $this->lines($bill)[0];
        $this->signInOwner('diagnostic');
        $this->press('mark', $bill, ['all' => '1'])->assertNotFound();
        $this->post(route('panel.diag_ready.many'), ['lines' => [$line]])->assertSessionHasErrors('papers');
        $this->get(route('panel.diag_ready.sms', $bill))->assertNotFound();
        $this->assertSame('waiting', Ready::papers($bill->refresh()->load('lines')));

        $this->asChamberStaff('manager', without: ['health.diagnostic.ready.record', 'health.diagnostic.message.send', 'health.diagnostic.bill.manage']);
        $this->clear($this->get(route('panel.diag_ready.index')))->assertSee($bill->label())->assertDontSee('সব প্রস্তুত')->assertDontSee(route('panel.diag_ready.settings'));
        $this->press('mark', $bill, ['all' => '1'])->assertForbidden();
        $this->get(route('panel.diag_ready.settings'))->assertForbidden();
        $this->asChamberStaff('manager', without: ['health.diagnostic.bill.view']);
        $this->get(route('panel.diag_ready.index'))->assertForbidden();
    }

    public function test_every_page_and_button_in_both_languages(): void
    {
        $this->openCentreGate();
        $p = $this->patient(sms: true);
        $bill = $this->bill('AB', ['patient_id' => (string) $p->getKey(), 'whole' => false]);
        Ready::mark($this->chamber, $bill, [$this->lines($bill)[0]], $this->by());
        $this->bill('C');
        $done = $this->bill('A');
        Ready::mark($this->chamber, $done, null, $this->by());
        Ready::hand($this->chamber, $done, null, 'slip', $this->by());

        // The SMS and the paper of the consent speak the language of the papers of the business.
        foreach (['bn', 'en'] as $locale) {
            $walk = $this->walkPages([route('panel.diag_ready.index'), route('panel.diag_patients.index')], '#^/panel/(diag_ready|diag_patients(?!/consent))#', $locale, ['আপনার কিছু কাগজ প্রস্তুত। বিল ১।', 'নমুনা রহিমা', 'নমুনা টেস্ট ক', 'নমুনা টেস্ট খ', 'নমুনা টেস্ট গ', 'পরীক্ষার দোকান', (string) $this->doctor->name]);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(9, $walk['pages']);
        }

        // On the page of the bill too.
        $this->withSession(['locale' => 'bn']);
        $this->clear($this->get(route('panel.diag_bills.show', $bill)))->assertSee('কাগজ দেওয়া')->assertSee(route('panel.diag_ready.mark', $bill))->assertSee('টাকা বাকি রেখেই');
    }

    public function test_a_file_of_the_business_has_bills_by_number_only(): void
    {
        $this->openCentreGate();
        $this->bill('AB', ['patient_id' => (string) $this->patient()->getKey()]);
        $sets = collect(ExportSets::business($this->chamber)['sets'])->filter(fn (array $s) => str_starts_with($s['key'], 'diag_') || str_starts_with($s['key'], 'chamber_'))->keyBy('key');
        $this->assertEqualsCanonicalizing(['chamber_patients', 'chamber_consents', 'diag_tests', 'diag_test_prices', 'diag_bills', 'diag_bill_lines', 'diag_bill_money', 'diag_messages'], $sets->keys()->intersect(['chamber_patients', 'chamber_consents', 'diag_tests', 'diag_test_prices', 'diag_bills', 'diag_bill_lines', 'diag_bill_money', 'diag_messages'])->all());
        $this->assertNotContains('patient_id', $sets['diag_bills']['columns']);
        $all = (string) json_encode($sets->map(fn (array $s) => $s['query']->get())->all(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('রহিমা', $all);
        $this->assertStringNotContainsString('data_enc', $all);
    }
}
