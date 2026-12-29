<?php

namespace App\Modules\GearHires\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\GearHires\Models\GearHireLine;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M68.05 Things lent, as the page sends them: a new hire or a change. First made by hisab:crud, then changed by hand (batch 41): days, prices, rights and what is free are checked again by Support\Hires. */
class GearHireRequest extends FormRequest
{
    /** A mobile number belongs to the customer: these words are printed, and the table holds them as they are. */
    public const NUMBER = 'not_regex:/[0০][1১][3-9৩-৯](?:[\s\-]*[0-9০-৯]){8}/u';

    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['days', 'lines.*.qty', 'lines.*.rate', 'carry', 'deposit_asked', 'discount_value', 'paid', 'deposit'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'place', 'carry_words', 'note', 'short_words'];
    }

    public function rules(): array
    {
        $new = $this->isMethod('POST');
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.GearSettings::get('rate_max')];
        $number = self::NUMBER;
        $hire = $this->route('gearHire');
        $day = [$hire instanceof GearHire && $hire->state === GearHire::OUT ? 'nullable' : 'required', 'date_format:Y-m-d'];

        return [
            'form_key' => [$new ? 'required' : 'nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'name' => ['nullable', ...FieldRules::shortText(100)],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['nullable', 'boolean'],
            'out_on' => $day,
            'back_on' => ['required', 'date_format:Y-m-d'],
            'days' => ['nullable', ...FieldRules::count(1, (int) GearSettings::get('days_max'))],
            'lines' => ['nullable', 'array', 'max:'.GearSettings::get('gears_max')],
            'lines.*' => ['array'],
            'lines.*.qty' => ['nullable', ...FieldRules::count(0, (int) GearSettings::get('qty_max'))],
            'lines.*.rent_by' => ['nullable', 'string', Rule::in([GearHireLine::DAY, GearHireLine::WHOLE])],
            'lines.*.rate' => $money,
            'carry_words' => ['nullable', $number, ...FieldRules::shortText(120)],
            'carry' => $money,
            'place' => ['nullable', $number, ...FieldRules::shortText(300)],
            'note' => ['nullable', 'string', $number, 'max:500'],
            'deposit_asked' => $money,
            'discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])],
            'discount_value' => $money,
            'short' => ['nullable', 'boolean'],
            'short_words' => ['nullable', $number, ...FieldRules::shortText(200)],
            'paid' => $money,
            'deposit' => $money,
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
        ];
    }

    /** As Hires::create() and change() take it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka): ?int => filled($taka) ? Money::toPaisa((string) $taka) : null;
        $out = array_intersect_key($v, array_flip(['form_key', 'party_id', 'name', 'mobile', 'same_person', 'out_on', 'back_on', 'days', 'carry_words', 'place', 'note', 'short', 'short_words', 'account_id']));
        $out += ['carry_paisa' => (int) $paisa($v['carry'] ?? null), 'deposit_asked_paisa' => (int) $paisa($v['deposit_asked'] ?? null), 'amount' => $v['paid'] ?? null, 'deposit' => $v['deposit'] ?? null, 'own_price' => Access::allows('service.events.hire.manage'), 'lines' => []];

        foreach ((array) ($v['lines'] ?? []) as $id => $row) {
            $out['lines'][(string) $id] = ['qty' => (int) ($row['qty'] ?? 0), 'rent_by' => $row['rent_by'] ?? GearHireLine::DAY, 'rate_paisa' => $paisa($row['rate'] ?? null)];
        }

        return $out['own_price'] ? $out + ['discount_type' => $v['discount_type'] ?? 'amount', 'discount_value' => $v['discount_value'] ?? null] : $out;
    }

    public function messages(): array
    {
        return array_fill_keys(['place.not_regex', 'note.not_regex', 'carry_words.not_regex', 'short_words.not_regex'], __('event_bookings.errors.number_in_words'));
    }

    public function attributes(): array
    {
        $words = (array) __('gear_hires.fields');

        return $words + ['lines.*.qty' => $words['qty'], 'lines.*.rate' => $words['rate'], 'lines.*.rent_by' => $words['rent_by']];
    }
}
