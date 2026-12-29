<?php

namespace App\Modules\HotelStays\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelRooms\Support\HotelSettings;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M69.02 A booking as the page sends it, new or changed: days, people, rooms by their id with a price for one night. First made by hisab:crud, then changed by hand (batch 41): days, free rooms, prices and rights are checked again by Support\Stays. */
class HotelStayRequest extends FormRequest
{
    /** A mobile number belongs to the guest who booked: these words are printed. */
    private const NUMBER = 'not_regex:/[0০][1১][3-9৩-৯](?:[\s\-]*[0-9০-৯]){8}/u';

    /** The number of an identity paper (NID, birth registration, passport) is kept nowhere but behind PaperGate (HotelGuests): not in a name and not in words either. A booking number of an agent may look the same, so not asked there. */
    private const PAPER = 'not_regex:/\p{Nd}{10}|\p{Nd}{3}[\s.\-]\p{Nd}{3}[\s.\-]\p{Nd}{4}(?!\p{Nd})|[A-Za-z]{1,2}[\s\-]?\p{Nd}{7}/u';

    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['nights', 'adults', 'children', 'rooms.*.price'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'note', 'agent_ref', 'reason'];
    }

    public function rules(): array
    {
        $new = $this->isMethod('POST');
        $most = (int) HotelSettings::get('people_max');
        $agents = Schema::hasTable('hotel_agents') ? [Rule::exists('hotel_agents', 'id')->where('business_id', CurrentBusiness::id())] : ['prohibited'];

        return [
            'form_key' => [$new ? 'required' : 'nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'name' => ['nullable', ...self::noNumber(), ...FieldRules::shortText(100)],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['nullable', 'boolean'],
            'arrive_on' => ['required', 'date_format:Y-m-d'],
            'nights' => [$new ? 'required' : 'nullable', ...FieldRules::count(1, (int) HotelSettings::get('nights_max'))],
            'leave_on' => [$new ? 'nullable' : 'required', 'date_format:Y-m-d'],
            'adults' => ['required', ...FieldRules::count(1, $most)],
            'children' => ['nullable', ...FieldRules::count(0, $most)],
            'asked_by' => ['nullable', ...FieldRules::oneOf(HotelStay::ASKED_BY)],
            'agent_id' => ['nullable', 'uuid', ...$agents],
            'agent_ref' => ['nullable', self::NUMBER, ...FieldRules::shortText(60)],
            'note' => ['nullable', 'string', ...self::noNumber(), 'max:500'],
            'rooms' => ['nullable', 'array', 'max:'.HotelSettings::get('rooms_max')],
            'rooms.*' => ['array'],
            'rooms.*.on' => ['nullable', 'boolean'],
            'rooms.*.price' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.HotelSettings::get('price_max')],
            'fits' => ['nullable', 'boolean'],
            'reason' => ['nullable', ...self::noNumber(), ...FieldRules::shortText(200)],
            'desk' => ['nullable', 'boolean'],
        ];
    }

    /** As Stays::create() and Stays::change() take it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $rooms = [];

        foreach ((array) ($v['rooms'] ?? []) as $id => $row) {
            Str::isUuid($id) && ! empty($row['on']) && $rooms[] = ['room_id' => (string) $id, 'price_paisa' => filled($row['price'] ?? null) ? Money::toPaisa((string) $row['price']) : null];
        }

        $out = array_intersect_key($v, array_flip(['form_key', 'party_id', 'name', 'mobile', 'same_person', 'arrive_on', 'leave_on', 'nights', 'adults', 'asked_by', 'note', 'reason', 'agent_ref']));
        // Without the select of agents on the page nothing is said about one: what stands stays.
        array_key_exists('agent_id', $v) && $out['agent_id'] = $v['agent_id'];

        return $out + ['children' => (int) ($v['children'] ?? 0), 'rooms' => $rooms, 'fits' => ! empty($v['fits'])] + self::rights();
    }

    /** What this person may write about prices. @return array{sees: bool, own_price: bool} */
    public static function rights(): array
    {
        $sees = Access::allows('service.hotel.bill.view');

        return ['sees' => $sees, 'own_price' => $sees && Access::allows('service.hotel.bill.manage')];
    }

    /** For words about a booking, on this form and the others (moving, calling off): no mobile and no number of a paper. @return list<string> */
    public static function noNumber(): array
    {
        return [self::NUMBER, self::PAPER];
    }

    public function messages(): array
    {
        return array_fill_keys(['name.not_regex', 'note.not_regex', 'reason.not_regex', 'agent_ref.not_regex'], __('hotel_stays.errors.number_in_words'));
    }

    public function attributes(): array
    {
        $words = (array) __('hotel_stays.fields');

        return $words + ['rooms.*.price' => $words['price'], 'rooms.*.on' => $words['rooms']];
    }
}
