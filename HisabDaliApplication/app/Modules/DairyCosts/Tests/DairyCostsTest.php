<?php

namespace App\Modules\DairyCosts\Tests;

use App\Modules\CarePlans\Models\CareTask;
use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\DairyCosts\Support\CowCosts;
use App\Modules\DairyCosts\Support\Feedings;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Tests\LivestockSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M58.04 Feed for the herd, treatment of one cow, and what they cost. Added by hand (batch 35). */
class DairyCostsTest extends TestCase
{
    use LivestockSetup;
    use RefreshDatabase;

    protected function farmType(): string
    {
        return 'dairy';
    }

    /** @return array{0: LivestockUnit, 1: LivestockUnit, 2: LivestockUnit} */
    private function three(): array
    {
        $cows = array_map(fn ($n) => $this->cow(['name' => $n, 'tag' => 'T-'.$n]), ['লালী', 'কালী', 'ধলী']);
        Cows::inMilk($cows[0], '2026-12-01', null);
        Cows::inMilk($cows[1], '2026-12-01', null);

        return $cows;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function form(array $data = []): array
    {
        return $data + ['form_key' => (string) Str::uuid(), 'done_on' => '২০২৬-১২-২২', 'name' => 'ভুসি', 'qty' => '১০', 'unit' => 'kg', 'who' => 'all', 'source' => 'none'];
    }

    public function test_feed_for_all_in_milk_and_by_share_with_bangla_digits(): void
    {
        [$a, $b, $c] = $this->three();
        $bought = $this->form(['source' => 'bought', 'cost' => '৫০০', 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $this->get(route('panel.dairy_feed.index'))->assertOk();
        $this->post(route('panel.dairy_feed.store'), $bought)->assertSessionHasNoErrors()->assertRedirect(route('panel.dairy_feed.index', ['day' => '2026-12-22']));
        $this->post(route('panel.dairy_feed.store'), $bought)->assertSessionHasNoErrors();
        $this->assertSame([1, 3, 50000, 1], [DairyFeeding::query()->count(), LivestockRecord::query()->where('kind', 'feed')->count(), $this->balance('5981'), LivestockRecord::query()->where('kind', 'feed')->distinct()->count('voucher_id')]);

        $this->post(route('panel.dairy_feed.store'), $this->form(['who' => 'milking', 'name' => 'দানাদার']))->assertSessionHasNoErrors();
        $this->assertSame(2, LivestockRecord::query()->where('details->name', 'দানাদার')->count());
        $this->post(route('panel.dairy_feed.store'), $this->form(['who' => 'chosen', 'name' => 'খৈল', 'units' => [(string) $a->id, (string) $c->id], 'shares' => [(string) $a->id => '১.৫', (string) $c->id => '১', (string) $b->id => '9']]))->assertSessionHasNoErrors();
        $this->assertSame([6.0, 4.0], LivestockRecord::query()->where('details->name', 'খৈল')->orderByDesc('qty')->pluck('qty')->map(fn ($q) => (float) $q)->all());

        $this->post(route('panel.dairy_feed.store'), $this->form(['who' => 'chosen']))->assertSessionHasErrors('units');
        $this->post(route('panel.dairy_feed.store'), $this->form(['qty' => '']))->assertSessionHasErrors('qty');
        $this->post(route('panel.dairy_feed.store'), $this->form(['source' => 'bought', 'cost' => '500', 'pay' => 'due']))->assertSessionHasErrors('party_id');
        $this->post(route('panel.dairy_feed.store'), $this->form(['done_on' => '2026-12-23']))->assertSessionHasErrors('done_on');
        // A cow that came after that day is simply not in "all".
        $late = $this->cow(['name' => 'নতুন', 'got_on' => '2026-12-21']);
        $this->post(route('panel.dairy_feed.store'), $this->form(['done_on' => '2026-12-20', 'name' => 'খড়']))->assertSessionHasNoErrors();
        $this->assertSame(0, LivestockRecord::query()->where('kind', 'feed')->where('livestock_unit_id', $late->id)->count());
        $this->get(route('panel.dairy_feed.index'))->assertOk()->assertSee('ভুসি ১০ কেজি')->assertSee('৩টা গরু');
    }

    public function test_the_same_as_yesterday_and_all_of_it_taken_back(): void
    {
        $this->three();
        $item = $this->feed('ভুসি', '100', '50');
        foreach ([$this->form(['done_on' => '2026-12-21', 'source' => 'stock', 'item_id' => (string) $item->id, 'stock_location_id' => $this->store(), 'qty' => '10']), $this->form(['done_on' => '2026-12-21', 'name' => 'ঘাস', 'qty' => '৪৫'])] as $f) {
            $this->post(route('panel.dairy_feed.store'), $f)->assertSessionHasNoErrors();
        }
        $this->get(route('panel.dairy_feed.index'))->assertOk()->assertSee(__('dairy_costs.feed.again_all'));
        $again = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-22', 'feedings' => DairyFeeding::query()->pluck('id')->all()];
        $this->post(route('panel.dairy_feed.repeat'), $again)->assertSessionHasNoErrors();
        $this->post(route('panel.dairy_feed.repeat'), $again)->assertSessionHasNoErrors();
        $this->assertSame([4, 80.0, 100000], [DairyFeeding::query()->count(), $this->stock($item), $this->balance('5981')]);
        $this->get(route('panel.dairy_feed.index'))->assertOk()->assertDontSee(__('dairy_costs.feed.again_all'));

        $today = DairyFeeding::query()->where('source', 'stock')->where('done_on', '2026-12-22')->sole();
        $this->get(route('panel.dairy_feed.show', $today))->assertOk()->assertSee('৩.৩৩৪ কেজি');
        $this->post(route('panel.dairy_feed.undo', $today), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.dairy_feed.undo', $today), ['reason' => 'আজ ভুসি দেওয়া হয়নি'])->assertSessionHasNoErrors();
        $this->assertSame([90.0, 50000, 1], [$this->stock($item), $this->balance('5981'), Feedings::between($this->business, '2026-12-22', '2026-12-22')->count()]);
        $this->get(route('panel.dairy_feed.show', $today))->assertNotFound();
        // The voucher alone cannot go.
        $voucher = LivestockRecord::query()->standing()->whereNotNull('voucher_id')->first()->voucher;
        $this->assertThrows(fn () => \App\Modules\Vouchers\Support\Vouchers::reverse($voucher, 'শুধু ভাউচারটা', null), \App\Modules\Vouchers\Support\VoucherException::class);
    }

    public function test_an_old_form_after_it_was_taken_back_does_not_say_that_it_is_saved(): void
    {
        [$cow] = $this->three();
        $form = $this->form();
        $this->post(route('panel.dairy_feed.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.dairy_feed.undo', DairyFeeding::query()->sole()), ['reason' => 'আজ ভুসি দেওয়া হয়নি'])->assertSessionHasNoErrors();
        $this->post(route('panel.dairy_feed.store'), $form)->assertSessionHasErrors('done_on');
        $sick = ['form_key' => (string) Str::uuid(), 'cow' => (string) $cow->id, 'done_on' => '2026-12-22', 'seen' => 'জ্বর', 'source' => 'none'];
        $this->post(route('panel.dairy_health.store'), $sick)->assertSessionHasNoErrors();
        \App\Modules\Livestock\Support\Records::cancel(LivestockRecord::query()->where('kind', 'treatment')->sole(), 'ভুল গরু ছিল', (string) $this->user->id);
        $this->post(route('panel.dairy_health.store'), $sick)->assertSessionHasErrors('done_on');
        $this->assertSame(0, LivestockRecord::query()->standing()->whereIn('kind', ['feed', 'treatment'])->count());
    }

    public function test_a_treatment_marks_her_milk_and_brings_the_next_days(): void
    {
        [$a] = $this->three();
        $form = ['form_key' => (string) Str::uuid(), 'cow' => (string) $a->id, 'done_on' => '2026-12-22', 'seen' => 'জ্বর, খাওয়া কম', 'name' => 'ওষুধ ক', 'by_whom' => 'ডা. সালাম', 'wait' => ['milk' => '৪'], 'source' => 'bought', 'cost' => '৬৫০.৫০', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'more_days' => '৪', 'visit_on' => '২০২৬-১২-২৮'];
        $this->get(route('panel.dairy_health.create', ['cow' => $a->id]))->assertOk();
        $this->post(route('panel.dairy_health.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.dairy_health.index', ['cow' => $a->id]));
        $this->post(route('panel.dairy_health.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([65050, 5, '2026-12-26'], [$this->balance('5982', (string) $a->asset_id), CareTask::query()->count(), Records::waiting($a)['milk']['until']]);
        $this->assertSame(['2026-12-23', '2026-12-24', '2026-12-25', '2026-12-26'], CareTask::query()->where('kind', 'medicine')->orderBy('due_on')->get()->map(fn ($t) => $t->due_on->toDateString())->all());
        $this->get(route('panel.dairy_health.index'))->assertOk()->assertSee(__('dairy_costs.health.no_sale'))->assertSee('জ্বর, খাওয়া কম')->assertSee('ওষুধ ক');
        $this->post(route('panel.dairy_health.store'), ['seen' => '', 'name' => ''] + $form)->assertSessionHasErrors(['seen']);
        $this->post(route('panel.dairy_health.store'), ['name' => '', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors(['name']);
        $visit = CareTask::query()->where('kind', 'other')->sole();
        $this->post(route('panel.care_plans.give.store'), ['form_key' => (string) Str::uuid(), 'tasks' => [(string) $visit->id], 'kind' => 'other', 'name' => $visit->name, 'done_on' => '2026-12-22', 'source' => 'none'])->assertSessionHasNoErrors();
        $this->assertSame(['done', 'note'], [$visit->refresh()->state, $visit->record->kind]);
    }

    public function test_costs_agree_with_the_ledger_and_a_litre_says_where_it_comes_from(): void
    {
        [$a, $b] = $this->three();
        $cash = $this->account('1010');
        $pay = fn (int $paisa) => ['source' => 'bought', 'cost_paisa' => $paisa, 'pay' => 'now', 'payment_account_id' => $cash];
        Feedings::write($this->business, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-20', 'name' => 'ভুসি', 'who' => 'all'] + $pay(100001), null);
        $this->record($a, 'treatment', ['name' => 'ওষুধ'] + $pay(20000));
        $this->record($a, 'breeding', ['name' => 'বীজ'] + $pay(30000));
        $wage = $this->account('5170') ?: $this->account('5110');
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-20', 'lines' => [['account_id' => $wage, 'amount_paisa' => 50000]], 'payments' => [['account_id' => $cash, 'amount_paisa' => 50000]]], (string) $this->user->id);
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-20', 'asset_id' => (string) $b->asset_id, 'lines' => [['account_id' => $wage, 'amount_paisa' => 7000]], 'payments' => [['account_id' => $cash, 'amount_paisa' => 7000]]], (string) $this->user->id);
        $new = Cows::add($this->business, ['form_key' => (string) Str::uuid(), 'name' => 'কেনা গাভী', 'sex' => 'female', 'got' => 'bought', 'got_on' => '2026-12-21'], ['amount_paisa' => 9000000, 'pay' => 'now', 'payment_account_id' => $cash], (string) $this->user->id);
        $this->record($a, 'milk', ['morning' => 6, 'evening' => 4]);

        $book = CowCosts::of($this->business, '2026-12-01', '2026-12-31');
        $mine = $book['rows']->keyBy(fn ($r) => (string) $r->unit->id);
        $this->assertSame(['feed' => 33335, 'treatment' => 20000, 'breeding' => 30000, 'other' => 0, 'running' => 83335, 'bought' => 0], $mine[(string) $a->id]->money);
        $this->assertSame([7000, 9000000, 0], [$mine[(string) $b->id]->money['other'], $mine[(string) $new->id]->money['bought'], $mine[(string) $new->id]->money['running']]);
        $this->assertSame([50000, 9000000, 207001], [$book['loose_sum'], $book['bought'], $book['running']]);
        // Everything together is every cost in the books.
        $all = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', 'expense')->selectRaw('sum(l.debit) - sum(l.credit) as n')->value('n');
        $this->assertSame($all, $book['running'] + $book['bought']);
        $this->assertSame([10.0, 20700], [$book['litres'], $book['per_litre']]);
        $this->get(route('panel.dairy_costs.index'))->assertOk()->assertSee('২,০৭০.০১')->assertSee('১০ লিটার')->assertSee('৯০,০০০');
        $this->get(route('panel.dairy_costs.index', ['period' => 'custom', 'from' => '2026-12-22', 'to' => '2026-12-22']))->assertOk()->assertSee(__('dairy_costs.none'));
        $this->get(route('panel.dairy_costs.show', $a->id))->assertOk()->assertSee('৮৩৩.৩৫');
        foreach (['pdf', 'xlsx', 'csv'] as $f) {
            $file = $this->get(route('panel.dairy_costs.index', ['export' => $f]))->assertOk();
            $f === 'csv' && $this->assertStringContainsString('লিটারে', $file->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $file->streamedContent() : ($file->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? (string) file_get_contents($file->baseResponse->getFile()->getPathname()) : (string) $file->getContent()));
        }
    }

    public function test_who_sees_what_and_another_farm(): void
    {
        [$a] = $this->three();
        $this->post(route('panel.dairy_feed.store'), $this->form(['source' => 'bought', 'cost' => '777', 'pay' => 'now', 'payment_account_id' => $this->account('1010')]))->assertSessionHasNoErrors();
        $feeding = DairyFeeding::query()->sole();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.dairy_feed.index'))->assertOk()->assertDontSee('৭৭৭');
        $this->get(route('panel.dairy_feed.show', $feeding))->assertOk()->assertDontSee('২৫৯')->assertDontSee(__('dairy_costs.feed.undo'));
        $this->get(route('panel.dairy_costs.index'))->assertForbidden();
        $this->get(route('panel.dairy_health.index'))->assertOk();
        $this->post(route('panel.dairy_feed.undo', $feeding), ['reason' => 'ভুল করে লেখা'])->assertForbidden();
        $this->post(route('panel.dairy_feed.store'), $this->form(['name' => 'ঘাস']))->assertSessionHasNoErrors();
        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.dairy_feed.store'), $this->form())->assertForbidden();
        $this->get(route('panel.dairy_feed.index'))->assertOk()->assertDontSee(__('dairy_costs.feed.write'));
        $this->get(route('panel.dairy_health.create'))->assertForbidden();
        $this->post(route('panel.dairy_feed.repeat'), ['form_key' => (string) Str::uuid(), 'day' => '2026-12-22', 'feedings' => [(string) $feeding->id]])->assertForbidden();

        [, $other] = $this->owner('dairy');
        $this->livestockOn($other);
        \App\Modules\Ledger\Support\BusinessBooks::setUp($other);
        $this->get(route('panel.dairy_feed.index'))->assertOk()->assertSee(__('dairy_costs.feed.no_cows'));
        $this->get(route('panel.dairy_feed.show', $feeding))->assertNotFound();
        $this->get(route('panel.dairy_costs.show', $a->id))->assertNotFound();
        $this->get(route('panel.dairy_health.index', ['cow' => $a->id]))->assertNotFound();
        $this->post(route('panel.dairy_health.store'), ['form_key' => (string) Str::uuid(), 'cow' => (string) $a->id, 'done_on' => '2026-12-22', 'seen' => 'জ্বর', 'source' => 'none'])->assertSessionHasErrors('units');
        [, $farm] = $this->owner('farm');
        $this->livestockOn($farm);
        $this->get(route('panel.dairy_feed.index'))->assertStatus(302);
    }

    public function test_every_page_in_both_languages_and_on_the_page_of_a_cow(): void
    {
        [$a] = $this->three();
        \App\Modules\DairyCosts\Database\Seeders\DairyCostsDemo::fill($this->business, (string) $this->user->id);
        \App\Modules\DairyCosts\Database\Seeders\DairyCostsDemo::fill($this->business, (string) $this->user->id);
        $this->assertSame(14, DairyFeeding::query()->count());
        \App\Modules\CarePlans\Database\Seeders\CarePlansDemo::dairy($this->business, (string) $this->user->id);
        $feeding = DairyFeeding::query()->where('source', 'bought')->first();
        $pages = [route('panel.dairy_feed.index'), route('panel.dairy_feed.show', $feeding), route('panel.dairy_health.index'), route('panel.dairy_health.index', ['cow' => $a->id, 'kind' => 'vaccine']), route('panel.dairy_health.create'), route('panel.dairy_costs.index'), route('panel.dairy_costs.show', $a->id), route('panel.dairy_cows.show', $a->id)];
        foreach (['bn', 'en'] as $locale) {
            $this->user->forceFill(['locale' => $locale])->save();
            $this->withSession(['locale' => $locale]);
            foreach ($pages as $url) {
                $html = (string) $this->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/])(dairy_costs|care_plans|livestock|reports)\.[a-z_]+\.?[a-z_]*(?=[\s<"])/', preg_replace('/(href|action|name|id|src)="[^"]*"/', '', $html), $url);
            }
        }
    }
}
