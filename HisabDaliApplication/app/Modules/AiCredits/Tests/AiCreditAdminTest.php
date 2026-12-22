<?php

namespace App\Modules\AiCredits\Tests;

use App\Models\AuditLog;
use App\Modules\AiCredits\Database\Seeders\AiCreditPackSeeder;
use App\Modules\AiCredits\Models\AiCreditGrant;
use App\Modules\AiCredits\Models\AiCreditPack;
use App\Modules\AiCredits\Support\AiCreditSettings;
use App\Modules\AiCredits\Support\AiCreditWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M32.07 Admin pages of AI credit: packs, free credit and corrections, the
 * wallets and the settings, and who may open them. Written by hand in batch
 * 11; not run yet (no vendor/ in the build box).
 */
class AiCreditAdminTest extends TestCase
{
    use AiCreditTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        AiCreditSettings::flush();
        parent::tearDown();
    }

    private function packForm(array $over = []): array
    {
        return array_merge(['name_bn' => '১০০ ক্রেডিট', 'name_en' => '100 credits', 'credits' => '১০০', 'bonus_credits' => '', 'price' => '১০০', 'sort' => ''], $over);
    }

    public function test_packs_are_added_changed_archived_and_restored(): void
    {
        $this->signInAdmin(['finance']);

        $this->post(route('admin.ai_credit_packs.store'), $this->packForm())->assertSessionHasNoErrors();
        $pack = AiCreditPack::query()->sole();
        $this->assertSame([100, 0, 10000], [(int) $pack->credits, (int) $pack->bonus_credits, (int) $pack->price_paisa]);

        $this->post(route('admin.ai_credit_packs.store'), $this->packForm(['name_en' => 'Other']))->assertSessionHasErrors('name_bn');
        $this->put(route('admin.ai_credit_packs.update', $pack), $this->packForm(['price' => '90', 'bonus_credits' => '5']))->assertSessionHasNoErrors();
        $this->assertSame(105, $pack->fresh()->totalCredits());

        $this->patch(route('admin.ai_credit_packs.archive', $pack));
        $this->assertSame(AiCreditPack::ARCHIVED, $pack->fresh()->status);

        // The name was taken meanwhile: the old pack stays archived.
        $this->post(route('admin.ai_credit_packs.store'), $this->packForm())->assertSessionHasNoErrors();
        $this->patch(route('admin.ai_credit_packs.restore', $pack))->assertSessionHas('error');
        $this->assertSame(AiCreditPack::ARCHIVED, $pack->fresh()->status);

        foreach (['index', 'create'] as $page) {
            $this->get(route('admin.ai_credit_packs.'.$page))->assertOk();
        }
        $this->get(route('admin.ai_credit_packs.show', $pack))->assertOk();
        $this->get(route('admin.ai_credit_packs.edit', $pack))->assertOk();
    }

    public function test_free_credit_and_corrections_change_the_balance_with_a_reason(): void
    {
        ['business' => $business] = $this->signInOwner();
        $this->signInAdmin(['super']);
        $give = fn (string $kind, string $credits, string $reason = 'পাইলটে যোগ দেওয়ার জন্য') => $this->post(route('admin.ai_credit_grants.store'),
            ['business_id' => $business->getKey(), 'kind' => $kind, 'credits' => $credits, 'reason' => $reason]);

        $give('grant', '৫০', '')->assertSessionHasErrors('reason');
        $give('grant', '৫০')->assertSessionHasNoErrors();
        $give('take', '60')->assertSessionHasErrors('credits');
        $give('take', '20')->assertSessionHasNoErrors();
        $give('add', '5')->assertSessionHasNoErrors();

        $this->assertSame(35, AiCreditWallet::balance($business));
        $this->assertSame(3, AiCreditGrant::query()->count());
        $this->assertSame(3, AuditLog::query()->where('event', 'platform.billing.ai_credit_grant.created')->count());

        $this->get(route('admin.ai_credit_grants.index'))->assertOk()->assertSee($business->name);
        $this->get(route('admin.ai_credit_grants.create', ['business' => $business->getKey()]))->assertOk();
        $this->get(route('admin.ai_credit_wallets.index'))->assertOk()->assertSee($business->name);
        $this->get(route('admin.ai_credit_wallets.show', $business))->assertOk()->assertSee(__('ai_credits.reasons.correction'));
    }

    public function test_settings_change_with_a_reason_and_a_blank_feature_uses_the_usual_cost(): void
    {
        $this->signInAdmin(['super']);
        $this->get(route('admin.ai_credit_settings.edit'))->assertOk();

        $form = ['selling' => '1', 'default_cost' => '২', 'costs' => ['entry_draft' => ''], 'low_balance_alert' => '20'];
        $this->put(route('admin.ai_credit_settings.update'), $form)->assertSessionHasErrors('change_reason');
        $this->put(route('admin.ai_credit_settings.update'), $form + ['change_reason' => 'খরচ বেড়েছে'])->assertSessionHas('success');

        $this->assertSame(2, AiCreditSettings::cost('entry_draft'));
        $this->assertSame(20, (int) AiCreditSettings::get('low_balance_alert'));
        $this->put(route('admin.ai_credit_settings.update'), ['default_cost' => '0'] + $form + ['change_reason' => 'ভুল'])->assertSessionHasErrors('default_cost');
    }

    public function test_support_cannot_open_the_pages_and_operations_may_only_look(): void
    {
        $this->signInAdmin(['support']);
        $this->get(route('admin.ai_credit_packs.index'))->assertForbidden();

        $this->signInAdmin(['operations']);
        $this->get(route('admin.ai_credit_packs.index'))->assertOk();
        $this->post(route('admin.ai_credit_packs.store'), $this->packForm())->assertForbidden();
        $this->get(route('admin.ai_credit_grants.create'))->assertForbidden();
    }

    public function test_the_starting_packs_are_added_once(): void
    {
        $this->seed(AiCreditPackSeeder::class);
        $this->seed(AiCreditPackSeeder::class);

        $this->assertSame(count(AiCreditPackSeeder::PACKS), AiCreditPack::query()->count());
    }
}
