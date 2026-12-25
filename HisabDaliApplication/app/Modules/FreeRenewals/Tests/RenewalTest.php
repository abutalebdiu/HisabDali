<?php

namespace App\Modules\FreeRenewals\Tests;

use App\Models\BusinessModule;
use App\Models\Document;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Tests\FreeSetup;
use App\Modules\FreeRenewals\Models\FreeRenewal;
use App\Modules\FreeRenewals\Models\FreeRenewalStep;
use App\Modules\FreeRenewals\Support\RenewalNews;
use App\Modules\FreeRenewals\Support\Renewals;
use App\Modules\FreeRenewals\Support\RenewalSettings;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.05 Domains and hosting of clients: one last day, one reminder, renewing with cost and draft, history. Added by hand (batch 29). */
class RenewalTest extends TestCase
{
    use FreeSetup;
    use RefreshDatabase;

    private FreeRenewal $domain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFreelance();
        $this->domain = $this->renewal('bright-pixel.example', ['project_id' => (string) $this->website->getKey(), 'price_minor' => 25_00, 'price_currency' => 'USD', 'provider' => 'Namecheap']);
    }

    /** @param array<string, mixed> $more */
    private function renewal(string $name, array $more = []): FreeRenewal
    {
        return Renewals::add($this->agency, $more + ['party_id' => (string) $this->bright->getKey(), 'kind' => 'domain', 'name' => $name, 'payer' => 'us', 'ends_on' => '2027-01-22', 'months' => 12, 'form_key' => (string) Str::uuid()], $this->freeUserId);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function renewed(array $more = []): array
    {
        return $more + ['until' => '2028-01-22', 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()];
    }

    /** @param Closure(): mixed $do */
    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (FreeException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return;
        }

        $this->fail('not refused: '.$reason);
    }

    public function test_a_domain_is_written_renewed_with_its_cost_and_a_draft_and_taken_back(): void
    {
        $this->post(route('panel.free_renewals.store'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->shapla->getKey(), 'kind' => 'hosting', 'name' => 'shapla.example', 'payer' => 'us', 'ends_on' => '2027-02-28', 'months' => '৬', 'price' => '১,৫০০', 'price_currency' => 'BDT', 'cost' => '12.50', 'cost_currency' => 'USD', 'auto_renew' => 1])->assertSessionHasNoErrors();
        $hosting = FreeRenewal::query()->where('name', 'shapla.example')->sole();
        $this->assertSame([6, 1500_00, 12_50, true, '2027-08-28'], [$hosting->months, $hosting->price_minor, $hosting->cost_minor, $hosting->auto_renew, Renewals::next($hosting)]);

        $this->get(route('panel.free_renewals.show', $this->domain))->assertOk()->assertSee('value="2028-01-22"', false)->assertSee('আর ৩০ দিন')->assertSee('Your Domain bright-pixel.example ends on 22-01-2027.');
        $form = $this->renewed(['cost' => '১,২২০.৫০', 'account_id' => $this->freeBank, 'draft' => 1]);
        $this->post(route('panel.free_renewals.renew', $this->domain), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.free_renewals.renew', $this->domain), $form)->assertSessionHasNoErrors();
        $step = FreeRenewalStep::query()->sole();
        $this->assertSame('2028-01-22', $this->domain->refresh()->ends_on->toDateString());
        $this->assertSame(1220_50, $this->freeBalance('5977', $this->website));
        $this->assertSame(-1220_50, $this->freeAccountBalance($this->freeBank));
        $invoice = FreeInvoice::query()->sole();
        $this->assertSame([$invoice->getKey(), 'draft', 25_00, 'USD', (string) $this->website->getKey()], [$step->invoice_id, $invoice->state, $invoice->total_minor, $invoice->currency, (string) $invoice->project_id]);
        $this->get(route('panel.free_renewals.show', $this->domain))->assertOk()->assertSee('১,২২০.৫০');

        $second = Renewals::renew($this->domain, ['until' => '2029-01-22', 'day' => '2026-12-23', 'key' => (string) Str::uuid()], null, false, $this->freeUserId);
        $this->refused('not_last', fn () => Renewals::undo($step, 'wrong one', $this->freeUserId));
        Renewals::undo($second, 'pressed twice', $this->freeUserId);
        $this->post(route('panel.free_renewals.undo', $step), ['reason' => 'ভুল ডোমেইন'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-22', $this->domain->refresh()->ends_on->toDateString());
        $this->assertSame([0, 0], [$this->freeBalance('5977'), $this->freeAccountBalance($this->freeBank)]);
        $this->refused('not_last', fn () => Renewals::undo($step->refresh(), 'once more', $this->freeUserId));
    }

    public function test_an_expense_taken_back_elsewhere_and_refusals(): void
    {
        $step = Renewals::renew($this->domain, ['until' => '2028-01-22', 'day' => '2026-12-23', 'key' => (string) Str::uuid()], ['paisa' => 500_00, 'account_id' => $this->freeCash], false, $this->freeUserId);
        Vouchers::reverse($step->voucher, 'written twice', $this->freeUserId);
        $this->assertFalse($step->refresh()->load('voucher')->costStands());
        $this->get(route('panel.free_renewals.show', $this->domain))->assertOk();
        Renewals::undo($step, 'all wrong', $this->freeUserId);

        $this->post(route('panel.free_renewals.renew', $this->domain), $this->renewed(['until' => '2027-01-22']))->assertSessionHasErrors('until');
        $theirs = $this->renewal('client-pays.example', ['payer' => 'client']);
        $this->post(route('panel.free_renewals.renew', $theirs), $this->renewed(['cost' => '100', 'account_id' => $this->freeCash]))->assertSessionHasErrors('cost');
        $this->post(route('panel.free_renewals.renew', $theirs), $this->renewed(['draft' => 1]))->assertSessionHasErrors('draft');
        $this->refused('project', fn () => $this->renewal('x.example', ['party_id' => (string) $this->shapla->getKey(), 'project_id' => (string) $this->website->getKey()]));
        $this->post(route('panel.free_renewals.end', $theirs), ['end' => 1, 'reason' => 'ক্লায়েন্ট চলে গেছেন'])->assertSessionHasNoErrors();
        $this->refused('ended', fn () => Renewals::renew($theirs, ['until' => '2028-01-22', 'day' => '2026-12-23', 'key' => (string) Str::uuid()], null, false, $this->freeUserId));
        $this->get(route('panel.free_renewals.index', ['view' => 'ended']))->assertOk()->assertSee('client-pays.example')->assertDontSee('bright-pixel.example');
    }

    public function test_never_a_password_or_a_key(): void
    {
        $form = fn (array $more) => $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->bright->getKey(), 'kind' => 'hosting', 'name' => 'x.example', 'payer' => 'us', 'ends_on' => '2027-02-28', 'months' => 12];
        foreach (['password: Abc123', 'পাসওয়ার্ড - ১২৩৪', 'EPP code: ZX-9', 'API key = 44aa'] as $secret) {
            $this->post(route('panel.free_renewals.store'), $form(['notes' => $secret]))->assertSessionHasErrors('notes');
        }
        $this->post(route('panel.free_renewals.store'), $form(['notes' => 'The client keeps the password']))->assertSessionHasNoErrors();
        $html = (string) $this->get(route('panel.free_renewals.create'))->assertOk()->assertSee(__('free_renewals.form.no_secret'))->getContent();
        $this->assertDoesNotMatchRegularExpression('/type="password"|name="(password|code|key|secret|username)"/', $html);
    }

    public function test_one_reminder_for_each_step_also_when_a_day_was_missed(): void
    {
        $this->renewal('far.example', ['ends_on' => '2027-06-01']);
        $this->renewal('long-over.example', ['ends_on' => '2026-10-01']);
        $told = fn () => Notification::query()->where('type', 'freelance.renewal')->where('channel', Notification::IN_APP)->where('user_id', $this->freeUserId)->count();
        $this->assertSame(1, RenewalNews::run());
        $this->assertSame(1, $told());
        $note = Notification::query()->where('type', 'freelance.renewal')->where('channel', Notification::IN_APP)->where('user_id', $this->freeUserId)->sole();
        $this->assertStringContainsString('bright-pixel.example', (string) $note->getRawOriginal('body').json_encode($note->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('far.example', json_encode($note->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('Bright Pixel', json_encode($note->getAttributes(), JSON_UNESCAPED_UNICODE));

        $this->freeClock('2026-12-24 08:35');
        $this->assertSame(0, RenewalNews::run());
        // The 15th was missed: told on the 18th.
        $this->freeClock('2027-01-18 08:35');
        $this->assertSame(1, RenewalNews::run());
        $this->freeClock('2027-01-19 08:35');
        $this->assertSame(0, RenewalNews::run());
        $this->freeClock('2027-01-21 08:35');
        $this->assertSame(1, RenewalNews::run());
        $this->freeClock('2027-01-25 08:35');
        $this->assertSame(1, RenewalNews::run());
        $this->freeClock('2027-01-26 08:35');
        $this->assertSame(0, RenewalNews::run());

        // Renewed: the new last day begins anew; switched off: nothing.
        Renewals::renew($this->domain, ['until' => '2027-02-10', 'day' => '2027-01-26', 'key' => (string) Str::uuid()], null, false, $this->freeUserId);
        $this->freeClock('2027-01-27 08:35');
        $this->freeSet(['renewal_notice' => false]);
        $this->assertSame(0, RenewalNews::run());
        $this->post(route('panel.free_renewals.settings'), ['renewal_notice' => 1, 'days' => '১৫, ৩'])->assertSessionHasNoErrors();
        $this->assertSame([15, 3], RenewalSettings::days($this->agency->refresh()));
        $this->assertSame(1, RenewalNews::run());
        $this->post(route('panel.free_renewals.settings'), ['days' => 'ten'])->assertSessionHasErrors('days');
    }

    public function test_a_bill_is_a_paper_of_the_client_without_a_last_day(): void
    {
        Storage::fake((string) config('hisabdali.documents.disk'));
        $this->freeModule('M34');
        $this->freshAccess();
        $this->get(route('panel.free_renewals.show', $this->domain))->assertOk()->assertSee('name="paper"', false);
        $file = UploadedFile::fake()->image('bill.jpg');
        $this->post(route('panel.free_renewals.renew', $this->domain), $this->renewed(['paper' => $file]))->assertSessionHasNoErrors();
        $paper = Document::query()->sole();
        $this->assertSame(['party', (string) $this->bright->getKey(), null], [$paper->documentable_type, (string) $paper->documentable_id, $paper->expires_on]);
        $this->get(route('panel.free_renewals.show', $this->domain))->assertOk()->assertDontSee(__('free_renewals.twice'));
        // A paper with a last day of its own under this name would remind too: said on the page.
        $paper->forceFill(['title' => 'Bright-Pixel.example papers', 'expires_on' => '2028-01-22'])->save();
        $this->get(route('panel.free_renewals.show', $this->domain))->assertOk()->assertSee(__('free_renewals.twice'));

        $this->freeModule('M34', false);
        $this->freshAccess();
        $this->get(route('panel.free_renewals.show', $this->domain))->assertOk()->assertDontSee('name="paper"', false);
        $this->post(route('panel.free_renewals.renew', $this->domain), $this->renewed(['until' => '2029-01-22', 'paper' => UploadedFile::fake()->image('other.jpg', 20, 20)]))->assertSessionHasNoErrors();
        $this->assertSame(1, Document::query()->count());
    }

    public function test_who_may_what_and_another_business(): void
    {
        $step = Renewals::renew($this->domain, ['until' => '2028-01-22', 'day' => '2026-12-23', 'key' => (string) Str::uuid()], ['paisa' => 987_00, 'account_id' => $this->freeCash], false, $this->freeUserId);
        $html = view('free_renewals::partials.client', ['party' => $this->bright])->render().view('free_renewals::partials.project', ['project' => $this->website])->render();
        $this->assertSame(2, substr_count($html, '>bright-pixel.example<'));

        // The sign belongs to it: the bare digits can stand in anybody's mobile number.
        $this->get(route('panel.free_renewals.show', $this->domain))->assertOk()->assertSee('৳৯৮৭');
        $this->asFreeStaff();
        $this->get(route('panel.free_renewals.index', ['view' => 'all']))->assertOk()->assertSee('bright-pixel.example');
        $this->get(route('panel.free_renewals.show', $this->domain))->assertOk()->assertDontSee('৳৯৮৭')->assertDontSee('$25')->assertDontSee('$২৫');
        $this->get(route('panel.free_renewals.create'))->assertForbidden();
        $this->post(route('panel.free_renewals.renew', $this->domain), $this->renewed())->assertForbidden();
        // With "own projects only" what belongs to another project is not there.
        $this->asFreeOwner();
        $this->freeSet(['own_projects' => true]);
        $this->asFreeStaff();
        $this->get(route('panel.free_renewals.show', $this->domain))->assertNotFound();
        $this->get(route('panel.free_renewals.index', ['view' => 'all']))->assertOk()->assertDontSee('bright-pixel.example');

        ['business' => $other] = $this->signInOwner('freelancer');
        BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M47'], ['enabled' => true]);
        $this->get(route('panel.free_renewals.index'))->assertOk()->assertDontSee('bright-pixel.example');
        $this->get(route('panel.free_renewals.show', $this->domain))->assertNotFound();
        $this->post(route('panel.free_renewals.undo', $step), ['reason' => 'not mine at all'])->assertNotFound();
        $this->post(route('panel.free_renewals.store'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->bright->getKey(), 'kind' => 'domain', 'name' => 'x.example', 'payer' => 'us', 'ends_on' => '2027-02-28', 'months' => 12])->assertSessionHasErrors('party_id');
    }

    public function test_the_demo_rows_come_once_and_stand_on_the_pages_of_project_and_client(): void
    {
        $this->domain->delete();

        foreach ([1, 2] as $time) {
            \App\Modules\FreeRenewals\Database\Seeders\FreeRenewalDemo::fill($this->agency);
            \App\Modules\FreeTeam\Database\Seeders\FreeTeamDemo::fill($this->agency);
        }

        $this->assertSame(2, FreeRenewal::query()->count());
        $this->assertSame(2, \App\Modules\FreeTeam\Models\FreeTeamPerson::query()->count());
        $this->assertSame(-5000_00, $this->freeAccountBalance($this->freeCash));
        $renewal = FreeRenewal::query()->with('party')->first();
        $this->get(route('panel.free_projects.show', $renewal->project_id))->assertOk()->assertSee('sample-shop.example')->assertSee('নমুনা: পাতার ডিজাইন');
        $this->get(route('panel.free_clients.show', $renewal->party_id))->assertOk()->assertSee('sample-shop.example');
    }

    public function test_every_page_in_english(): void
    {
        Renewals::renew($this->domain, ['until' => '2028-01-22', 'day' => '2026-12-23', 'key' => (string) Str::uuid()], ['paisa' => 987_00, 'account_id' => $this->freeCash], true, $this->freeUserId);
        $this->withSession(['locale' => 'en']);

        foreach ([route('panel.free_renewals.index'), route('panel.free_renewals.index', ['view' => 'all', 'q' => 'bright']), route('panel.free_renewals.create', ['project' => $this->website->getKey()]), route('panel.free_renewals.show', $this->domain), route('panel.free_renewals.edit', $this->domain)] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('<html lang="en"', $html);
            $this->assertDoesNotMatchRegularExpression('/\bfree_renewals\.[a-z_]+/', preg_replace('/(?:href|action|src)="[^"]*"/', '', $html), $url);
        }

        foreach (['bn', 'en'] as $lang) {
            $keys[$lang] = array_keys(\Illuminate\Support\Arr::dot(require app_path('Modules/FreeRenewals/lang/'.$lang.'/free_renewals.php')));
        }

        $this->assertSame($keys['bn'], $keys['en']);
    }
}
