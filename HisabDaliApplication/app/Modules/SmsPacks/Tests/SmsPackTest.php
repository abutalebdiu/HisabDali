<?php

namespace App\Modules\SmsPacks\Tests;

use App\Models\AuditLog;
use App\Modules\SmsPacks\Models\SmsPack;
use App\Modules\SmsPacks\Support\GatewayCosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M24.12 SMS packs (admin): list, add with Bangla digits, one active pack
 * per SMS count, below-cost price refused without the tick, archive and
 * restore, gateway cost (SRS R1 Part 7 §7.9; BR-M24.12-01 to -03).
 * Written by hand in batch 5; not run yet (no vendor/ in the build box).
 */
class SmsPackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function pack(int $count = 500, int $pricePaisa = 20000, string $nameEn = '500 SMS'): SmsPack
    {
        $pack = new SmsPack(['name_bn' => $count.' এসএমএস', 'name_en' => $nameEn, 'sms_count' => $count, 'valid_days' => 0, 'sort' => 0]);
        $pack->forceFill(['price_paisa' => $pricePaisa, 'status' => SmsPack::ACTIVE])->save();

        return $pack;
    }

    public function test_super_admin_adds_a_pack_with_bangla_digits(): void
    {
        $this->signInAdmin(['super']);

        $this->post(route('admin.sms_packs.store'), [
            'name_bn' => '১০০০ SMS প্যাক', 'name_en' => '1000 SMS pack',
            'sms_count' => '১০০০', 'price' => '৩৮০', 'valid_days' => '০', 'sort' => '১',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $pack = SmsPack::query()->where('sms_count', 1000)->firstOrFail();
        $this->assertSame(38000, (int) $pack->price_paisa);
        $this->assertSame(SmsPack::ACTIVE, $pack->status);
        $this->assertTrue(AuditLog::query()->where('event', 'platform.billing.price.created')->exists());

        $this->get(route('admin.sms_packs.index'))->assertOk()->assertSee('১০০০ SMS প্যাক');
    }

    public function test_a_second_active_pack_with_the_same_count_is_refused(): void
    {
        $this->pack(500);
        $this->signInAdmin(['super']);

        $this->post(route('admin.sms_packs.store'), [
            'name_bn' => 'আরেকটা ৫০০', 'name_en' => 'Another 500', 'sms_count' => '500', 'price' => '210', 'valid_days' => '0', 'sort' => '0',
        ])->assertSessionHasErrors('sms_count');
    }

    public function test_a_price_below_the_gateway_cost_needs_the_tick(): void
    {
        $this->signInAdmin(['super']);
        $data = ['name_bn' => '১০০ SMS', 'name_en' => '100 SMS', 'sms_count' => '100', 'price' => '20', 'valid_days' => '0', 'sort' => '0'];

        // ৳0.20 per SMS is under the ৳0.35 non-masking cost.
        $this->post(route('admin.sms_packs.store'), $data)->assertSessionHasErrors('price');
        $this->assertFalse(SmsPack::query()->where('sms_count', 100)->exists());

        $this->post(route('admin.sms_packs.store'), $data + ['below_cost_ok' => '1'])->assertSessionHasNoErrors();
        $pack = SmsPack::query()->where('sms_count', 100)->firstOrFail();
        $this->assertNotNull($pack->below_cost_approved_at);
        $this->assertTrue($pack->isBelowCost());
    }

    public function test_archive_hides_the_pack_from_businesses_and_restore_brings_it_back(): void
    {
        $pack = $this->pack();
        $this->signInAdmin(['super']);

        $this->patch(route('admin.sms_packs.archive', $pack))->assertRedirect();
        $this->assertSame(SmsPack::ARCHIVED, $pack->fresh()->status);
        $this->assertFalse(SmsPack::query()->active()->whereKey($pack->getKey())->exists());
        $this->assertDatabaseHas('sms_packs', ['id' => $pack->getKey()]);

        $this->patch(route('admin.sms_packs.restore', $pack))->assertRedirect();
        $this->assertSame(SmsPack::ACTIVE, $pack->fresh()->status);
    }

    public function test_gateway_cost_is_saved_and_audited(): void
    {
        $this->signInAdmin(['super']);

        $this->put(route('admin.sms_packs.update_costs'), [
            'cost_per_segment_nonmasking' => '০.৪০', 'cost_per_segment_masking' => '0.60', 'masking_monthly_fee' => '600',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(4000, GatewayCosts::nonMaskingE4());
        $this->assertSame(6000, GatewayCosts::maskingE4());
        $this->assertTrue(AuditLog::query()->where('event', 'platform.billing.sms_cost.updated')->exists());
    }

    public function test_finance_can_view_but_not_change_and_support_cannot_open(): void
    {
        $pack = $this->pack();

        $this->signInAdmin(['finance']);
        $this->get(route('admin.sms_packs.index'))->assertOk();
        $this->patch(route('admin.sms_packs.archive', $pack))->assertForbidden();

        $this->signInAdmin(['support']);
        $this->get(route('admin.sms_packs.index'))->assertForbidden();
    }
}

