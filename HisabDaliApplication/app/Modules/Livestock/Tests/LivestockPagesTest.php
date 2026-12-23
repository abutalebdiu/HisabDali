<?php

namespace App\Modules\Livestock\Tests;

use App\Models\BusinessModule;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M30.02 The pages: adding, writing, the daily sheet, rights, another business. Added by hand (batch 25). */
class LivestockPagesTest extends TestCase
{
    use LivestockSetup;
    use RefreshDatabase;

    public function test_a_farmer_adds_a_cow_with_bangla_digits_and_a_picture(): void
    {
        $disk = (string) \App\Modules\Sellers\Support\SellerSettings::get('paper_disk');
        Storage::fake($disk);
        $form = ['form_key' => (string) Str::uuid(), 'form' => 'animal', 'kind' => 'cow', 'name' => '', 'tag' => 'BD-১২', 'sex' => 'female', 'got' => 'had', 'got_on' => '২০২৬-১২-০১', 'age_months' => '৩০', 'photo' => UploadedFile::fake()->image('cow.png', 1600, 900)];
        $this->get(route('panel.livestock.create'))->assertOk()->assertSee(__('livestock.forms_help.pond'));
        $this->get(route('panel.livestock.create', ['form' => 'animal']))->assertOk();
        $this->post(route('panel.livestock.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.livestock.store'), array_diff_key($form, ['photo' => 1]))->assertSessionHasNoErrors();
        $cow = LivestockUnit::query()->with('asset')->sole();
        $this->assertSame(['2024-06-22', true, 1], [$cow->born_on->toDateString(), $cow->born_about, Heads::of($cow)->alive]);
        Storage::disk($disk)->assertExists($cow->photo_path);
        $this->assertStringEndsWith('.jpg', $cow->photo_path);
        $this->get(route('panel.livestock.photo', $cow))->assertOk()->assertHeader('content-type', 'image/jpeg');
        $this->get(route('panel.livestock.show', $cow))->assertOk()->assertSee('আনুমানিক ২ বছর ৬ মাস');
        $this->get(route('panel.livestock.index'))->assertOk()->assertSee($cow->asset->name);

        $this->put(route('panel.livestock.update', $cow), ['name' => 'লালী', 'sex' => 'female', 'born_on' => '2024-06-22', 'breed' => 'দেশি'])->assertSessionHasNoErrors();
        $this->assertSame(['লালী', 'দেশি', true, null], [$cow->refresh()->asset->refresh()->name, $cow->breed, $cow->born_about, $cow->tag]);
        $this->get(route('panel.livestock.edit', $cow))->assertOk();
        $this->post(route('panel.livestock.store'), ['form_key' => (string) Str::uuid(), 'form' => 'animal', 'kind' => 'fish', 'got' => 'had', 'got_on' => '2026-12-30'])->assertSessionHasErrors(['kind', 'sex', 'got_on', 'name']);
    }

