<?php

namespace App\Modules\QrCodes\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Document;
use App\Models\Membership;
use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Documents\Models\DocumentType;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Models\QrScan;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrException;
use App\Modules\QrCodes\Support\QrFields;
use App\Modules\QrCodes\Support\QrPage;
use App\Modules\QrCodes\Support\QrSettings;
use App\Modules\QrCodes\Support\QrSheet;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M35.01, M35.02 Codes of a business and its assets: making, stickers, what strangers see, off and new, figures, rights. Added by hand (batch 18). */
class QrCodesTest extends TestCase
{
    use QrTestSetup;
    use RefreshDatabase;

    private array $owner;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->signInOwner();
        $this->business = $this->owner['business'];
        $this->switchOn($this->business);
        QrSettings::fake(null);
    }

    private function back(): void
    {
        $this->actingAs($this->owner['user'])->withSession([CurrentBusiness::SESSION_KEY => $this->business->id]);
        $this->freshAccess();
        $this->openBusinessAs($this->owner['user'], $this->business);
    }

    private function paper($owner, string $kind, string $ends, string $group = 'vehicle', array $over = []): Document
    {
        DocumentType::query()->where('key', $kind)->exists() || (new DocumentType(['key' => $kind, 'name_bn' => 'কাগজ '.$kind, 'name_en' => 'Paper '.$kind, 'group_key' => $group, 'has_expiry' => true]))->save();
        DocumentTypes::flush();
        $paper = new Document(['kind' => $kind, 'title' => 'গোপন নাম', 'number' => 'DHK-998877', 'expires_on' => $ends]);
        $paper->forceFill(['business_id' => $this->business->id, 'documentable_type' => Document::ownerTypeOf($owner), 'documentable_id' => $owner->getKey(), 'file_path' => 'x/'.$kind.'.pdf', 'mime' => 'application/pdf'] + $over)->save();

        return $paper;
    }

    // --------------------------------------------------------------- making

    public function test_a_code_is_random_made_once_and_never_the_id(): void
    {
        $asset = $this->makeAsset($this->business);
        $this->post(route('panel.qr_codes.store'), ['kind' => 'asset', 'subjects' => [$asset->id]])->assertRedirect()->assertSessionHasNoErrors();
        $code = QrCode::query()->sole();
        $this->assertSame([QrCode::ASSET, (string) $asset->id, QrCode::ON, null], [$code->kind, (string) $code->subject_id, $code->state, $code->shows]);
        $this->assertMatchesRegularExpression('/^[a-hjkmnp-z2-9]{16}$/', $code->token);
        $this->assertMatchesRegularExpression('/^[1-9]\d{11}$/', $code->number);
        $this->assertStringNotContainsString(substr((string) $asset->id, -6), $code->url());

        // The same press again gives the same code.
        $this->post(route('panel.qr_codes.store'), ['kind' => 'asset', 'subjects' => [$asset->id]])->assertRedirect(route('panel.qr_codes.show', $code));
        $this->assertSame(1, QrCode::query()->count());
        $this->assertTrue(AuditLog::query()->where('event', 'core.qr.code.created')->exists());
    }

    public function test_many_at_once_and_what_cannot_have_one(): void
    {
        $assets = [$this->makeAsset($this->business, 'ভ্যান'), $this->makeAsset($this->business, 'পাম্প'), $this->makeAsset($this->business, 'ঘর', 'building')];
        $this->get(route('panel.qr_codes.create', ['kind' => 'asset']))->assertOk()->assertSee('ভ্যান')->assertSee('পাম্প');
        $this->post(route('panel.qr_codes.store'), ['kind' => 'asset', 'subjects' => [$assets[0]->id, $assets[1]->id]])->assertRedirect(route('panel.qr_codes.index', ['kind' => 'asset']));
        $this->get(route('panel.qr_codes.create', ['kind' => 'asset']))->assertOk()->assertDontSee('ভ্যান')->assertSee('ঘর');

        // A plot has an exact place: no code. A sold thing: no new code.
        $plot = $this->makeAsset($this->business, 'পুকুর পাড়ের জমি', 'land', ['area_value' => 10, 'area_unit' => null]);
        $this->post(route('panel.qr_codes.store'), ['kind' => 'asset', 'subjects' => [$plot->id]])->assertNotFound();
        $assets[2]->forceFill(['status' => 'sold'])->save();
        $this->from('/x')->post(route('panel.qr_codes.store'), ['kind' => 'asset', 'subjects' => [$assets[2]->id]])->assertRedirect('/x')->assertSessionHas('error');
        $this->post(route('panel.qr_codes.store'), ['kind' => 'asset'])->assertSessionHasErrors('subjects');
        $this->post(route('panel.qr_codes.store'), ['kind' => 'party', 'subjects' => [$plot->id]])->assertSessionHasErrors('kind');
        $this->assertSame(2, QrCode::query()->count());

        // A code does not stop an asset nobody uses from being deleted.
        $this->delete(route('panel.assets.destroy', $assets[0]))->assertRedirect(route('panel.assets.index'));
        $this->assertDatabaseMissing('assets', ['id' => $assets[0]->id]);
        $this->get(route('panel.qr_codes.index'))->assertOk()->assertSee(__('qr_codes.gone'));
        $this->asStranger(QrCode::withoutGlobalScope('business')->where('subject_id', $assets[0]->id)->sole()->url())->assertStatus(410);
    }

    public function test_the_card_on_the_pages_of_the_records(): void
    {
        $asset = $this->makeAsset($this->business);
        foreach ([route('panel.assets.show', $asset), route('panel.business.show')] as $url) {
            $this->get($url)->assertOk()->assertSee(__('qr_codes.make'));
        }
        $code = $this->codeFor($this->business, $asset);
        $this->get(route('panel.assets.show', $asset))->assertOk()->assertDontSee(__('qr_codes.make'))->assertSee($code->numberText())->assertSee('<svg', false);

        $this->switchOn($this->business, false);
        $this->get(route('panel.assets.show', $asset))->assertOk()->assertDontSee($code->numberText());
        $this->get(route('panel.qr_codes.index'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.home'))->assertOk()->assertDontSee(route('panel.qr_codes.index'));
    }

    // ------------------------------------------------------- what is public

    public function test_the_page_of_a_business_shows_little_at_the_start(): void
    {
        $this->business->forceFill(['address' => 'বাসা ৭, গোপন সড়ক'])->save();
        $this->paper($this->business, 'trade_test', now('Asia/Dhaka')->addYear()->toDateString(), 'licence');
        $code = $this->codeFor($this->business, $this->business);
        $page = $this->asStranger($code->url());

        $page->assertOk()->assertSee('পরীক্ষার দোকান')->assertSee('সাভার')->assertSee(__('qr_codes.public.checked_no'))
            ->assertDontSee($this->owner['user']->localMobile())->assertDontSee(Display::digits($this->owner['user']->localMobile()))
            ->assertDontSee('গোপন সড়ক')->assertDontSee(__('qr_codes.public.paper_good'))->assertDontSee('DHK-998877')->assertDontSee('গোপন নাম');
        $this->assertStringContainsString('noindex', (string) $page->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $page->assertSee('<meta name="robots" content="noindex', false)->assertDontSee('<script', false)->assertDontSee('fonts.googleapis', false);
        $this->assertLessThan(8000, strlen((string) $page->getContent()));
        $this->assertStringNotContainsString((string) $this->business->id, (string) $page->getContent());
    }

    public function test_the_owner_switches_facts_on_and_off(): void
    {
        $this->business->forceFill(['address' => 'কলেজ রোড ৭'])->save();
        $this->paper($this->business, 'trade_test', now('Asia/Dhaka')->subDay()->toDateString(), 'licence');
        $code = $this->codeFor($this->business, $this->business);
        $this->put(route('panel.qr_codes.update', $code), ['shows' => ['area', 'papers', 'papers_day', 'mobile', 'address']])->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('panel.qr_codes.update', $code), ['shows' => ['profit']])->assertSessionHasErrors('shows.0');

        $this->asStranger($code->url())->assertOk()->assertSee('কলেজ রোড ৭')->assertSee(Display::digits($this->owner['user']->localMobile()))
            ->assertSee(__('qr_codes.public.paper_ended'))->assertSee(Display::date(now('Asia/Dhaka')->subDay()))->assertDontSee(__('qr_codes.public.since'))->assertDontSee('DHK-998877')
            ->assertSee(__('qr_codes.public.checked'));

        // For every business code: the one with its own switches keeps them until it goes back.
        $this->back();
        $this->put(route('panel.qr_codes.usual.save', 'business'), ['shows' => ['since']])->assertRedirect(route('panel.qr_codes.usual'));
        $this->assertTrue(QrFields::of($code->refresh())['mobile']);
        $this->put(route('panel.qr_codes.update', $code), ['usual' => '1'])->assertRedirect();
        $this->assertSame(['since' => true], array_filter(QrFields::of($code->refresh())));
        $this->asStranger($code->url())->assertOk()->assertSee(__('qr_codes.public.since'))->assertDontSee('কলেজ রোড ৭')->assertDontSee('সাভার');
    }

    public function test_the_page_of_an_asset_says_whose_it_is_and_whether_papers_are_in_time(): void
    {
        $asset = $this->makeAsset($this->business, 'মাল টানার পিকআপ', 'vehicle', ['purchase_cost_paisa' => 98765400]);
        $this->paper($asset, 'fitness_test', now('Asia/Dhaka')->toDateString());
        $this->paper($asset, 'tax_test', now('Asia/Dhaka')->subDay()->toDateString(), 'tax');
        // A deed or a person's paper is never told; a renewed one no longer counts.
        $this->paper($asset, 'deed_test', now('Asia/Dhaka')->subDay()->toDateString(), 'land');
        $this->paper($asset, 'tax_test', now('Asia/Dhaka')->subYear()->toDateString(), 'tax', ['renewed_at' => now()]);
        $code = $this->codeFor($this->business, $asset);
        $page = $this->asStranger($code->url());
        $page->assertOk()->assertSee('মাল টানার পিকআপ')->assertSee(__('qr_codes.public.owner'))->assertSee('পরীক্ষার দোকান')->assertSee('কাগজ fitness_test')->assertSee(__('qr_codes.public.paper_good'))
            ->assertSee('কাগজ tax_test')->assertSee(__('qr_codes.public.paper_ended'))->assertDontSee('deed_test')->assertDontSee('987654')->assertDontSee('৯,৮৭');
        $this->assertSame(1, substr_count((string) $page->getContent(), 'কাগজ tax_test'));

        // Hired: used by, not owned by.
        $asset->forceFill(['ownership' => 'hired', 'purchase_cost_paisa' => null])->save();
        $this->asStranger($code->url())->assertSee(__('qr_codes.public.used_by'));
    }

    public function test_a_closed_business_switched_off_code_or_module_gives_one_plain_page(): void
    {
        $code = $this->codeFor($this->business, $this->business);
        $plain = __('qr_codes.public.plain.closed.title');
        $this->asStranger($code->url())->assertOk();

        $this->business->forceFill(['status' => 'suspended'])->save();
        $this->asStranger($code->url())->assertStatus(410)->assertSee($plain)->assertDontSee('পরীক্ষার দোকান');
        $this->business->forceFill(['status' => 'active'])->save();
        $this->switchOn($this->business, false);
        $this->asStranger($code->url())->assertStatus(410)->assertSee($plain);
        $this->switchOn($this->business);

        $this->back();
        $this->post(route('panel.qr_codes.off', $code))->assertRedirect();
        $this->asStranger($code->url())->assertStatus(410)->assertSee($plain)->assertDontSee('পরীক্ষার দোকান');
        $this->back();
        $this->post(route('panel.qr_codes.on', $code))->assertRedirect();
        $this->asStranger($code->url())->assertOk();
        $this->asStranger('/q/aaaabbbbccccdddd')->assertNotFound()->assertSee(__('qr_codes.public.plain.unknown.title'));
    }

    public function test_a_lost_sticker_says_it_is_old(): void
    {
        $code = $this->codeFor($this->business, $this->business);
        QrCodes::show($code, ['area' => false] + QrFields::of($code));
        $this->post(route('panel.qr_codes.renew', $code))->assertRedirect();
        $new = QrCode::query()->where('state', QrCode::ON)->sole();
        $this->assertNotSame($code->token, $new->token);
        $this->assertFalse(QrFields::of($new)['area']);
        $this->assertSame([QrCode::REPLACED, (string) $new->id], [$code->refresh()->state, (string) $code->replaced_by_id]);

        $this->asStranger($code->url())->assertStatus(410)->assertSee(__('qr_codes.public.plain.replaced.title'))->assertDontSee('পরীক্ষার দোকান')->assertDontSee($new->token);
        $this->asStranger($new->url())->assertOk();
        // The old one can no longer be changed.
        $this->back();
        $this->post(route('panel.qr_codes.on', $code))->assertSessionHas('error');
        $this->get(route('panel.qr_codes.show', $code))->assertOk()->assertSee(__('qr_codes.replaced_link'));
        $this->get(route('panel.qr_codes.index'))->assertOk()->assertDontSee($code->numberText())->assertSee($new->numberText());
    }

    public function test_the_number_on_a_sticker_can_be_typed(): void
    {
        $code = $this->codeFor($this->business, $this->business);
        $this->asStranger(route('qr.find'))->assertOk();
        foreach ([$code->number, $code->numberText(), strtr(chunk_split($code->number, 4, '-'), ['0' => '০', '1' => '১', '2' => '২', '3' => '৩'])] as $typed) {
            $this->get(route('qr.find', ['n' => trim($typed, '- ')]))->assertRedirect($code->url());
        }
        foreach (['123', '999999999999', "1' or 1=1", $code->token] as $typed) {
            $this->get(route('qr.find', ['n' => $typed]))->assertNotFound()->assertSee(__('qr_codes.public.find.none'));
        }
        $this->get('/q?n[]=1')->assertOk();
    }

    public function test_too_many_tries_are_stopped(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->get(route('qr.find', ['n' => '100000000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]))->assertNotFound();
        }
        $this->get(route('qr.find', ['n' => '100000000999']))->assertTooManyRequests();
    }

    // -------------------------------------------------------------- figures

    public function test_openings_are_counted_by_day_without_anything_about_who(): void
    {
        $code = $this->codeFor($this->business, $this->business);
        $this->asStranger($code->url());
        $this->asStranger($code->url());
        $this->asStranger($code->url(), ['Sec-Purpose' => 'prefetch']);
        $row = QrScan::withoutGlobalScope('business')->sole();
        $this->assertSame([2, now('Asia/Dhaka')->toDateString()], [$row->scans, $row->day->toDateString()]);
        $this->assertSame(['id', 'business_id', 'qr_code_id', 'day', 'scans'], array_keys($row->getAttributes()));

        // The business's own people are not counted; somebody else who is signed in is.
        $this->actingAs($this->owner['user'])->get($code->url())->assertOk();
        $this->assertSame(2, $row->refresh()->scans);
        $this->actingAs(User::factory()->create())->get($code->url())->assertOk();
        $this->assertSame(3, $row->refresh()->scans);
        DB::table('qr_scans')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->business->id, 'qr_code_id' => $code->id, 'day' => now('Asia/Dhaka')->subDays(40)->toDateString(), 'scans' => 10]);

        $this->back();
        $this->get(route('panel.qr_codes.index'))->assertOk()->assertSeeInOrder([$code->numberText(), '৩', '১৩']);
        $this->get(route('panel.qr_codes.show', $code))->assertOk()->assertSee('১৩');
    }

    // ------------------------------------------------------------- stickers

    public function test_sticker_sheets_have_the_chosen_rows_and_copies(): void
    {
        $codes = collect(['ভ্যান', 'পাম্প'])->map(fn ($name) => $this->codeFor($this->business, $this->makeAsset($this->business, $name)));
        $off = QrCodes::off($this->codeFor($this->business, $this->business));
        $ids = $codes->pluck('id')->push($off->id)->all();

        $page = $this->get(route('panel.qr_codes.print', ['codes' => $ids, 'size' => 'small', 'copies' => '২০', 'skip' => '৩']))->assertOk()
            ->assertSee('ভ্যান')->assertSee($codes[0]->numberText())->assertSee(__('qr_codes.print.left', ['count' => '১']));
        $html = (string) $page->getContent();
        $this->assertSame([40, 3, 2], [substr_count($html, '<div class="one">'), substr_count($html, '<div class="one none">'), substr_count($html, '<div class="page">')]);

        // Bangla on the sticker also when the page is in English, unless English is asked for.
        $this->withSession(['locale' => 'en'])->get(route('panel.qr_codes.print', ['codes' => [$codes[0]->id]]))->assertOk()->assertSee(__('qr_codes.print.scan', [], 'bn'))->assertSee('Print stickers');
        $this->get(route('panel.qr_codes.print', ['codes' => [$codes[0]->id], 'words' => 'en', 'size' => 'full']))->assertOk()->assertSee('Scan with a phone camera')->assertSee(trim(chunk_split($codes[0]->number, 4, ' ')));

        $this->get(route('panel.qr_codes.print', ['codes' => $ids, 'copies' => 101]))->assertSessionHasErrors('copies');
        $this->get(route('panel.qr_codes.print'))->assertSessionHasErrors('codes');
        $this->get(route('panel.qr_codes.print', ['codes' => [$off->id]]))->assertRedirect(route('panel.qr_codes.index'))->assertSessionHas('error');
        $this->get(route('panel.qr_codes.picture', $codes[0]))->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertSee('<svg', false);
    }

    public function test_every_sheet_fits_an_a4_page_and_stays_readable(): void
    {
        foreach (QrSheet::SIZES as $size) {
            $l = QrSheet::layout($size);
            $this->assertLessThanOrEqual(210, $l['cols'] * $l['width'] + ($l['cols'] - 1) * 2 + 16, $size);
            $this->assertLessThanOrEqual(296, $l['rows'] * $l['height'] + ($l['rows'] - 1) * 2 + 16, $size);
            $this->assertTrue(QrSheet::readable($size), $size);
        }
        $this->assertSame([35, 15, 6, 1], array_map(fn ($s) => QrSheet::layout($s)['per_page'], QrSheet::SIZES));
        $this->assertFalse(QrSheet::readable('small', ['small_cols' => 6, 'small_rows' => 9]));
    }

    // --------------------------------------------------------------- rights

    public function test_another_business_sees_and_changes_nothing(): void
    {
        $code = $this->codeFor($this->business, $this->makeAsset($this->business));
        $asset = $code->subject_id;
        $other = $this->signInOwner('farm');
        $this->switchOn($other['business']);
        foreach (['show', 'picture'] as $page) {
            $this->get(route('panel.qr_codes.'.$page, $code))->assertNotFound();
        }
        $this->put(route('panel.qr_codes.update', $code), ['shows' => ['mobile']])->assertNotFound();
        $this->post(route('panel.qr_codes.off', $code))->assertNotFound();
        $this->post(route('panel.qr_codes.renew', $code))->assertNotFound();
        $this->get(route('panel.qr_codes.print', ['codes' => [$code->id]]))->assertNotFound();
        $this->post(route('panel.qr_codes.store'), ['kind' => 'asset', 'subjects' => [$asset]])->assertNotFound();
        $this->post(route('panel.qr_codes.store'), ['kind' => 'business', 'subjects' => [$this->business->id]])->assertNotFound();
        $this->get(route('panel.qr_codes.index'))->assertOk()->assertDontSee($code->numberText());
        try {
            QrCodes::make($other['business'], $this->business, (string) $other['user']->id);
            $this->fail('A code for another business.');
        } catch (QrException $e) {
            $this->assertSame('not_for_this', $e->reason);
        }
    }

    public function test_roles_and_the_owners_own_switches(): void
    {
        $code = $this->codeFor($this->business, $this->business);
        $mobile = Display::digits($this->owner['user']->localMobile());

        $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.qr_codes.show', $code))->assertOk()->assertDontSee($mobile)->assertSee(__('qr_codes.live.private'));
        $this->put(route('panel.qr_codes.update', $code), ['shows' => ['area', 'mobile', 'address']])->assertRedirect();
        $this->assertSame(['area' => true], array_filter(QrFields::of($code->refresh())));
        $this->post(route('panel.qr_codes.consent'), ['agree' => 1])->assertForbidden();
        // What the owner switched on stays on when the manager saves.
        QrCodes::show($code, ['mobile' => true]);
        $this->put(route('panel.qr_codes.update', $code), ['shows' => ['since']])->assertRedirect();
        $this->assertEqualsCanonicalizing(['since', 'mobile'], array_keys(array_filter(QrFields::of($code->refresh()))));

        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.qr_codes.index'))->assertOk();
        $this->get(route('panel.qr_codes.print', ['codes' => [$code->id]]))->assertOk();
        $this->put(route('panel.qr_codes.update', $code), ['shows' => []])->assertForbidden();
        $this->post(route('panel.qr_codes.store'), ['kind' => 'business', 'subjects' => [$this->business->id]])->assertForbidden();

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.qr_codes.show', $code))->assertOk();
        $this->get(route('panel.qr_codes.print', ['codes' => [$code->id]]))->assertForbidden();
        $this->post(route('panel.qr_codes.off', $code))->assertForbidden();
    }

    public function test_somebody_who_may_not_see_assets_does_not_see_their_codes(): void
    {
        $asset = $this->codeFor($this->business, $this->makeAsset($this->business, 'লুকানো ট্রাক'));
        $staff = $this->signInStaff($this->business, 'manager');
        $role = Membership::withoutGlobalScope('business')->where('user_id', $staff->id)->sole()->role;
        $role->syncPermissions(array_values(array_diff($role->permissionKeys(), ['core.asset.asset.view'])));
        $this->freshAccess();
        $this->get(route('panel.qr_codes.index'))->assertOk()->assertDontSee('লুকানো ট্রাক');
        $this->get(route('panel.qr_codes.show', $asset))->assertForbidden();
        $this->post(route('panel.qr_codes.off', $asset))->assertForbidden();
        $this->get(route('panel.qr_codes.print', ['codes' => [$asset->id]]))->assertNotFound();
        $this->post(route('panel.qr_codes.store'), ['kind' => 'asset', 'subjects' => [$asset->subject_id]])->assertForbidden();
    }

    // ------------------------------------------------------------ HisabDali

    public function test_hisabdali_stops_a_code_with_a_reason_and_the_owner_cannot_go_round_it(): void
    {
        $code = $this->codeFor($this->business, $this->business);
        $this->signInAdmin(['support']);
        $this->get(route('admin.qr_codes.index', ['q' => $code->numberText()]))->assertOk()->assertSee('পরীক্ষার দোকান');
        $this->get(route('admin.qr_codes.index', ['q' => $code->url()]))->assertOk()->assertSee($code->numberText());
        $this->get(route('admin.qr_codes.show', $code->id))->assertOk()->assertDontSee($this->owner['user']->localMobile());
        $this->post(route('admin.qr_codes.stop', $code->id), ['reason' => 'ক'])->assertSessionHasErrors('reason');
        $this->post(route('admin.qr_codes.stop', $code->id), ['reason' => 'অন্যের নামে চালানো'])->assertSessionHas('success');
        $this->post(route('admin.qr_codes.stop', $code->id), ['reason' => 'আবার'])->assertSessionHas('error');
        $this->put(route('admin.qr_codes.settings.save'), QrSettings::defaults())->assertForbidden();
        $this->asStranger($code->url())->assertStatus(410)->assertDontSee('অন্যের নামে');
        $this->assertDatabaseHas('notifications', ['type' => 'qr_code.for_owner']);
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('event', 'platform.qr_code.stopped')->exists());

        $this->back();
        $this->get(route('panel.qr_codes.show', $code))->assertOk()->assertSee('অন্যের নামে চালানো');
        foreach (['on', 'renew'] as $try) {
            $this->post(route('panel.qr_codes.'.$try, $code))->assertSessionHas('error');
        }
        $this->post(route('panel.qr_codes.store'), ['kind' => 'business', 'subjects' => [$this->business->id]]);
        $this->assertSame(1, QrCode::query()->count());
        $this->assertSame('closed', QrPage::why($code->refresh()));

        $this->signInAdmin(['super']);
        $this->post(route('admin.qr_codes.resume', $code->id))->assertSessionHas('success');
        $this->asStranger($code->url())->assertOk();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.qr_codes.index'))->assertForbidden();
    }

    public function test_the_admin_sets_the_sticker_sizes(): void
    {
        $this->signInAdmin();
        $this->get(route('admin.qr_codes.settings'))->assertOk();
        $this->put(route('admin.qr_codes.settings.save'), ['small_cols' => '৪', 'small_rows' => '৬'] + QrSettings::defaults())->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([4, 6], [QrSettings::get('small_cols'), QrSettings::get('small_rows')]);
        $this->put(route('admin.qr_codes.settings.save'), ['small_cols' => 6, 'small_rows' => 9] + QrSettings::defaults())->assertSessionHasErrors('small_rows');
        $this->put(route('admin.qr_codes.settings.save'), ['max_stickers' => 0] + QrSettings::defaults())->assertSessionHasErrors('max_stickers');
        QrSettings::fake(null);
    }

    public function test_the_data_copy_has_the_codes_without_the_secret_address(): void
    {
        $this->codeFor($this->business, $this->business);
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertArrayHasKey('qr_codes', $sets);
        $this->assertArrayHasKey('qr_scans', $sets);
        $row = ExportSets::clean($sets['qr_codes'], (array) $sets['qr_codes']['query']->first(), 'business');
        $this->assertArrayHasKey('number', $row);
        $this->assertArrayNotHasKey('token', $row);
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $asset = $this->codeFor($this->business, $this->makeAsset($this->business));
        $old = $this->codeFor($this->business, $this->business);
        QrCodes::renew($old, (string) $this->owner['user']->id);
        $this->withSession(['locale' => 'en']);
        $urls = [
            route('panel.qr_codes.index'), route('panel.qr_codes.index', ['filter' => 'replaced', 'q' => 'x']), route('panel.qr_codes.create'), route('panel.qr_codes.create', ['kind' => 'lot']), route('panel.qr_codes.create', ['kind' => 'business']),
            route('panel.qr_codes.show', $asset), route('panel.qr_codes.show', $old), route('panel.qr_codes.usual'), route('panel.qr_codes.print', ['codes' => [$asset->id], 'size' => 'large']),
            $asset->url(), $old->url(), route('qr.find'), '/q/aaaabbbbccccdddd', route('panel.business.show'),
        ];
        foreach ($urls as $url) {
            $html = (string) $this->get($url)->getContent();
            $this->assertDoesNotMatchRegularExpression('/qr_codes\.[a-z_]+/', preg_replace('~(name|id|for|href|action|value)="[^"]*"~', '', $html), $url);
            $this->assertStringContainsString('lang="en"', $html, $url);
        }
        $this->signInAdmin();
        $this->withSession(['locale' => 'en']);
        QrCodes::stop($asset, 'Wrong name', (string) auth('admin')->id());
        foreach ([route('admin.qr_codes.index'), route('admin.qr_codes.index', ['status' => 'stopped']), route('admin.qr_codes.show', $asset->id), route('admin.qr_codes.settings')] as $url) {
            $this->assertDoesNotMatchRegularExpression('/qr_codes\.[a-z_]+/', preg_replace('~(name|id|for|href|action|value)="[^"]*"~', '', (string) $this->get($url)->assertOk()->getContent()), $url);
        }
        $keys = fn (string $lang) => array_keys(Arr::dot(require app_path('Modules/QrCodes/lang/'.$lang.'/qr_codes.php')));
        $this->assertSame($keys('bn'), $keys('en'));
    }
}
