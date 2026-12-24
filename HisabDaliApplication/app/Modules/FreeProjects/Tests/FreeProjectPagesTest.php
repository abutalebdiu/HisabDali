<?php

namespace App\Modules\FreeProjects\Tests;

use App\Models\User;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeProjects\Database\Seeders\FreelancerDemoSeeder;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\Clients;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Milestones;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTime\Models\FreeTime;
use App\Modules\FreeTime\Support\Time;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.01 The pages of clients and projects, and the draft made of what stands on no invoice. Added by hand (batch 29). */
class FreeProjectPagesTest extends TestCase
{
    use FreeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFreelance();
    }

    /** @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'name' => 'মোবাইল অ্যাপ', 'client_name' => 'North Wind Ltd', 'country' => 'Canada', 'email' => 'hello@northwind.example', 'kind' => 'fixed', 'currency' => 'CAD', 'price' => '১,৫০০.৫০', 'source' => 'other', 'source_words' => 'LinkedIn', 'starts_on' => '2026-12-20', 'ends_on' => '2027-02-01', 'started' => '1', 'cap' => '৪০', 'members' => [(string) $this->freeMember->id]];
    }

    public function test_a_project_with_a_new_client_abroad_is_written_from_the_form(): void
    {
        $this->get(route('panel.free_projects.create'))->assertOk()->assertSee('কখনো পাসওয়ার্ড');
        $form = $this->form();
        $this->post(route('panel.free_projects.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.free_projects.store'), $form)->assertSessionHasNoErrors();
        $project = FreeProject::query()->where('name', 'মোবাইল অ্যাপ')->sole();
        $this->assertSame([1500_50, 'CAD', 2400, 'LinkedIn', 'active'], [$project->price_minor, $project->currency, $project->cap_minutes, $project->sourceLabel(), $project->state]);
        $this->assertSame([$this->freeMember->name], $project->people->map(fn ($p) => $p->name())->all());
        $client = FreeClient::of($project->party);
        $this->assertSame(['Canada', 'CAD', 'hello@northwind.example'], [$client->country, $client->currency, $client->email]);
        $this->get(route('panel.free_projects.show', $project))->assertOk()->assertSee('C$১,৫০০.৫০')->assertSee('৪০ ঘণ্টার মধ্যে');

        // By the hour: the price is that of an hour.
        $this->post(route('panel.free_projects.store'), $this->form(['name' => 'Fixes', 'client_name' => '', 'party_id' => (string) $this->bright->id, 'kind' => 'hourly', 'currency' => 'USD', 'price' => '15', 'source' => 'fiverr']))->assertSessionHasNoErrors();
        $fixes = FreeProject::query()->where('name', 'Fixes')->sole();
        $this->assertSame([null, 15_00, null], [$fixes->price_minor, $fixes->hour_minor, $fixes->source_words]);

        $bad = fn (array $more, string $box) => $this->from(route('panel.free_projects.create'))->post(route('panel.free_projects.store'), $this->form($more))->assertSessionHasErrors($box);
        $bad(['currency' => 'XYZ'], 'currency');
        $bad(['client_name' => ''], 'client_name');
        $bad(['ends_on' => '2026-12-01'], 'ends_on');
        $bad(['price' => '-5'], 'price');
        $bad(['client_name' => 'bright pixel llc'], 'same_person');
        $bad(['starts_on' => '2026-12-30', 'client_name' => 'Somebody Else'], 'starts_on');
        $bad(['members' => [(string) Str::uuid()], 'client_name' => 'Somebody Else'], 'members');
    }

    public function test_the_lists_the_search_and_the_steps(): void
    {
        $this->get(route('panel.free_projects.index'))->assertOk()->assertSee('Shop website')->assertSee('$২০ / ঘণ্টা')->assertSee('স্কুলের ওয়েবসাইট');
        $this->get(route('panel.free_projects.index', ['show' => 'late']))->assertOk()->assertDontSee('Shop website');
        // Ready for an invoice: the finished milestone, then hours, then a handed over work.
        $names = fn () => preg_match_all('/font-semibold text-emerald-800">([^<]+)</', $this->get(route('panel.free_projects.index', ['show' => 'bill']))->assertOk()->getContent(), $m) ? $m[1] : [];
        $this->assertSame(['Shop website'], $names());
        $this->freeHours($this->support, 30);
        $this->post(route('panel.free_projects.move', $this->schoolSite), ['to' => 'completed', 'on' => '2026-12-22'])->assertSessionHasNoErrors();
        $care = $this->freeProject('Site care', $this->bright, ['kind' => 'monthly', 'price_minor' => 300_00, 'starts_on' => '2026-11-15']);
        $this->assertEqualsCanonicalizing(['Shop website', 'Support', 'স্কুলের ওয়েবসাইট', 'Site care'], $names());
        Milestones::addMonths($care, ['2026-11-01'], $this->freeUserId)->each(fn ($m) => Milestones::billed([(string) $m->id], (string) Str::uuid()));
        $this->assertNotContains('Site care', $names());
        $this->get(route('panel.free_projects.index', ['q' => 'pixel']))->assertOk()->assertSee('Support')->assertDontSee('স্কুলের ওয়েবসাইট');
        $this->get(route('panel.free_projects.index', ['q' => strtr($this->support->number(), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']))]))->assertOk()->assertSee('Support')->assertDontSee('Shop website');

        $this->from(route('panel.free_projects.show', $this->website))->post(route('panel.free_projects.move', $this->website), ['to' => 'cancelled'])->assertSessionHasErrors('reason');
        $this->post(route('panel.free_projects.move', $this->website), ['to' => 'cancelled', 'reason' => 'ক্লায়েন্ট থামিয়েছেন'])->assertSessionHasNoErrors();
        $this->get(route('panel.free_projects.edit', $this->website))->assertRedirect(route('panel.free_projects.show', $this->website));
        $this->get(route('panel.free_projects.show', $this->website))->assertOk()->assertSee('আবার খুলুন');
    }

    public function test_milestones_and_the_price_from_the_page(): void
    {
        $show = route('panel.free_projects.show', $this->website);
        $this->get($show)->assertOk()->assertSee('Design')->assertSee('$৪০০');
        $this->post(route('panel.free_projects.milestones.store', $this->website), ['ms_name' => 'Training', 'ms_price' => '৫০.২৫', 'ms_due' => '2027-02-10', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $row = $this->website->milestones()->where('name', 'Training')->sole();
        $this->assertSame(50_25, $row->price_minor);
        $this->get($show)->assertOk()->assertSee('সব ভাগ মিলে $১,০৫০.২৫, অথচ দাম $১,০০০');
        $this->post(route('panel.free_projects.milestones.done', [$this->website, $row]), ['done' => 1])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-23', $row->refresh()->done_on->toDateString());
        $this->put(route('panel.free_projects.milestones.update', [$this->website, $row]), ['ms_name' => 'Training', 'ms_price' => '60'])->assertSessionHasNoErrors();
        $this->delete(route('panel.free_projects.milestones.destroy', [$this->website, $row]))->assertSessionHasNoErrors();
        $this->delete(route('panel.free_projects.milestones.destroy', [$this->support, $this->design]))->assertNotFound();
        $this->from($show)->post(route('panel.free_projects.price', $this->website), ['new_price' => '1200'])->assertSessionHasErrors('reason');
        $this->post(route('panel.free_projects.price', $this->website), ['new_price' => '১২০০', 'price_reason' => 'বাড়তি পাতা'])->assertSessionHasNoErrors();
        $this->get($show)->assertOk()->assertSee('$১,০০০ থেকে $১,২০০')->assertSee('বাড়তি পাতা');
        $changes = DB::table('audit_logs')->where('event', 'service.freelance.project.price_changed')->count();
        $this->assertSame(1, $changes);
    }

    public function test_one_press_makes_a_draft_of_what_is_not_invoiced(): void
    {
        $this->freeHours($this->support, 90, '2026-12-20', more: ['words' => 'fix']);
        $this->freeHours($this->support, 60, '2026-12-22', more: ['words' => 'help']);
        $page = route('panel.free_projects.bill', $this->website);
        $this->get($page)->assertOk()->assertSee('Design')->assertDontSee('Build');
        $key = (string) Str::uuid();
        $data = ['form_key' => $key, 'milestones' => [(string) $this->design->id]];
        $this->post(route('panel.free_projects.bill.store', $this->website), $data)->assertSessionHasNoErrors();
        $this->post(route('panel.free_projects.bill.store', $this->website), $data)->assertSessionHasNoErrors();
        $invoice = FreeInvoice::query()->sole();
        $this->assertSame([400_00, 'USD', 'draft', (string) $this->website->id], [$invoice->total_minor, $invoice->currency, $invoice->state, (string) $invoice->project_id]);
        $this->assertSame((string) $invoice->id, (string) $this->design->refresh()->invoice_id);
        $this->get($page)->assertOk()->assertSee('ইনভয়েস করার মতো কিছু বাকি নেই');
        $this->from($page)->post(route('panel.free_projects.bill.store', $this->website), ['form_key' => (string) Str::uuid(), 'milestones' => [(string) $this->design->id]])->assertSessionHasErrors('bill');
        $this->from($page)->post(route('panel.free_projects.bill.store', $this->website), ['form_key' => (string) Str::uuid()])->assertSessionHasErrors('bill');

        // Hours until a day, a line for each day.
        $this->get(route('panel.free_projects.bill', [$this->support, 'until' => '2026-12-21']))->assertOk()->assertSee('১ ঘণ্টা ৩০ মিনিট');
        $this->post(route('panel.free_projects.bill.store', $this->support), ['form_key' => (string) Str::uuid(), 'time' => 1, 'until' => '2026-12-22', 'how' => 'day'])->assertSessionHasNoErrors();
        $hours = FreeInvoice::query()->where('project_id', $this->support->id)->sole();
        $this->assertSame([50_00, 2], [$hours->total_minor, $hours->lines()->count()]);
        $this->assertCount(0, Time::unbilled($this->support));

        // One whole price: what is left of it, once.
        $this->post(route('panel.free_projects.bill.store', $this->schoolSite), ['form_key' => (string) Str::uuid(), 'rest' => 1])->assertSessionHasNoErrors();
        $this->assertSame(25000_00, FreeInvoice::query()->where('project_id', $this->schoolSite->id)->sole()->total_minor);
        $this->get(route('panel.free_projects.bill', $this->schoolSite))->assertOk()->assertSee('ইনভয়েস করার মতো কিছু বাকি নেই');

        // By the month.
        $care = $this->freeProject('Site care', $this->bright, ['kind' => 'monthly', 'price_minor' => 300_00, 'starts_on' => '2026-11-15']);
        $this->get(route('panel.free_projects.bill', $care))->assertOk()->assertSee('নভেম্বর ২০২৬')->assertSee('ডিসেম্বর ২০২৬');
        $this->post(route('panel.free_projects.bill.store', $care), ['form_key' => (string) Str::uuid(), 'months' => ['2026-11-01']])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-01'], Milestones::monthsToBill($care));
        $this->assertSame('Site care: November 2026', FreeInvoice::query()->where('project_id', $care->id)->sole()->lines()->sole()->words);
    }

    public function test_the_page_of_a_client(): void
    {
        $this->get(route('panel.free_clients.index'))->assertOk()->assertSee('Bright Pixel LLC')->assertSee('United States')->assertSee('শাপলা স্কুল')->assertDontSee('01711445577')->assertDontSee('1711445577');
        $this->get(route('panel.free_clients.show', $this->bright))->assertOk()->assertSee('Shop website')->assertSee('1 Sample Street, Austin');
        $this->get(route('panel.free_clients.create'))->assertOk();
        $this->post(route('panel.free_clients.store'), ['client_name' => 'Lotus GmbH', 'currency' => 'EUR', 'country' => 'Germany', 'phone' => '+49 30 5550 100'])->assertSessionHasNoErrors();
        $lotus = Party::query()->where('name', 'Lotus GmbH')->sole();
        $this->assertSame('EUR', FreeClient::of($lotus)->currency);
        // A new project of this client proposes his currency.
        $this->get(route('panel.free_projects.create', ['client' => $lotus->id]))->assertOk()->assertSee('<option value="EUR" selected>', false);
        $this->get(route('panel.free_clients.edit', $lotus))->assertOk()->assertSee('+49 30 5550 100');
        $this->put(route('panel.free_clients.update', $lotus), ['client_name' => 'Lotus GmbH', 'currency' => 'EUR', 'client_mobile' => '০১৭১১৪৪৫৫৭৭'])->assertSessionHasErrors('client_mobile');
        $this->put(route('panel.free_clients.update', $lotus), ['client_name' => 'Lotus Studio', 'currency' => 'EUR', 'paper_lang' => 'bn', 'phone' => '', 'bill_address' => 'Beispielweg 1, Berlin'])->assertSessionHasNoErrors();
        $this->assertSame(['Lotus Studio', 'bn', null], [$lotus->refresh()->name, FreeClient::of($lotus)->paperLang(), FreeClient::of($lotus)->phone]);
        $this->assertStringNotContainsString('Beispielweg', (string) DB::table('audit_logs')->where('event', 'like', 'service.freelance.%')->get()->toJson());
        // A supplier is no client.
        $this->get(route('panel.free_clients.show', $this->freeParty('কাগজের দোকান', null, 'supplier')))->assertNotFound();
    }

    public function test_who_may_see_and_do_what(): void
    {
        $this->asFreeStaff();
        $this->get(route('panel.free_projects.index'))->assertOk()->assertSee('Shop website')->assertDontSee('$১,০০০')->assertDontSee('show=bill');
        $this->get(route('panel.free_projects.show', $this->website))->assertOk()->assertSee('Design')->assertDontSee('$৪০০')->assertDontSee('$১,০০০');
        $this->get(route('panel.free_clients.show', $this->bright))->assertOk()->assertDontSee('pay@bright-pixel.example')->assertDontSee('Sample Street');
        foreach (['panel.free_projects.create', 'panel.free_projects.settings', 'panel.free_clients.create'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->get(route('panel.free_projects.bill', $this->website))->assertForbidden();
        $this->post(route('panel.free_projects.move', $this->website), ['to' => 'paused'])->assertForbidden();
        $this->post(route('panel.free_projects.milestones.done', [$this->website, $this->build]), ['done' => 1])->assertForbidden();
        // Only the own projects.
        FreeSettings::save($this->agency, ['own_projects' => true]);
        $this->get(route('panel.free_projects.index'))->assertOk()->assertSee('Support')->assertDontSee('Shop website');
        $this->get(route('panel.free_projects.show', $this->website))->assertNotFound();
        $this->get(route('panel.free_clients.show', $this->bright))->assertOk()->assertDontSee('Shop website');

        ['business' => $other] = $this->signInOwner('freelancer');
        $this->get(route('panel.free_projects.show', $this->website))->assertNotFound();
        $this->put(route('panel.free_projects.update', $this->website), $this->form())->assertNotFound();
        $this->get(route('panel.free_clients.show', $this->bright))->assertNotFound();
        $this->get(route('panel.free_projects.index'))->assertOk()->assertSee('এখনো কোনো প্রকল্প লেখা হয়নি');
        $this->assertSame(0, Projects::seen($other)->count());
        // Without the module there is no page.
        $this->signInOwner('retail');
        $this->assertNotSame(200, $this->get(route('panel.free_projects.index'))->getStatusCode());
    }

    public function test_the_settings_and_a_change_of_a_project(): void
    {
        $this->get(route('panel.free_projects.settings'))->assertOk();
        $this->put(route('panel.free_projects.settings.save'), ['own_projects' => '1', 'round_minutes' => '15'])->assertSessionHasNoErrors();
        $this->assertSame([true, false, 15], array_values(array_intersect_key(FreeSettings::of($this->agency->refresh()), ['own_projects' => 1, 'approve_first' => 1, 'round_minutes' => 1])));
        $this->put(route('panel.free_projects.settings.save'), ['round_minutes' => '7'])->assertSessionHasErrors('round_minutes');
        $this->get(route('panel.free_projects.edit', $this->support))->assertOk()->assertSee('ঠিক হওয়া দাম');
        $this->put(route('panel.free_projects.update', $this->support), ['name' => 'Support 2027', 'party_id' => (string) $this->bright->id, 'kind' => 'hourly', 'currency' => 'USD', 'source' => 'upwork', 'starts_on' => '2026-12-01', 'ends_on' => '2027-12-31', 'notes' => 'প্রতি সোমবার কথা'])->assertSessionHasNoErrors();
        $this->support->refresh();
        $this->assertSame(['Support 2027', 20_00, 0], [$this->support->name, $this->support->hour_minor, $this->support->people()->count()]);
        $this->assertSame('Support 2027', $this->support->operation->title);
    }

    public function test_what_goes_when_the_account_of_the_owner_is_deleted(): void
    {
        $time = $this->freeHours($this->support, 60);
        Clients::forget($this->freeUserId);
        $client = FreeClient::of($this->bright);
        $this->assertSame([null, null, null, 'USD'], [$client->email, $client->phone, $client->bill_address, $client->currency]);
        $this->assertSame([null, '-', 60], [$time->refresh()->words, $time->person_name, $time->minutes]);
    }

    public function test_the_demo_agency_is_made_once(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(FreelancerDemoSeeder::class);
        $this->seed(FreelancerDemoSeeder::class);
        $business = FreelancerDemoSeeder::business();
        $this->assertSame(['active', 'active', 'active'], FreeProject::query()->withoutGlobalScopes()->where('business_id', $business->id)->pluck('state')->all());
        $this->assertSame(1200_00, FreelancerDemoSeeder::project($business, FreelancerDemoSeeder::SHOP)->price_minor);
        $this->assertSame(5, FreeTime::query()->withoutGlobalScopes()->where('business_id', $business->id)->count());
    }

    public function test_english_without_a_missing_word(): void
    {
        $this->freeHours($this->support, 60);
        $urls = [route('panel.free_projects.index'), route('panel.free_projects.create'), route('panel.free_projects.show', $this->website), route('panel.free_projects.show', $this->support), route('panel.free_projects.edit', $this->website), route('panel.free_projects.bill', $this->website), route('panel.free_projects.bill', $this->support),
            route('panel.free_projects.settings'), route('panel.free_clients.index'), route('panel.free_clients.create'), route('panel.free_clients.show', $this->bright), route('panel.free_clients.edit', $this->bright)];

        foreach ($urls as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(free_projects|free_time|ui)\.[a-z_]+/', preg_replace('/(href|action|src)="[^"]*"/', '', $html), $url);
        }

        $keys = fn (string $l) => array_keys(Arr::dot(require app_path("Modules/FreeProjects/lang/{$l}/free_projects.php")));
        $this->assertSame($keys('bn'), $keys('en'));
    }

    /** Batch 30: with "own projects only" a member meets no phone, e-mail or tax number of the clients of others. */
    public function test_with_the_setting_the_clients_of_others_are_not_shown(): void
    {
        // The member works on "Support" for Bright Pixel.
        $this->asFreeStaff();
        $this->get(route('panel.free_clients.index'))->assertOk()->assertSee('শাপলা স্কুল')->assertSee('Bright Pixel LLC');
        $this->asFreeOwner();
        $this->freeSet(['own_projects' => true]);
        $this->get(route('panel.free_clients.index'))->assertOk()->assertSee('শাপলা স্কুল');

        $this->asFreeStaff();
        $this->get(route('panel.free_clients.index'))->assertOk()->assertDontSee('শাপলা স্কুল')->assertSee('Bright Pixel LLC');
        $this->get(route('panel.free_clients.index', ['q' => 'শাপলা']))->assertOk()->assertDontSee('শাপলা স্কুল');
        $this->get(route('panel.free_clients.show', $this->shapla))->assertNotFound();
        $this->get(route('panel.free_clients.show', $this->bright))->assertOk();
        // Who may change projects sees all of them.
        $this->asNewFreeStaff('manager');
        $this->get(route('panel.free_clients.show', $this->shapla))->assertOk();
    }
}