    public function test_a_flock_and_a_pond_from_the_forms(): void
    {
        $this->post(route('panel.livestock.store'), ['form_key' => (string) Str::uuid(), 'form' => 'group', 'kind' => 'chicken', 'name' => 'উঠানের মুরগি', 'got' => 'had', 'got_on' => '2026-12-01', 'heads' => '২৫', 'age_days' => '৬০'])->assertSessionHasNoErrors();
        $batch = LivestockBatch::query()->sole();
        $this->assertSame(25, Heads::of($batch)->alive);
        $this->get(route('panel.livestock.batches.show', $batch))->assertOk()->assertSee('২৫টি');

        $go = $this->post(route('panel.livestock.store'), ['form_key' => (string) Str::uuid(), 'form' => 'pond', 'kind' => 'fish', 'name' => 'বড় পুকুর', 'got' => 'had', 'got_on' => '2026-12-01', 'ownership' => 'own', 'water_area' => '৩৩.৫', 'depth_ft' => '৫'])->assertSessionHasNoErrors();
        $pond = LivestockUnit::query()->where('form', 'pond')->sole();
        $go->assertRedirect(route('panel.livestock.batches.create', $pond));
        $this->get(route('panel.livestock.batches.create', $pond))->assertOk();
        $rows = [['name' => 'রুই', 'heads' => '', 'kg' => '৫', 'per_kg' => '৪০'], ['name' => 'কাতলা', 'heads' => '১০০'], ['name' => '', 'heads' => '', 'kg' => '']];
        $data = ['form_key' => (string) Str::uuid(), 'starts_on' => '2026-12-05', 'why' => 'bought', 'rows' => $rows];
        $this->post(route('panel.livestock.batches.store', $pond), ['rows' => [['name' => 'রুই']]] + $data)->assertSessionHasErrors('rows.0.heads');
        $this->post(route('panel.livestock.batches.store', $pond), $data)->assertSessionHasNoErrors();
        $cycle = LivestockBatch::query()->whereNotNull('running_pond_id')->sole();
        $this->assertSame([300, 'ডিসেম্বর ২০২৬'], [Heads::of($cycle)->alive, $cycle->operation->title]);
        $this->get(route('panel.livestock.batches.show', $cycle))->assertOk()->assertSee('কাতলা');

        $rui = $cycle->kinds()->where('name', 'রুই')->value('id');
        $this->post(route('panel.livestock.batches.count', $cycle), ['found' => '১৮০', 'kind_id' => $rui])->assertSessionHasNoErrors();
        $this->post(route('panel.livestock.batches.add', $cycle), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-20', 'why' => 'bought', 'rows' => [['name' => 'মৃগেল', 'heads' => '৫০']]])->assertSessionHasNoErrors();
        $this->assertSame(330, Heads::of($cycle)->alive);
        $this->put(route('panel.livestock.batches.update', $cycle), ['title' => 'শীতের মাছ'])->assertSessionHasNoErrors();
        Batches::finish($cycle->refresh(), '2026-12-22', 'ধরা যায়নি', null);
        $this->get(route('panel.livestock.batches.show', $cycle))->assertOk();
        $this->post(route('panel.livestock.batches.reopen', $cycle), ['reason' => 'ভুল করে শেষ করা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(330, Heads::of($cycle)->alive);
    }

    public function test_every_kind_of_record_from_its_form(): void
    {
        $item = $this->feed();
        $cow = $this->cow();
        $hens = $this->hens();
        $fish = $this->cycle();
        $send = fn (string $of, string $kind, array $data) => $this->post(route('panel.livestock.records.store'), $data + ['form_key' => (string) Str::uuid(), 'of' => $of, 'kind' => $kind, 'done_on' => '2026-12-21']);
        $c = 'u-'.$cow->id;
        $h = 'b-'.$hens->id;
        $f = 'b-'.$fish->id;

        $send($h, 'feed', ['source' => 'stock', 'item_id' => $item->id, 'stock_location_id' => $this->store(), 'qty' => '২.৫'])->assertSessionHasNoErrors()->assertRedirect(route('panel.livestock.batches.show', $hens));
        $send($c, 'feed', ['source' => 'bought', 'qty' => '১', 'unit' => 'bag', 'name' => 'ভুসি', 'cost' => '১,২০০.৫০', 'pay' => 'now', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors();
        $send($c, 'milk', ['morning' => '৩', 'evening' => '২.৫'])->assertSessionHasNoErrors();
        $send($h, 'eggs', ['qty' => '৭০', 'broken' => '২'])->assertSessionHasNoErrors();
        $send($c, 'treatment', ['source' => 'none', 'name' => 'ঔষধ (নমুনা)', 'seen' => 'খাচ্ছে না', 'by_whom' => 'ডাক্তার', 'wait' => ['milk' => '৩', 'meat' => '']])->assertSessionHasNoErrors();
        $send($c, 'vaccine', ['source' => 'none', 'name' => 'টিকা (নমুনা)', 'next_on' => '2027-01-20', 'remind_days' => '২'])->assertSessionHasNoErrors();
        $send($c, 'breeding', ['name' => 'কালু', 'next_on' => '2027-09-30'])->assertSessionHasNoErrors();
        $send($c, 'weight', ['qty' => '২১০'])->assertSessionHasNoErrors();
        $send($c, 'weight', ['qty' => '২১৫', 'done_on' => '2026-12-22'])->assertSessionHasNoErrors();
        $send($f, 'weight', ['qty' => '০.২৫', 'sample' => '১০'])->assertSessionHasNoErrors();
        $send($f, 'water', ['source' => 'none', 'work' => 'lime', 'qty' => '১০', 'unit' => 'kg'])->assertSessionHasNoErrors();
        $send($h, 'death', ['heads' => '৩', 'cause' => 'জানা নেই'])->assertSessionHasNoErrors();
        $send($h, 'note', ['note' => 'ঘর পরিষ্কার'])->assertSessionHasNoErrors();
        $rui = $fish->kinds()->where('name', 'রুই')->value('id');
        $send($f, 'weight', ['qty' => '০.৪', 'kind_id' => $rui])->assertSessionHasNoErrors();
        $this->get(route('panel.livestock.batches.show', $fish))->assertOk()->assertSee(__('livestock.growth').': রুই');
        $this->get(route('panel.assets.show', $cow->asset_id))->assertOk()->assertSee(route('panel.livestock.show', $cow));
        $this->assertSame([120050, 12500, 550], [$this->balance('5981', (string) $cow->asset_id), $this->balance('5981', operation: (string) $hens->operation_id), (int) round(100 * LivestockRecord::query()->where('kind', 'milk')->value('qty'))]);

        $send($c, 'feed', ['source' => 'none'])->assertSessionHasErrors('qty');
        $send($c, 'feed', ['source' => 'bought', 'cost' => '100', 'pay' => 'due'])->assertSessionHasErrors('party_id');
        $send($c, 'milk', [])->assertSessionHasErrors('morning');
        $send($h, 'death', ['heads' => '500'])->assertSessionHasErrors('heads');
        $send($c, 'vaccine', ['source' => 'none', 'name' => 'ক', 'next_on' => '2026-12-01'])->assertSessionHasErrors('next_on');
        $send('u-'.Str::uuid(), 'note', ['note' => 'ক'])->assertSessionHasErrors('of');
        $send($h, 'feed', ['source' => 'stock', 'item_id' => $item->id, 'stock_location_id' => $this->store(), 'qty' => '5000'])->assertSessionHas('error');

        foreach (['bn', 'en'] as $locale) {
            $this->user->forceFill(['locale' => $locale])->save();
            $this->withSession(['locale' => $locale]);
            $this->get(route('panel.livestock.index'))->assertSee($locale === 'en' ? 'Animals, poultry and fish' : 'পশু, মুরগি ও মাছ');

            foreach (LivestockRecord::query()->get() as $r) {
                $this->clean($this->get(route('panel.livestock.records.show', $r)));
            }
            foreach ([[$cow, $c, null], [$hens->unit, $h, $hens], [$fish->unit, $f, $fish]] as [$unit, $key, $batch]) {
                foreach (Records::kindsFor($unit, $batch) as $kind) {
                    $this->clean($this->get(route('panel.livestock.records.create', ['of' => $key, 'kind' => $kind])));
                }

                $this->clean($this->get(route('panel.livestock.show', $unit)));
                $batch && $this->clean($this->get(route('panel.livestock.batches.show', $batch)));
                $this->clean($this->get(route('panel.livestock.edit', $unit)));
            }
            foreach (['index', 'create', 'records.index', 'records.create', 'daily.create'] as $page) {
                $this->clean($this->get(route('panel.livestock.'.$page)));
            }
            foreach (['animal', 'group', 'pond'] as $form) {
                $this->clean($this->get(route('panel.livestock.create', ['form' => $form])));
            }

            $this->clean($this->get(route('panel.livestock.records.index', ['of' => $c, 'kind' => 'milk'])));
        }
    }

    public function test_taking_a_record_back_and_the_next_date(): void
    {
        $cow = $this->cow();
        $record = $this->record($cow, 'feed', ['source' => 'bought', 'cost_paisa' => 5000, 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'name' => 'খড়']);
        $this->get(route('panel.vouchers.show', $record->voucher_id))->assertOk()->assertSee(route('panel.livestock.records.show', $record));
        $this->post(route('panel.livestock.records.cancel', $record), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.livestock.records.cancel', $record), ['reason' => 'ভুল টাকা লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->balance('5981'));
        $this->get(route('panel.livestock.records.show', $record))->assertOk()->assertSee('ভুল টাকা লেখা হয়েছে');

        $vaccine = $this->record($cow, 'vaccine', ['name' => 'টিকা (নমুনা)', 'next_on' => '2026-12-22']);
        $this->get(route('panel.tasks.index'))->assertOk()->assertSee('টিকা (নমুনা)')->assertSee(route('panel.livestock.records.show', $vaccine, false));
        $this->post(route('panel.livestock.records.next', $vaccine))->assertSessionHasNoErrors();
        $this->assertNotNull($vaccine->refresh()->next_dropped_at);
        $this->post(route('panel.livestock.records.next', $vaccine), ['again' => 1])->assertSessionHasNoErrors();
        $this->assertNull($vaccine->refresh()->next_dropped_at);
        $this->post(route('panel.livestock.remove', $cow), ['reason' => 'ভুল করে যোগ করা'])->assertSessionHasErrors('reason');
    }

    public function test_the_daily_sheet_writes_all_or_nothing_and_once(): void
    {
        $item = $this->feed();
        $cow = $this->cow();
        $hens = $this->hens();
        $sheet = ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'stock_location_id' => $this->store(), 'rows' => [
            'u-'.$cow->id => ['item_id' => $item->id, 'feed' => '৪', 'morning' => '২', 'evening' => ''],
            'b-'.$hens->id => ['item_id' => '', 'feed' => '৩', 'good' => '৬০', 'broken' => '১', 'dead' => '২'],
        ]];
        $this->post(route('panel.livestock.daily.store'), $sheet)->assertSessionHasNoErrors()->assertSessionHas('success', __('livestock.daily_saved', ['n' => '৫']));
        $this->post(route('panel.livestock.daily.store'), $sheet)->assertSessionHasNoErrors();
        $this->assertSame([5, 98, 96.0, 20000], [LivestockRecord::query()->where('kind', '!=', 'in')->count(), Heads::of($hens)->alive, $this->stock($item), $this->balance('5981')]);

        $wrong = ['form_key' => (string) Str::uuid()] + $sheet;
        $wrong['rows']['b-'.$hens->id]['dead'] = '500';
        $this->post(route('panel.livestock.daily.store'), $wrong)->assertSessionHasErrors('rows.b-'.$hens->id);
        $this->assertSame([5, 96.0], [LivestockRecord::query()->where('kind', '!=', 'in')->count(), $this->stock($item)]);
        $this->post(route('panel.livestock.daily.store'), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'rows' => ['u-'.$cow->id => ['feed' => '']]])->assertSessionHas('error', __('livestock.daily_empty'));
    }

    public function test_another_business_and_a_module_that_is_off(): void
    {
        $cow = $this->cow();
        $record = $this->record($cow, 'note', ['note' => 'গোপন কথা']);
        $hens = $this->hens();
        [, $other] = $this->owner('farm');
        $this->livestockOn($other);
        $this->get(route('panel.livestock.index'))->assertOk()->assertDontSee('লালী');

        foreach ([route('panel.livestock.show', $cow), route('panel.livestock.photo', $cow), route('panel.livestock.edit', $cow), route('panel.livestock.records.show', $record), route('panel.livestock.batches.show', $hens)] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->post(route('panel.livestock.records.store'), ['form_key' => (string) Str::uuid(), 'of' => 'u-'.$cow->id, 'kind' => 'note', 'done_on' => '2026-12-22', 'note' => 'ক'])->assertSessionHasErrors('of');
        $this->post(route('panel.livestock.daily.store'), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'rows' => ['u-'.$cow->id => ['feed' => '1']]])->assertSessionHasErrors();
        $this->assertSame(1, DB::table('livestock_records')->where('livestock_unit_id', $cow->id)->where('kind', 'note')->count());

        BusinessModule::query()->where('business_id', $other->id)->where('module', 'M30')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.livestock.index'))->getStatusCode());
    }

    public function test_who_may_do_what(): void
    {
        $cow = $this->cow();
        $record = $this->record($cow, 'milk', ['morning' => 2]);
        // Writes the day, but money, stock and changes of the list are not theirs.
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.livestock.show', $cow))->assertOk()->assertDontSee(__('livestock.now.cost'));
        $this->get(route('panel.livestock.records.create', ['of' => 'u-'.$cow->id, 'kind' => 'milk']))->assertOk();
        $this->post(route('panel.livestock.records.store'), ['form_key' => (string) Str::uuid(), 'of' => 'u-'.$cow->id, 'kind' => 'milk', 'done_on' => '2026-12-22', 'morning' => '1'])->assertSessionHasNoErrors();
        $this->get(route('panel.livestock.create'))->assertForbidden();
        $this->post(route('panel.livestock.records.cancel', $record), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertForbidden();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.livestock.index'))->assertOk()->assertDontSee(route('panel.livestock.daily.create'));
        $this->post(route('panel.livestock.records.store'), [])->assertForbidden();
    }

    public function test_both_languages_have_the_same_words(): void
    {
        $keys = fn (string $locale) => array_keys(\Illuminate\Support\Arr::dot(require app_path('Modules/Livestock/lang/'.$locale.'/livestock.php')));
        $this->assertSame($keys('bn'), $keys('en'));
        $this->assertStringNotContainsString('—', implode(' ', \Illuminate\Support\Arr::flatten([__('livestock', [], 'bn'), __('livestock', [], 'en')])));
    }

    /** Opens, and no word is missing. */
    private function clean(\Illuminate\Testing\TestResponse $page): void
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])livestock\.[a-z_]+(\.[a-z_]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');
    }
}
