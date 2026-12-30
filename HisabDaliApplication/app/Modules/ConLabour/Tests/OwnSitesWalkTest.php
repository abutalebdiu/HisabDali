<?php

namespace App\Modules\ConLabour\Tests;

use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\Voucher;
use App\Modules\ConLabour\Support\SheetWarnings;
use App\Modules\ConLabour\Support\Sheets;
use App\Modules\ConMaterials\Support\Materials;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\ConProjects\Tests\WalksPages;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.01 With "own sites only" no page of the panel names a site that is not one's own: the plain pages of the common groups and the pages of the entries themselves are opened by somebody with all rights of a manager who looks after one site. Added by hand (batch 51). */
class OwnSitesWalkTest extends TestCase
{
    use LabourSetup;
    use RefreshDatabase;
    use WalksPages;

    private const OTHER = 'আনিস ভাইয়ের বাড়ি';

    public function test_no_page_names_a_site_that_is_not_ones_own(): void
    {
        $supplier = $this->contractorParty('শাহজালাল ট্রেডার্স', '+8801711445577', 'supplier');
        foreach ([$this->school, $this->house] as $site) {
            $store = (string) Projects::store($site)->getKey();
            $this->post(route('panel.purchases.store'), ['voucher_date' => '2026-12-23', 'party_id' => (string) $supplier->getKey(), 'store_id' => $store, 'pay_mode' => 'due', 'notes' => $site->is($this->house) ? self::OTHER.' এর জন্য' : 'মাল',
                'lines' => [['item_id' => $this->cement->id, 'qty' => 10, 'unit_id' => $this->cement->base_unit_id, 'rate' => 500, 'operation_id' => (string) $site->operation_id]]])->assertSessionHasNoErrors();
            $this->post(route('panel.expenses.store'), ['voucher_date' => '2026-12-23', 'operation_id' => (string) $site->operation_id, 'notes' => $site->is($this->house) ? self::OTHER.' এর জন্য' : 'মাল', 'lines' => [['account_id' => (string) array_key_first(CategoryVouchers::pickers('expense')['categories']), 'amount' => '100']], 'paid_in_full' => '1', 'full_account_id' => $this->conCash])->assertSessionHasNoErrors();
            Materials::send($site, ['store_id' => (string) $this->mainStore->getKey(), 'day' => '2026-12-23', 'form_key' => (string) Str::uuid(), 'used' => true, 'rows' => [['item_id' => (string) $this->rod->id, 'qty' => '10', 'unit_id' => (string) $this->rod->base_unit_id]]], $this->conUserId);
        }
        $this->sheet([[$this->karim, 'half'], [$this->rafiq, 'full']], project: $this->house, day: '2026-12-22', yes: true);
        $this->sheet([[$this->karim, 'half']], project: $this->school, day: '2026-12-22', yes: true);
        $this->payAll([[$this->karim, 100]]);

        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $this->contractor->getKey())->where('key', 'data_entry')->firstOrFail();
        $role->syncPermissions(Permissions::templates()['manager']);
        ProjectSettings::save($this->contractor, ['own_sites' => true]);

        $links = $this->plainPages('audit-log|purchases|purchase_returns|expenses|incomes|stock|stores|lots|vouchers|journal|cashbook|parties|suppliers|con_[a-z_]+|reports|profit_loss|receivables|payments|activities|tasks|documents|items|notifications');
        foreach (Voucher::query()->withoutGlobalScope('business')->where('business_id', $this->contractor->getKey())->get() as $v) {
            $links[] = route('panel.vouchers.show', $v, false);
            $links[] = route('panel.vouchers.print', $v, false);
            $v->voucher_type === 'purchase' && array_push($links, route('panel.purchases.show', $v, false), route('panel.purchases.print', $v, false));
            $v->voucher_type === 'expense' && $links[] = route('panel.expenses.show', $v, false);
        }
        foreach (JournalEntry::query()->withoutGlobalScope('business')->where('business_id', $this->contractor->getKey())->get() as $e) {
            $links[] = route('panel.journal.show', $e, false);
        }
        foreach ([$supplier, $this->karim->party, $this->anis] as $party) {
            $links[] = route('panel.parties.show', $party, false);
        }
        foreach (['operation', 'store', 'party', 'item', 'voucher', 'asset'] as $by) {
            array_push($links, '/panel/reports/expense?group_by='.$by, '/panel/reports/stock?group_by='.$by, '/panel/reports/sales?group_by='.$by, '/panel/profit_loss?group_by='.$by);
        }
        $links[] = route('panel.stock.card', $this->cement, false);
        $links[] = route('panel.con_labour.day', [$this->school, '2026-12-22'], false);
        $links[] = route('panel.con_labour.sheet', ['project' => (string) $this->school->getKey(), 'day' => '2026-12-22'], false);
        $links[] = '/panel/notifications';

        $this->asSiteStaff();
        $this->assertSame([], $this->pagesThatName($links, [self::OTHER], 50));
        // Nor do the words of an entry go to the phone with it.
        $this->travel(1)->hours();
        $changes = $this->getJson(route('panel.api_sync_pull', ['entities' => 'voucher,ledger_entry', 'limit' => 500]))->assertOk()->json('changes');
        $this->assertStringContainsString(__('operations.not_yours'), (string) json_encode($changes['ledger_entry'], JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString(self::OTHER, (string) json_encode($changes, JSON_UNESCAPED_UNICODE));
    }

    public function test_a_worker_written_elsewhere_is_told_without_the_name_of_the_other_site(): void
    {
        $this->sheet([[$this->karim, 'half']], project: $this->house, day: '2026-12-22');
        $told = function (): string {
            try {
                Sheets::save($this->school, '2026-12-22', [(string) $this->karim->party_id => ['mark' => 'half']], [], ['key' => (string) Str::uuid(), 'yes' => false, 'rates' => true], (string) auth()->id());
            } catch (SheetWarnings $e) {
                return implode(' ', $e->words);
            }

            return '';
        };
        $this->assertStringContainsString(self::OTHER, $told());
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $this->asSiteStaff();
        $this->assertStringContainsString(__('con_labour.elsewhere'), $told());
        $this->assertStringNotContainsString(self::OTHER, $told());
    }
}
