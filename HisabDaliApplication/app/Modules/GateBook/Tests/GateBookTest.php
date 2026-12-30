<?php

namespace App\Modules\GateBook\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Flats\Tests\BuildingSetup;
use App\Modules\GateBook\Models\GateVisit;
use App\Modules\GateBook\Support\GateBook;
use App\Modules\GateBook\Support\GateRoles;
use App\Modules\GateBook\Support\Visits;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M50.06 The gate and visitor book: off at the start, writing, who sees what, mending, the keeping time, closing. Started by "php artisan hisab:crud gate_book", then by hand (batch 51). */
class GateBookTest extends TestCase
{
    use BuildingSetup;
    use RefreshDatabase;

    private const MOBILE = '01711000893';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBuilding();
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $html = (string) $page->getContent();
        preg_match_all('/\bgate_book\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $html)), $keys);
        $this->assertSame([], $keys[0]);
        // No whole number of a visitor on any page.
        $this->assertStringNotContainsString('1711000893', $html);
        $this->assertStringNotContainsString('১৭১১০০০৮৯৩', $html);

        return $page;
    }

    /** @param array<string, mixed> $more */
    private function form(array $more = []): array
    {
        return $more + ['flat' => (string) $this->flats['A1']->getKey(), 'kind' => 'guest', 'name' => 'করিম সাহেব', 'mobile' => '', 'people' => '1', 'time' => '', 'form_key' => (string) Str::uuid()];
    }

    private function open(int $days = 30): void
    {
        GateBook::open($this->building, $days, null);
        $this->freshAccess();
        $this->openBusinessAs($this->buildingOwner, $this->building);
    }

    /** @param array<string, mixed> $more */
    private function came(array $more = []): GateVisit
    {
        $form = $this->form($more);
        $this->post(route('panel.gate_book.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.gate_book.index'));

        return GateVisit::query()->withoutGlobalScope('business')->where('form_key', $form['form_key'])->sole();
    }

    /** @param list<string> $with */
    private function asGuard(array $with = []): User
    {
        return $this->asBuildingStaff(GateRoles::GUARD, [], $with);
    }

