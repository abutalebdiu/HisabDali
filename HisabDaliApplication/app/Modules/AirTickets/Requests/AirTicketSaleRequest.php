<?php

namespace App\Modules\AirTickets\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\AirTickets\Support\TicketBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\SalonPackages\Requests\Concerns\PaysNow;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;

/** M44.04 Air tickets sold: for whom, which way, a row for each traveller, and the money. Added by hand (batch 27). */
class AirTicketSaleRequest extends FormRequest
{
    use PaysNow;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['payments.*.amount', 'tickets.*.price', 'tickets.*.cost', 'tickets.*.fare', 'tickets.*.tax', 'tickets.*.commission'];
    }

    protected function mobileFields(): array
    {
        return ['new_mobile', 'supplier_mobile'];
    }

    protected function textFields(): array
    {
        return ['new_name', 'supplier_name', 'airline_name', 'from_place', 'to_place', 'via', 'pnr', 'note', 'override_reason', 'tickets.*.name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // A row nobody wrote in is no ticket; the first one always stays, so its boxes can be asked for.
        $rows = array_values(array_filter(array_filter((array) $this->input('tickets'), 'is_array'), fn (array $r) => collect($r)->contains(fn ($v) => filled($v))));
        $this->merge(['tickets' => array_map(fn (array $r) => ['ticket_number' => self::number($r['ticket_number'] ?? null)] + $r, $rows ?: [[]])]);
    }

    /** "157-২৪১২৩৪৫৬৭৮" → "1572412345678". */
    public static function number(mixed $value): ?string
    {
        $value = is_string($value) ? mb_strtoupper(preg_replace('/[\s\-]+/u', '', BanglaInput::digits($value)) ?? '') : '';

        return $value === '' ? null : $value;
    }

    public function rules(): array
    {
        $two = $this->input('kind') === 'return';

        return [
            'form_key' => ['required', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'new_name' => ['nullable', ...FieldRules::shortText(100)],
            'new_mobile' => ['nullable', ...FieldRules::mobile()],
            'supplier_id' => ['nullable', 'uuid', 'required_without:supplier_name'],
            'supplier_name' => ['nullable', 'min:2', ...FieldRules::shortText(100)],
            'supplier_mobile' => ['nullable', ...FieldRules::mobile()],
            'airline_id' => ['nullable', 'uuid', 'required_without:airline_name'],
            'airline_name' => ['nullable', 'min:2', ...FieldRules::shortText(80)],
            'group_id' => ['nullable', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(AirTicketSale::KINDS)],
            'from_place' => ['required', ...FieldRules::shortText(80)],
            'to_place' => ['required', ...FieldRules::shortText(80)],
            'via' => ['nullable', ...FieldRules::shortText(200)],
            'pnr' => ['nullable', ...FieldRules::shortText(20)],
            'issued_on' => ['required', ...FieldRules::businessDate()],
            'departs_on' => ['nullable', ...FieldRules::planDate()],
            'returns_on' => ['nullable', ...FieldRules::planDate(), ...($two && filled($this->input('departs_on')) ? ['after_or_equal:departs_on'] : [])],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'below_ok' => ['nullable', 'boolean'],
            'tickets' => ['required', 'array', 'max:'.TicketBook::maxRows()],
            'tickets.*.traveller_id' => ['nullable', 'uuid'],
            'tickets.*.name' => ['nullable', ...FieldRules::shortText(120)],
            'tickets.*.ticket_number' => ['nullable', 'string', 'regex:/^[A-Z0-9]{3,20}$/'],
            'tickets.*.price' => ['nullable', ...FieldRules::money()],
            'tickets.*.cost' => ['nullable', ...FieldRules::money()],
            'tickets.*.fare' => ['nullable', ...FieldRules::moneyOrZero()],
            'tickets.*.tax' => ['nullable', ...FieldRules::moneyOrZero()],
            'tickets.*.commission' => ['nullable', ...FieldRules::moneyOrZero()],
        ] + $this->payRules();
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach ((array) $this->input('tickets') as $i => $row) {
                $sum = $this->parts($row);

                if ($sum !== null && $sum <= 0) {
                    $validator->errors()->add("tickets.$i.fare", __('air_tickets.errors.parts_low'));
                } elseif ($sum !== null && filled($row['cost'] ?? null) && is_numeric($row['cost']) && self::paisa($row['cost']) !== $sum) {
                    $validator->errors()->add("tickets.$i.cost", __('air_tickets.errors.parts', ['sum' => Money::show($sum)]));
                }
            }
        }];
    }

    public function messages(): array
    {
        return ['supplier_id.required_without' => __('air_tickets.errors.supplier'), 'airline_id.required_without' => __('air_tickets.errors.airline'), 'tickets.*.ticket_number.regex' => __('air_tickets.errors.number'), 'tickets.max' => __('air_tickets.errors.max_rows', ['n' => Display::number(TicketBook::maxRows())])];
    }

    public function attributes(): array
    {
        $names = [];

        foreach (['form_key', 'party_id', 'new_name', 'new_mobile', 'supplier_id', 'supplier_name', 'supplier_mobile', 'airline_id', 'airline_name', 'group_id', 'kind', 'from_place', 'to_place', 'via', 'pnr', 'issued_on', 'departs_on', 'returns_on', 'note', 'tickets'] as $field) {
            $names[$field] = __('air_tickets.fields.'.$field);
        }
        foreach (['traveller_id', 'name', 'ticket_number', 'price', 'cost', 'fare', 'tax', 'commission'] as $field) {
            $names['tickets.*.'.$field] = __('air_tickets.fields.'.$field);
        }

        return $names + $this->payNames();
    }

    /** As Tickets::sell() wants it: a row without a price or a buying price takes that of the row before. @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->safe()->except(['tickets', 'payments', 'override_reason']) + $this->pay();
        [$price, $cost, $parts] = [0, 0, []];

        foreach ((array) $this->validated('tickets') as $row) {
            $sum = $this->parts($row);

            if (filled($row['price'] ?? null)) {
                $price = self::paisa($row['price']);
            }
            if ($sum !== null) {
                [$cost, $parts] = [$sum, ['fare_paisa' => self::paisa($row['fare'] ?? 0), 'tax_paisa' => self::paisa($row['tax'] ?? 0), 'commission_paisa' => self::paisa($row['commission'] ?? 0)]];
            } elseif (filled($row['cost'] ?? null)) {
                [$cost, $parts] = [self::paisa($row['cost']), []];
            }

            $data['tickets'][] = ['traveller_id' => $row['traveller_id'] ?? null, 'name' => $row['name'] ?? null, 'ticket_number' => $row['ticket_number'] ?? null, 'price_paisa' => $price, 'cost_paisa' => $cost] + $parts;
        }

        return $data;
    }

    public static function paisa(mixed $taka): int
    {
        return blank($taka) ? 0 : Money::toPaisa(SaleBuilder::taka($taka));
    }

    /** Fare and taxes less commission, when a fare is written. @param array<string, mixed> $row */
    private function parts(array $row): ?int
    {
        foreach (['fare', 'tax', 'commission'] as $part) {
            if (filled($row[$part] ?? null) && ! is_numeric($row[$part])) {
                return null;
            }
        }

        return blank($row['fare'] ?? null) ? null : self::paisa($row['fare']) + self::paisa($row['tax'] ?? 0) - self::paisa($row['commission'] ?? 0);
    }
}
