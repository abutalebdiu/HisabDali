<?php

namespace App\Modules\SalonCustomers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\SalonCustomers\Models\SalonCustomerNote;
use App\Modules\SalonCustomers\Requests\CareRequest;
use App\Modules\SalonCustomers\Requests\CustomerNoteRequest;
use App\Modules\SalonCustomers\Requests\SmsAgreeRequest;
use App\Modules\SalonCustomers\Requests\UsualRequest;
use App\Modules\SalonCustomers\Support\CustomerException;
use App\Modules\SalonCustomers\Support\CustomerList;
use App\Modules\SalonCustomers\Support\CustomerPage;
use App\Modules\SalonCustomers\Support\Customers;
use App\Modules\SalonCustomers\Support\CustomerSettings;
use App\Modules\SalonReminders\Support\Reminders;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M42.06 The customers of a salon and the history of each. Who may not see
 * bills sees no money; "take care" (health data) is shown and written only
 * with service.salon.customer.manage. Added by hand (batch 26).
 */
class SalonCustomerController extends Controller
{
    /** Money of a customer. */
    public const MONEY = 'service.salon.bill.view';

    public const MANAGE = 'service.salon.customer.manage';

    public function index(Request $request): View
    {
        $money = Access::allows(self::MONEY);
        $search = mb_substr(trim((string) $request->query('q')), 0, 60);
        $away = (int) BanglaInput::digits((string) $request->query('away'));
        $away = $away >= 1 && $away <= 3650 ? $away : null;
        $sort = (string) $request->query('sort');
        $sort = in_array($sort, CustomerList::SORTS, true) && ($money || $sort !== 'paisa') ? $sort : 'last';

        return view('salon_customers::customers.index', [
            'customers' => CustomerList::query(CurrentBusiness::get(), $search, $away, $sort)->paginate((int) CustomerSettings::get('per_page'))->withQueryString(),
            'search' => $search, 'away' => $away, 'sort' => $sort, 'money' => $money, 'today' => CustomerSettings::today(),
        ]);
    }

    public function show(Party $party): View
    {
        $business = CurrentBusiness::get();
        $money = Access::allows(self::MONEY);
        $manage = Access::allows(self::MANAGE);
        $dues = Access::allows('core.party.ledger.view');

        return view('salon_customers::customers.show', [
            'party' => $party, 'money' => $money, 'manage' => $manage, 'today' => CustomerSettings::today(),
            'about' => Customers::of($business, (string) $party->getKey())?->load(['usualStaff.party', 'usualService.item', 'smsBy', 'careBy']),
            'sums' => CustomerPage::sums($business, $party), 'mostly' => CustomerPage::mostly($business, $party),
            'ahead' => CustomerPage::ahead($business, $party), 'past' => CustomerPage::past($business, $party),
            'packages' => CustomerPage::packages($business, $party), 'card' => CustomerPage::card($business, $party),
            'due' => $dues ? PartyBalances::receivable((string) $business->getKey(), (string) $party->getKey()) : null,
            'notes' => Customers::notesOf($business, $party)->with('writer')->orderByDesc('day')->orderByDesc('created_at')->get(),
            'told' => Reminders::rows($business)->with('by')->where('party_id', $party->getKey())->orderByDesc('day')->orderByDesc('created_at')->limit(5)->get(),
            'services' => $manage ? Services::active($business) : collect(), 'staff' => $manage ? Staff::active($business) : collect(),
        ]);
    }

    public function usual(UsualRequest $request, Party $party): RedirectResponse
    {
        return $this->do($party, 'usual', fn () => Customers::usual(CurrentBusiness::get(), $party, $request->validated('usual_staff_id'), $request->validated('usual_service_id')));
    }

    public function care(CareRequest $request, Party $party): RedirectResponse
    {
        return $this->do($party, 'care', fn () => Customers::care(CurrentBusiness::get(), $party, $request->validated('care_text'), $request->boolean('care_wanted'), (string) $request->user()->getKey()));
    }

    public function dropCare(Party $party): RedirectResponse
    {
        return $this->do($party, 'care', fn () => Customers::care(CurrentBusiness::get(), $party, null, false, null), 'care_gone');
    }

    public function agree(SmsAgreeRequest $request, Party $party): RedirectResponse
    {
        return $this->do($party, 'sms', fn () => Customers::agree(CurrentBusiness::get(), $party, (string) $request->validated('sms_how'), (string) $request->user()->getKey()), 'sms_yes');
    }

    public function endSms(Party $party): RedirectResponse
    {
        return $this->do($party, 'sms', fn () => Customers::endSms(CurrentBusiness::get(), $party), 'sms_no');
    }

    public function note(CustomerNoteRequest $request, Party $party): RedirectResponse
    {
        return $this->do($party, 'notes', fn () => Customers::note(CurrentBusiness::get(), $party, (string) $request->validated('kind'), (string) $request->validated('body'), (string) $request->user()->getKey()), 'note');
    }

    public function dropNote(Party $party, SalonCustomerNote $note): RedirectResponse
    {
        abort_unless($note->party_id === $party->getKey(), 404);

        return $this->do($party, 'notes', fn () => Customers::dropNote(CurrentBusiness::get(), $party, $note), 'note_gone');
    }

    /** The customer asked for it: everything written about the person here goes. */
    public function forget(Party $party): RedirectResponse
    {
        return $this->do($party, 'notes', fn () => Customers::forgetNotes(CurrentBusiness::get(), $party), 'forgotten');
    }

    private function do(Party $party, string $part, \Closure $do, ?string $done = null): RedirectResponse
    {
        $back = redirect()->route('panel.salon_customers.show', $party)->withFragment($part);

        try {
            $do();
        } catch (CustomerException $e) {
            return $back->withInput(request()->except('care_text'))->withErrors([$e->field => $e->userMessage()]);
        }

        return $back->with('success', __('salon_customers.done.'.($done ?? $part), ['name' => $party->name]));
    }
}
