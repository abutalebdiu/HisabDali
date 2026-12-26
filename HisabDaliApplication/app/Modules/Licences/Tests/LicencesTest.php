<?php

namespace App\Modules\Licences\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Document;
use App\Models\User;
use App\Modules\Documents\Models\DocumentType;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\FeedGoods\Tests\ShopSetup;
use App\Modules\Licences\Support\LicenceList;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M60.05, M61.05 The usual papers over Documents. The clock stands at 22 December 2026. Added by hand (batch 37). */
class LicencesTest extends TestCase
{
    use RefreshDatabase;
    use ShopSetup;

    private function paper(string $kind, ?string $until, string $number = 'DL-77', ?Business $business = null): Document
    {
        Storage::fake((string) config('hisabdali.documents.disk'));
        $business ??= $this->business;

        return DocumentStore::store(UploadedFile::fake()->image($kind.$number.'.jpg', 40, 40), $business, ['kind' => $kind, 'number' => $number, 'expires_on' => $until], $business);
    }

    private function states(?Business $b = null): array
    {
        return array_column(LicenceList::rows($b ?? $this->business), 'state', 'kind');
    }

    public function test_a_feed_shop_sees_its_three_papers_with_number_day_and_picture(): void
    {
        $this->assertSame(['drug_license' => 'missing', 'feed_license' => 'missing', 'trade_license' => 'missing'], $this->states());
        $this->clean($this->get(route('panel.licences.index')))->assertSee('ড্রাগ লাইসেন্স')->assertSee('kind=feed_license', false)->assertSee('পশুখাদ্য বিধিমালা ২০১৩')->assertSee('আইনজীবী বা অফিসে')->assertDontSee('ভাঙছেন');
        $drug = $this->paper('drug_license', '2027-04-30');
        $this->paper('feed_license', '2026-12-01', 'FL-1');
        $this->paper('trade_license', null, 'TL-9');
        $this->assertSame(['drug_license' => 'ok', 'feed_license' => 'ended', 'trade_license' => 'no_date'], $this->states());
        // Renewal can be asked for from 90 days before the end.
        $this->assertSame('2027-01-30', LicenceList::rows($this->business)[0]['renew_from']);
        $this->clean($this->get(route('panel.licences.index')))->assertSee('DL-77')->assertSee(route('panel.documents.renew', $drug), false)->assertSee(route('panel.documents.file', $drug), false)->assertSee('নবায়ন চাওয়া যায়');
        $this->english(route('panel.licences.index'));

        // A renewed paper takes the place of the old one; somebody else's paper is not the shop's.
        $new = $this->paper('feed_license', '2027-11-30', 'FL-2');
        $this->assertSame((string) $new->id, (string) LicenceList::rows($this->business)[1]['paper']->id);
        $party = $this->company()->party;
        DocumentStore::store(UploadedFile::fake()->image('x.jpg', 41, 41), $party, ['kind' => 'trade_license', 'number' => 'P-1', 'expires_on' => '2028-01-01'], $this->business);
        $this->assertSame('no_date', $this->states()['trade_license']);
    }

    public function test_the_common_page_opens_with_the_type_chosen_and_comes_back(): void
    {
        Storage::fake((string) config('hisabdali.documents.disk'));
        $back = route('panel.licences.index', [], false);
        $this->get(route('panel.documents.create', ['owner' => 'business:'.$this->business->id, 'kind' => 'feed_license', 'back' => $back]))->assertOk()->assertSee('value="feed_license" selected', false);
        $this->post(route('panel.documents.store'), ['owner' => 'business:'.$this->business->id, 'kind' => 'feed_license', 'number' => 'FL-5', 'expires_on' => '2027-12-20', 'files' => [UploadedFile::fake()->image('a.jpg', 50, 50)], 'back' => $back])->assertSessionHasNoErrors()->assertRedirect($back);
        $this->assertSame('ok', $this->states()['feed_license']);
    }

