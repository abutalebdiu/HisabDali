<?php

namespace App\Modules\Sms\Tests;

use App\Modules\CoopMembers\Tests\CoopSetup;
use App\Modules\CoopSavings\Models\CoopSavingReminder;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The list of SMS names nobody of whom the reader may not see the thing the SMS is about, nor who is here only for a private role. Added by hand (batch 51). */
class SmsNamesTest extends TestCase
{
    use CoopSetup;
    use RefreshDatabase;

    private function wrote(string $purpose, Party $to, string $body, ?string $ref = null): SmsMessage
    {
        $sms = new SmsMessage;
        $sms->forceFill(['business_id' => $this->coop->getKey(), 'party_id' => $to->getKey(), 'mobile' => '+8801711000777', 'body' => $body, 'segments' => 1, 'purpose' => $purpose, 'status' => SmsMessage::SENT, 'ref_type' => $ref, 'ref_id' => null])->save();

        return $sms;
    }

    public function test_who_may_not_see_members_is_not_told_whom_an_sms_went_to(): void
    {
        $this->setUpCoop();
        $member = $this->members[1];
        $customer = new Party(['name' => 'মুদি দোকান']);
        $customer->forceFill(['business_id' => $this->coop->getKey()])->save();
        $customer->allRoles()->create(['role_key' => 'customer', 'business_id' => $this->coop->getKey()]);
        $all = [
            $this->wrote('dues_reminder', $member, 'সঞ্চয়ের ৳২০০ বাকি', (new CoopSavingReminder)->getMorphClass()),
            $this->wrote('coop_statement', $member, 'আপনার হিসাব ৳৯৯৯'),
            $this->wrote('meeting_notice', $member, 'সভা শুক্রবার'),
        ];
        $this->wrote('dues_reminder', $customer, 'দোকানের বাকি ৳৫০');

        $this->get(route('panel.sms.index'))->assertOk()->assertSee($member->name)->assertSee('সভা শুক্রবার');

        // Reads the list of SMS, but neither members nor savings nor passbooks.
        $this->asCoopStaff('data_entry', array_values(array_filter(\App\Support\Access\Permissions::templates()['data_entry'], fn (string $k) => str_starts_with($k, 'community.'))), ['core.notification.sms.view', 'core.party.party.update']);
        $page = $this->get(route('panel.sms.index'))->assertOk()->assertSee('মুদি দোকান')->assertSee('দোকানের বাকি')->assertSee(__('payroll.hidden_person'));
        foreach ([$member->name, 'সঞ্চয়ের ৳২০০', '৳৯৯৯', 'সভা শুক্রবার'] as $not) {
            $page->assertDontSee($not);
        }
        foreach ($all as $sms) {
            $this->get(route('panel.sms.show', $sms))->assertOk()->assertDontSee($member->name)->assertDontSee('সভা শুক্রবার')->assertDontSee('১১০০০৭৭৭');
        }
        // Nor can she be looked for: the search answers nothing instead of a row without a name.
        $this->get(route('panel.sms.index', ['q' => 'শুক্রবার']))->assertOk()->assertDontSee(__('payroll.hidden_person'));
        $this->get(route('panel.sms.index', ['q' => 'দোকানের']))->assertOk()->assertSee('মুদি দোকান');
    }
}
