<?php

namespace App\Modules\Livestock\Tests;

use App\Models\Schedule;
use App\Models\Voucher;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\UnitFigures;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M30.02 What is written for an animal, a batch or a pond: books, stock, waiting days, next dates. Added by hand (batch 25). */
class RecordsTest extends TestCase
{
    use LivestockSetup;
    use RefreshDatabase;

    public function test_feed_out_of_the_stock_becomes_a_cost_of_the_batch(): void
    {
        $item = $this->feed();
        $batch = $this->hens();
        $record = $this->record($batch, 'feed', ['source' => 'stock', 'item_id' => $item->id, 'stock_location_id' => $this->store(), 'qty' => '12.5', 'unit' => 'kg', 'name' => 'গমের ভুসি']);
        $this->assertSame([62500, 87.5, 'livestock_use'], [$record->cost_paisa, $this->stock($item), $record->voucher->voucher_type]);
        // The line carries both: the group and its batch.
        $this->assertSame([62500, 62500], [$this->balance('5981', (string) $batch->unit->asset_id), $this->balance('5981', operation: (string) $batch->operation_id)]);
        $this->assertStringStartsWith('LU-', $record->voucher->number);

        try {
            Vouchers::reverse($record->voucher, 'আলাদা করে ফেরত নেওয়া', (string) $this->user->id);
            $this->fail('reversed alone');
        } catch (VoucherException $e) {
            $this->assertSame(__('livestock.errors.from_record'), $e->getMessage());
        }

        Records::cancel($record, 'ভুল পরিমাণ লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([0, 100.0, Voucher::REVERSED], [$this->balance('5981'), $this->stock($item), $record->voucher->refresh()->status]);
        $this->assertSame('cancelled', $this->refused(fn () => Records::cancel($record, 'আবার বাতিল', null)));
    }

    public function test_bought_feed_and_treatment_paid_or_owed(): void
    {
        $cow = $this->cow();
        $batch = $this->hens();
        $shop = $this->party();
        $this->record($cow, 'feed', ['source' => 'bought', 'cost_paisa' => 45000, 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'name' => 'খৈল', 'qty' => 10, 'unit' => 'kg']);
        $this->record($batch, 'treatment', ['source' => 'bought', 'cost_paisa' => 20000, 'pay' => 'due', 'party_id' => $shop->id, 'name' => 'ঔষধ (নমুনা)']);
        $this->assertSame([45000, 20000, 20000], [$this->balance('5981', (string) $cow->asset_id), $this->balance('5982', operation: (string) $batch->operation_id), $this->balance('5982', (string) $batch->unit->asset_id)]);
        $this->assertSame([-45000, -20000], [$this->balance('1010'), $this->balance('2010')]);
        $this->assertSame('due_party', $this->refused(fn () => $this->record($cow, 'feed', ['source' => 'bought', 'cost_paisa' => 100, 'pay' => 'due'])));
        $this->assertSame('cost', $this->refused(fn () => $this->record($cow, 'feed', ['source' => 'bought', 'cost_paisa' => 0, 'pay' => 'now'])));
        $this->assertSame(2, LivestockRecord::query()->whereNotNull('voucher_id')->count());
    }

    public function test_days_after_a_medicine(): void
    {
        $cow = $this->cow();
        $this->record($cow, 'treatment', ['name' => 'ঔষধ (নমুনা)', 'done_on' => '2026-12-18', 'wait' => ['milk' => 4, 'meat' => 10, 'eggs' => 0]]);
        $wait = Records::waiting($cow);
        $this->assertSame(['milk' => '2026-12-22', 'meat' => '2026-12-28'], array_map(fn ($w) => $w['until'], $wait));
        $this->assertSame(['meat'], array_keys(Records::waiting($cow, day: '2026-12-23')));
        $this->assertSame([], Records::waiting($cow, day: '2026-12-29'));

        $batch = $this->hens();
        $other = Batches::open($batch->unit, ['form_key' => (string) Str::uuid(), 'title' => 'আরেক ব্যাচ', 'starts_on' => '2026-12-10', 'why' => 'had', 'rows' => [['heads' => 5]]], null);
        $record = $this->record($batch, 'treatment', ['name' => 'ক', 'wait' => ['eggs' => 7]]);
        $this->assertSame('2026-12-27', Records::waiting($batch->unit, $batch)['eggs']['until']);
        $this->assertSame([], Records::waiting($batch->unit, $other));
        $this->assertSame(['eggs'], array_keys(Records::waiting($batch->unit)));
        Records::cancel($record, 'ভুল লেখা', null);
        $this->assertSame([], Records::waiting($batch->unit));
    }

    public function test_the_next_date_is_reminded_answered_and_closed_with_the_animal(): void
    {
        $cow = $this->cow();
        $first = $this->record($cow, 'vaccine', ['name' => 'টিকা (নমুনা)', 'next_on' => '2026-12-23', 'remind_days' => 2]);
        $schedule = Schedule::query()->findOrFail($first->schedule_id);
        $this->assertSame(['animal_care', 'active', '2026-12-23'], [$schedule->schedule_type, $schedule->status, $schedule->next_due_on->toDateString()]);
        ReminderJob::run('2026-12-22');
        $news = Notification::query()->withoutGlobalScopes()->where('type', 'livestock.care')->get();
        $this->assertSame(1, $news->pluck('user_id')->unique()->count());

        $second = $this->record($cow, 'vaccine', ['name' => 'টিকা (নমুনা)', 'done_on' => '2026-12-22', 'answers' => (string) $first->id, 'next_on' => '2027-06-01']);
        $this->assertSame(['completed', (string) $second->id], [$schedule->refresh()->status, (string) $first->refresh()->answered_by]);
        $this->assertSame('answers', $this->refused(fn () => $this->record($cow, 'vaccine', ['name' => 'ক', 'answers' => (string) $first->id])));
        Records::cancel($second, 'ভুল লেখা', null);
        $this->assertSame(['active', null], [$schedule->refresh()->status, $first->refresh()->answered_by]);
        $this->assertSame(1, DB::table('schedule_occurrences')->where('schedule_id', $schedule->id)->where('status', 'pending')->count());

        Records::dropNext($first);
        $this->assertSame('cancelled', $schedule->refresh()->status);
        Records::dropNext($first, false);
        $this->assertSame('active', $schedule->refresh()->status);

        $sold = Heads::take($cow, 1, 'sold', '2026-12-22', null);
        $this->assertSame('cancelled', $schedule->refresh()->status);
        Heads::giveBack($sold, 'ভুল', null);
        $this->assertSame('active', $schedule->refresh()->status);
        $this->assertSame('next_before', $this->refused(fn () => $this->record($cow, 'worming', ['name' => 'ক', 'next_on' => '2026-12-20'])));
    }

    public function test_milk_eggs_births_and_what_fits_where(): void
    {
        $cow = $this->cow();
        $bull = $this->cow(['name' => 'কালু', 'sex' => 'male']);
        $batch = $this->hens();
        $this->assertSame([5.5, 'litre'], [($m = $this->record($cow, 'milk', ['morning' => 3, 'evening' => 2.5]))->qty, $m->unit]);
        $this->assertSame([80.0, 3], [($e = $this->record($batch, 'eggs', ['qty' => 80, 'broken' => 3]))->qty, $e->detail('broken')]);
        $birth = $this->record($batch, 'birth', ['heads' => 12]);
        $this->assertSame(112, Heads::of($batch)->alive);
        Records::cancel($birth, 'ভুল লেখা', null);
        $this->assertSame(100, Heads::of($batch)->alive);
        $calf = $this->record($cow, 'birth', ['heads' => 1, 'dead_born' => 0]);
        $this->assertSame([1, 0, 1.0], [Heads::of($cow)->alive, $calf->heads, $calf->qty]);

        foreach ([[$bull, 'milk'], [$bull, 'breeding'], [$cow, 'eggs'], [$cow, 'water'], [$this->cycle(), 'eggs'], [$this->pond('ছোট পুকুর'), 'feed']] as [$of, $kind]) {
            $this->assertSame('kind_here', $this->refused(fn () => $this->record($of, $kind, ['qty' => 1, 'heads' => 1])), $kind);
        }
    }

    public function test_a_pond_is_made_ready_before_its_fish(): void
    {
        $pond = $this->pond();
        $this->record($pond, 'water', ['work' => 'lime', 'name' => 'চুন', 'qty' => 20, 'unit' => 'kg', 'done_on' => '2026-11-20', 'source' => 'bought', 'cost_paisa' => 60000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $this->assertSame(60000, $this->balance('5982', (string) $pond->asset_id));
    }

    public function test_the_numbers_of_the_pages(): void
    {
        $cow = $this->cow();
        $hens = $this->hens();
        $fish = $this->cycle();
        $this->record($cow, 'weight', ['qty' => 200, 'done_on' => '2026-12-05']);
        $this->record($cow, 'weight', ['qty' => 212]);
        $this->record($cow, 'milk', ['morning' => 3, 'evening' => 2, 'done_on' => '2026-12-10']);
        $this->record($cow, 'milk', ['morning' => 4]);
        $this->record($hens, 'eggs', ['qty' => 40, 'broken' => 2]);
        $this->record($hens, 'feed', ['qty' => 5, 'unit' => 'kg']);
        $this->record($hens, 'feed', ['qty' => 1, 'unit' => 'bag']);
        $kinds = $fish->kinds()->pluck('id', 'name');
        $this->record($fish, 'weight', ['qty' => 0.3, 'kind_id' => $kinds['রুই']]);
        $this->record($fish, 'weight', ['qty' => 0.5, 'kind_id' => $kinds['কাতলা']]);
        $this->record($cow, 'feed', ['source' => 'bought', 'cost_paisa' => 7000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $this->record($hens, 'treatment', ['source' => 'bought', 'cost_paisa' => 3000, 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'name' => 'ক']);
        $all = UnitFigures::many([$cow->id, $hens->livestock_unit_id, $fish->livestock_unit_id]);
        $this->assertSame([212.0, '2026-12-20', 4.0], [$all['u-'.$cow->id]['weight'], $all['u-'.$cow->id]['weight_on'], $all['u-'.$cow->id]['milk']]);
        $this->assertEquals([40, 2, ['bag' => 1, 'kg' => 5]], [$all['b-'.$hens->id]['eggs'], $all['b-'.$hens->id]['broken'], $all['b-'.$hens->id]['feed']]);
        // Two kinds of fish have no one weight.
        $this->assertNull($all['b-'.$fish->id]['weight'] ?? null);
        $this->assertSame(['রুই', 'কাতলা'], array_keys(UnitFigures::weights($fish->unit, $fish)));
        $this->assertSame([200.0, 212.0], array_column(UnitFigures::weights($cow)[''], 'kg'));
        $this->assertEquals(['u-'.$cow->id => 7000, 'b-'.$hens->id => 3000], UnitFigures::costs($this->business, [$cow, $hens->unit], [$hens]));
    }

    public function test_many_deaths_on_one_day(): void
    {
        $batch = $this->hens(100);
        $this->record($batch, 'death', ['heads' => 1, 'done_on' => '2026-12-19']);
        $this->assertNull(Records::manyDeaths($batch));
        $this->record($batch, 'death', ['heads' => 2, 'done_on' => '2026-12-20', 'cause' => 'জানা নেই']);
        $this->assertSame(['day' => '2026-12-20', 'dead' => 2, 'of' => 99], Records::manyDeaths($batch));
        $small = $this->hens(20, ['name' => 'ছোট দল']);
        $this->record($small, 'death', ['heads' => 3]);
        $this->assertNull(Records::manyDeaths($small));
    }
}
