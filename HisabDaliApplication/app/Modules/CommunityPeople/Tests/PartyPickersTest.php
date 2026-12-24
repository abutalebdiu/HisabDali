<?php

namespace App\Modules\CommunityPeople\Tests;

use App\Models\Asset;
use App\Models\Role;
use App\Modules\AiQuestions\Support\QuestionNames;
use App\Modules\Cheques\Models\Cheque;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M10, M48, M49 The lists to pick from in the older forms name no donor and no member to who may not see those lists. Added by hand (batch 30). */
class PartyPickersTest extends TestCase
{
    use MosqueSetup;
    use RefreshDatabase;

    private const MORE = ['core.ledger.cheque.view', 'core.ledger.cheque.create', 'core.ledger.cheque.update', 'core.ledger.loan.view', 'core.ledger.loan.create', 'core.report.expense.view', 'core.report.sales.view', 'core.ledger.voucher.view', 'core.asset.asset.view', 'core.asset.asset.create', 'core.asset.asset.update'];

    private const PRIVATE = ['community.mosque.member.view', 'community.mosque.donor.view', 'community.association.member.view'];

    /** Donor, member, somebody who is a customer too, a supplier. @var array<string, Party> */
    private array $people;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMosque();
        $this->people = [
            'donor' => $this->person('দাতা কামরুল', '+8801711000001', ['donor']),
            'member' => $this->person('সদস্য মতিন', '+8801711000002', ['member']),
            'both' => $this->person('ক্রেতা রহিম', '+8801711000003', ['donor', 'customer']),
            'supplier' => $this->person('দোকানি হাসান', '+8801711000004', ['supplier']),
        ];
        People::anonymous($this->mosque, $this->mosqueUserId);
    }

    /** The clerk, with the rights of these forms, with or without those of the lists of people. */
    private function asClerk(bool $private): void
    {
        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $this->mosque->getKey())->where('key', 'data_entry')->firstOrFail();
        $role->syncPermissions(array_values(array_unique([...array_diff($role->permissionKeys(), self::PRIVATE), ...self::MORE, ...($private ? self::PRIVATE : [])])));
        $this->asMosqueStaff();
    }

    /** @return list<string> */
    private function ids(string ...$who): array
    {
        return array_map(fn (string $w) => (string) $this->people[$w]->getKey(), $who);
    }

    public function test_one_rule_for_all_pickers(): void
    {
        $this->asClerk(false);
        $this->assertEqualsCanonicalizing($this->ids('both', 'supplier'), Party::query()->pickable()->pluck('id')->all());
        $this->assertEqualsCanonicalizing($this->ids('both', 'supplier', 'member'), Party::query()->pickable($this->ids('member')[0])->pluck('id')->all());
        $this->assertEqualsCanonicalizing($this->ids('both', 'supplier'), array_keys(CategoryVouchers::pickers('expense')['parties']));
        $this->assertEqualsCanonicalizing($this->ids('both', 'supplier'), array_keys(SalesForms::partyOptions()));
        $this->assertSame($this->ids('both'), array_keys(Suppliers::options()['others']));
        $this->assertFalse(QuestionNames::belongs($this->mosque, 'party', $this->ids('donor')[0]));
        $this->assertTrue(QuestionNames::belongs($this->mosque, 'party', $this->ids('both')[0]));

        $this->asClerk(true);
        $this->assertEqualsCanonicalizing($this->ids('both', 'supplier', 'donor', 'member'), Party::query()->pickable()->pluck('id')->all());
        $this->people['supplier']->forceFill(['status' => Party::ARCHIVED])->save();
        $this->assertNotContains($this->ids('supplier')[0], Party::query()->pickable()->pluck('id')->all());
    }

    public function test_the_forms_name_no_donor_or_member_without_the_permission(): void
    {
        $pages = [route('panel.expenses.create'), route('panel.incomes.create'), route('panel.cheques.create'), route('panel.loans.create'), route('panel.vouchers.index'), route('panel.documents.create'), route('panel.reports.expense'), route('panel.assets.create', ['type' => 'building'])];
        $this->asClerk(false);

        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertDontSee('দাতা কামরুল')->assertDontSee('সদস্য মতিন')->assertSee('ক্রেতা রহিম');
        }
        // An address or a forged form does not bring one back.
        $this->get(route('panel.expenses.create', ['party' => $this->ids('donor')[0]]))->assertOk()->assertDontSee('দাতা কামরুল');

        $this->asClerk(true);
        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertSee('দাতা কামরুল')->assertSee('সদস্য মতিন')->assertDontSee(__('community_people.anonymous'));
        }
    }

    /** The page of the dues of one person names no donor to who may not see that list, unless something is owed. */
    public function test_the_pages_of_dues_name_no_donor(): void
    {
        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $this->mosque->getKey())->where('key', 'data_entry')->firstOrFail();
        $role->syncPermissions(array_values(array_unique([...array_diff($role->permissionKeys(), self::PRIVATE), 'core.ledger.dues.view', 'core.party.reminder.create'])));
        $this->asMosqueStaff();
        [$donor, $shop] = $this->ids('donor', 'supplier');

        $this->get(route('panel.dues.show', $donor))->assertNotFound();
        $this->get(route('panel.dues_first.show', $donor))->assertNotFound();
        $this->get(route('panel.dues.show', $shop))->assertOk()->assertSee('দোকানি হাসান');
        $this->get(route('panel.dues_first.show', $shop))->assertRedirect(route('panel.dues_first.index'));

        \App\Modules\Ledger\Support\Posting::post($this->mosque, '2026-12-23', [['account' => '1100', 'debit' => 50000, 'party_id' => $donor], ['account' => '3030', 'credit' => 50000]], ['type' => 'test', 'id' => (string) \Illuminate\Support\Str::uuid()], memo: 'due');
        $this->get(route('panel.dues.show', $donor))->assertOk();
    }

    public function test_a_record_keeps_the_person_it_has(): void
    {
        $this->post(route('panel.cheques.store'), ['direction' => 'received', 'party_id' => $this->ids('donor')[0], 'bank_name' => 'সোনালী ব্যাংক', 'branch' => 'সদর', 'cheque_no' => '1234567', 'amount' => '500', 'cheque_date' => '2026-12-23', 'entry_date' => '2026-12-23'])->assertSessionHasNoErrors();
        $cheque = Cheque::query()->sole();
        $asset = Asset::query()->forceCreate(['business_id' => $this->mosque->getKey(), 'asset_type' => 'building', 'code' => 'BD-01', 'name' => 'মসজিদ ঘর', 'ownership' => 'own', 'owner_party_id' => $this->ids('member')[0]]);
        $this->asClerk(false);

        $this->get(route('panel.cheques.edit', $cheque))->assertOk()->assertSee('value="'.$cheque->party_id.'" selected', false)->assertDontSee('সদস্য মতিন');
        $this->get(route('panel.assets.edit', $asset))->assertOk()->assertSee('সদস্য মতিন')->assertDontSee('দাতা কামরুল');
    }
}
