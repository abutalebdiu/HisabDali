<?php

namespace App\Modules\EventBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Models\EventBookingLine;
use App\Modules\EventBookings\Support\EventSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M68.01 A booking as the page sends it: a new one, or a change with its lines by their id. First made by hisab:crud, then changed by hand (batch 40): prices, rights, the hall and the day are checked again by Support\Bookings. */
class EventBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['guests', 'charged_guests', 'hall_rate', 'packages.*.rate', 'extras.*.rate', 'extras.*.qty', 'lines.*.rate', 'lines.*.qty', 'discount_value', 'paid'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'title', 'place', 'note', 'reason', 'extras.*.name', 'lines.*.name'];
    }

    public function rules(): array
    {
        $new = $this->isMethod('POST');
        // Only another row (without the script): nothing has to be there yet.
        $need = $new && ! $this->boolean('more') ? 'required' : 'nullable';
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.EventSettings::get('rate_max')];
        $count = ['nullable', ...FieldRules::count(0, (int) EventSettings::get('guests_max'))];
        $time = ['nullable', 'string', 'regex:/^([01]?\d|2[0-3]):[0-5]\d(:\d\d)?$/'];
        $units = [EventBookingLine::PER_GUEST, EventBookingLine::FIXED];
        // A mobile number belongs to the customer: these words are printed for the kitchen and the decorator.
        $number = 'not_regex:/[0০][1১][3-9৩-৯](?:[\s\-]*[0-9০-৯]){8}/u';

        return [
            'form_key' => [$new ? 'required' : 'nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'name' => ['nullable', ...FieldRules::shortText(100)],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['nullable', 'boolean'],
            'title' => [$need, $number, ...FieldRules::shortText(120)],
            'occasion' => ['nullable', ...FieldRules::oneOf(EventBooking::OCCASIONS)],
            'wants' => ['nullable', 'array', 'max:3'],
            'wants.*' => ['string', Rule::in(EventBooking::WANTS)],
            'hall_id' => ['nullable', 'string', 'max:40'],
            'place' => ['nullable', $number, ...FieldRules::shortText(300)],
            'event_on' => [$need, 'date_format:Y-m-d'],
            'shift_id' => ['nullable', 'uuid'],
            'starts_at' => $time,
            'ends_at' => $time,
            'guests' => $count,
            'charged_guests' => $count,
            'note' => ['nullable', 'string', $number, 'max:500'],
            'hold' => ['nullable', 'boolean'],
            'held_until' => ['nullable', 'date_format:Y-m-d'],
            'hall_rate' => $money,
            'packages' => ['nullable', 'array', 'max:'.EventSettings::get('packages_max')],
            'packages.*' => ['array'],
            'packages.*.package_id' => ['nullable', 'uuid'],
            'packages.*.rate' => $money,
            'extras' => ['nullable', 'array', 'max:'.EventSettings::get('extras_max')],
            'extras.*' => ['array'],
            'extras.*.name' => ['nullable', ...FieldRules::shortText(120)],
            'extras.*.unit' => ['nullable', 'string', Rule::in($units)],
            'extras.*.qty' => $count,
            'extras.*.rate' => $money,
            'lines' => ['nullable', 'array', 'max:40'],
            'lines.*' => ['array'],
            'lines.*.name' => ['nullable', ...FieldRules::shortText(120)],
            'lines.*.qty' => $count,
            'lines.*.rate' => $money,
            'lines.*.gone' => ['nullable', 'boolean'],
            'discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])],
            'discount_value' => $money,
            'fits' => ['nullable', 'boolean'],
            'paid' => $money,
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** As Bookings::create() takes it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();

        return array_intersect_key($v, array_flip(['form_key', 'party_id', 'name', 'mobile', 'same_person', 'account_id'])) + $this->facts($v) + ['hold' => ! empty($v['hold']), 'held_until' => $v['held_until'] ?? null, 'amount' => Access::allows('service.events.money.take') ? ($v['paid'] ?? null) : null];
    }

    /** As Bookings::change() takes it. @return array<string, mixed> */
    public function changes(): array
    {
        $v = $this->validated();
        $lines = [];

        foreach ((array) ($v['lines'] ?? []) as $id => $row) {
            $lines[(string) $id] = ['gone' => ! empty($row['gone']), 'name' => $row['name'] ?? null, 'qty' => $row['qty'] ?? null] + $this->price($row['rate'] ?? null);
        }

        return ['lines' => $lines, 'reason' => $v['reason'] ?? null] + (array_key_exists('held_until', $v) ? ['held_until' => $v['held_until']] : []) + $this->facts($v);
    }

    /** @return array<string, mixed> */
    private function facts(array $v): array
    {
        $sees = Access::allows('service.events.money.view');
        $out = array_intersect_key($v, array_flip(['title', 'occasion', 'event_on', 'shift_id', 'starts_at', 'ends_at', 'guests', 'charged_guests', 'place', 'note']));
        $out += ['wants' => $v['wants'] ?? [], 'hall_id' => ($v['hall_id'] ?? '') === 'outside' ? null : ($v['hall_id'] ?? null), 'fits' => ! empty($v['fits']), 'sees' => $sees, 'own_price' => $sees && Access::allows('service.events.money.manage'), 'packages' => [], 'extras' => []];

        foreach ((array) ($v['packages'] ?? []) as $at => $row) {
            filled($row['package_id'] ?? null) && $out['packages'][] = ['at' => $at, 'package_id' => $row['package_id']] + $this->price($row['rate'] ?? null);
        }

        foreach ((array) ($v['extras'] ?? []) as $at => $row) {
            $out['extras'][] = ['at' => $at, 'name' => $row['name'] ?? null, 'unit' => $row['unit'] ?? null, 'qty' => $row['qty'] ?? null] + $this->price($row['rate'] ?? null);
        }

        filled($v['hall_rate'] ?? null) && $out['hall_rate_paisa'] = Money::toPaisa((string) $v['hall_rate']);

        // Without the sums on the page nothing is said about a discount: what stands stays.
        return $sees ? $out + ['discount_type' => $v['discount_type'] ?? 'amount', 'discount_value' => $v['discount_value'] ?? null] : $out;
    }

    /** @return array{rate_paisa?: int} */
    private function price(mixed $taka): array
    {
        return filled($taka) ? ['rate_paisa' => Money::toPaisa((string) $taka)] : [];
    }

    /** A change that is refused goes back to its form, also from the page of what would change. */
    protected function getRedirectUrl()
    {
        return $this->isMethod('PUT') ? route('panel.event_bookings.edit', $this->route('eventBooking')) : parent::getRedirectUrl();
    }

    public function messages(): array
    {
        return array_fill_keys(['title.not_regex', 'place.not_regex', 'note.not_regex'], __('event_bookings.errors.number_in_words'));
    }

    public function attributes(): array
    {
        $words = (array) __('event_bookings.fields');

        return $words + ['packages.*.package_id' => $words['package_id'], 'packages.*.rate' => $words['rate'], 'extras.*.name' => $words['extra'], 'extras.*.unit' => $words['unit'], 'extras.*.qty' => $words['qty'], 'extras.*.rate' => $words['rate'], 'lines.*.name' => $words['extra'], 'lines.*.qty' => $words['qty'], 'lines.*.rate' => $words['rate'], 'wants.*' => $words['wants']];
    }
}
