<?php

namespace App\Modules\Licences\Tests;

use App\Models\Document;
use App\Modules\BrickSeasons\Tests\KilnSetup;
use App\Modules\Documents\Models\DocumentType;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\Licences\Support\LicenceList;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M72.05 The papers of a brick kiln over Documents: licence of the জেলা প্রশাসক, clearance, trade and fire licence. The clock stands at 16 January 2027. Added by hand (batch 43). */
class KilnLicencesTest extends TestCase
{
    use KilnSetup, RefreshDatabase;

    private function paper(string $kind, ?string $until, string $number = 'DC-7'): Document
    {
        Storage::fake((string) config('hisabdali.documents.disk'));

        return DocumentStore::store(UploadedFile::fake()->image($kind.$number.'.jpg', 40, 40), $this->business, ['kind' => $kind, 'number' => $number, 'expires_on' => $until], $this->business);
    }

    /** @return array<string, array<string, mixed>> */
    private function rows(): array
    {
        return array_column(LicenceList::rows($this->business), null, 'kind');
    }

    public function test_a_kiln_sees_its_four_papers_and_what_the_law_says(): void
    {
        $this->actingAs($this->user);
        $this->assertSame(['kiln'], LicenceList::parts($this->business));
        $this->assertSame(['kiln_license', 'environment_clearance', 'trade_license', 'fire_license'], array_keys($this->rows()));
        $page = $this->get(route('panel.licences.index'))->assertOk()->assertSee('ইটভাটার লাইসেন্স (জেলা প্রশাসক)')->assertSee('অন্তত ৩০ দিন আগে')->assertSee('ছাড়পত্রে যে তারিখ লেখা আছে সেটাই লিখুন')->assertSee('গেজেট নয়')->assertSee('আইনজীবী বা অফিসে')->assertSee(route('panel.brick_goods.index'))->assertSee('kind=kiln_license', false);
        $this->assertStringNotContainsString('২৬ ডিসেম্বর', (string) $page->getContent(), 'the sources of a kiln were looked up on another day');
        $this->english(route('panel.licences.index'));

        // Three years from the day it was given (section 9(5)); a clearance proposes no length.
        $this->assertSame(36, DocumentType::query()->where('key', 'kiln_license')->sole()->validity_months);
        $this->assertNull(DocumentType::query()->where('key', 'environment_clearance')->sole()->validity_months);
        $this->get(route('panel.documents.create', ['owner' => 'business:'.$this->business->id, 'kind' => 'kiln_license', 'back' => route('panel.licences.index', [], false)]))->assertOk()->assertSee('value="kiln_license" selected', false);
    }

    public function test_the_last_day_to_ask_for_renewal_and_the_reminder_before_it(): void
    {
        $this->actingAs($this->user);
        $this->paper('kiln_license', '2027-05-31');
        $row = $this->rows()['kiln_license'];
        $this->assertSame(['ok', '2027-05-01', null], [$row['state'], $row['renew_by'], $row['renew_from']]);
        $this->get(route('panel.licences.index'))->assertOk()->assertSee('নবায়নের আবেদন')->assertSee('DC-7');
        $this->paper('environment_clearance', '2027-03-17', 'EC-1');
        $this->assertNull($this->rows()['environment_clearance']['renew_by'], 'no source says a day for it');

        // 60 days before the end, well before the 30 of the act: the common reminder of papers.
        $this->clockAt('2027-04-01 10:00');
        ExpiryReminders::run('2027-04-01');
        $this->assertStringContainsString('ইটভাটার লাইসেন্স', (string) Notification::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('channel', 'in_app')->get()->toJson(JSON_UNESCAPED_UNICODE));

        // Too late for 30 days before: no day is told that has gone by.
        $this->clockAt('2027-05-15 10:00');
        $this->assertNull($this->rows()['kiln_license']['renew_by']);
    }

    public function test_the_card_and_what_a_kiln_does_not_need(): void
    {
        $this->actingAs($this->user);
        $this->get(route('panel.home'))->assertOk()->assertSee('ইটভাটার লাইসেন্স (জেলা প্রশাসক)');
        $this->put(route('panel.licences.need', 'fire_license'), ['needed' => '0'])->assertRedirect(route('panel.licences.index'));
        $this->business->refresh();
        $this->assertSame('not_needed', $this->rows()['fire_license']['state']);
        $this->put(route('panel.licences.need', 'drug_license'), ['needed' => '0'])->assertNotFound();

        // Undone and done again, the type an admin made stays.
        $path = base_path('app/Modules/Licences/Database/Migrations/2027_01_17_121200_add_the_licence_of_a_brick_kiln.php');
        $migration = require $path;
        $this->paper('kiln_license', null);
        $migration->down();
        $this->assertTrue(DB::table('document_types')->where('key', 'kiln_license')->exists(), 'a paper has it');
        DB::table('document_types')->where('key', 'kiln_license')->update(['validity_months' => 12]);
        $migration->up();
        $this->assertSame(12, (int) DB::table('document_types')->where('key', 'kiln_license')->value('validity_months'));
    }
}
