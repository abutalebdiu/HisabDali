<?php

namespace App\Modules\Documents\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Document;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M34.01 Documents and photos: upload to the private disk under the
 * business folder, list on the owner's page, view and download through
 * the checked route, archive and restore with audit, refusals.
 * Written by hand, not run yet (no vendor/ in the build box).
 */
class DocumentTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    private Asset $pump;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        config([
            'hisabdali.documents.disk' => 'local',
            'hisabdali.documents.max_kb' => 10240,
            'hisabdali.documents.mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
            'hisabdali.documents.max_files' => 10,
            'hisabdali.documents.max_photos' => 5,
            'hisabdali.documents.restore_days' => 30,
            'hisabdali.documents.quota_bytes' => 1073741824,
            'hisabdali.documents.quota_warn_percent' => 80,
        ]);
        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        $this->seed(AssetTypeSeeder::class);
        $this->owner = $this->signInOwner('farm');
        $this->partsOn($this->owner['business'], 'M34');

        $this->pump = AssetRegister::create('machine', ['name' => 'সেচ পাম্প', 'ownership' => 'own'], ['machine_kind' => 'pump'], $this->owner['business']);
    }

    private function upload(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.documents.store'), array_replace([
            'owner' => 'asset:'.$this->pump->getKey(),
            'kind' => 'other',
            'title' => 'পাম্প কেনার রসিদ',
            'files' => [UploadedFile::fake()->create('receipt.pdf', 120, 'application/pdf')],
        ], $changes));
    }

    private function only(): Document
    {
        return Document::withoutGlobalScope('business')->firstOrFail();
    }

    public function test_upload_a_paper_to_the_private_disk_under_the_business_folder(): void
    {
        $this->upload()->assertSessionHasNoErrors()->assertRedirect();

        $document = $this->only();
        $this->assertSame('asset', $document->documentable_type);
        $this->assertSame((string) $this->pump->getKey(), (string) $document->documentable_id);
        $this->assertStringStartsWith('businesses/'.$this->owner['business']->getKey().'/documents/', $document->file_path);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertSame('receipt.pdf', $document->original_name);
        $this->assertNotEmpty($document->sha256);

        // Listed on the owner's page through the shared partial.
        $this->get(route('panel.assets.show', $this->pump))->assertOk()->assertSee('পাম্প কেনার রসিদ');
        $this->get(route('panel.documents.index'))->assertOk()->assertSee('পাম্প কেনার রসিদ');
    }

    public function test_the_file_opens_inline_and_downloads_with_safe_headers(): void
    {
        $this->upload();
        $document = $this->only();

        $inline = $this->get(route('panel.documents.file', $document))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', (string) $inline->headers->get('Content-Disposition'));
        $download = $this->get(route('panel.documents.file', [$document, 'download' => 1]))->assertOk();
        $this->assertStringStartsWith('attachment', (string) $download->headers->get('Content-Disposition'));
    }

    public function test_wrong_type_and_too_large_files_are_refused(): void
    {
        $this->upload(['files' => [UploadedFile::fake()->create('tool.exe', 10, 'application/octet-stream')]])
            ->assertSessionHasErrors('files.0');
        $this->upload(['files' => [UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')]])
            ->assertSessionHasErrors('files.0');
        $this->upload(['files' => []])->assertSessionHasErrors('files');

        $this->assertSame(0, Document::withoutGlobalScope('business')->count());
    }

    public function test_the_same_file_twice_on_the_same_record_is_refused(): void
    {
        $file = UploadedFile::fake()->createWithContent('receipt.pdf', '%PDF-1.4 same bytes');
        $this->upload(['files' => [$file]])->assertSessionHasNoErrors();
        $this->upload(['files' => [UploadedFile::fake()->createWithContent('copy.pdf', '%PDF-1.4 same bytes')]])
            ->assertSessionHasErrors();

        $this->assertSame(1, Document::withoutGlobalScope('business')->count());
    }

    public function test_delete_archives_with_audit_and_restore_brings_it_back(): void
    {
        $this->upload();
        $document = $this->only();

        $this->delete(route('panel.documents.destroy', $document))->assertRedirect();
        $this->assertSame(Document::ARCHIVED, $document->refresh()->status);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertTrue(AuditLog::query()->where('event', 'like', 'core.document.document.%')->exists());

        $this->post(route('panel.documents.restore', $document))->assertRedirect(route('panel.documents.show', $document));
        $this->assertSame(Document::ACTIVE, $document->refresh()->status);
    }

    public function test_papers_of_another_business_are_not_found(): void
    {
        $this->upload();
        $document = $this->only();

        $this->partsOn($this->signInOwner('farm')['business'], 'M34');
        $this->get(route('panel.documents.show', $document))->assertNotFound();
        $this->get(route('panel.documents.file', $document))->assertNotFound();
        $this->upload()->assertSessionHasErrors('owner');
    }

    public function test_a_viewer_cannot_upload_or_delete(): void
    {
        $this->upload();
        $document = $this->only();

        $this->signInStaff($this->owner['business'], 'viewer');
        $this->upload()->assertForbidden();
        $this->delete(route('panel.documents.destroy', $document))->assertForbidden();
    }

    public function test_no_new_papers_on_an_archived_record(): void
    {
        AssetRegister::changeStatus($this->pump, Asset::ARCHIVED, null);

        $this->upload()->assertSessionHasErrors('owner');
    }
}
