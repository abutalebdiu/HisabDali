<?php

namespace App\Modules\BusinessTypes\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\BusinessTypes\Database\Seeders\BusinessTypeSeeder;
use App\Modules\BusinessTypes\Models\BusinessType;
use App\Modules\BusinessTypes\Requests\BusinessTypeRequest;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\BusinessTypes\Support\TypeSync;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Models\PlatformModule;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Business\BusinessSetup;
use App\Support\Fields\CustomFields;
use App\Support\Panel\PanelMenu;
use App\Support\Site\BusinessGuide;
use App\Support\Site\SiteContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M31.02 What an admin sets for a type holds at sign-up, on the site and in the business that is made. Added by hand (batch 49). */
class TypesAtSignUpTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'মাঠ থেকে পাওয়া মতামত অনুযায়ী বদল';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->seed(PlatformModuleSeeder::class);
        $this->seed(BusinessTypeSeeder::class);
        $this->flush();
    }

    private function flush(): void
    {
        ModuleCatalog::flush();
        BusinessTypeCatalog::flush();
    }

    private function type(string $key): BusinessType
    {
        return BusinessType::where('key', $key)->firstOrFail();
    }

    /** The form of the admin as it stands, with changes. */
    private function form(?BusinessType $type, array $changes = []): array
    {
        $modules = [];

        foreach (BusinessTypeRequest::modulesFor($type) as $code) {
            $modules[$code] = $type?->modeOf($code) ?? 'none';
        }

        $form = $type === null ? ['group' => 'shop', 'sort' => 470, 'status' => 'open', 'icon' => '🌱'] : $type->only(['name_bn', 'name_en', 'group', 'icon', 'sort', 'status'])
            + ['menus' => implode("\n", array_map(fn ($m) => $m['bn'].' | '.$m['en'], $type->menus))];

        return array_replace_recursive($form + ['modules' => $modules, 'reason' => self::REASON], $changes);
    }

    private function change(string $key, array $changes): void
    {
        $this->signInAdmin();
        $this->put(route('admin.business_types.update', $key), $this->form($this->type($key), $changes))->assertSessionHasNoErrors();
        $this->freshAccess();
        $this->flush();
    }

    private function make(array $changes = []): void
    {
        $this->signInAdmin();
        $this->post(route('admin.business_types.store'), $this->form(null, array_replace_recursive([
            'key' => 'nursery', 'name_bn' => 'গাছের নার্সারি', 'name_en' => 'Plant nursery',
            'menus' => "চারা | Seedlings\nজব কার্ড | Job cards", 'modules' => ['M09' => 'signup', 'M12' => 'signup', 'M34' => 'optional'],
        ], $changes)))->assertSessionHasNoErrors();
        $this->freshAccess();
        $this->flush();
    }

    private function person(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user;
    }

    private function start(string $type)
    {
        return $this->post(route('register.setup.store'), ['choice' => 'business', 'type' => $type, 'business_name' => 'নমুনা ব্যবসা', 'business_district' => 'dhaka', 'business_upazila' => 'সাভার']);
    }

    public function test_who_works_for_somebody_is_told_that_the_invite_comes_to_the_number_and_needs_no_code(): void
    {
        $this->person();

        $this->withSession(['locale' => 'bn'])->get(route('register.setup'))->assertOk()->assertSee(__('account.setup.invite_label', [], 'bn'))->assertDontSee('name="invite_code"', false);
        $this->post(route('register.setup.store'), ['choice' => 'invite'])->assertSessionHasNoErrors()->assertRedirect(route('account.home'));
    }

    /** @return list<string> */
    private function on(Business $business): array
    {
        return $business->modules()->where('enabled', true)->pluck('module')->all();
    }

    public function test_all_46_types_can_be_picked_and_get_the_modules_of_before(): void
    {
        $this->assertSame(array_column(SiteContent::businessTypes(), 'code'), BusinessTypeCatalog::openKeys());
        $owner = User::factory()->create();

        foreach (BusinessTypeCatalog::openKeys() as $key) {
            $codes = BusinessGuide::moduleCodes($key);
            $business = BusinessSetup::create($owner, ['name' => $key, 'type' => $key, 'district' => 'dhaka', 'upazila' => 'সাভার']);
            $this->assertEqualsCanonicalizing(array_unique([...BusinessSetup::CORE_MODULES, ...$codes['own'], ...$codes['signup']]), $this->on($business), $key);
        }

        $this->person();
        $this->get(route('register.setup', ['type' => 'vet']))->assertOk()->assertSee('value="vet" selected', false)->assertDontSee('শীঘ্রই আসছে');
        $this->get(route('site.types'))->assertOk()->assertSee('পশু চিকিৎসা ক্লিনিক')->assertDontSee('শীঘ্রই আসছে');
    }

    public function test_an_old_table_is_brought_up_to_the_code_and_the_admins_rows_stay(): void
    {
        $this->change('salon', ['name_bn' => 'চুলের দোকান', 'status' => 'coming']);
        $this->type('vet')->forceFill(['status' => 'coming', 'preset' => ['own' => [], 'signup' => ['M09'], 'optional' => []], 'name_bn' => 'আগের নাম', 'sort' => 5])->save();
        $this->type('hotel')->delete();
        $this->type('farm')->forceFill(['menus' => [['bn' => 'জমি', 'en' => 'Land']]])->save();

        $this->assertEqualsCanonicalizing(['vet', 'hotel', 'farm'], TypeSync::run());
        $this->assertSame([], TypeSync::run());

        foreach (['vet', 'hotel', 'farm'] as $key) {
            $this->assertSame(['open', BusinessGuide::moduleCodes($key), BusinessGuide::find($key)['menus']], [$this->type($key)->status, $this->type($key)->moduleCodes(), $this->type($key)->menus]);
        }

        $this->assertSame(['চুলের দোকান', 'coming'], [$this->type('salon')->name_bn, $this->type('salon')->status]);
        $this->assertCount(45, BusinessTypeCatalog::openKeys());
    }

    public function test_name_icon_group_order_and_menus_show_on_the_site_at_once(): void
    {
        $this->change('retail', ['name_bn' => 'মহল্লার দোকান', 'name_en' => 'Corner shop', 'icon' => '🧺', 'group' => 'service', 'sort' => '১', 'menus' => "বাকি বই | Dues\nPOS কাউন্টার | POS counter"]);

        $this->get(route('site.types'))->assertOk()->assertSee('মহল্লার দোকান')->assertDontSee('সাধারণ দোকান')->assertSee('🧺');
        $this->get(route('site.types', ['group' => 'service']))->assertOk()->assertSee('মহল্লার দোকান');
        $this->get(route('site.types', ['q' => 'corner']))->assertOk()->assertSee('মহল্লার দোকান');
        $this->get(route('site.types', ['group' => 'shop']))->assertOk()->assertDontSee('মহল্লার দোকান');
        $this->assertSame('retail', BusinessTypeCatalog::guides()[0]['code']);
        $this->get(route('site.type', 'retail'))->assertOk()->assertSee('বাকি বই')->assertDontSee('দিন শেষের হিসাব');
        $this->withSession(['locale' => 'en'])->get(route('home'))->assertOk()->assertSee('Corner shop')->assertDontSee('Retail shop</p>', false);
        $this->withSession(['locale' => 'bn']);
        $this->person();
        $this->get(route('register.setup', ['type' => 'retail']))->assertOk()->assertSee('মহল্লার দোকান');
    }

    public function test_a_type_that_comes_is_seen_and_cannot_be_picked_and_a_closed_one_is_not_seen(): void
    {
        ['user' => $owner, 'business' => $business] = $this->signInOwner('salon');
        $this->change('salon', ['status' => 'coming']);
        $this->change('garage', ['status' => 'closed']);

        $this->get(route('site.type', 'salon'))->assertOk()->assertSee('শীঘ্রই আসছে')->assertDontSee(route('register', ['type' => 'salon']));
        $this->get(route('site.types'))->assertOk()->assertSee('সেলুন / বিউটি পার্লার')->assertSee('শীঘ্রই আসছে')->assertDontSee('গ্যারেজ / ওয়ার্কশপ');
        $this->get(route('site.type', 'garage'))->assertNotFound();
        $this->get(route('site.type', 'nobody'))->assertNotFound();

        // The one who has a salon goes on with it, with its name and pages.
        $this->actingAs($owner)->withSession([\App\Support\Access\CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();
        $this->get(route('panel.home'))->assertOk()->assertSee('সেলুন / বিউটি পার্লার');
        $this->get(route('panel.appointments.index'))->assertOk();

        $this->person();
        $page = $this->get(route('register.setup', ['type' => 'salon']))->assertOk()->assertSee('শীঘ্রই আসছে')->assertDontSee('value="garage"', false);
        $this->assertMatchesRegularExpression('/value="salon"\s+disabled/', $page->getContent());

        foreach (['salon', 'garage', 'nobody'] as $type) {
            $this->start($type)->assertSessionHasErrors(['type' => __('business_types.not_available')]);
        }

        $this->assertSame(1, Business::query()->count());
        $this->withSession(['locale' => 'en'])->get(route('register.setup'))->assertOk()->assertSee('(Coming soon)');
    }

    public function test_the_modules_of_the_admin_are_those_of_the_new_business_and_old_ones_stay(): void
    {
        $old = $this->signInOwner('retail')['business'];
        $before = $this->on($old);
        $this->freshAccess();
        $this->change('retail', ['modules' => ['M34' => 'signup', 'M14' => 'optional', 'M41' => 'signup']]);

        $this->person();
        $this->start('retail')->assertSessionHasNoErrors();
        $new = Business::query()->where('name', 'নমুনা ব্যবসা')->firstOrFail();

        $this->assertEqualsCanonicalizing(['M02', 'M10', 'M13', 'M23', 'M09', 'M11', 'M12', 'M34', 'M41'], $this->on($new));
        $this->assertFalse((bool) $new->modules()->where('module', 'M14')->value('enabled'));
        $this->assertSame($before, $this->on($old->fresh()));
    }

    public function test_a_module_that_is_not_built_or_does_not_reach_never_starts(): void
    {
        $this->change('retail', ['modules' => ['M20' => 'signup', 'M34' => 'signup']]);
        $this->signInAdmin();
        $this->get(route('admin.business_types.show', 'retail'))->assertOk()->assertSee('এগুলো এখন কোনো ব্যবসায় চালু হয় না');
        PlatformModule::where('key', 'M34')->firstOrFail()->forceFill(['rollout' => 'pilot', 'pilot_districts' => ['gazipur']])->save();
        $this->flush();
        $owner = User::factory()->create();

        $here = BusinessSetup::create($owner, ['name' => 'ঢাকা', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $there = BusinessSetup::create($owner, ['name' => 'গাজীপুর', 'type' => 'retail', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর']);

        $this->assertNotContains('M34', $this->on($here));
        $this->assertNotContains('M20', $this->on($here));
        $this->assertNotContains('M36', $this->on($here));
        $this->assertContains('M34', $this->on($there));
        $this->assertSame(2, BusinessModule::query()->where('module', 'M20')->where('enabled', false)->count());
    }

    public function test_what_a_module_needs_comes_along_but_never_ai_by_itself(): void
    {
        $this->signInAdmin();
        $farm = $this->type('farm');
        $put = fn (array $modules, array $more = []) => $this->put(route('admin.business_types.update', 'farm'), $this->form($farm, ['modules' => $modules] + $more));

        $put(['M42' => 'signup'])->assertSessionHasErrors('modules.M42');       // the heart of a salon
        $put(['M99' => 'signup'])->assertSessionHasErrors(['modules' => __('business_types.unknown_module', ['modules' => 'M99'])]);
        $this->assertSame(0, $farm->changes()->count());

        PlatformModule::where('key', 'M34')->firstOrFail()->forceFill(['rollout' => 'off'])->save();
        $this->flush();
        $put(['M34' => 'signup'])->assertSessionHasErrors('modules.M34');

        $put(['M27' => 'signup', 'M36' => 'signup', 'M20' => 'optional'])->assertSessionHasNoErrors()->assertSessionHas('not_built', fn ($text) => str_contains((string) $text, 'M20'));
        $this->flush();
        $this->assertContains('M36', $this->on(BusinessSetup::create(User::factory()->create(), ['name' => 'খামার', 'type' => 'farm', 'district' => 'dhaka', 'upazila' => 'সাভার'])));
        $this->get(route('admin.business_types.edit', 'farm'))->assertOk()->assertSee('আগের ব্যবসায় কিছু বদলাবে না');
    }

    public function test_ai_is_not_brought_along(): void
    {
        $this->change('assistant', ['modules' => ['M56' => 'none', 'M36' => 'optional']]);
        $this->signInAdmin();
        $this->put(route('admin.business_types.update', 'assistant'), $this->form($this->type('assistant'), ['modules' => ['M56' => 'own']]))
            ->assertSessionHasErrors(['modules.M36' => __('business_types.ai_by_hand', ['module' => 'M36 · AI সহকারী'])]);
        $this->put(route('admin.business_types.update', 'assistant'), $this->form($this->type('assistant'), ['modules' => ['M56' => 'own', 'M36' => 'signup']]))->assertSessionHasNoErrors();
    }

    public function test_a_menu_with_new_words_still_opens_its_page_and_none_is_lost(): void
    {
        ['user' => $owner, 'business' => $business] = $this->signInOwner('farm');
        $urls = fn () => collect(PanelMenu::groups($business))->firstWhere('key', 'type')['items'];
        $before = array_column($urls(), 'url');
        $lines = array_map(fn ($m) => $m['bn'].' | '.$m['en'], $this->type('farm')->menus);
        $this->freshAccess();

        // One with both words new, one with one word new.
        $lines[0] = 'আমার মাঠ | My fields';
        $lines[1] = 'ফসলের মৌসুম | Seasons';
        $this->change('farm', ['menus' => implode("\n", $lines)]);
        $this->assertSame(['Farms and plots', 'Crop seasons'], array_column($this->type('farm')->menus, 'key'));
        // A line off the list, another put first.
        $this->change('farm', ['menus' => implode("\n", [$lines[5], $lines[0], 'কিছু একটা | Something'])]);

        $this->actingAs($owner);
        $this->freshAccess();
        $this->openBusinessAs($owner, $business);
        $this->assertEqualsCanonicalizing($before, array_column($urls(), 'url'));
        $this->assertSame(['ফসল তোলা ও লাভ', 'আমার মাঠ'], array_slice(array_column($urls(), 'label'), 0, 2));
        $this->get(route('site.type', 'farm'))->assertOk()->assertSee('কিছু একটা')->assertDontSee('যন্ত্র ভাড়া');
    }

    public function test_an_admin_makes_a_type_and_it_works_from_the_site_to_the_books(): void
    {
        $this->make();
        $this->get(route('site.type', 'nursery'))->assertOk()->assertSee('গাছের নার্সারি')->assertSee('চারা');
        $this->withSession(['locale' => 'en'])->get(route('site.type', 'nursery'))->assertOk()->assertSee('Plant nursery')->assertSee('Books, parties, dues and reports')->assertDontSee('business_types.');
        $this->withSession(['locale' => 'bn']);

        $owner = $this->person();
        $this->start('nursery')->assertSessionHasNoErrors()->assertRedirect(route('panel.home'));
        $business = Business::query()->where('owner_id', $owner->getKey())->firstOrFail();

        $this->assertSame('shop', ChartTemplates::templateFor('nursery'));
        $this->assertEqualsCanonicalizing(['M02', 'M10', 'M13', 'M23', 'M09', 'M12'], $this->on($business));
        $this->freshAccess();
        $this->get(route('panel.home'))->assertOk()->assertSee('গাছের নার্সারি')->assertSee('পণ্য ও স্টক')->assertDontSee('জব কার্ড');
        $this->get(route('panel.business.show'))->assertOk()->assertSee('গাছের নার্সারি');

        $this->signInAdmin();
        $this->get(route('admin.businesses.index', ['type' => 'nursery']))->assertOk()->assertSee('নমুনা ব্যবসা')->assertSee('গাছের নার্সারি');
        $this->get(route('admin.businesses.show', $business))->assertOk()->assertSee('গাছের নার্সারি');
        $this->get(route('admin.business_types.show', 'nursery'))->assertOk()->assertSee('অ্যাডমিনের বানানো ধরন');
        $this->get(route('admin.business_types.index', ['q' => 'nursery']))->assertOk()->assertSee('গাছের নার্সারি');

        // The books were made from the group: it stays; the rest may change. A seeder run leaves it alone.
        $this->put(route('admin.business_types.update', 'nursery'), $this->form($this->type('nursery'), ['group' => 'service']))->assertSessionHasErrors('group');
        $this->put(route('admin.business_types.update', 'nursery'), $this->form($this->type('nursery'), ['name_bn' => 'নার্সারি', 'status' => 'closed']))->assertSessionHasNoErrors();
        $this->seed(BusinessTypeSeeder::class);
        $this->flush();
        $this->assertSame('নার্সারি', $this->type('nursery')->name_bn);
        $this->assertCount(47, BusinessTypeCatalog::keys());
    }

    public function test_what_a_made_type_may_not_be(): void
    {
        $this->signInAdmin();
        $ok = ['key' => 'nursery', 'name_bn' => 'নার্সারি', 'name_en' => 'Nursery', 'menus' => 'চারা | Seedlings', 'modules' => ['M09' => 'signup']];
        $post = fn (array $changes) => $this->post(route('admin.business_types.store'), $this->form(null, array_replace_recursive($ok, $changes)));

        $this->get(route('admin.business_types.create'))->assertOk()->assertSee('নিজের আলাদা কোনো পাতা নেই')->assertDontSee('name="modules[M42]"', false)->assertDontSee('value="personal"', false);
        $post(['key' => 'farm'])->assertSessionHasErrors(['key' => __('business_types.key_taken')]);
        $post(['key' => 'create'])->assertSessionHasErrors('key');
        $post(['key' => 'Tree Nursery'])->assertSessionHasErrors(['key' => __('business_types.key_form')]);
        $post(['group' => 'personal'])->assertSessionHasErrors('group');
        $post(['modules' => ['M09' => 'own']])->assertSessionHasErrors('modules.M09');
        $post(['modules' => ['M42' => 'optional']])->assertSessionHasErrors('modules.M42');
        $post(['modules' => ['M09' => 'none']])->assertSessionHasErrors(['modules' => __('business_types.needs_default')]);
        $post(['modules' => ['M14' => 'signup']])->assertSessionHasNoErrors();
        $this->assertSame(['own' => [], 'signup' => ['M09', 'M12', 'M14'], 'optional' => []], $this->type('nursery')->moduleCodes());
        $post([])->assertSessionHasErrors('key');

        $this->signInAdmin(['support']);
        $this->get(route('admin.business_types.create'))->assertForbidden();
        $post(['key' => 'other'])->assertForbidden();
    }

    public function test_a_type_from_the_address_that_is_not_open_is_not_carried_through_sign_up(): void
    {
        $this->change('salon', ['status' => 'coming']);
        auth('admin')->logout();
        $this->get(route('register', ['type' => 'salon']))->assertOk()->assertDontSee('সেলুন / বিউটি পার্লার');
        $this->get(route('register', ['type' => 'laundry']))->assertOk()->assertSee('লন্ড্রি / ড্রাই ক্লিনিং');
        $this->get(route('register').'?type[]=salon')->assertOk();
    }

    public function test_a_change_of_group_on_the_site_does_not_touch_the_books(): void
    {
        $before = ChartTemplates::templateFor('retail');
        $this->change('retail', ['group' => 'farm']);
        $this->assertSame($before, ChartTemplates::templateFor('retail'));
        $this->assertContains('M12', CustomFields::modulesOn($this->signInOwner('retail')['business']));
    }
}
