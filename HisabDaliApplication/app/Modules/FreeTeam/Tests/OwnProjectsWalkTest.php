<?php

namespace App\Modules\FreeTeam\Tests;

use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\Voucher;
use App\Modules\ConProjects\Tests\WalksPages;
use App\Modules\FreeMoney\Support\WalletBook;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47 With "own projects only" no page names a project that is not one's own, also for a role the owner made himself with wallets and the team in it. Added by hand (batch 51). */
class OwnProjectsWalkTest extends TestCase
{
    use RefreshDatabase;
    use TeamSetup;
    use WalksPages;

    private const OTHERS = ['Shop website', 'স্কুলের ওয়েবসাইট'];

    public function test_no_page_names_a_project_that_is_not_ones_own(): void
    {
        foreach ([$this->website, $this->support] as $project) {
            $this->post(route('panel.expenses.store'), ['voucher_date' => '2026-12-23', 'operation_id' => (string) $project->getKey(), 'lines' => [['account_id' => (string) array_key_first(CategoryVouchers::pickers('expense')['categories']), 'amount' => '100']], 'paid_in_full' => '1', 'full_account_id' => $this->freeCash])->assertSessionHasNoErrors();
        }
        $this->agreed($this->roni, $this->website);
        $this->agreed($this->tania, $this->support, ['what' => 'Icons']);
        $this->earned($this->roni, $this->website, ['amount' => 900_00]);
        $this->earned($this->tania, $this->support, ['amount' => 700_00]);
        $this->freeHours($this->website, 90, approved: true);
        $run = $this->paid([(string) $this->roni->getKey() => 300]);
        $wallet = WalletBook::open($this->agency, ['form_key' => (string) Str::uuid(), 'name' => 'Upwork', 'kind' => 'marketplace', 'currency' => 'USD', 'opening' => 500_00, 'opening_rate' => '120', 'opening_day' => '2026-12-01'], $this->freeUserId);
        WalletBook::fee($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 10_00, 'day' => '2026-12-10', 'project_id' => (string) $this->website->getKey()], $this->freeUserId);

        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $this->agency->getKey())->where('key', 'data_entry')->firstOrFail();
        $role->syncPermissions(array_values(array_diff(Permissions::templates()['manager'], [Projects::MANAGE])));
        $this->freeSet(['own_projects' => true]);

        $links = $this->plainPages('audit-log|expenses|incomes|vouchers|journal|cashbook|parties|free_[a-z_]+|reports|profit_loss|receivables|payments|activities|tasks|documents|notifications');
        foreach (Voucher::query()->withoutGlobalScope('business')->where('business_id', $this->agency->getKey())->get() as $v) {
            $links[] = route('panel.vouchers.show', $v, false);
            $v->voucher_type === 'expense' && $links[] = route('panel.expenses.show', $v, false);
        }
        foreach (JournalEntry::query()->withoutGlobalScope('business')->where('business_id', $this->agency->getKey())->get() as $e) {
            $links[] = route('panel.journal.show', $e, false);
        }
        foreach ([$this->tania, $this->roni] as $person) {
            array_push($links, route('panel.free_team.person', $person, false), route('panel.free_team.earn', $person, false), route('panel.parties.show', $person->party_id, false));
        }
        foreach (['operation', 'party', 'project', 'person', 'month'] as $by) {
            array_push($links, '/panel/reports/expense?group_by='.$by, '/panel/profit_loss?group_by='.$by, '/panel/free_team/report?by='.$by);
        }
        array_push($links, route('panel.free_wallets.show', $wallet, false), route('panel.free_wallets.write', [$wallet, 'fee'], false), route('panel.free_team.payment', $run, false), route('panel.free_team.slip', $run->payments()->firstOrFail(), false));

        $this->asFreeStaff();
        $this->assertSame([], $this->pagesThatName($links, self::OTHERS, 40));
    }
}
