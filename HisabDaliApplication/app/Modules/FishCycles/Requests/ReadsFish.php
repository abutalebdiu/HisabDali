<?php

namespace App\Modules\FishCycles\Requests;

use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FishCycles\Models\FishStocking;
use App\Modules\FishCycles\Support\CycleSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M85.02 The rows of fish and their price, for a new cycle and for fish added to one. Added by hand (batch 47). */
trait ReadsFish
{
    public static function mayBuy(): bool
    {
        return Access::allows('agri.livestock.money.create');
    }

    /** A day typed in Bangla digits; rows without anything in them are nothing, and the number of a row stays. */
    protected function tidyFish(string $day): void
    {
        is_string($this->input($day)) && $this->merge([$day => trim((string) BanglaInput::digits($this->input($day)))]);
        $this->merge(['rows' => array_filter((array) $this->input('rows', []), fn ($row) => is_array($row) && array_filter(['name', 'heads', 'kg', 'hatch_lot_id'], fn (string $k) => filled($row[$k] ?? null)) !== [])]);
    }

    /** @return list<string> */
    protected function fishNumbers(): array
    {
        return ['rows.*.heads', 'rows.*.kg', 'rows.*.per_kg', 'rows.*.dead', 'rows.*.amount', 'rows.*.worth', 'amount', 'paid', 'transport'];
    }

    /** @return list<string> */
    protected function fishWords(): array
    {
        return ['rows.*.name', 'rows.*.size', 'source', 'party_name'];
    }

    /** @return array<string, mixed> */
    protected function fishRules(): array
    {
        $bought = $this->input('origin', FishStocking::BOUGHT) === FishStocking::BOUGHT;
        $own = $this->input('origin') === FishStocking::OWN;
        $money = $bought && self::mayBuy();
        $most = (int) LivestockSettings::get('heads_max');

        return [
            'origin' => ['required', ...FieldRules::oneOf(FishStocking::ORIGINS)],
            'source' => ['nullable', ...FieldRules::shortText(120)],
            'rows' => ['required', 'array', 'max:'.(int) CycleSettings::get('rows_max')],
            'rows.*.name' => ['nullable', ...FieldRules::shortText(60)],
            'rows.*.heads' => ['nullable', ...FieldRules::count(1, $most)],
            'rows.*.kg' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:'.(int) CycleSettings::get('kg_max')],
            'rows.*.per_kg' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.(int) CycleSettings::get('per_kg_max')],
            'rows.*.size' => ['nullable', ...FieldRules::shortText(60)],
            'rows.*.dead' => ['nullable', ...FieldRules::count(0, $most)],
            'rows.*.amount' => $money ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'rows.*.hatch_lot_id' => $own ? ['nullable', 'uuid'] : ['exclude'],
            'rows.*.worth' => $own && self::mayBuy() ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'amount' => $money ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'transport' => $money ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'pay' => $money ? ['nullable', ...FieldRules::oneOf(['now', 'part', 'due'])] : ['exclude'],
            'paid' => $money && $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => $money ? ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
            'party_id' => $money ? ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude'],
            'party_name' => $money && Access::allows('core.party.party.create') ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
        ];
    }

    /** @param array<string, mixed> $v @return array<string, mixed> as Cycles::start() and stock() take it */
    protected function fish(array $v): array
    {
        $paisa = fn (mixed $taka) => blank($taka) ? 0 : Money::toPaisa((string) $taka);
        $rows = array_map(fn (array $r) => array_diff_key($r, ['amount' => 1, 'worth' => 1]) + ['amount_paisa' => $paisa($r['amount'] ?? null), 'own_value_paisa' => $paisa($r['worth'] ?? null)], array_values((array) $v['rows']));

        return ['rows' => $rows, 'amount_paisa' => $paisa($v['amount'] ?? null), 'transport_paisa' => $paisa($v['transport'] ?? null), 'paid_paisa' => $paisa($v['paid'] ?? null)] + array_diff_key($v, array_flip(['rows', 'amount', 'transport', 'paid']));
    }

    /** @return array<string, string> */
    protected function fishNames(): array
    {
        $f = (array) __('fish_cycles.fields');

        return $f + collect(['name', 'heads', 'kg', 'per_kg', 'size', 'dead', 'amount', 'worth', 'hatch_lot_id'])->mapWithKeys(fn (string $k) => ['rows.*.'.$k => $f['row_'.$k]])->all();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['rows.required' => (string) __('fish_cycles.errors.rows')];
    }
}
