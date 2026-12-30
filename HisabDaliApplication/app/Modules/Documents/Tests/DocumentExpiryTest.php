<?php

namespace App\Modules\Documents\Tests;

use App\Models\Business;
use App\Models\Document;
use App\Modules\Documents\Models\DocumentReminder;
use App\Modules\Documents\Support\DocumentSettings;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Documents\Support\ExpiryList;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\Sellers\Tests\SellerTestSetup;
use App\Modules\Sms\Support\LogSmsGateway;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M34.02 and M34.04: one reminder per paper and step, renewing with history,
 * muting, SMS only when switched on and paid from the business's balance,
 * seller licences not reminded twice, the expiry page and its settings.
 * Added by hand (batch 11), not run yet (no vendor/ in the build box).
 */
class DocumentExpiryTest extends TestCase
{
    use RefreshDatabase;
    use SellerTestSetup;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        config([
            'hisabdali.documents.disk' => 'local',
            'hisabdali.sms_business.purposes' => ['statement', 'dues_reminder', 'receipt', 'manual', 'document_expiry'],
        ]);
        foreach (['document.expiring', 'document.expired'] as $type) {
            config(['hisabdali.notifications.types' => array_replace((array) config('hisabdali.notifications.types'), [
                $type => ['ntf' => null, 'group' => 'reminders', 'permission' => null, 'module' => 'core.notification', 'urgent' => false, 'push' => true, 'push_template' => null],
            ])]);
        }
        LogSmsGateway::$sent = [];
        $this->owner = $this->seller('retail');
        $this->business = $this->owner['business'];
        $this->partsOn($this->business, 'M34');
        DocumentTypes::flush();
    }

    private function day(int $days): string
    {
        return \Carbon\CarbonImmutable::parse(DocumentSettings::today())->addDays($days)->toDateString();
    }

    /** A trade licence of the business that ends in $days days (its catalog days: 60, 30, 7, 1). */
    private function paper(?int $days, array $meta = [], ?Document $pageOf = null): Document
    {
        return DocumentStore::store($this->pdf('paper-'.uniqid()), $this->business,
            array_replace(['kind' => 'trade_license', 'title' => 'ট্রেড লাইসেন্স', 'number' => 'T-'.uniqid(), 'expires_on' => $days === null ? null : $this->day($days)], $meta), $this->business, $pageOf);
    }

    private function choose(array $choices): void
    {
        $this->business->forceFill(['settings' => [...(array) $this->business->settings, DocumentSettings::KEY => $choices]])->save();
    }

    private function sent(): int
    {
        return DocumentReminder::query()->withoutGlobalScope('business')->count();
    }

    public function test_a_paper_is_reminded_once_per_step(): void
    {
        $paper = $this->paper(7);
        $this->paper(200);

        $this->assertSame(1, ExpiryReminders::run()['papers']);
        $this->assertSame(0, ExpiryReminders::run()['papers']);
        $this->assertDatabaseHas('document_reminders', ['document_id' => $paper->getKey(), 'step' => 7, 'told' => 1]);
        $this->assertDatabaseHas('notifications', ['type' => 'document.expiring', 'user_id' => $this->owner['user']->getKey()]);

        // Three days on: still step 7. On the last day but one: step 1. After it: ended, once.
        $this->assertSame(0, ExpiryReminders::run($this->day(3))['papers']);
        $this->assertSame(1, ExpiryReminders::run($this->day(6))['papers']);
        $this->assertSame(1, ExpiryReminders::run($this->day(8))['papers']);
        $this->assertSame(0, ExpiryReminders::run($this->day(9))['papers']);
        $this->assertDatabaseHas('notifications', ['type' => 'document.expired']);
    }

    public function test_a_new_end_date_is_reminded_again_and_pages_are_not_counted(): void
    {
        $paper = $this->paper(7);
        $this->paper(7, ['number' => $paper->number], $paper);
        $this->assertSame(1, ExpiryReminders::run()['papers']);

        $paper->forceFill(['expires_on' => $this->day(1)])->save();
        $this->assertSame(1, ExpiryReminders::run()['papers']);
        $this->assertSame(2, $this->sent());
    }

    public function test_switched_off_muted_and_papers_long_ended_are_quiet(): void
    {
        $paper = $this->paper(7);
        $this->paper(-60);

        $this->choose(['enabled' => false]);
        $this->assertSame(0, ExpiryReminders::run()['papers']);

        $this->choose(['enabled' => true]);
        $this->patch(route('panel.documents.watch', $paper), ['watch' => '0'])->assertRedirect(route('panel.documents.show', $paper));
        $this->assertSame(0, ExpiryReminders::run()['papers']);

        $this->patch(route('panel.documents.watch', $paper), ['watch' => '1']);
        $this->assertSame(1, ExpiryReminders::run()['papers']);
    }

    public function test_sms_only_when_switched_on_and_from_the_business_balance(): void
    {
        $this->paper(7);
        $this->paper(7);
        ExpiryReminders::run();
        $this->assertCount(0, LogSmsGateway::$sent);

        $this->choose(['sms' => true]);
        DB::table('document_reminders')->delete();
        DB::table('sms_wallet_entries')->delete();
        DB::table('sms_wallets')->delete();
        ExpiryReminders::run();
        $this->assertCount(0, LogSmsGateway::$sent);
        $this->assertDatabaseHas('document_reminders', ['sms_status' => 'no_balance']);

        SmsWallet::credit($this->business, 20, 'purchase');
        DB::table('document_reminders')->delete();
        $this->assertSame(1, ExpiryReminders::run()['sms']);
        // Two papers, one message.
        $this->assertCount(1, LogSmsGateway::$sent);
        $this->assertLessThan(20, SmsWallet::balance($this->business));
    }

    public function test_renewing_keeps_the_old_paper_as_history(): void
    {
        $old = $this->paper(5);
        $this->get(route('panel.documents.renew', $old))->assertOk();

        // The new end must be later than the old one, and is needed for a licence.
        $this->post(route('panel.documents.renew_store', $old), ['files' => [$this->pdf('n1')], 'expires_on' => $this->day(5)])->assertSessionHasErrors('expires_on');
        $this->post(route('panel.documents.renew_store', $old), ['files' => [$this->pdf('n1')]])->assertSessionHasErrors('expires_on');

        $this->post(route('panel.documents.renew_store', $old), ['files' => [$this->pdf('n1'), $this->pdf('n2')], 'expires_on' => $this->day(370), 'title' => 'নতুন লাইসেন্স'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $new = Document::query()->where('renews_id', $old->getKey())->sole();
        $this->assertSame('trade_license', $new->kind);
        $this->assertSame(1, $new->pages()->count());
        $this->assertTrue($old->refresh()->isRenewed());
        $this->assertSame(0, ExpiryReminders::run()['papers']);
        $this->get(route('panel.documents.show', $new))->assertOk()->assertSee('ট্রেড লাইসেন্স');
        $this->get(route('panel.documents.index', ['filter' => 'renewed']))->assertOk()->assertSee('ট্রেড লাইসেন্স');
        $this->post(route('panel.documents.renew_store', $old), ['files' => [$this->pdf('n3')], 'expires_on' => $this->day(400)])->assertSessionHasErrors('files');

        // Removing the new one (all its pages) brings the old one back into the count.
        foreach ([$new, ...$new->pages()->get()] as $page) {
            DocumentStore::archive($page->refresh());
        }
        $this->assertFalse($old->refresh()->isRenewed());
    }

    public function test_the_next_page_stands_in_when_the_first_is_removed(): void
    {
        $first = $this->paper(7);
        $second = $this->paper(7, ['number' => $first->number], $first);

        DocumentStore::archive($first);
        $this->assertNull($second->refresh()->page_of_id);
        $this->assertSame(1, ExpiryReminders::run()['papers']);
    }

    public function test_the_expiry_page_counts_filters_exports_and_prints(): void
    {
        $this->paper(-3, ['title' => 'শেষ হওয়া কাগজ']);
        $this->paper(5, ['title' => 'সাত দিনের কাগজ']);
        $this->paper(80, ['title' => 'নব্বই দিনের কাগজ']);
        $this->paper(null, ['title' => 'তারিখ ছাড়া কাগজ']);
        $this->paper(null, ['kind' => 'other', 'title' => 'সাধারণ কাগজ']);

        $counts = ExpiryList::counts(ExpiryList::visible($this->business));
        $this->assertSame(3, $counts['']);
        $this->assertSame(1, $counts['ended']);
        $this->assertSame(1, $counts['7']);
        $this->assertSame(2, $counts['90']);
        $this->assertSame(1, $counts['no_date']);

        $this->get(route('panel.documents.expiry', ['state' => 'ended']))->assertOk()->assertSee('শেষ হওয়া কাগজ')->assertDontSee('সাত দিনের কাগজ');
        $this->get(route('panel.documents.expiry', ['state' => 'no_date']))->assertOk()->assertSee('তারিখ ছাড়া কাগজ')->assertDontSee('সাধারণ কাগজ');
        $this->get(route('panel.documents.expiry_print', ['state' => '7']))->assertOk()->assertSee('সাত দিনের কাগজ');
        $csv = $this->get(route('panel.documents.expiry_export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('নব্বই দিনের কাগজ', $csv);
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.document.expiry.exported']);
    }

    public function test_the_owner_saves_days_in_bangla_digits(): void
    {
        $this->get(route('panel.documents.expiry_settings'))->assertOk();
        $this->put(route('panel.documents.expiry_settings_update'), ['enabled' => '1', 'days' => '১৫, ৩'])->assertSessionHasNoErrors();

        $choices = DocumentSettings::forBusiness($this->business->refresh());
        $this->assertSame([15, 3], $choices['days']);
        $this->assertFalse($choices['ended']);
        $this->assertFalse($choices['sms']);

        $this->put(route('panel.documents.expiry_settings_update'), ['enabled' => '1', 'days' => '15, কাল'])->assertSessionHasErrors('days');
    }

    public function test_a_viewer_cannot_renew_mute_or_change_the_rules(): void
    {
        $paper = $this->paper(7);
        $this->signInStaff($this->business, 'viewer');

        $this->get(route('panel.documents.renew', $paper))->assertForbidden();
        $this->patch(route('panel.documents.watch', $paper), ['watch' => '0'])->assertForbidden();
        $this->get(route('panel.documents.expiry_settings'))->assertForbidden();
    }

    public function test_papers_of_another_business_are_not_found(): void
    {
        $paper = $this->paper(7, ['title' => 'অন্যের কাগজ']);
        $this->partsOn($this->signInOwner('retail')['business'], 'M34');

        $this->get(route('panel.documents.renew', $paper))->assertNotFound();
        $this->post(route('panel.documents.renew_store', $paper), ['files' => [$this->pdf('x')], 'expires_on' => $this->day(400)])->assertNotFound();
        $this->patch(route('panel.documents.watch', $paper), ['watch' => '0'])->assertNotFound();
        $this->get(route('panel.documents.expiry'))->assertOk()->assertDontSee('অন্যের কাগজ');
    }

    public function test_a_checked_seller_licence_is_left_to_the_seller_center(): void
    {
        $admin = $this->signInAdmin();
        $licence = $this->approvedLicence($this->business, $admin, ['expires_on' => $this->day(7)]);
        $this->backAs($this->owner);
        $paper = Document::query()->findOrFail($licence->document_id);

        $this->assertSame(0, ExpiryReminders::run()['papers']);
        // Still on the page, but renewed where the admin checks it.
        $this->assertSame(1, ExpiryList::counts(ExpiryList::visible($this->business))['7']);
        $this->get(route('panel.documents.renew', $paper))->assertRedirect(route('panel.documents.show', $paper))->assertSessionHas('error');
        $this->post(route('panel.documents.renew_store', $paper), ['files' => [$this->pdf('y')], 'expires_on' => $this->day(400)])->assertNotFound();
    }
}
