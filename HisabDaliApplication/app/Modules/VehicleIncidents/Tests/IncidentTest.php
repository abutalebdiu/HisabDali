<?php

namespace App\Modules\VehicleIncidents\Tests;

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Drivers\Support\Duties;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentPhoto;
use App\Modules\VehicleIncidents\Support\FineNews;
use App\Modules\VehicleIncidents\Support\IncidentList;
use App\Modules\VehicleIncidents\Support\IncidentMoney;
use App\Modules\VehicleIncidents\Support\Incidents;
use App\Modules\VehicleIncidents\Support\IncidentSettings;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M37.06 Writing an incident, who drove then, pictures, rights, lists and sums, the reminder of a fine. Added by hand (batch 24). */
class IncidentTest extends TestCase
{
    use IncidentTestSetup, RefreshDatabase;

    public function test_writing_an_accident_with_bangla_digits_and_pictures(): void
    {
        Storage::fake((string) config('hisabdali.documents.disk'));
        [$user, $business, $driver, $duty] = $this->ready();
        $form = $this->form($duty, ['day' => '২০২৬-১২-২৩', 'at' => '০৮:৩০', 'expected' => '১২,৫০০.৫০', 'police_no' => 'জিডি ৪৫৬', 'other_side' => 'নীল পিকআপ', 'hurt' => 'injured', 'photos' => [$this->picture(), UploadedFile::fake()->createWithContent('bad.jpg', 'no picture'), $this->picture('b.png', 900)]]);
        $this->get(route('panel.vehicle_incidents.create', ['vehicle' => $duty->asset_id]))->assertOk()->assertSee('আহত বা মৃত কারও ছবি দেবেন না');
        $this->post(route('panel.vehicle_incidents.store'), $form)->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('photo_problems', ['"bad.jpg" ছবি হিসেবে খোলা যায়নি। JPG, PNG বা WebP ছবি দিন।']);
        $row = VehicleIncident::query()->sole();
        $this->post(route('panel.vehicle_incidents.store'), $form)->assertRedirect(route('panel.vehicle_incidents.show', $row))->assertSessionHas('success', 'এটা আগেই লেখা হয়েছে, আবার লেখা হয়নি।');

        $this->assertSame([1, 1], [VehicleIncident::query()->count(), Activity::query()->count()]);
        $this->assertSame(['accident', self::DAY, '08:30', (string) $driver->id, 'duty', 1250050, 'open'], [$row->kind, $row->day->toDateString(), $row->clock(), (string) $row->driver_id, $row->driver_from, $row->expected_paisa, $row->state]);
        $this->assertSame(['vehicle_accident', null, (string) $duty->asset_id, (string) $driver->party_id, 'পেছন থেকে ধাক্কা লেগেছে', ['hurt' => 'injured', 'other_side' => 'নীল পিকআপ', 'place' => 'মিরপুর ১০']],
            [$row->activity->activity_type, $row->activity->operation_id, (string) $row->activity->asset_id, (string) $row->activity->party_id, $row->activity->notes, collect($row->activity->fields())->sortKeys()->all()]);
        $this->get(route('panel.vehicle_incidents.show', $row))->assertOk()->assertSee('জিডি ৪৫৬')->assertSee('৯৯৯ নম্বরে')->assertSee('ডিউটির তালিকা থেকে নেওয়া')->assertSee('রহিম');

        // Two kept, drawn again and encrypted; nothing of it lies open.
        $this->assertSame(2, VehicleIncidentPhoto::query()->count());
        $photo = VehicleIncidentPhoto::query()->orderBy('id')->first();
        $this->assertStringNotContainsString('JFIF', (string) SellerStores::disk()->get($photo->file_path));
        $seen = $this->get(route('panel.vehicle_incidents.photo', [$row, $photo]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $size = getimagesizefromstring($seen->getContent());
        $this->assertSame([1600, 1067], [$size[0], $size[1]]);

        // The change log says who and what, never the case, the place or a name.
        $log = AuditLog::query()->where('event', 'like', 'transport.incident.%')->get()->toJson(JSON_UNESCAPED_UNICODE);
        // The ids are made at random and may hold any three digits.
        $log = (string) preg_replace('/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}/', '', $log);
        $this->assertStringContainsString('transport.incident.created', $log);
        foreach (['৪৫৬', '456', 'মিরপুর', 'পিকআপ', 'রহিম'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }

        $sets = collect(ExportSets::business($business)['sets']);
        $this->assertNotNull($sets->firstWhere('key', 'vehicle_incidents'));
        $this->assertSame(['file_path', 'file_hash'], $sets->firstWhere('key', 'vehicle_incident_photos')['drop']);
        $this->assertSame((string) $user->id, (string) $row->created_by);
    }

    public function test_who_drove_then(): void
    {
        $this->clockAt(self::DAY.' 09:00');
        [, $business] = $this->owner();
        $vehicle = $this->vehicle($business);
        [$day, $night, $stand] = [$this->driver($business, 'দিনের চালক'), $this->driver($business, 'রাতের চালক'), $this->driver($business, 'বদলি চালক')];
        $this->duty($business, $vehicle, $day, ['shift' => 'day', 'starts_at' => '06:00', 'ends_at' => '18:00']);
        $regular = $this->duty($business, $vehicle, $night, ['shift' => 'night', 'starts_at' => '18:00', 'ends_at' => '06:00']);
        Duties::substitute($regular, (string) $stand->id, '2026-12-22', '2026-12-22', null, (string) $business->owner_id);
        $who = fn (string $on, ?string $at) => Incidents::driverAt((string) $business->id, (string) $vehicle->id, $on, $at)?->displayName();

        $this->assertSame(['দিনের চালক', 'রাতের চালক', 'বদলি চালক', 'রাতের চালক', null, null], [$who(self::DAY, '06:00'), $who(self::DAY, '18:00'), $who('2026-12-22', '23:59'), $who('2026-12-22', '02:00'), $who(self::DAY, null), $who('2026-11-01', '10:00')]);
        // The night of the 22nd goes on until six in the morning.
        $this->assertSame('বদলি চালক', $who(self::DAY, '05:59'));

        $row = $this->incident($business, $regular, ['at' => null]);
        $this->assertNull($row->driver_id);
        $this->get(route('panel.vehicle_incidents.show', $row))->assertOk()->assertSee('একজন চালক পাওয়া যায়নি');
        $this->put(route('panel.vehicle_incidents.update', $row), $this->form($regular, ['driver' => (string) $night->id]))->assertSessionHasNoErrors();
        $this->assertSame([(string) $night->id, 'hand', (string) $night->party_id], [(string) $row->fresh()->driver_id, $row->fresh()->driver_from, (string) $row->activity()->first()->party_id]);
    }

    public function test_what_is_refused_and_what_stays_while_money_stands(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $try = fn (array $more, string $box) => $this->post(route('panel.vehicle_incidents.store'), $this->form($duty, $more))->assertSessionHasErrors($box);
        $try(['day' => '2026-12-24'], 'day');
        $try(['kind' => 'theft'], 'kind');
        $try(['at' => '25:00'], 'at');
        $try(['asset_id' => (string) Str::uuid()], 'asset_id');
        $try(['driver' => (string) Str::uuid()], 'driver');
        $try(['expected' => '-5'], 'expected');
        $try(['kind' => 'fine', 'deadline_on' => '2026-12-01'], 'deadline_on');
        $try(['form_key' => 'x'], 'form_key');
        $this->assertSame([0, 0], [VehicleIncident::query()->count(), Activity::query()->count()]);

        $row = $this->incident($business, $duty);
        $other = $this->vehicle($business, 'ঢাকা থ ২২-২২২২');
        $second = $this->driver($business, 'সেলিম');
        $this->post(route('panel.vehicle_incidents.cost', $row), $this->costForm($business, '1000'))->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.share', $row), $this->shareForm('100'))->assertSessionHasNoErrors();
        $change = fn (array $more, string $box) => $this->put(route('panel.vehicle_incidents.update', $row), $more + $this->form($duty, ['driver' => (string) $driver->id]))->assertSessionHasErrors($box);
        $change(['kind' => 'fine'], 'kind');
        $change(['asset_id' => (string) $other->id], 'asset_id');
        $change(['driver' => (string) $second->id], 'driver');
        $this->post(route('panel.vehicle_incidents.cancel', $row), ['cancel_reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasErrors('cancel_reason');
        $this->put(route('panel.vehicle_incidents.update', $row), $this->form($duty, ['driver' => (string) $driver->id, 'kind' => 'damage', 'story' => 'আয়না ভেঙেছে', 'day' => '2026-12-20', 'place' => '']))->assertSessionHasNoErrors();
        $this->assertSame(['damage', '2026-12-20', 'আয়না ভেঙেছে', null, 2], [$row->fresh()->kind, $row->fresh()->day->toDateString(), $row->fresh()->story(), $row->fresh()->detail('place'), $row->fresh()->activity->version]);

        // Settled, opened again, left out.
        $clean = $this->incident($business, $duty);
        $this->post(route('panel.vehicle_incidents.settle', $clean))->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.settle', $clean))->assertSessionHasErrors('incident');
        $this->get(route('panel.vehicle_incidents.edit', $clean))->assertRedirect(route('panel.vehicle_incidents.show', $clean));
        $this->post(route('panel.vehicle_incidents.reopen', $clean))->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.cancel', $clean), ['cancel_reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'cancelled'], [$clean->fresh()->state, $clean->activity()->first()->status]);
        $this->assertSame(1, IncidentList::query((string) $business->id, [])->count());
        $this->get(route('panel.vehicle_incidents.show', $clean))->assertOk()->assertSee('ভুল করে লেখা হয়েছে');
    }

    public function test_rights_of_a_member_and_another_business(): void
    {
        Storage::fake((string) config('hisabdali.documents.disk'));
        [$user, $business, , $duty] = $this->ready();
        $row = $this->incident($business, $duty, ['police_no' => 'মামলা ৭৮৯০১২৩৪৫']);
        $this->post(route('panel.vehicle_incidents.photos', $row), ['photo_kind' => 'scene', 'photos' => [$this->picture()]])->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.photos', $row), ['photo_kind' => 'paper', 'photos' => [$this->picture('slip.jpg', 1000)]])->assertSessionHasNoErrors();
        [$scene, $paper] = [VehicleIncidentPhoto::query()->where('kind', 'scene')->sole(), VehicleIncidentPhoto::query()->where('kind', 'paper')->sole()];
        $this->post(route('panel.vehicle_incidents.cost', $row), $this->costForm($business, '1000'))->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.share', $row), $this->shareForm('100'))->assertSessionHasNoErrors();
        $share = $this->lastMoney('share');

        // Who may only look: no number of the case, no papers, no forms.
        $this->memberWith($business, ['transport.vehicle.incident.view']);
        $this->get(route('panel.vehicle_incidents.index'))->assertOk()->assertDontSee(route('panel.vehicle_incidents.create'), false);
        $page = $this->get(route('panel.vehicle_incidents.show', $row))->assertOk()->assertDontSee('৭৮৯০১২৩৪৫')->assertDontSee($paper->id)->assertSee($scene->id)->assertDontSee('id="cost"', false)->assertDontSee('id="share"', false);
        $this->assertDoesNotMatchRegularExpression('/01[3-9]\d{8}/', $page->getContent());
        $this->get(route('panel.vehicle_incidents.index', ['q' => '৭৮৯']))->assertOk()->assertDontSee(route('panel.vehicle_incidents.show', $row), false);
        $this->get(route('panel.vehicle_incidents.photo', [$row, $scene]))->assertOk();
        $this->get(route('panel.vehicle_incidents.photo', [$row, $paper]))->assertForbidden();
        $this->get(route('panel.vehicle_incidents.create'))->assertForbidden();
        $this->post(route('panel.vehicle_incidents.cost', $row), $this->costForm($business, '10'))->assertForbidden();
        $this->post(route('panel.vehicle_incidents.share', $row), $this->shareForm('10'))->assertForbidden();
        $this->post(route('panel.vehicle_incidents.money.reverse', [$row, $share]), ['reason' => 'ভুল লোকের নামে লেখা'])->assertForbidden();

        // Who writes incidents may not put money on a driver, nor take it off.
        $this->memberWith($business, ['transport.vehicle.incident.view', 'transport.vehicle.incident.manage']);
        $this->get(route('panel.vehicle_incidents.index', ['q' => 'মামলা 789']))->assertOk()->assertSee(route('panel.vehicle_incidents.show', $row), false);
        $this->get(route('panel.vehicle_incidents.show', $row))->assertOk()->assertSee('৭৮৯')->assertDontSee('id="share"', false);
        $this->post(route('panel.vehicle_incidents.share', $row), $this->shareForm('10'))->assertForbidden();
        $this->post(route('panel.vehicle_incidents.money.reverse', [$row, $share]), ['reason' => 'ভুল লোকের নামে লেখা'])->assertForbidden();
        $this->assertNotContains('transport.vehicle.incident.charge', Permissions::templates()['data_entry']);

        // Another business.
        $this->owner();
        $this->get(route('panel.vehicle_incidents.show', $row))->assertNotFound();
        $this->get(route('panel.vehicle_incidents.photo', [$row, $scene]))->assertNotFound();
        $this->post(route('panel.vehicle_incidents.cost', $row), $this->costForm($business, '10'))->assertNotFound();
        $this->get(route('panel.vehicle_incidents.index'))->assertOk()->assertSee('এখনো কোনো দুর্ঘটনা বা জরিমানা লেখা নেই।');
        $this->asMember($user, $business->fresh());
        $this->delete(route('panel.vehicle_incidents.photo.remove', [$row, $paper]))->assertSessionHasNoErrors();
        $this->assertFalse(SellerStores::disk()->exists($paper->file_path));
    }

    public function test_at_most_ten_pictures_each_once(): void
    {
        Storage::fake((string) config('hisabdali.documents.disk'));
        [, $business, , $duty] = $this->ready();
        $row = $this->incident($business, $duty);
        $same = $this->picture('one.jpg', 700);
        $send = fn (array $files) => $this->post(route('panel.vehicle_incidents.photos', $row), ['photo_kind' => 'scene', 'photos' => $files]);
        $send([])->assertSessionHasErrors('photos');
        $send([$same, $same])->assertSessionHas('photo_problems', ['"one.jpg" আগেই রাখা আছে।']);
        $send(array_map(fn (int $n) => $this->picture("p{$n}.jpg", 400 + $n), range(1, 9)))->assertSessionHasNoErrors();
        $send([$this->picture('more.jpg', 333)])->assertSessionHas('photo_problems', ['সর্বোচ্চ ১০ টি ছবি রাখা যায়।']);
        $this->assertSame([10, 10], [VehicleIncidentPhoto::query()->count(), count(SellerStores::disk()->allFiles())]);
        $this->get(route('panel.vehicle_incidents.show', $row))->assertOk()->assertSee('সর্বোচ্চ ১০ টি ছবি রাখা আছে।');
    }

    public function test_the_general_pages_of_activities_leave_them_alone(): void
    {
        [, $business, , $duty] = $this->ready();
        $row = $this->incident($business, $duty);
        DB::table('business_modules')->where('business_id', $business->id)->whereIn('module', ['M06', 'M41'])->update(['enabled' => true]);
        $activity = $row->activity()->first();

        foreach (['panel.activities.show', 'panel.activities.edit'] as $page) {
            $this->assertContains($this->get(route($page, $activity))->getStatusCode(), [403, 404]);
        }

        $this->post(route('panel.activities.cancel', $activity), ['reason' => 'ভুল করে লেখা হয়েছে']);
        $this->assertSame('done', $activity->fresh()->status);
        $this->assertArrayNotHasKey((string) $activity->id, CategoryVouchers::activityOptions());
        $this->assertSame([], array_intersect(Activity::OWN_PAGES, array_keys((array) __('activities.types'))));
        // Phones that follow the field work do not get them.
        $entity = SyncEntities::all()['activity'];
        $this->assertSame(0, tap(Activity::query(), fn ($q) => ($entity['filter'])($q, $business, auth()->user(), []))->count());
    }

    public function test_the_list_its_filters_and_the_sums(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->get(route('panel.vehicle_incidents.index'))->assertOk()->assertSee('এখনো কোনো দুর্ঘটনা বা জরিমানা লেখা নেই।');
        $this->get(route('panel.vehicle_incidents.sums'))->assertOk();
        $second = $this->vehicle($business, 'ঢাকা থ ২২-২২২২');
        $a = $this->incident($business, $duty);
        $b = $this->incident($business, $duty, ['kind' => 'fine', 'day' => '2026-12-10', 'deadline_on' => '2026-12-20', 'story' => 'সিগন্যাল অমান্য']);
        $c = $this->incident($business, $duty, ['asset_id' => (string) $second->id, 'driver' => 'none', 'day' => '2026-11-05', 'story' => null]);
        foreach ([[$a, '1000'], [$b, '500'], [$c, '200']] as [$row, $sum]) {
            $this->post(route('panel.vehicle_incidents.cost', $row), $this->costForm($business, $sum))->assertSessionHasNoErrors();
        }
        $this->post(route('panel.vehicle_incidents.share', $a), $this->shareForm('300'))->assertSessionHasNoErrors();

        $id = (string) $business->id;
        $found = fn (array $f) => IncidentList::query($id, $f)->orderBy('day')->pluck('id')->map(strval(...))->all();
        $this->assertSame([(string) $c->id, (string) $b->id, (string) $a->id], $found([]));
        $this->assertSame([[(string) $b->id], [(string) $b->id], [(string) $c->id], [(string) $b->id, (string) $a->id], [(string) $b->id]], [$found(['kind' => 'fine']), $found(['state' => 'late']), $found(['vehicle' => (string) $second->id]), $found(['driver' => (string) $driver->id]), $found(['q' => 'সিগন্যাল'])]);
        $this->assertSame([(string) $b->id], $found(['from' => '2026-12-01', 'to' => '2026-12-15']));
        $this->assertSame(['count' => 3, 'cost' => 170000, 'share' => 30000, 'back' => 0, 'own' => 140000], IncidentList::totals(IncidentList::query($id, [])));
        $this->assertSame([[150000, 1, 1, 30000], [20000, 1, 0, 0]], array_map(fn ($r) => [$r['cost'], $r['accidents'], $r['fines'], $r['share']], IncidentList::by(IncidentList::query($id, []), 'vehicle')));
        $this->assertSame([['রহিম', 120000], ['চালক জানা নেই', 20000]], array_map(fn ($r) => [$r['name'], $r['own']], IncidentList::by(IncidentList::query($id, []), 'driver')));

        $this->get(route('panel.vehicle_incidents.index'))->assertOk()->assertSee('১ টি জরিমানার শেষ তারিখ পার হয়ে গেছে।')->assertSee('৩ দিন পার')->assertSee('৳১,৭০০.০০');
        $this->get(route('panel.vehicle_incidents.index', ['kind' => 'x', 'vehicle' => ['a'], 'from' => '২০২৬-১২-০১', 'to' => 'soon', 'state' => 'late']))->assertOk()->assertSee('সিগন্যাল');
        $this->get(route('panel.vehicle_incidents.sums', ['by' => 'driver']))->assertOk()->assertSee('চালক জানা নেই');
        $this->get(route('panel.vehicles.show', $duty->asset_id))->assertOk()->assertSee('এই গাড়ির দুর্ঘটনা ও জরিমানা')->assertSee('৳১,৫০০.০০');
        $this->get(route('panel.drivers.show', $driver))->assertOk()->assertSee(route('panel.vehicle_incidents.show', $a), false)->assertDontSee(route('panel.vehicle_incidents.show', $c), false);
        // One look for all sums of a page.
        DB::enableQueryLog();
        IncidentMoney::sums([(string) $a->id, (string) $b->id, (string) $c->id]);
        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_the_reminder_of_a_fine_once_for_each_step(): void
    {
        [$user, $business, , $duty] = $this->ready();
        $fine = $this->incident($business, $duty, ['kind' => 'fine', 'deadline_on' => '2026-12-30', 'police_no' => 'মামলা ৭৮৯']);
        $quiet = $this->incident($business, $duty, ['kind' => 'fine', 'deadline_on' => '2026-12-24']);
        $this->post(route('panel.vehicle_incidents.cost', $quiet), $this->costForm($business, '500', ['cost_what' => 'fine']))->assertSessionHasNoErrors();
        $told = fn () => Notification::query()->withoutGlobalScopes()->where('type', 'transport.fine')->where('channel', Notification::IN_APP)->orderBy('created_at')->orderBy('id')->get();
        $this->assertSame([0, 0], [FineNews::run(), $told()->count()]);

        // The server was off three days before; two days before makes up for it.
        $this->clockAt('2026-12-28 08:40');
        $this->assertSame([1, 0], [FineNews::run(), FineNews::run()]);
        $this->clockAt('2026-12-30 08:40');
        FineNews::run();
        $this->clockAt('2026-12-31 08:40');
        FineNews::run();
        $this->clockAt('2027-01-02 08:40');
        FineNews::run();
        $rows = $told();
        $this->assertCount(3, $rows);
        $this->assertStringContainsString('আর ২ দিন', $rows[0]->body);
        $this->assertStringContainsString('আজই শেষ দিন', $rows[1]->body);
        $this->assertStringContainsString('পার হয়ে গেছে', $rows[2]->body);
        $this->assertSame([(string) $user->id, '/panel/vehicle_incidents/'.$fine->id], [(string) $rows[0]->user_id, $rows[0]->url]);
        $this->assertStringNotContainsString('৭৮৯', $rows->toJson(JSON_UNESCAPED_UNICODE));

        // Settled: quiet.
        $late = $this->incident($business, $duty, ['kind' => 'fine', 'day' => '2026-12-31', 'deadline_on' => '2027-01-03']);
        Incidents::settle($late, null);
        $this->assertSame(0, FineNews::run());
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $a = $this->incident($business, $duty, ['hurt' => 'dead', 'insurance' => 'agreed', 'police_no' => 'GD 1', 'expected_paisa' => 100]);
        $b = $this->incident($business, $duty, ['kind' => 'fine', 'deadline_on' => '2026-12-23']);
        $this->post(route('panel.vehicle_incidents.cost', $a), $this->costForm($business, '1000'))->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.share', $a), $this->shareForm('100'))->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.recovery', $a), $this->backForm($business, '100'))->assertSessionHasNoErrors();

        foreach (['bn', 'en'] as $locale) {
            User::query()->whereKey(auth()->id())->update(['locale' => $locale]);
            $this->asMember(auth()->user()->fresh(), $business->fresh());

            foreach ([route('panel.vehicle_incidents.index'), route('panel.vehicle_incidents.sums'), route('panel.vehicle_incidents.create'), route('panel.vehicle_incidents.edit', $a), route('panel.vehicle_incidents.show', $a), route('panel.vehicle_incidents.show', $b), route('panel.vehicles.show', $duty->asset_id), route('panel.drivers.show', $driver)] as $url) {
                $html = $this->withHeader('Accept-Language', $locale)->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/>\s*(vehicle_incidents|vehicles|drivers|ui|vouchers)\.[a-z_.]+\s*</', $html, $url);
                $this->assertStringNotContainsString('vehicle_incidents.fields', $html);
                $locale === 'en' && str_contains($url, 'vehicle_incidents') && $this->assertStringContainsString('Accident', $html, $url);
            }
        }

        $flat = fn (string $l) => array_keys(Arr::dot((array) trans('vehicle_incidents', [], $l)));
        $this->assertSame($flat('bn'), $flat('en'));
        $this->assertStringNotContainsString('—', json_encode([trans('vehicle_incidents', [], 'bn'), trans('vehicle_incidents', [], 'en')], JSON_UNESCAPED_UNICODE));
        $this->assertSame(10, (int) IncidentSettings::get('photos'));
    }

    public function test_the_words_go_with_the_account_of_the_owner(): void
    {
        Storage::fake((string) config('hisabdali.documents.disk'));
        [$user, $business, , $duty] = $this->ready();
        $row = $this->incident($business, $duty, ['police_no' => 'GD 1']);
        $this->post(route('panel.vehicle_incidents.photos', $row), ['photo_kind' => 'scene', 'photos' => [$this->picture()]]);
        $this->post(route('panel.vehicle_incidents.cost', $row), $this->costForm($business, '1000'))->assertSessionHasNoErrors();
        Incidents::forget((string) $user->id);
        $this->assertSame('GD 1', $row->fresh()->police_no);
        DB::table('businesses')->where('id', $business->id)->update(['status' => 'closed']);
        Incidents::forget((string) $user->id);
        $this->assertSame([null, null, ['hurt' => 'none'], 0, [], 100000], [$row->fresh()->police_no, $row->activity()->first()->notes, $row->activity()->first()->fields(), VehicleIncidentPhoto::query()->withoutGlobalScopes()->count(), SellerStores::disk()->allFiles(), IncidentMoney::of($row)['cost']]);
    }
}