    public function test_what_is_not_needed_goes_away_and_comes_back(): void
    {
        $this->put(route('panel.licences.need', 'drug_license'), ['needed' => '0'])->assertRedirect(route('panel.licences.index'));
        $this->business->refresh();
        $this->assertSame('not_needed', $this->states()['drug_license']);
        $this->assertSame(['feed_license', 'trade_license'], array_column(LicenceList::open($this->business), 'kind'));
        $this->clean($this->get(route('panel.licences.index')))->assertSee('যেগুলো লাগে না বলেছেন');
        $this->put(route('panel.licences.need', 'drug_license'), ['needed' => '1']);
        $this->assertSame('missing', $this->states($this->business->refresh())['drug_license']);
        $this->put(route('panel.licences.need', 'passport'), ['needed' => '0'])->assertNotFound();
        $this->only(['core.document.document.view', 'core.business.profile.view']);
        $this->get(route('panel.licences.index'))->assertOk()->assertDontSee('আমার লাগে না');
        $this->put(route('panel.licences.need', 'drug_license'), ['needed' => '0'])->assertForbidden();
        $this->only(['core.business.profile.view']);
        $this->get(route('panel.licences.index'))->assertForbidden();
    }

    public function test_a_mill_and_a_cold_storage_have_papers_of_their_own(): void
    {
        [$owner, $mill] = $this->owner('ricemill');
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $mill->id, 'module' => 'M61'], ['enabled' => true]);
        $this->asMember($owner, $mill);
        $this->assertCount(6, LicenceList::kinds($mill));
        $this->get(route('panel.licences.index'))->assertOk()->assertSee('কৃষি বিপণন লাইসেন্স')->assertSee('অন্তত ১০ জন')->assertSee('গুদাম বা হিমাগার')->assertSee('ফুডগ্রেইন লাইসেন্স');
        $mill->forceFill(['settings' => ['rice_mill' => ['does' => ['storage']]] + (array) $mill->settings])->save();
        $this->freshAccess();
        $this->assertSame(['agri_market_license', 'trade_license', 'fire_license', 'environment_clearance'], LicenceList::kinds($mill));
        $this->get(route('panel.licences.index'))->assertOk()->assertDontSee('ফুডগ্রেইন লাইসেন্স')->assertDontSee('অন্তত ১০ জন');
        // A shop that sells neither feed nor rice has no such page.
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $mill->id)->where('module', 'M61')->update(['enabled' => false]);
        $this->freshAccess();
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $this->get(route('panel.licences.index'))->assertRedirect(route('panel.home'));
    }

    public function test_the_types_know_their_months_and_the_common_reminder_comes(): void
    {
        DocumentTypes::flush();
        $this->assertSame([24, 12, null], array_map(fn (string $k) => DocumentTypes::find($k)->validity_months, ['drug_license', 'feed_license', 'agri_market_license']));
        $this->paper('feed_license', '2027-02-20', 'FL-SECRET');
        Auth::setUser($this->user);
        ExpiryReminders::run('2026-12-22');
        $note = Notification::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('channel', 'in_app')->sole();
        $this->assertStringContainsString('ফিড', $note->title.$note->body);

        // The migration goes back with a paper in place, and leaves what an admin changed.
        $migration = require app_path('Modules/Licences/Database/Migrations/2027_01_11_101100_add_papers_of_shop_mill_and_storage.php');
        $migration->down();
        $this->assertSame([1, 0, null], [DocumentType::query()->where('key', 'feed_license')->count(), DocumentType::query()->where('key', 'boiler_certificate')->count(), DB::table('document_types')->where('key', 'drug_license')->value('validity_months')]);
        DB::table('document_types')->where('key', 'drug_license')->update(['updated_at' => now()->addDay()]);
        $migration->up();
        $this->assertNull(DB::table('document_types')->where('key', 'drug_license')->value('validity_months'));
        $this->assertSame(1, DocumentType::query()->where('key', 'boiler_certificate')->count());
    }

    public function test_the_dashboard_says_a_word_when_one_is_not_there(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertSee('লাইসেন্স ও কাগজ')->assertSee('রাখা হয়নি');
        foreach (['drug_license', 'feed_license', 'trade_license'] as $i => $kind) {
            $this->paper($kind, '2027-10-01', 'N-'.$i);
        }
        $this->assertSame([], LicenceList::open($this->business));
    }
}
