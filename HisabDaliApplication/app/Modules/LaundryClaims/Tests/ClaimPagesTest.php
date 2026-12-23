<?php

namespace App\Modules\LaundryClaims\Tests;

use App\Models\Voucher;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryClaims\Support\ClaimPhotos;
use App\Modules\LaundryClaims\Support\ClaimRules;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryOrders\Tests\LaundrySetup;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.05 The pages of claims: from the tag to the voucher, the private picture, rights, another business, English. Added by hand (batch 27). */
class ClaimPagesTest extends TestCase
{
    use LaundrySetup;
    use RefreshDatabase;

    private LaundryPiece $piece;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
        Storage::fake((string) SellerSettings::get('paper_disk'));
        $this->piece = $this->laundryOrder()->pieces[0];
    }

    /** @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'piece_id' => (string) $this->piece->getKey(), 'kind' => 'missing', 'seen_on' => '2026-12-23'];
    }

    private function inEnglish(string $url): string
    {
        $this->laundryOwner->forceFill(['locale' => 'en'])->save();
        $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/\b(laundry_bills|laundry_claims|laundry_orders|laundry_sms)\.[a-z_]+/', (string) preg_replace('/(href|action|src|for|id|name)="[^"]*"/', '', $html), $url);
        $this->laundryOwner->forceFill(['locale' => 'bn'])->save();
        $this->withSession(['locale' => 'bn']);

        return $html;
    }

    public function test_from_the_tag_to_the_payment(): void
    {
        $this->get(route('panel.laundry_claims.index'))->assertOk()->assertSee(__('laundry_claims.none'));
        $this->get(route('panel.laundry_claims.create'))->assertOk()->assertSee(__('laundry_claims.create.tag'));
        $this->get(route('panel.laundry_claims.create', ['tag' => '৯৯৯-৯']))->assertOk()->assertSee(__('laundry_claims.create.not_found'));
        $this->get(route('panel.laundry_claims.create', ['tag' => $this->piece->tagText()]))->assertOk()->assertSee((string) $this->piece->getKey());
        $this->post(route('panel.laundry_claims.store'), $this->form(['kind' => 'stolen']))->assertSessionHasErrors('kind');

        $this->post(route('panel.laundry_claims.store'), $this->form(['worth' => '১২০০', 'age_months' => '৬', 'note' => 'নীল শার্ট', 'photo' => UploadedFile::fake()->image('a.jpg', 900, 600)]))->assertSessionHasNoErrors();
        $claim = LaundryClaim::query()->sole();
        $this->assertSame([120000, 6], [$claim->worth_paisa, $claim->age_months]);
        $page = $this->get(route('panel.laundry_claims.show', $claim))->assertOk()->assertSee('নীল শার্ট')->assertSee('৳১,২০০')->assertSee(__('laundry_claims.show.no_rule'))->assertDontSee('1711556677');
        $page->assertDontSee((string) $claim->photo_path);
        $this->get(route('panel.laundry_claims.photo', $claim))->assertOk()->assertHeader('Cache-Control', 'max-age=3600, private');
        $this->get(route('panel.laundry_claims.create', ['piece' => $this->piece]))->assertRedirect(route('panel.laundry_claims.show', $claim));

        $this->post(route('panel.laundry_claims.agree', $claim), ['agreed' => '০'])->assertSessionHasErrors('agreed');
        $this->post(route('panel.laundry_claims.agree', $claim), ['agreed' => '৫০০', 'let_off' => '1'])->assertSessionHasNoErrors();
        $pay = ['form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $this->laundryCash, 'amount' => '২০০']]];
        $this->post(route('panel.laundry_claims.pay', $claim), $pay)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('panel.laundry_claims.pay', $claim), ['form_key' => (string) Str::uuid(), 'on_account' => '৩০০', 'payments' => [['account_id' => $this->laundryCash, 'amount' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(['settled', 50000, 30000], [$claim->fresh()->state, $this->laundryBalance('5991'), -$this->laundryBalance('1100')]);
        $voucher = Voucher::query()->where('voucher_type', 'laundry_claim')->orderBy('created_at')->first();
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee(__('laundry_bills.mark.claim', ['n' => $claim->number()]));

        foreach ([route('panel.laundry_claims.show', $claim), route('panel.laundry_claims.index', ['state' => 'all']), route('panel.laundry_claims.report', ['month' => '২০২৬-১২']), route('panel.laundry_claims.create'), route('panel.laundry_claims.rules'), route('panel.vouchers.show', $voucher)] as $url) {
            $this->inEnglish($url);
        }

        $this->post(route('panel.laundry_claims.payments.back', $claim->payments()->first()), ['reason' => 'গ্রাহক টাকা ফেরত দিলেন'])->assertSessionHasNoErrors();
        $this->assertSame(['agreed', 30000], [$claim->fresh()->state, $this->laundryBalance('5991')]);
        $this->post(route('panel.laundry_claims.found', $claim), ['back' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['found', 0], [$claim->fresh()->state, $this->laundryBalance('5991')]);
        $this->post(route('panel.laundry_claims.reopen', $claim))->assertSessionHasNoErrors();
        $this->post(route('panel.laundry_claims.refuse', $claim), ['reason' => 'আগেই ছেঁড়া ছিল, লেখা আছে'])->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_claims.show', $claim))->assertOk()->assertSee('আগেই ছেঁড়া ছিল, লেখা আছে');
    }

    /** Batch 28: "found, the money comes back" and one payment taken back are reversals too. */
    public function test_where_only_the_owner_takes_back_a_manager_does_not(): void
    {
        $this->post(route('panel.laundry_claims.store'), $this->form())->assertSessionHasNoErrors();
        $claim = LaundryClaim::query()->sole();
        $this->post(route('panel.laundry_claims.agree', $claim), ['agreed' => '500'])->assertSessionHasNoErrors();
        $this->post(route('panel.laundry_claims.pay', $claim), ['form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $this->laundryCash, 'amount' => '500']]])->assertSessionHasNoErrors();
        $this->laundry->forceFill(['settings' => ['reversal_needs_owner_approval' => true] + (array) $this->laundry->settings])->save();
        $this->asLaundryStaff('manager');
        $words = __('vouchers.owner_must_reverse');
        $this->post(route('panel.laundry_claims.payments.back', $claim->payments()->first()), ['reason' => 'গ্রাহক টাকা ফেরত দিলেন'])->assertSessionHas('error', $words);
        $this->post(route('panel.laundry_claims.found', $claim), ['back' => '1'])->assertSessionHas('error', $words);
        $this->assertSame(['settled', 50000], [$claim->fresh()->state, $this->laundryBalance('5991')]);
        // The customer keeps it: nothing is taken back.
        $this->post(route('panel.laundry_claims.found', $claim), ['back' => '0'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['found', 50000], [$claim->fresh()->state, $this->laundryBalance('5991')]);
    }

    public function test_the_rule_of_the_laundry(): void
    {
        $this->get(route('panel.laundry_claims.rules'))->assertOk()->assertSee(__('laundry_claims.rules.law'));
        $this->put(route('panel.laundry_claims.rules.save'), ['times' => '১০', 'ages' => [['months' => '৬', 'percent' => '৮০'], ['months' => '', 'percent' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(['times' => 10, 'ages' => [['months' => 6, 'percent' => 80]]], ClaimRules::of($this->laundry->fresh()));
        $this->put(route('panel.laundry_claims.rules.save'), ['ages' => [['months' => '6', 'percent' => '']]])->assertSessionHasErrors('ages.0.percent');
        $this->put(route('panel.laundry_claims.rules.save'), ['ages' => [['months' => '6', 'percent' => '1'], ['months' => '6', 'percent' => '2']]])->assertSessionHasErrors('ages');
        $this->put(route('panel.laundry_claims.rules.save'), ['times' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['times' => null, 'ages' => []], ClaimRules::of($this->laundry->fresh()));
    }

    public function test_the_picture_goes_after_a_while(): void
    {
        $this->post(route('panel.laundry_claims.store'), $this->form(['photo' => UploadedFile::fake()->image('a.jpg', 300, 300)]))->assertSessionHasNoErrors();
        $claim = LaundryClaim::query()->sole();
        $path = $claim->photo_path;
        $this->post(route('panel.laundry_claims.refuse', $claim), ['reason' => 'আগেই ছেঁড়া ছিল, লেখা আছে']);
        $this->laundryClock('2027-12-22 11:00');
        $this->assertSame(0, ClaimPhotos::purge());
        $this->laundryClock('2027-12-24 11:00');
        $this->assertSame(1, ClaimPhotos::purge());
        $this->assertFalse(SellerStores::disk()->exists($path));
        $this->get(route('panel.laundry_claims.photo', $claim))->assertNotFound();
    }

    public function test_who_may_write_and_who_may_decide(): void
    {
        $this->asLaundryStaff();
        $this->post(route('panel.laundry_claims.store'), $this->form())->assertSessionHasNoErrors();
        $claim = LaundryClaim::query()->sole();
        $this->get(route('panel.laundry_claims.show', $claim))->assertOk()->assertDontSee(route('panel.laundry_claims.agree', $claim));
        $this->post(route('panel.laundry_claims.agree', $claim), ['agreed' => '500'])->assertForbidden();
        $this->post(route('panel.laundry_claims.pay', $claim), [])->assertForbidden();
        $this->get(route('panel.laundry_claims.rules'))->assertForbidden();
        $this->asLaundryStaff('viewer');
        $this->get(route('panel.laundry_claims.index'))->assertOk();
        $this->get(route('panel.laundry_claims.create'))->assertForbidden();
        $this->post(route('panel.laundry_claims.store'), $this->form())->assertForbidden();

        $this->signInOwner('laundry');
        $this->get(route('panel.laundry_claims.show', $claim))->assertNotFound();
        $this->get(route('panel.laundry_claims.photo', $claim))->assertNotFound();
        $this->post(route('panel.laundry_claims.store'), $this->form())->assertSessionHasErrors('piece_id');
        $this->get(route('panel.laundry_claims.create', ['tag' => $this->piece->tag]))->assertOk()->assertSee(__('laundry_claims.create.not_found'));
    }
}
