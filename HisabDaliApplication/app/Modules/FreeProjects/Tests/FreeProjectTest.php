<?php

namespace App\Modules\FreeProjects\Tests;

use App\Models\Operation;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeProjects\Support\Milestones;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeProjects\Support\ToBill;
use App\Modules\Parties\Models\Party;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.01 Projects, prices, milestones and months of a freelancer. Added by hand (batch 29). */
class FreeProjectTest extends TestCase
{
    use FreeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFreelance();
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (FreeException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_money_of_another_currency_is_whole_numbers(): void
    {
        $this->assertSame(12150_00, Fx::paisa(100_00, '121.5'));
        $this->assertSame(122, Fx::paisa(1, '121.5'));
        $this->assertSame(-122, Fx::paisa(-1, '121.5'));
        $this->assertSame(121, Fx::paisa(1, '121.4999'));
        $this->assertSame(1000_00, Fx::paisa(1000_00, '1'));
        $this->assertSame('121.5', Fx::rate(12150_00, 100_00));
        $this->assertSame('121.6667', Fx::rate(36500, 300));
        $this->assertSame('120', Fx::rate(120_00, 1_00));
        app()->setLocale('en');
        $this->assertSame('$1,000', Fx::show(1000_00, 'USD'));
        $this->assertSame('−€12.05', Fx::show(-12_05, 'EUR'));
        $this->assertSame('$1,234.50 USD', Fx::showFull(1234_50, 'USD'));
        app()->setLocale('bn');
        $this->assertSame('$১,০০০.৫০', Fx::show(1000_50, 'USD'));
        $this->assertSame('$1,000.50', Fx::show(1000_50, 'USD', 'en'));
        $this->assertSame('bn', app()->getLocale());
        $this->assertStringContainsString('২৫,০০০', Fx::show(25000_00, 'BDT'));

        foreach (['', 'abc', '-1', '1.23456', '1e5'] as $bad) {
            try {
                Fx::paisa(100, $bad);
                $this->fail('Took the rate '.$bad);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_project_is_an_operation_with_its_id_number_and_state(): void
    {
        $this->assertSame($this->website->operation_id, $this->website->id);
        $this->assertStringStartsWith('FP-', $this->website->number());
        $this->assertSame('active', $this->website->state);
        $this->assertSame('active', $this->website->operation->fresh()->status);
        $this->assertSame('Shop website · Bright Pixel LLC', $this->website->label());
        $this->assertSame('Upwork', $this->website->sourceLabel());
        $this->assertFalse($this->website->isLate());
        $this->freeClock('2027-02-01 09:00');
        $this->assertTrue($this->website->isLate());
        $this->assertSame(-1, $this->website->daysLeft());
    }

    public function test_the_same_form_twice_makes_one_project_and_one_client(): void
    {
        $key = '0f0f0f0f-0000-4000-8000-000000000001';
        $data = ['name' => 'Logo', 'client_name' => 'Mira Studio', 'kind' => 'fixed', 'currency' => 'GBP', 'price_minor' => 80_00, 'starts_on' => '2026-12-20', 'form_key' => $key, 'country' => 'United Kingdom'];
        $one = Projects::create($this->agency, $data, $this->freeUserId);
        $two = Projects::create($this->agency, $data, $this->freeUserId);
        $this->assertSame((string) $one->id, (string) $two->id);
        $this->assertSame(1, Party::query()->where('name', 'Mira Studio')->count());
        $client = FreeClient::of($one->party);
        $this->assertSame(['GBP', 'United Kingdom', 'en'], [$client->currency, $client->country, $client->paperLang()]);
        $this->assertContains('customer', $one->party->roleKeys());

        // The same name again: asked about once.
        $again = ['name' => 'Flyer', 'form_key' => null] + $data;
        $this->refused('same_person', fn () => Projects::create($this->agency, $again, $this->freeUserId));
        $three = Projects::create($this->agency, ['same_person' => true] + $again, $this->freeUserId);
        $this->assertSame((string) $one->party_id, (string) $three->party_id);
    }

    public function test_steps_there_and_back_with_reasons(): void
    {
        $move = fn (string $to, array $data = []) => Projects::move($this->website, $to, $data, $this->freeUserId);
        $this->assertSame('paused', $move('paused')->state);
        $this->assertSame('active', $move('active')->state);
        $this->refused('day_late', fn () => $move('completed', ['on' => '2026-12-24']));
        $this->refused('day_early', fn () => $move('completed', ['on' => '2026-11-30']));
        $done = $move('completed', ['on' => '2026-12-22']);
        $this->assertSame('2026-12-22', $done->completed_on->toDateString());
        $this->assertTrue($done->isOpen());
        $this->refused('reason', fn () => $move('active'));
        $this->assertNull($move('active', ['reason' => 'আরও কাজ আছে'])->completed_on);
        $this->refused('reason', fn () => $move('cancelled'));
        $off = $move('cancelled', ['reason' => 'ক্লায়েন্ট আর চান না']);
        $this->assertFalse($off->isOpen());
        $this->refused('step', fn () => $move('active'));
        $this->refused('over', fn () => Projects::reprice($this->website, ['minor' => 5, 'reason' => 'abc'], $this->freeUserId));
        $this->assertSame('planned', $move('planned', ['reason' => 'আবার শুরু'])->state);
    }

    public function test_a_price_is_changed_with_a_reason_and_kept_in_a_list(): void
    {
        $this->refused('reason', fn () => Projects::reprice($this->website, ['minor' => 1200_00], $this->freeUserId));
        $this->refused('price', fn () => Projects::reprice($this->website, ['minor' => 0, 'reason' => 'abc'], $this->freeUserId));
        Projects::reprice($this->website, ['minor' => 1200_00, 'reason' => 'আরও দুই পাতা'], $this->freeUserId);
        Projects::reprice($this->support, ['minor' => 25_00, 'reason' => 'নতুন বছর'], $this->freeUserId);
        $this->assertSame(1200_00, $this->website->fresh()->price_minor);
        $this->assertSame(25_00, $this->support->fresh()->hour_minor);
        $change = $this->website->priceChanges()->sole();
        $this->assertSame([1000_00, 1200_00, 'price', 'আরও দুই পাতা'], [$change->old_minor, $change->new_minor, $change->what, $change->reason]);

        // The ordinary form does not change an agreed price, and the currency stays once a milestone has a price in it.
        $form = ['name' => 'Shop website', 'party_id' => (string) $this->bright->id, 'kind' => 'fixed', 'currency' => 'USD', 'price_minor' => 1_00, 'starts_on' => '2026-12-01'];
        $this->assertSame(1200_00, Projects::update($this->website, $form, $this->freeUserId)->price_minor);
        $this->refused('currency_fixed', fn () => Projects::update($this->website, ['currency' => 'EUR'] + $form, $this->freeUserId));
        $this->refused('days', fn () => Projects::update($this->website, ['ends_on' => '2026-11-01'] + $form, $this->freeUserId));
    }

    public function test_milestones_are_ready_when_done_and_fixed_when_on_an_invoice(): void
    {
        $this->assertSame([(string) $this->design->id], Milestones::unbilled($this->website)->map(fn ($m) => (string) $m->id)->all());
        $line = Milestones::lines(Milestones::unbilled($this->website))[0];
        $this->assertSame(['Design', '1', 400_00, 'milestone', [(string) $this->design->id]], array_values($line));
        $invoice = '0f0f0f0f-0000-4000-8000-000000000009';
        Milestones::billed([(string) $this->design->id], $invoice);
        Milestones::billed([(string) $this->design->id], $invoice);
        $this->assertCount(0, Milestones::unbilled($this->website));
        $this->refused('billed_already', fn () => Milestones::billed([(string) $this->design->id], '0f0f0f0f-0000-4000-8000-000000000008'));
        $this->refused('billed_already', fn () => Milestones::change($this->design, ['name' => 'X', 'price_minor' => 1]));
        $this->refused('billed_already', fn () => Milestones::done($this->design, false, null, $this->freeUserId));
        $this->refused('billed_already', fn () => Milestones::remove($this->design));
        Milestones::billed([(string) $this->design->id], null);
        $this->assertCount(1, Milestones::unbilled($this->website));
        $this->refused('day_late', fn () => Milestones::done($this->build, true, '2027-01-01', $this->freeUserId));
        Milestones::remove($this->build);
        $this->assertSame(1, $this->website->milestones()->count());
    }

    public function test_a_draft_holds_the_client_and_the_currency_of_its_project(): void
    {
        $draft = fn (array $line) => Invoices::draft($this->agency, ['party_id' => (string) $this->bright->id, 'project_id' => (string) $this->support->id, 'currency' => 'USD', 'lines' => [$line]], $this->freeUserId);
        $data = ['name' => 'Support', 'kind' => 'hourly', 'currency' => 'USD', 'starts_on' => '2026-12-01', 'party_id' => (string) $this->bright->id];
        $invoice = $draft(['words' => 'Help', 'price_minor' => 10_00]);
        $this->refused('client_fixed', fn () => Projects::update($this->support, ['party_id' => (string) $this->shapla->id] + $data, $this->freeUserId));
        $this->refused('currency_fixed', fn () => Projects::update($this->support, ['currency' => 'EUR'] + $data, $this->freeUserId));
        // Thrown away: it can change again.
        Invoices::drop($invoice);
        $this->assertSame('EUR', Projects::update($this->support, ['currency' => 'EUR'] + $data, $this->freeUserId)->currency);
    }

    public function test_hours_and_renewals_come_on_top_of_one_whole_price(): void
    {
        $hours = $this->freeHours($this->schoolSite, 60);
        $draft = fn (array $line) => Invoices::draft($this->agency, ['party_id' => (string) $this->shapla->id, 'project_id' => (string) $this->schoolSite->id, 'currency' => 'BDT', 'lines' => [$line]], $this->freeUserId);
        $draft(['words' => 'Extra', 'price_minor' => 1500_00, 'source' => 'time', 'source_ids' => [(string) $hours->id]]);
        $draft(['words' => 'Domain', 'price_minor' => 2000_00, 'source' => 'renewal', 'source_ids' => [(string) Str::uuid()]]);
        $this->assertSame(25000_00, ToBill::rest($this->schoolSite));
        // A part of the price counts; the rest is still offered when the work is handed over.
        $draft(['words' => 'First half', 'price_minor' => 24000_00]);
        $this->assertSame(1000_00, ToBill::rest($this->schoolSite));
        Projects::move($this->schoolSite, FreeProject::COMPLETED, ['on' => '2026-12-22'], $this->freeUserId);
        $this->assertTrue(ToBill::scope(Projects::seen($this->agency), $this->agency, '2026-12-23')->whereKey($this->schoolSite->id)->exists());
    }

    public function test_a_monthly_project_gives_one_row_for_a_month(): void
    {
        $this->freeClock('2027-02-10 10:00');
        $care = $this->freeProject('Site care', $this->bright, ['kind' => FreeProject::MONTHLY, 'price_minor' => 300_00, 'starts_on' => '2026-12-15']);
        $this->assertSame(['2026-12-01', '2027-01-01', '2027-02-01'], Milestones::monthsToBill($care));
        $made = Milestones::addMonths($care, ['2026-12-01', '2027-01-01', '2028-01-01'], $this->freeUserId);
        $this->assertSame(['Site care: December 2026', 'Site care: January 2027'], $made->pluck('name')->all());
        $this->assertCount(0, Milestones::addMonths($care, ['2026-12-01'], $this->freeUserId));
        $this->assertCount(2, Milestones::unbilled($care));
        $this->assertSame(['2027-02-01'], Milestones::monthsToBill($care));
        Projects::move($care, 'completed', ['on' => '2027-01-31'], $this->freeUserId);
        $this->assertSame([], Milestones::monthsToBill($care->fresh()));
    }

    public function test_with_the_setting_a_member_sees_only_the_own_projects(): void
    {
        $this->asFreeStaff();
        $this->assertCount(3, Projects::options($this->agency));
        $this->freeSet(['own_projects' => true, 'nonsense' => 1]);
        $this->assertArrayNotHasKey('nonsense', FreeSettings::of($this->agency));
        $this->assertSame([(string) $this->support->id => 'Support · Bright Pixel LLC'], Projects::options($this->agency));
        $this->assertSame([(string) $this->support->id], array_keys(Operation::options(null)));
        $this->assertTrue(Projects::mayUse($this->support));
        $this->assertFalse(Projects::mayUse($this->website));
        $this->asNewFreeStaff('manager');
        $this->assertCount(3, Projects::options($this->agency));
        $this->assertCount(3, Operation::options(null));
        $this->asFreeOwner();
        $this->assertTrue(Projects::mayUse($this->website));

        // Another business sees nothing of it.
        ['business' => $other] = $this->signInOwner('freelancer');
        $this->assertFalse(Projects::mayUse($this->website));
        $this->assertSame([], Projects::options($other));
        $this->assertNull(FreeProject::query()->find($this->website->id));
    }

    public function test_cancelled_is_offered_only_when_it_stood_there(): void
    {
        Projects::move($this->schoolSite, 'cancelled', ['reason' => 'বাজেট নেই'], $this->freeUserId);
        $this->assertArrayNotHasKey((string) $this->schoolSite->id, Projects::options($this->agency));
        $this->assertArrayHasKey((string) $this->schoolSite->id, Projects::options($this->agency, (string) $this->schoolSite->id));
    }
}