    private function everything(): string
    {
        return (string) json_encode(array_map(fn (string $t) => DB::table($t)->get()->all(), ['gate_visits', 'audit_logs', 'notifications', 'sessions']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function test_the_book_is_off_until_it_is_switched_on(): void
    {
        $this->complete($this->get(route('panel.gate_book.index')))->assertSee('চালু করুন')->assertSee('value="৩০"', false)->assertSee('প্রাথমিক লেখা, আইনজীবী দেখবেন')->assertDontSee('name="name"', false);
        $this->post(route('panel.gate_book.store'), $this->form())->assertSessionHasErrors('form');
        $this->get(route('panel.gate_book.days'))->assertRedirect(route('panel.gate_book.index'));
        $this->get(route('panel.gate_book.settings'))->assertRedirect(route('panel.gate_book.index'));
        $this->assertSame(0, GateVisit::query()->count());
        $this->assertNull(Role::query()->where('key', GateRoles::GUARD)->first());

        foreach (['৬', '181', 'অনেক', ''] as $days) {
            $this->post(route('panel.gate_book.settings.save'), ['days' => $days])->assertSessionHasErrors('days');
        }

        $this->post(route('panel.gate_book.settings.save'), ['days' => '30', 'ask' => 'সম্পাদক ০১৭১১০০০৮৯৩'])->assertSessionHasErrors('ask');
        $this->post(route('panel.gate_book.settings.save'), ['days' => '৪৫', 'ask' => 'কমিটির সম্পাদক'])->assertSessionHasNoErrors()->assertRedirect(route('panel.gate_book.index'));
        $this->assertSame([true, 45, 'কমিটির সম্পাদক'], [GateBook::isOn($this->building->refresh()), GateBook::days($this->building), GateBook::ask($this->building)]);
        $this->assertSame(1, AuditLog::query()->where('event', 'community.building.gate.opened')->count());
        // The settings of the building beside it stay.
        $this->assertNull(FlatSettings::of($this->building)['last_day']);

        // The role of the guard: one key, no page with money; the owner gives it to a person.
        $role = Role::query()->where('key', GateRoles::GUARD)->sole();
        $this->assertSame([['community.building.visit.create'], 'গেটের দায়িত্ব'], [$role->permissionKeys(), $role->name_bn]);
        $this->complete($this->get(route('panel.gate_book.settings')))->assertSee('গেটের দায়িত্ব')->assertSee('কমিটির সম্পাদক');
        $this->post(route('panel.gate_book.settings.save'), ['days' => '60'])->assertSessionHasNoErrors();
        $this->assertSame([60, 1], [GateBook::days($this->building->refresh()), Role::query()->where('key', GateRoles::GUARD)->count()]);
        $this->complete($this->get(route('panel.gate_book.notice')))->assertSee('৬০ দিন')->assertSee('সমিতির অফিস');
    }

    public function test_who_came_is_written_once_and_leaves_with_one_press(): void
    {
        $this->open();
        $this->complete($this->get(route('panel.gate_book.index')))->assertSee('এখন ভেতরে কেউ নেই')->assertSee('name="form_key"', false)
            // By number only, never whose flat it is.
            ->assertSee('A1')->assertDontSee('কামাল হোসেন')->assertDontSee('name="nid"', false)->assertDontSee('type="file"', false);
        $form = $this->form(['mobile' => '০১৭১১-০০০৮৯৩', 'people' => '৩']);
        $this->post(route('panel.gate_book.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.gate_book.store'), $form)->assertSessionHasNoErrors();
        $visit = GateVisit::query()->sole();
        $this->assertSame(['করিম সাহেব', '+8801711000893', 3, '2026-12-23', '11:00', GateVisit::INSIDE], [$visit->name, $visit->mobile, $visit->people, $visit->day->toDateString(), $visit->in_at->setTimezone('Asia/Dhaka')->format('H:i'), $visit->state()]);
        $this->came(['flat' => 'office', 'kind' => 'delivery', 'name' => 'কুরিয়ারের লোক']);
        $page = $this->complete($this->get(route('panel.gate_book.index')))->assertSee('করিম সাহেব')->assertSee('•••৮৯৩')->assertSee('ঢুকেছেন ১১:০০')->assertSee('সমিতির অফিস')->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertSame(['inside' => 4, 'in' => 4, 'out' => 0], Visits::figures($this->building));

        $this->buildingClock('2026-12-23 12:30');
        $this->post(route('panel.gate_book.out', $visit))->assertSessionHasNoErrors();
        $this->buildingClock('2026-12-23 12:40');
        $this->post(route('panel.gate_book.out', $visit))->assertSessionHasNoErrors();
        $this->assertSame('12:30', $visit->refresh()->out_at->setTimezone('Asia/Dhaka')->format('H:i'));
        $this->assertSame(['inside' => 1, 'in' => 4, 'out' => 3], Visits::figures($this->building));
        $this->complete($this->get(route('panel.gate_book.index')))->assertSee('বের হয়েছেন ১২:৩০');
        // Pressed on the wrong line.
        $this->post(route('panel.gate_book.back', $visit))->assertSessionHasNoErrors();
        $this->assertSame(GateVisit::INSIDE, $visit->refresh()->state());

        // Nothing of who came stands readable anywhere, and the log has no line for each visit.
        $all = $this->everything();
        foreach (['করিম', '1711000893', 'কুরিয়ার'] as $word) {
            $this->assertStringNotContainsString($word, $all);
        }
        $this->assertSame(0, AuditLog::query()->where('event', 'like', 'community.building.visit.%')->count());
    }

    public function test_what_is_refused_and_what_was_typed_comes_back(): void
    {
        $this->open();
        $page = route('panel.gate_book.index');
        $post = fn (array $with) => $this->from($page)->post(route('panel.gate_book.store'), $this->form($with));

        foreach (['1234567890', '১২৩৪ ৫৬৭৮ ৯০', 'করিম 199-012-345-678'] as $number) {
            $post(['name' => $number])->assertSessionHasErrors(['name' => __('gate_book.errors.number_in_words')]);
        }

        $post(['name' => 'ক'])->assertSessionHasErrors('name');
        $post(['mobile' => '12345'])->assertSessionHasErrors('mobile');
        $post(['people' => '০'])->assertSessionHasErrors('people');
        $post(['people' => '৫১'])->assertSessionHasErrors('people');
        $post(['kind' => 'thief'])->assertSessionHasErrors('kind');
        $post(['name' => ['ক', 'খ']])->assertSessionHasErrors('name');
        $post(['flat' => ''])->assertSessionHasErrors('flat');
        $post(['flat' => (string) Str::uuid()])->assertSessionHasErrors('flat');
        Flats::putAway($this->flats['B1'], 'ভেঙে ফেলা হয়েছে', $this->buildingUserId);
        $post(['flat' => (string) $this->flats['B1']->getKey()])->assertSessionHasErrors('flat');
        $this->get($page)->assertDontSee('>B1<', false);
        $this->assertSame(0, GateVisit::query()->count());

        // It comes back into the form, and stands encrypted in the session until then.
        $post(['name' => 'সেলিনা বেগম', 'mobile' => self::MOBILE, 'people' => '0'])->assertRedirect($page);
        $this->assertStringNotContainsString('সেলিনা', (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('1711000893', (string) json_encode(session()->all()));
        $this->get($page)->assertOk()->assertSee('value="সেলিনা বেগম"', false);
        // The same when the writer refuses and not the form.
        $post(['name' => 'সেলিনা বেগম', 'time' => '12:00'])->assertSessionHasErrors('time');
        $this->assertStringNotContainsString('সেলিনা', (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->get($page)->assertSee('value="সেলিনা বেগম"', false);
    }

    public function test_the_time_in_may_lie_twelve_hours_back(): void
    {
        $this->open();
        $clock = fn (GateVisit $v) => $v->in_at->setTimezone('Asia/Dhaka')->format('Y-m-d H:i');
        $this->assertSame('2026-12-23 09:30', $clock($this->came(['time' => '৯:৩০'])));
        $this->assertSame('2026-12-22 23:15', $clock($last = $this->came(['time' => '23:15'])));
        $this->assertSame('2026-12-22', $last->day->toDateString());
        $this->assertSame('2026-12-22 23:00', $clock($this->came(['time' => '23:00'])));
        // A clock that runs a little ahead.
        $this->assertSame('2026-12-23 11:00', $clock($this->came(['time' => '11:03'])));
        $this->post(route('panel.gate_book.store'), $this->form(['time' => '22:59']))->assertSessionHasErrors('time');
        $this->post(route('panel.gate_book.store'), $this->form(['time' => '25:00']))->assertSessionHasErrors('time');
        $this->post(route('panel.gate_book.store'), $this->form(['time' => 'সকালে']))->assertSessionHasErrors('time');
    }

    public function test_the_guard_writes_and_sees_only_today(): void
    {
        $this->open();
        $this->buildingClock('2026-12-21 10:00');
        $old = $this->came(['name' => 'পুরনো অতিথি', 'mobile' => self::MOBILE]);
        $this->buildingClock('2026-12-23 11:00');
        $others = $this->came(['name' => 'মালিকের লেখা', 'mobile' => self::MOBILE]);

        $this->asGuard();
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.gate_book.index'), false);
        $mine = $this->came(['name' => 'গার্ডের লেখা']);
        $page = $this->complete($this->get(route('panel.gate_book.index')))->assertSee('গার্ডের লেখা')->assertSee('মালিকের লেখা')->assertSee('•••৮৯৩')->assertDontSee('পুরনো অতিথি')
            ->assertDontSee('পুরো নম্বর দেখুন')->assertDontSee(route('panel.gate_book.days'), false)->assertDontSee(route('panel.gate_book.settings'), false);
        // His own line of today, not the one of somebody else.
        $page->assertSee(route('panel.gate_book.edit', $mine), false)->assertDontSee(route('panel.gate_book.edit', $others), false);
        $this->complete($this->get(route('panel.gate_book.edit', $mine)));
        $this->get(route('panel.gate_book.edit', $others))->assertForbidden();
        $this->put(route('panel.gate_book.update', $others), $this->form(['name' => 'অন্য নাম', 'reason' => 'ভুল ছিল']))->assertSessionHasErrors('form');
        $this->delete(route('panel.gate_book.destroy', $others))->assertSessionHasErrors('form');
        $this->assertSame('মালিকের লেখা', $others->refresh()->name);

        foreach (['days', 'settings', 'notice'] as $name) {
            $this->get(route('panel.gate_book.'.$name))->assertForbidden();
        }

        $this->get(route('panel.gate_book.print', ['day' => '2026-12-21']))->assertForbidden();
        $this->post(route('panel.gate_book.number', $others))->assertForbidden();
        $this->post(route('panel.gate_book.close'), ['wipe' => '1'])->assertForbidden();
        $this->post(route('panel.gate_book.settings.save'), ['days' => '30'])->assertForbidden();

        foreach (['panel.flats.index', 'panel.flats.people', 'panel.flat_charges.index', 'panel.expenses.index', 'panel.parties.index'] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        // He lets somebody else's guest out; with the key to numbers an old line stays shut without the days before.
        $this->post(route('panel.gate_book.out', $others))->assertSessionHasNoErrors();
        $this->assertSame(GateVisit::OUT, $others->refresh()->state());
        $this->asGuard(['community.building.visit.number']);
        $this->post(route('panel.gate_book.number', $others))->assertOk()->assertSee('০১৭১১০০০৮৯৩');
        $this->post(route('panel.gate_book.number', $old))->assertForbidden();
    }

    public function test_the_days_before_by_flat_and_day(): void
    {
        $this->open(10);
        $this->buildingClock('2026-12-12 10:00');
        $gone = $this->came(['name' => 'অনেক আগের']);
        $this->buildingClock('2026-12-13 10:00');
        $this->came(['name' => 'দশ দিন আগের', 'flat' => (string) $this->flats['A2']->getKey()]);
        $this->buildingClock('2026-12-20 10:00');
        $this->came(['name' => 'অফিসের অতিথি', 'flat' => 'office', 'mobile' => self::MOBILE]);
        $this->buildingClock('2026-12-23 11:00');
        $go = fn (array $with = []) => $this->complete($this->get(route('panel.gate_book.days', $with)));
        // Older than ten days: not shown, although the job of the night has not run.
        $go()->assertSee('দশ দিন আগের')->assertSee('অফিসের অতিথি')->assertSee('বের হওয়ার সময় লেখা হয়নি')->assertDontSee('অনেক আগের')->assertSee('১০ দিনের লেখা');
        $this->get(route('panel.gate_book.edit', $gone))->assertNotFound();
        $go(['day' => '2026-12-20'])->assertSee('অফিসের অতিথি')->assertDontSee('দশ দিন আগের');
        $go(['flat' => (string) $this->flats['A2']->getKey()])->assertSee('দশ দিন আগের')->assertDontSee('অফিসের অতিথি');
        $go(['flat' => 'office'])->assertSee('অফিসের অতিথি')->assertDontSee('দশ দিন আগের');
        // A name or a number finds nothing: there is no search over people.
        $page = $go(['q' => 'অফিসের', 'day' => 'x', 'flat' => ['a']])->assertSee('দশ দিন আগের');
        // The one box of the panel itself, none of this page.
        $this->assertSame(1, substr_count((string) $page->getContent(), 'type="search"'));

        // On paper only for who may see whole numbers, with three digits.
        $this->complete($this->get(route('panel.gate_book.print', ['day' => '2026-12-20'])))->assertSee('অফিসের অতিথি')->assertSee('•••৮৯৩');
        $this->assertSame(1, AuditLog::query()->where('event', 'community.building.visit.printed')->count());
        $this->get(route('panel.gate_book.print', ['day' => '2026-12-12']))->assertRedirect(route('panel.gate_book.days'));

        // The manager sees the days, not the whole numbers and not the paper.
        $this->asBuildingStaff('manager');
        $go(['day' => '2026-12-20'])->assertSee('অফিসের অতিথি')->assertDontSee('পুরো নম্বর দেখুন')->assertDontSee(route('panel.gate_book.print', ['day' => '2026-12-20']), false);
        $this->get(route('panel.gate_book.print', ['day' => '2026-12-20']))->assertForbidden();
        $this->asBuildingStaff('viewer');
        $this->get(route('panel.gate_book.index'))->assertForbidden();
    }

    public function test_a_whole_number_is_looked_at_one_by_one_and_written_down(): void
    {
        $this->open();
        config(['hisabdali.gate_book.numbers_per_hour' => 2]);
        $visit = $this->came(['mobile' => self::MOBILE]);
        $without = $this->came(['name' => 'নম্বর ছাড়া']);
        $this->get(route('panel.gate_book.index'))->assertSee('পুরো নম্বর দেখুন');
        $page = $this->post(route('panel.gate_book.number', $visit))->assertOk()->assertSee('০১৭১১০০০৮৯৩');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->post(route('panel.gate_book.number', $without))->assertSessionHasErrors('form');
        $this->post(route('panel.gate_book.number', $visit))->assertOk();
        $this->post(route('panel.gate_book.number', $visit))->assertSessionHasErrors('form');
        $logs = AuditLog::query()->where('event', 'community.building.visit.number_seen')->get();
        $this->assertSame([2, (string) $visit->getKey()], [$logs->count(), $logs[0]->subject_id]);
        $this->assertStringNotContainsString('1711000893', $this->everything());
        $this->assertStringNotContainsString('করিম', (string) json_encode($logs, JSON_UNESCAPED_UNICODE));
    }

    public function test_the_writer_mends_it_the_same_day_later_only_with_a_reason(): void
    {
        $this->open();
        $guard = $this->asGuard();
        $visit = $this->came(['mobile' => self::MOBILE]);
        $this->complete($this->get(route('panel.gate_book.edit', $visit)))->assertSee('এখন লেখা আছে •••৮৯৩')->assertDontSee('name="reason"', false);
        $put = fn (array $with) => $this->put(route('panel.gate_book.update', $visit), $with + ['time' => '11:00'] + $this->form());
        // An empty mobile leaves the one that is kept.
        $put(['name' => 'করিম মিয়া', 'people' => '২', 'flat' => 'office'])->assertSessionHasNoErrors()->assertRedirect(route('panel.gate_book.index'));
        $visit->refresh();
        $this->assertSame(['করিম মিয়া', 2, null, '+8801711000893'], [$visit->name, $visit->people, $visit->asset_id, $visit->mobile]);
        $this->assertSame(['flat', 'people', 'name'], AuditLog::query()->where('event', 'community.building.visit.changed')->sole()->meta['fields']);
        $put(['name' => 'করিম মিয়া', 'people' => '2', 'flat' => 'office'])->assertSessionHasNoErrors();
        $this->assertSame(1, AuditLog::query()->where('event', 'community.building.visit.changed')->count());
        $put(['name' => 'করিম মিয়া', 'people' => '2', 'flat' => 'office', 'no_mobile' => '1', 'time' => '08:10'])->assertSessionHasNoErrors();
        $this->assertSame([null, '08:10'], [$visit->refresh()->mobile, $visit->in_at->setTimezone('Asia/Dhaka')->format('H:i')]);
        $this->post(route('panel.gate_book.out', $visit));
        $put(['time' => '10:59'])->assertSessionHasNoErrors();

        // The next day not any more.
        $this->buildingClock('2026-12-24 00:10');
        $this->actingAs($guard);
        $this->get(route('panel.gate_book.edit', $visit))->assertForbidden();
        $put(['name' => 'অন্য কেউ'])->assertSessionHasErrors('form');

        // Somebody with the right, with a reason; a number in it is refused.
        $this->asBuildingStaff('manager');
        $this->complete($this->get(route('panel.gate_book.edit', $visit)))->assertSee('name="reason"', false);
        $put(['name' => 'রহিম মিয়া'])->assertSessionHasErrors('reason');
        $put(['name' => 'রহিম মিয়া', 'reason' => 'নম্বর 01711000893'])->assertSessionHasErrors('reason');
        $put(['name' => 'রহিম মিয়া', 'reason' => 'রহিম নিজে বলেছেন'])->assertSessionHasNoErrors()->assertRedirect(route('panel.gate_book.days', ['day' => '2026-12-23']));
        $this->complete($this->get(route('panel.gate_book.days')))->assertSee('রহিম মিয়া')->assertSee('কারণ: রহিম নিজে বলেছেন');
        // Neither the name nor the words of the reason stand in the log.
        $this->assertStringNotContainsString('রহিম', $this->everything());

        // Taken away: a line without name and number.
        $this->delete(route('panel.gate_book.destroy', $visit), ['reason' => ''])->assertRedirect(route('panel.gate_book.edit', $visit))->assertSessionHasErrors('why');
        $this->delete(route('panel.gate_book.destroy', $visit), ['reason' => 'ভুল করে লেখা'])->assertSessionHasNoErrors();
        $visit->refresh();
        $this->assertSame([null, null, GateVisit::REMOVED], [$visit->name, $visit->mobile, $visit->state()]);
        $this->complete($this->get(route('panel.gate_book.days')))->assertSee('এই লেখা মুছে ফেলা হয়েছে')->assertDontSee('রহিম মিয়া');
        $this->get(route('panel.gate_book.edit', $visit))->assertNotFound();
        $this->post(route('panel.gate_book.out', $visit))->assertSessionHasErrors('form');
        $this->assertSame(1, AuditLog::query()->where('event', 'community.building.visit.removed')->count());
    }

    public function test_a_line_without_a_time_out_counts_as_out_after_a_day(): void
    {
        $this->open();
        $visit = $this->came();
        $this->buildingClock('2026-12-24 10:59');
        $this->assertSame([1, GateVisit::INSIDE], [Visits::figures($this->building)['inside'], $visit->state()]);
        $this->complete($this->get(route('panel.gate_book.index')))->assertSee('ঢুকেছেন ২৩-১২-২০২৬ ১১:০০');
        $this->buildingClock('2026-12-24 11:00');
        $this->assertSame([0, GateVisit::NOT_WRITTEN], [Visits::figures($this->building)['inside'], $visit->state()]);
        $this->complete($this->get(route('panel.gate_book.index')))->assertSee('এখন ভেতরে কেউ নেই');
        $this->post(route('panel.gate_book.out', $visit))->assertSessionHasErrors('form');
        $this->complete($this->get(route('panel.gate_book.days')))->assertSee('বের হওয়ার সময় লেখা হয়নি');
    }

    public function test_old_lines_go_at_night_also_while_the_book_is_off(): void
    {
        $this->open(7);
        $this->buildingClock('2026-12-01 10:00');
        $this->came(['name' => 'প্রথম']);
        $this->buildingClock('2026-12-02 10:00');
        $second = $this->came(['name' => 'দ্বিতীয়']);
        $this->buildingClock('2026-12-09 00:40');
        $this->assertSame([1, [(string) $second->getKey()]], [Visits::purge(), DB::table('gate_visits')->pluck('id')->all()]);
        $this->assertSame(0, Visits::purge());

        // Switched off: nobody sees it, it still goes; with a tick at once.
        $this->post(route('panel.gate_book.close'))->assertSessionHasNoErrors();
        $this->assertSame([false, 1], [GateBook::isOn($this->building->refresh()), DB::table('gate_visits')->count()]);
        $this->complete($this->get(route('panel.gate_book.index')))->assertSee('আগের ১ টি লেখা রাখা আছে')->assertDontSee('দ্বিতীয়');
        $this->get(route('panel.gate_book.edit', $second))->assertRedirect(route('panel.gate_book.index'));
        $this->post(route('panel.gate_book.number', $second))->assertRedirect();
        $this->buildingClock('2026-12-10 00:40');
        $this->assertSame(1, Visits::purge());

        $this->open(7);
        $this->came();
        $this->came();
        $this->post(route('panel.gate_book.close'), ['wipe' => '1'])->assertSessionHas('success', 'গেটের খাতা বন্ধ, ২ টি লেখা মুছে ফেলা হয়েছে।');
        $this->assertSame([0, 2], [DB::table('gate_visits')->count(), AuditLog::query()->where('event', 'community.building.gate.closed')->get()->max(fn (AuditLog $l) => $l->meta['deleted'])]);
        $this->assertStringContainsString('gate-visits-purge', (string) file_get_contents(base_path('routes/console.php')));
    }

    public function test_what_a_super_admin_put_on_hold_stays_when_the_book_is_closed_or_kept_for_fewer_days(): void
    {
        $this->open(30);
        $this->buildingClock('2026-12-01 10:00');
        $this->came(['name' => 'প্রথম']);
        $this->buildingClock('2026-12-23 11:00');
        $hold = new \App\Modules\DataRetention\Models\RetentionHold;
        $hold->forceFill(['subject_type' => 'business', 'subject_id' => $this->building->getKey(), 'subject_name' => 'x', 'reason' => 'আদালতের চিঠি ১২৩', 'from_on' => '2026-12-01', 'until_on' => '2027-06-01', 'placed_by_name' => 'x'])->save();
        // Neither fewer days nor switching off lets the job of the night touch it; the page shows the days of the building only.
        $this->post(route('panel.gate_book.settings.save'), ['days' => '7'])->assertSessionHasNoErrors();
        $this->complete($this->get(route('panel.gate_book.days')))->assertDontSee('প্রথম');
        $this->post(route('panel.gate_book.close'))->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [Visits::purge(), DB::table('gate_visits')->count()]);
        $hold->forceFill(['released_at' => now(), 'released_by_name' => 'x', 'release_reason' => 'চিঠি তুলে নেওয়া হয়েছে'])->save();
        $this->assertSame([1, 0], [Visits::purge(), DB::table('gate_visits')->count()]);
    }

    public function test_the_copy_of_the_data_and_the_end_of_an_account(): void
    {
        $this->open();
        $this->came(['mobile' => self::MOBILE]);
        $set = collect(ExportSets::business($this->building->refresh())['sets'])->firstWhere('key', 'gate_visits');
        $this->assertNotNull($set);
        $this->assertSame(['asset_id', 'kind', 'people', 'day', 'in_at', 'out_at', 'removed_at', 'created_at'], $set['columns']);
        $this->assertStringNotContainsString('_enc', (string) json_encode($set['query']->get()));
        Visits::forget($this->buildingUserId);
        $this->assertSame(1, DB::table('gate_visits')->count());
        $this->building->forceFill(['status' => 'closed'])->save();
        Visits::forget($this->buildingUserId);
        $this->assertSame(0, DB::table('gate_visits')->count());
        $this->assertStringContainsString('GateBook\Support\Visits::forget', (string) file_get_contents(app_path('Modules/AccountSecurity/Support/AccountDeletion.php')));
    }

    public function test_another_building_sees_nothing_and_without_the_module_it_is_shut(): void
    {
        $this->open();
        $visit = $this->came();
        $flat = (string) $this->flats['A1']->getKey();
        ['business' => $other] = $this->signInOwner('apartment');
        GateBook::open($other, 30, null);
        $this->assertSame(0, Visits::figures(Business::query()->findOrFail($other->getKey()))['in']);
        $this->complete($this->get(route('panel.gate_book.index')))->assertDontSee('করিম সাহেব');
        $this->get(route('panel.gate_book.edit', $visit))->assertNotFound();
        $this->put(route('panel.gate_book.update', $visit), $this->form())->assertNotFound();
        $this->post(route('panel.gate_book.out', $visit))->assertNotFound();
        $this->post(route('panel.gate_book.number', $visit))->assertNotFound();
        $this->post(route('panel.gate_book.store'), $this->form(['flat' => $flat]))->assertSessionHasErrors('flat');
        $this->post(route('panel.gate_book.close'), ['wipe' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('gate_visits')->count());

        BusinessModule::query()->withoutGlobalScope('business')->where('business_id', $other->getKey())->where('module', 'M50')->update(['enabled' => false]);
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.gate_book.index'))->status());
    }

    public function test_who_gets_the_keys_and_the_menu(): void
    {
        $all = Permissions::templates();
        $mine = fn (string $role) => array_values(array_filter($all[$role], fn (string $k) => str_starts_with($k, 'community.building.visit') || str_starts_with($k, 'community.building.gate')));
        $this->assertEqualsCanonicalizing(['community.building.visit.create', 'community.building.visit.view', 'community.building.visit.update', 'community.building.gate.setting'], $mine('manager'));
        $this->assertSame([[], []], [$mine('data_entry'), $mine('viewer')]);
        $this->get(route('panel.home'))->assertOk()->assertSee('গেটের খাতা');

        // A manager who only sets the book does not see who came.
        $this->open();
        $this->came();
        $this->asBuildingStaff('manager', ['community.building.visit.create', 'community.building.visit.view', 'community.building.visit.update']);
        $this->get(route('panel.gate_book.index'))->assertRedirect(route('panel.gate_book.settings'));
        $this->complete($this->get(route('panel.gate_book.settings')))->assertDontSee('করিম সাহেব');

        // Managers from before the update get the same keys; what else the role had stays.
        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $this->building->getKey())->where('key', 'manager')->sole();
        $role->syncPermissions(['community.building.flat.manage']);
        (require app_path('Modules/GateBook/Database/Migrations/2027_01_26_106100_give_the_keys_of_the_gate_book.php'))->up();
        $this->assertEqualsCanonicalizing(['community.building.flat.manage', ...$mine('manager')], $role->fresh()->permissionKeys());
    }

    public function test_the_pages_in_english(): void
    {
        $this->building->forceFill(['name' => 'Sample association'])->save();
        $english = function (string $url, string $see, string $verb = 'get') {
            $html = strstr((string) $this->complete($this->withSession(['locale' => 'en'])->{$verb}($url)->assertSee($see))->getContent(), '<h1') ?: '';
            $html = (string) preg_replace('/<(script|style|nav|header|aside|footer)\b.*?<\/\1>/su', '', $html);
            $html = str_replace('০১৭১২৩৪৫৬৭৮', '', $html);
            $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
        };
        $english(route('panel.gate_book.index'), 'Switch on');
        $this->open();
        $visit = $this->came(['name' => 'Karim', 'mobile' => self::MOBILE]);
        $english(route('panel.gate_book.index'), 'Inside now');
        $english(route('panel.gate_book.edit', $visit), 'Correct a line');
        $english(route('panel.gate_book.days', ['day' => '2026-12-23']), 'Print the list of this day');
        $english(route('panel.gate_book.settings'), 'Gate duty');
        $english(route('panel.gate_book.notice'), 'We write down who comes here');
        $english(route('panel.gate_book.print', ['day' => '2026-12-23']), 'Karim');
        $this->withSession(['locale' => 'en'])->post(route('panel.gate_book.number', $visit))->assertOk()->assertSee('01711000893')->assertSee('Back to the book');
    }

    /** A building whose last line goes no longer counts among those with lines: the ones after it must not be passed over. */
    public function test_the_job_of_the_night_reaches_every_building(): void
    {
        $this->open();
        $this->came();
        $visit = (array) DB::table('gate_visits')->sole();
        $building = (array) DB::table('businesses')->where('id', $this->building->getKey())->first();
        $ids = array_map(fn () => (string) Str::uuid7(), range(1, 1001));
        $day = now()->subYear();
        DB::table('businesses')->insert(array_map(fn (string $id) => ['id' => $id] + $building, $ids));
        DB::table('gate_visits')->insert(array_map(fn (string $id) => ['id' => (string) Str::uuid7(), 'business_id' => $id, 'asset_id' => null, 'form_key' => null, 'day' => $day->toDateString(), 'in_at' => $day] + $visit, $ids));

        $this->assertSame(1001, Visits::purge());
        $this->assertSame([$visit['id']], DB::table('gate_visits')->pluck('id')->all());
    }

    public function test_the_keys_after_a_way_back_and_forth(): void
    {
        $this->open();
        $keys = fn (string $role) => DB::table('role_permissions as p')->join('roles as r', 'r.id', '=', 'p.role_id')->where('r.business_id', $this->building->getKey())->where('r.key', $role)->where('p.permission', 'like', 'community.building.%')->orderBy('p.permission')->pluck('p.permission')->all();
        $before = [$keys('manager'), $keys(GateRoles::GUARD)];
        $this->assertSame(GateRoles::KEYS, $before[1]);
        $migration = require app_path('Modules/GateBook/Database/Migrations/2027_01_26_106100_give_the_keys_of_the_gate_book.php');
        $migration->down();
        $this->assertSame([], $keys(GateRoles::GUARD));
        $migration->up();
        $migration->up();
        $this->assertSame($before, [$keys('manager'), $keys(GateRoles::GUARD)]);
    }
}
