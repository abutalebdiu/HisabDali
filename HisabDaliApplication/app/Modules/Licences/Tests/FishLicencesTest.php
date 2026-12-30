<?php

namespace App\Modules\Licences\Tests;

use App\Models\Document;
use App\Modules\Documents\Models\DocumentType;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Hatchery\Tests\HatchSetup;
use App\Modules\Licences\Support\LicenceList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M85.05 The registrations of a fish farm and of its hatchery over Documents. The clock stands at 22 December 2026. Added by hand (batch 47). */
class FishLicencesTest extends TestCase
{
    use HatchSetup, PageWalk, RefreshDatabase;

    /** @return array<string, array<string, mixed>> */
    private function rows(): array
    {
        return array_column(LicenceList::rows($this->business->refresh()), null, 'kind');
    }

    public function test_the_papers_of_a_hatchery_come_with_a_hatchery_only(): void
    {
        $this->assertSame(['fish_farm'], LicenceList::parts($this->business));
        $this->assertSame(['fish_farm_registration'], array_keys($this->rows()));
        $this->get(route('panel.licences.index'))->assertOk()->assertSee('ধারা ১৫(২)')->assertSee('যাচাই করে নিন')->assertDontSee('মৎস্য হ্যাচারি আইন');

        // His own tick, and back again.
        $this->put(route('panel.hatchery.have'), ['on' => '1'])->assertRedirect(route('panel.hatchery.index'));
        $this->assertSame(['fish_hatchery_registration', 'fish_farm_registration'], array_keys($this->rows()));
        $page = $this->get(route('panel.licences.index'))->assertOk()->assertSee('মৎস্য হ্যাচারি আইন, ২০১০')->assertSee('অন্তত ৩০ দিন আগে')->assertSee('জেলা মৎস্য কর্মকর্তা')->assertSee('kind=fish_hatchery_registration', false)->assertSee(route('panel.hatchery.rounds.index'));
        $this->assertStringNotContainsString('২৬ ডিসেম্বর', (string) $page->getContent(), 'the sources of fish were looked up on another day');
        $this->put(route('panel.hatchery.have'), ['on' => '0']);
        $this->assertSame(['fish_farm_registration'], array_keys($this->rows()));

        // Something written of a hatchery is enough.
        $this->get(route('panel.hatchery.index'))->assertOk()->assertSee('লেখা হলো: হ্যাচারি নেই');
        $this->round();
        $this->assertTrue(HatchSettings::has($this->business->refresh()));
        $this->assertSame([], $this->walkPages([route('panel.licences.index')], '#^/panel/licences#', 'en', [$this->business->name], 1)['faults']);
    }

    public function test_the_hatchery_has_to_ask_for_renewal_thirty_days_before(): void
    {
        $this->brood();
        Storage::fake((string) config('hisabdali.documents.disk'));
        $paper = fn (string $kind, ?string $until): Document => DocumentStore::store(UploadedFile::fake()->image($kind.'.jpg', 40, 40), $this->business, ['kind' => $kind, 'number' => 'H-7', 'expires_on' => $until], $this->business);
        $paper('fish_hatchery_registration', '2027-06-30');
        $paper('fish_farm_registration', '2027-06-30');
        $this->assertSame(['ok', '2027-05-31'], [$this->rows()['fish_hatchery_registration']['state'], $this->rows()['fish_hatchery_registration']['renew_by']]);
        $this->assertNull($this->rows()['fish_farm_registration']['renew_by'], 'no source says a day for it');
        $this->assertSame([12, null], [DocumentType::query()->where('key', 'fish_hatchery_registration')->sole()->validity_months, DocumentType::query()->where('key', 'fish_farm_registration')->sole()->validity_months]);
        $this->get(route('panel.documents.create', ['owner' => 'business:'.$this->business->id, 'kind' => 'fish_hatchery_registration', 'back' => route('panel.licences.index', [], false)]))->assertOk()->assertSee('value="fish_hatchery_registration" selected', false);

        // The migration undone and done again: a type with papers stays.
        $migration = require base_path('app/Modules/Licences/Database/Migrations/2027_01_21_148500_add_the_registrations_of_a_fish_farm.php');
        $migration->down();
        $migration->up();
        $this->assertSame(2, DB::table('document_types')->whereIn('key', ['fish_hatchery_registration', 'fish_farm_registration'])->count());
        $this->assertSame(404, $this->put(route('panel.licences.need', 'drug_license'), ['needed' => '0'])->status());
    }
}
