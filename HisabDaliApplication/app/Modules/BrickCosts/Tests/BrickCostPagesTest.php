<?php

namespace App\Modules\BrickCosts\Tests;

use App\Models\Voucher;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\BrickSeasons\Tests\KilnSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.02 The pages of the costs: forms with Bangla digits, the report on paper and in Excel, rights, another kiln. Added by hand (batch 42). */
class BrickCostPagesTest extends TestCase
{
    use KilnSetup, RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(string $season, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'season' => $season, 'day' => '2027-01-14', 'kind' => 'coal', 'sum' => '১৫,০০০', 'qty' => '১.৫', 'unit' => 'ton', 'pay' => 'now', 'account_id' => $this->cash()];
    }

    public function test_costs_from_the_form_to_the_report(): void
    {
        $this->actingAs($this->user);
        $this->cashIn();
        $old = $this->season('2025-26', '2025-11-01');
        $this->post(route('panel.brick_costs.store'), $this->form((string) $old->operation_id, ['sum' => '100']))->assertSessionHasNoErrors();
        Seasons::close($old, null);
        $s = $this->season();
        $op = (string) $s->operation_id;
        $this->clean($this->get(route('panel.brick_costs.create', ['kind' => 'coal'])))->assertSee('value="'.$op.'" selected', false);
        $this->post(route('panel.brick_costs.store'), $this->form($op, ['unit' => '']))->assertSessionHasErrors('unit');
        $this->post(route('panel.brick_costs.store'), $this->form($op, ['pay' => 'owed']))->assertSessionHasErrors('who');
        $form = $this->form($op);
        $this->post(route('panel.brick_costs.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.brick_costs.index', ['season' => $op]));
        $this->post(route('panel.brick_costs.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.brick_costs.store'), $this->form($op, ['kind' => 'soil', 'pay' => 'owed', 'who' => 'Soil man', 'more' => '1', 'qty' => '', 'unit' => '']))->assertRedirect(route('panel.brick_costs.create', ['season' => $op]));
        $this->assertSame([1510000, 1500000], [$this->net('5951'), $this->net('5952')]);
        $this->clean($this->get(route('panel.brick_costs.index')))->assertSee('৳৩০,০০০.০০')->assertSee('৳১০,০০০.০০')->assertSee('Soil man');
        $this->clean($this->get(route('panel.brick_costs.index', ['kind' => 'coal'])))->assertDontSee('Soil man');
        $this->clean($this->get(route('panel.brick_costs.report')))->assertSee('2025-26');

        foreach (['kind', 'month', 'lot'] as $by) {
            $this->clean($this->get(route('panel.brick_costs.report', ['by' => $by, 'season' => $op])));
            $this->clean($this->get(route('panel.brick_costs.print', ['by' => $by, 'season' => $op])));
            $this->get(route('panel.brick_costs.export', ['by' => $by, 'season' => $op]))->assertOk()->assertDownload();
        }

        $v = Voucher::query()->withoutGlobalScopes()->where('operation_id', $op)->where('due_paisa', '>', 0)->sole();
        $this->post(route('panel.brick_costs.undo', $v), ['why' => 'wrong'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->net('5952'));
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'commerce.brick%')->whereRaw("(summary like '%15000%' or summary like '%১৫,০০০%')")->count());
    }

    public function test_every_page_in_english(): void
    {
        $this->actingAs($this->user);
        foreach (['index', 'create', 'use', 'report'] as $page) {
            $this->english(route('panel.brick_costs.'.$page));
        }

        $this->cashIn();
        $s = $this->season();
        $this->post(route('panel.brick_costs.store'), $this->form((string) $s->operation_id));
        foreach (['index', 'create', 'use', 'report'] as $page) {
            $this->english(route('panel.brick_costs.'.$page));
        }

        $this->english(route('panel.brick_costs.report', ['by' => 'month']));
        // The purchase of goods opens without the module of purchases: coal can be kept in the stock.
        $this->get(route('panel.purchases.create'))->assertOk();
    }

    public function test_rights_and_another_kiln(): void
    {
        $this->actingAs($this->user);
        $this->cashIn();
        $s = $this->season();
        $this->post(route('panel.brick_costs.store'), $this->form((string) $s->operation_id));
        $v = Voucher::query()->withoutGlobalScopes()->where('voucher_type', 'expense')->sole();
        $this->only(['commerce.brick.season.view']);

        foreach (['index', 'create', 'report', 'print', 'export', 'use'] as $page) {
            $this->get(route('panel.brick_costs.'.$page))->assertForbidden();
        }

        $this->only(['commerce.brick.cost.record', 'commerce.brick.season.view']);
        $this->clean($this->get(route('panel.brick_costs.create')));
        $this->get(route('panel.brick_costs.index'))->assertForbidden();
        $this->post(route('panel.brick_costs.undo', $v), ['why' => 'wrong'])->assertSessionHas('error');
        $this->assertTrue($v->fresh()->isPosted());

        [$other, $kiln] = $this->owner('brick');
        $this->modulesOn(['M72', 'M41'], $kiln);
        $this->actingAs($other);
        $this->freshAccess();
        $this->post(route('panel.brick_costs.undo', $v), ['why' => 'wrong'])->assertNotFound();
        $this->post(route('panel.brick_costs.store'), $this->form((string) $s->operation_id))->assertSessionHas('error');
        $this->get(route('panel.brick_costs.index', ['season' => $s->operation_id]))->assertOk()->assertDontSee('15,000')->assertDontSee('১৫,০০০');
    }
}
