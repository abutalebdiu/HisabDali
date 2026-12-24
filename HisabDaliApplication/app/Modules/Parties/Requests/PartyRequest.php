<?php

namespace App\Modules\Parties\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartiesSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M10.01 Party form (PG-A37): তথ্য, ভূমিকা, আগের হিসাব.
 * Field rules from SRS R1 Part 3b M07.01 section 2 and Part 4a M10.01 section 2.
 * Bangla digits in the amount and mobile are turned into English digits first.
 * Batch 5: credit limit and days (M10.06, "৫০,০০০" is 50000.00) and the SMS
 * choices (M10.05); these follow core.party.party.update, so a person who
 * may only add parties does not send them (the party gets the defaults).
 */
class PartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function creating(): bool
    {
        return $this->isMethod('POST');
    }

    protected function numericFields(): array
    {
        return ['opening_amount', 'credit_limit', 'credit_days'];
    }

    /** Credit and SMS fields need core.party.party.update (§7.1, §7.2 permissions). */
    protected function setsCredit(): bool
    {
        return Access::allows('core.party.party.update');
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->setsCredit()) {
            $this->merge(['sms_statement' => $this->boolean('sms_statement'), 'sms_opt_out' => $this->boolean('sms_opt_out')]);
        }
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'village', 'address', 'notes', 'trade_name', 'opening_note'];
    }

    public function rules(): array
    {
        $offered = Party::offeredRoles(CurrentBusiness::get());
        $party = $this->route('party');

        return [
            'name' => ['required', ...FieldRules::personName()],
            // BR-M07.01-02: one active party per number in a business.
            'mobile' => ['nullable', ...FieldRules::mobile(), Rule::unique('parties', 'mobile')
                ->where('business_id', CurrentBusiness::id())->where('status', Party::ACTIVE)
                ->ignore($party?->getKey())],
            'village' => ['nullable', ...FieldRules::shortText(100)],
            'address' => ['nullable', ...FieldRules::shortText(250)],
            'notes' => ['nullable', ...FieldRules::longText(500)],
            'trade_name' => ['nullable', ...FieldRules::shortText(100)],
            // M10.04: at least one role; a role already on the party stays allowed even if its module is now off.
            // Batch 30 (M48.03): the imam or khadem of a mosque stands here without a role and may stay so.
            'roles' => $party !== null && $party->roleKeys() === [] ? ['nullable', 'array'] : ['required', 'array', 'min:1'],
            'roles.*' => ['distinct', Rule::in(array_unique([...$offered, ...($party?->roleKeys() ?? [])]))],
            // M10.01 আগের হিসাব (BN-09: kept on the party until the ledger exists). Only on create.
            'opening_amount' => $this->creating() ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            // Side is needed when an amount above 0 is given (checked in after()); the date defaults to today (BR-M10.01-02).
            'opening_side' => $this->creating() ? ['nullable', ...FieldRules::oneOf(['receive', 'pay'])] : ['exclude'],
            'opening_date' => $this->creating() ? ['nullable', ...FieldRules::businessDate()] : ['exclude'],
            'opening_note' => $this->creating() ? ['nullable', ...FieldRules::shortText(200)] : ['exclude'],
            // M10.06: empty = no limit, 0 = no credit at all; days 0 to 365.
            'credit_limit' => $this->setsCredit() ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'credit_days' => $this->setsCredit() ? ['nullable', ...FieldRules::count(0, (int) PartiesSettings::get('credit.max_days'))] : ['exclude'],
            // M10.05: SMS after each transaction (only with a mobile), and "does not want SMS".
            'sms_statement' => $this->setsCredit() ? ['boolean'] : ['exclude'],
            'sms_opt_out' => $this->setsCredit() ? ['boolean'] : ['exclude'],
        ];
    }

    /** Names of fields in the page language, for error messages. */
    public function attributes(): array
    {
        return __('parties.fields');
    }

    public function messages(): array
    {
        return [
            'mobile.unique' => __('parties.mobile_taken'),
            // MSG-M10.04-07 when an edit would leave no role.
            'roles.required' => $this->creating() ? __('parties.role_needed') : __('parties.role.last_role'),
            'roles.min' => $this->creating() ? __('parties.role_needed') : __('parties.role.last_role'),
        ];
    }

    /** The other party with the same number, so the form can name it (MSG-M07.01-02). */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->creating() && (float) $this->input('opening_amount') > 0 && ! $this->filled('opening_side')) {
                    $validator->errors()->add('opening_side', __('parties.side_needed'));
                }
            },
            function (Validator $validator) {
                if (! $validator->errors()->has('mobile') || ! $this->filled('mobile')) {
                    return;
                }
                $other = Party::query()->where('mobile', $this->input('mobile'))->where('status', Party::ACTIVE)->first();
                if ($other) {
                    $validator->errors()->forget('mobile');
                    $validator->errors()->add('mobile', __('parties.mobile_taken_by', ['name' => $other->name]));
                }
            },
        ];
    }
}
