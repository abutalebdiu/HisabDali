<?php

namespace App\Modules\MessPeople\Tests;

use App\Modules\Mess\Database\Seeders\MessDemoSeeder;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Tests\MessSetup;
use App\Modules\MessPeople\Models\MessManager;
use App\Modules\MessPeople\Support\Managers;
use App\Modules\MessPeople\Support\Members;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M54.01, M54.06 Every page in English, without the module, when an account goes, and the demo. Added by hand (batch 33). */
class MessPagesTest extends TestCase
{
    use MessSetup;
    use RefreshDatabase;

    public function test_pages_in_english_and_no_page_without_the_module(): void
    {
        $this->setUpMess();
        // Names in Latin letters, so that every Bangla letter left on a page is a word that was forgotten.
        DB::table('parties')->update(['name' => DB::raw("'Mate ' || right(mobile, 1)")]);
        DB::table('mess_rooms')->update(['name' => DB::raw("'Room ' || right(name, 1)")]);
        DB::table('mess_seats')->update(['label' => 'Seat']);
        $row = Managers::handOver($this->mess, $this->messOwner, $this->mate['karim'], [], false, null, (string) Str::uuid());
        Members::leave($this->mess, $this->mate['tuhin'], '2026-12-20');
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $m = $this->mate;

        foreach ([route('panel.mess_members.index'), route('panel.mess_members.create'), route('panel.mess_members.many'), route('panel.mess_members.owner'), route('panel.mess_members.show', $m['rafiq']), route('panel.mess_members.show', $m['tuhin']), route('panel.mess_members.edit', $m['rafiq']),
            route('panel.mess_members.leave', $m['rafiq']), route('panel.mess_members.leave', $m['karim']), route('panel.mess_members.back', $m['tuhin']), route('panel.mess_rooms.index'), route('panel.mess_rooms.index', ['away' => 1]), route('panel.mess_rooms.create'), route('panel.mess_rooms.show', $this->seat['2b']->room_id), route('panel.mess_rooms.edit', $this->seat['1a']->room_id),
            route('panel.mess_manager.index'), route('panel.mess_manager.hand', ['to' => $m['rafiq']->getKey()]), route('panel.mess_manager.paper', $row), route('panel.mess_manager.paper', [$row, 'as' => 'print'])] as $page) {
            $html = (string) $this->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\bmess(_[a-z]+)?\.[a-z_]+[.a-z_]*\b(?!\/)/', strip_tags($html), $page);
            $main = strip_tags((string) preg_replace('/<option.*?<\/option>/s', '', preg_match('/<main.*<\/main>/s', $html, $found) === 1 ? $found[0] : ''));
            str_contains($page, 'as=print') || $this->assertNotSame('', trim($main), $page);
            $this->assertDoesNotMatchRegularExpression('/(সদস্য|সিট|রুম|ম্যানেজার|হিসাব|মিল)/u', $main, $page);
        }

        \App\Models\BusinessModule::query()->where('module', 'M54')->update(['enabled' => false]);
        $this->freshAccess();
        foreach (['panel.mess_members.index', 'panel.mess_rooms.index', 'panel.mess_manager.index'] as $name) {
            $this->get(route($name))->assertRedirect();
        }
    }

    public function test_odd_input_does_not_break_a_page(): void
    {
        $this->setUpMess();
        $this->get('/panel/mess_manager/hand?to[]=x')->assertRedirect(route('panel.mess_manager.index'));
        $this->from('/panel/mess_members/many')->post('/panel/mess_members/many', ['joined_on' => ['x'], 'rows' => [['name' => ['x'], 'mobile' => ['x'], 'seat_id' => ['x']]], 'form_key' => ['x']])->assertRedirect('/panel/mess_members/many');
        $this->get('/panel/mess_members/many')->assertOk();
    }

    /** Who may look but not write sees no form, no mobile without the right for it, and no sum without the right for accounts. */
    public function test_who_may_only_look(): void
    {
        $this->setUpMess();
        \App\Modules\Mess\Support\MessRoles::role($this->mess, 'mess_member')->syncPermissions(['home.mess.own.view', 'home.mess.member.view']);
        $this->asRafiq();
        $this->get(route('panel.mess_members.index'))->assertOk()->assertSee('করিম')->assertDontSee('হিসাব সমান')->assertDontSee(route('panel.mess_members.create'));
        $page = $this->get(route('panel.mess_members.show', $this->mate['karim']))->assertOk();
        foreach (['1711000902', '১৭১১০০০৯০২', 'হিসাব সমান', route('panel.mess_members.leave', $this->mate['karim'])] as $hidden) {
            $page->assertDontSee($hidden);
        }
        $this->get(route('panel.mess_rooms.index'))->assertOk()->assertDontSee(route('panel.mess_rooms.create'));
        $this->get(route('panel.mess_manager.index'))->assertOk()->assertDontSee(route('panel.mess_manager.hand'));
        $this->post(route('panel.mess_members.leave.store', $this->mate['karim']), ['day' => '2026-12-24'])->assertForbidden();
        $this->post(route('panel.mess_members.seat', $this->mate['karim']), ['from' => '2026-12-24'])->assertForbidden();
        $this->post(route('panel.mess_rooms.away', $this->seat['1a']->room_id))->assertForbidden();
    }

    public function test_who_deletes_the_account_leaves_nothing_of_a_closed_mess(): void
    {
        $this->setUpMess();
        Managers::handOver($this->mess, $this->messOwner, $this->mate['karim'], [], false, 'কথা', (string) Str::uuid());
        $this->mate['rafiq']->forceFill(['sms_ok' => true])->save();
        Members::forget((string) $this->rafiqUser->getKey());
        $this->assertSame([false, null], [$this->mate['rafiq']->refresh()->sms_ok, $this->mate['rafiq']->membership_id]);
        $this->assertNotNull(DB::table('mess_managers')->value('data_enc'));
        $this->mess->forceFill(['status' => 'closed'])->save();
        Members::forget($this->messUserId);
        $this->assertNull(DB::table('mess_managers')->value('data_enc'));
        $this->assertSame(0, DB::table('mess_stays')->count());
        $this->assertSame([], MessManager::query()->sole()->sheet());
    }

    public function test_the_demo_mess(): void
    {
        $this->seed([\App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder::class, \App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder::class]);
        $this->signInOwner('mess')['user']->forceFill(['mobile' => '+8801711000001'])->save();
        $this->freshAccess();
        $this->seed(MessDemoSeeder::class);
        $mess = MessDemoSeeder::business();
        $this->assertSame(5, MessMember::query()->withoutGlobalScope('business')->where('business_id', $mess->id)->count());
        $this->assertSame('নমুনা করিম', Managers::name($mess));
        $this->seed(MessDemoSeeder::class);
        $this->assertSame(5, MessMember::query()->withoutGlobalScope('business')->where('business_id', $mess->id)->count());
    }
}
