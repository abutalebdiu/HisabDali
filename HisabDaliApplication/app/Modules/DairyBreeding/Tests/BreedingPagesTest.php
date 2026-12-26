<?php

namespace App\Modules\DairyBreeding\Tests;

use App\Modules\DairyBreeding\Models\DairyBreeding;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M58.03 The pages of breeding: forms, digits, rights, another farm, English. Added by hand (batch 35). */
class BreedingPagesTest extends TestCase
{
    use RefreshDatabase;
    use TradeSetup;

    protected function farmType(): string
    {
        return 'dairy';
    }

    public function test_the_list_and_every_step_by_its_form(): void
    {
        $this->get(route('panel.dairy_breeding.index'))->assertOk()->assertSee('এখনো কোনো গাভী বা বকনা নেই');
        $cow = $this->milker('লালী', '2026-01-01');
        $this->milker('সাদা', '2026-12-10');
        $this->get(route('panel.dairy_breeding.index'))->assertOk()->assertSee('বাচ্চার পর বীজ দেওয়া হয়নি (১টি)')->assertSee('অন্য গাভী (১টি)');
        $this->get(route('panel.dairy_breeding.show', $cow))->assertOk()->assertSee('বীজ দিলাম')->assertSee('University of Missouri')->assertDontSee('ফিরিয়ে নিন');
        $this->get(route('panel.dairy_breeding.create', [$cow, 'check']))->assertRedirect(route('panel.dairy_breeding.show', $cow));

        $this->send($cow, 'serve', ['on' => '২০২৬-০২-০১', 'way' => ''])->assertSessionHasErrors('way');
        $this->send($cow, 'serve', ['on' => '2026-02-01', 'way' => 'ai', 'cost' => '৫০০', 'pay' => 'due'])->assertSessionHasErrors('party_id');
        $vet = $this->party('করিম এআই কর্মী');
        $this->send($cow, 'serve', ['on' => '২০২৬-০২-০১', 'way' => 'ai', 'semen' => 'ফ্রিজিয়ান', 'by_whom' => 'করিম', 'cost' => '৫০০', 'pay' => 'due', 'party_id' => $vet->id])->assertSessionHasNoErrors();
        $this->assertSame([50000, -50000], [$this->balance('5982', (string) $cow->asset_id), $this->balance('2010')]);
        $this->get(route('panel.dairy_breeding.create', [$cow, 'check']))->assertOk()->assertSee('10');
        $this->send($cow, 'check', ['on' => '2026-03-15'])->assertSessionHasErrors('yes');
        $this->send($cow, 'check', ['on' => '2026-03-15', 'yes' => '1', 'expected_on' => ''])->assertSessionHasNoErrors();
        $this->assertSame('2026-11-10', Breeding::latest($cow)->expected_on->toDateString());
        $this->send($cow, 'days', ['expected_on' => '2026-12-28', 'dry_on' => '2026-12-25'])->assertSessionHasNoErrors();
        $this->get(route('panel.dairy_breeding.index'))->assertOk()->assertSee('এখন যা দেখতে হবে')->assertSee('আর ৬ দিন')->assertSee('গাভিন (১টি)');
        $this->send($cow, 'calve', ['on' => '2026-12-21', 'calves' => [['name' => 'x']]])->assertSessionHasErrors('calves');
        $this->send($cow, 'calve', ['on' => '2026-12-21', 'calves' => [['how' => 'female', 'name' => 'ময়না'], ['how' => 'dead']]])->assertSessionHasNoErrors();
        $this->get(route('panel.dairy_breeding.show', $cow))->assertOk()->assertSee('ময়না')->assertSee('মৃত বাচ্চা: ১টি')->assertSee('৳৫০০.০০')->assertSee('ফিরিয়ে নিন');
        $birth = Breeding::latest($cow)->birth;
        $this->post(route('panel.livestock.records.cancel', $birth), ['reason' => 'ভুল লেখা'])->assertSessionHasErrors('reason');
        $this->post(route('panel.dairy_breeding.undo', $cow), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.dairy_breeding.undo', $cow), ['reason' => 'ভুল গাভী ছিল'])->assertSessionHasNoErrors();
        $this->assertSame([DairyBreeding::PREGNANT, 0], [Breeding::latest($cow)->result, LivestockUnit::query()->where('mother_unit_id', $cow->id)->whereHas('asset', fn ($q) => $q->where('status', 'active'))->count()]);

        // Only her own fields; a bull has no such page of steps.
        $bull = $this->cow(['name' => 'রাজা', 'sex' => 'male']);
        $this->get(route('panel.dairy_breeding.show', $bull))->assertOk()->assertSee('শুধু গাভী ও বকনার জন্য');
        $this->assertStringNotContainsString('btn-link', view('dairy_breeding::partials.cow', ['cow' => $bull])->render());
        $this->assertStringContainsString(route('panel.dairy_breeding.show', $cow), view('dairy_breeding::partials.cow', ['cow' => $cow])->render());
    }

    public function test_rights_and_another_farm(): void
    {
        $cow = $this->milker('লালী', '2026-01-01');
        $this->send($cow, 'heat', ['on' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->signInStaff($this->business, 'viewer');
        \App\Models\Membership::withoutGlobalScope('business')->where('user_id', auth()->id())->first()->role->syncPermissions(['agri.livestock.unit.view']);
        $this->freshAccess();
        $this->get(route('panel.dairy_breeding.index'))->assertOk();
        $this->get(route('panel.dairy_breeding.show', $cow))->assertOk()->assertDontSee('বীজ দিলাম')->assertDontSee('ফিরিয়ে নিন');
        $this->get(route('panel.dairy_breeding.create', [$cow, 'serve']))->assertForbidden();
        $this->post(route('panel.dairy_breeding.undo', $cow), ['reason' => 'চেষ্টা করি'])->assertForbidden();
        $this->owner('dairy');
        $this->livestockOn(\App\Support\Access\CurrentBusiness::get() ?? \App\Models\Business::query()->latest('created_at')->first());
        $this->freshAccess();
        $this->get(route('panel.dairy_breeding.show', $cow))->assertNotFound();
        $this->send($cow, 'serve', ['on' => '2026-12-21', 'way' => 'ai'])->assertNotFound();
        $this->assertSame(1, DairyBreeding::query()->withoutGlobalScope('business')->count());
    }

    public function test_every_page_in_english_and_the_same_words_in_both(): void
    {
        $keys = fn (string $l, string $m, string $f) => array_keys(Arr::dot(require app_path("Modules/{$m}/lang/{$l}/{$f}.php")));

        foreach ([['DairyBreeding', 'dairy_breeding'], ['FeedDealers', 'feed_dealers'], ['SetOffs', 'set_offs']] as [$m, $f]) {
            $this->assertSame($keys('bn', $m, $f), $keys('en', $m, $f));
            $this->assertStringNotContainsString('—', implode(' ', Arr::flatten([__($f, [], 'bn'), __($f, [], 'en')])));
        }

        $party = Party::query()->create(['name' => 'x', 'mobile' => '+8801712345678']);
        $cows = array_map(fn (string $n) => $this->milker($n, '2026-01-01'), ['A', 'B', 'C', 'D']);
        $by = (string) $this->user->id;
        $k = fn (array $more) => $more + ['form_key' => (string) Str::uuid()];
        Breeding::serve($cows[1], $k(['on' => '2026-12-04', 'way' => 'ai']), $by);
        Breeding::known($cows[2], $k(['on' => '2026-12-04', 'expected_on' => '2026-12-27']), $by);
        Breeding::calve($cows[3], $k(['on' => '2026-12-04', 'calves' => [['alive' => true, 'sex' => 'male'], ['alive' => false]]]), $by);
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        $urls = [route('panel.dairy_breeding.index')];

        foreach ($cows as $cow) {
            $urls[] = route('panel.dairy_breeding.show', $cow);

            foreach (\App\Modules\DairyBreeding\Controllers\DairyBreedingController::steps(Breeding::latest($cow), $cow) as $step) {
                $urls[] = route('panel.dairy_breeding.create', [$cow, $step]);
            }
        }

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->assertDontSee('1712345678')->getContent();
            $this->assertDoesNotMatchRegularExpression('/dairy_breeding\.[a-z_]+/', preg_replace('#(route|href|action|src|name)="[^"]*"#', '', $html), $url);
        }

        $this->assertTrue($party->exists && Cows::all($this->business)->count() === 5);
    }

    public function test_the_demo_and_the_copy_of_the_own_data(): void
    {
        $dry = $this->milker('ধলী', '2026-01-01');
        Cows::dry($dry, '2026-12-10', (string) $this->user->id);
        $this->milker('লালী', '2026-08-01');
        $this->milker('কালী', '2026-10-01');
        $this->cow(['name' => 'রানী', 'got_on' => '2026-01-01']);
        \App\Modules\DairyBreeding\Database\Seeders\DairyBreedingDemo::fill($this->business, (string) $this->user->id);
        \App\Modules\DairyBreeding\Database\Seeders\DairyBreedingDemo::fill($this->business, (string) $this->user->id);
        $states = collect(Breeding::states($this->business))->pluck('state')->sort()->values()->all();
        $this->assertSame(['dry', 'open', 'pregnant', 'served'], $states);
        $this->get(route('panel.dairy_breeding.index'))->assertOk()->assertSee('গরম হয় কি না দেখুন')->assertSee('গাভিন, দুধ বন্ধ');
        $sets = collect(\App\Modules\DataExports\Support\ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertTrue($sets->has('dairy_breedings') && $sets->has('feed_dealers'));
        $this->assertContains('steps', $sets['dairy_breedings']['drop']);
    }

    private function milker(string $name, string $since): LivestockUnit
    {
        return Cows::add($this->business, ['form_key' => (string) Str::uuid(), 'name' => $name, 'sex' => 'female', 'got' => 'had', 'got_on' => '2026-01-01', 'stage' => 'milking', 'in_milk_since' => $since, 'calvings_before' => 1], null, (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    private function send(LivestockUnit $cow, string $step, array $data): TestResponse
    {
        return $this->post(route('panel.dairy_breeding.store', [$cow, $step]), $data + ['form_key' => (string) Str::uuid()]);
    }
}
